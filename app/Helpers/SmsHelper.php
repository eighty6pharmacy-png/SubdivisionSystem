<?php

namespace App\Helpers;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SmsHelper
{
    /**
     * Format a Philippine phone number to national format (09XXXXXXXXX)
     * which TextBee Android gateway requires to dispatch via local SIM.
     */
    public static function formatNumber($number)
    {
        $digits = preg_replace('/[^0-9]/', '', $number);

        // 639XXXXXXXXX (12 digits) -> 09XXXXXXXXX
        if (str_starts_with($digits, '639') && strlen($digits) === 12) {
            return '0' . substr($digits, 2);
        }

        // 9XXXXXXXXX (10 digits) -> 09XXXXXXXXX
        if (str_starts_with($digits, '9') && strlen($digits) === 10) {
            return '0' . $digits;
        }

        // 09XXXXXXXXX (11 digits) -> 09XXXXXXXXX
        if (str_starts_with($digits, '09') && strlen($digits) === 11) {
            return $digits;
        }

        return $digits;
    }

    /**
     * Send an SMS using the TextBee API
     */
    public static function sendSms($contactNumber, $message)
    {
        $apiKey = config('services.textbee.api_key');
        $deviceId = config('services.textbee.device_id');

        if (empty($apiKey) || empty($deviceId) || $apiKey === 'your_textbee_api_key_here') {
            Log::warning('TextBee API Key or Device ID not configured. SMS not sent.');
            return false;
        }

        if (empty($contactNumber)) {
            Log::warning('Attempted to send SMS but contact number is empty.');
            return false;
        }

        $formattedNumber = self::formatNumber($contactNumber);

        try {
            $response = Http::withHeaders([
                'x-api-key' => $apiKey
            ])->post("https://api.textbee.dev/api/v1/gateway/devices/{$deviceId}/sendSMS", [
                'recipients' => [$formattedNumber],
                'message' => $message
            ]);

            if ($response->successful()) {
                Log::info("SMS sent to {$formattedNumber} via TextBee");
                return true;
            }

            Log::error("TextBee SMS failed: " . $response->body());
            return false;
        } catch (\Exception $e) {
            Log::error("TextBee SMS exception: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send an official payment confirmation SMS via TextBee as proof of payment
     * for all billings (Reservation, Downpayment, Utilities, and Financing).
     */
    public static function sendPaymentConfirmationSms(
        ?string $contactNumber,
        string $payerName,
        string $billTypeLabel,
        float $amount,
        ?string $lotLabel = null,
        string $method = 'Office Payment',
        $paidAt = null,
        string $referenceNumber = 'N/A'
    ): bool {
        if (empty($contactNumber) || $amount <= 0) {
            return false;
        }

        $cleanName = trim($payerName) !== '' ? trim($payerName) : 'Valued Client';
        $amountStr = number_format($amount, 2);
        $lotPhrase = ($lotLabel !== null && trim($lotLabel) !== '') ? ' for ' . trim($lotLabel) : '';
        $methodLabel = trim($method) !== '' ? trim($method) : 'Office Payment';
        $refNo = trim($referenceNumber) !== '' ? trim($referenceNumber) : 'N/A';

        $tz = config('app.timezone', 'Asia/Manila');
        $dateStr = $paidAt
            ? Carbon::parse($paidAt)->timezone($tz)->format('M d, Y')
            : Carbon::now($tz)->format('M d, Y');

        $message = "[Althesa Subdivision - Payment Confirmation] Hi {$cleanName}, your {$billTypeLabel} payment of PHP {$amountStr}{$lotPhrase} ({$methodLabel}) on {$dateStr} is CONFIRMED. Ref No: {$refNo}. Please keep this SMS and present it to the Admin Office as proof of payment.";

        return self::sendSms($contactNumber, $message);
    }

    /**
     * Send an SMS notification via TextBee to the resident when an admin updates
     * their incident status and/or sends an action/response reply.
     */
    public static function sendIncidentUpdateSms(
        \App\Models\Incident $incident,
        ?string $newStatus = null,
        ?string $adminReply = null
    ): bool {
        $incident->loadMissing('user');
        $contactNumber = $incident->user?->contact_number;

        if (empty($contactNumber)) {
            return false;
        }

        $name = trim((string) ($incident->reporter_name ?: ($incident->user?->name ?: 'Resident')));
        $refId = 'INC-' . str_pad((string) $incident->id, 5, '0', STR_PAD_LEFT);
        $subject = Str::limit(trim((string) $incident->subject), 60);
        $cleanReply = $adminReply !== null && trim($adminReply) !== ''
            ? Str::limit(preg_replace('/\s+/', ' ', trim($adminReply)), 180)
            : null;

        $statusLabel = null;
        if ($newStatus !== null && trim($newStatus) !== '') {
            $normalized = strtolower(trim($newStatus));
            $statusLabel = match ($normalized) {
                'resolved' => 'Resolved',
                'progress', 'in_progress' => 'In Progress',
                'no_action' => 'Pending Review',
                default => ucwords(str_replace('_', ' ', $normalized)),
            };
        }

        if ($statusLabel !== null && $cleanReply !== null) {
            $message = "[Althesa Subdivision - Incident Update] Hi {$name}, your incident report {$refId} (\"{$subject}\") is now {$statusLabel}. Admin Action/Response: \"{$cleanReply}\".";
        } elseif ($statusLabel !== null) {
            $message = "[Althesa Subdivision - Incident Update] Hi {$name}, your incident report {$refId} (\"{$subject}\") status has been updated to {$statusLabel}. Thank you for your patience.";
        } elseif ($cleanReply !== null) {
            $message = "[Althesa Subdivision - Incident Response] Hi {$name}, Admin has responded to your incident report {$refId} (\"{$subject}\"): \"{$cleanReply}\".";
        } else {
            return false;
        }

        return self::sendSms($contactNumber, $message);
    }
}
