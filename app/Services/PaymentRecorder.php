<?php

namespace App\Services;

use App\Enums\BillStatus;
use App\Enums\DownpaymentStatus;
use App\Enums\FinancingStatus;
use App\Enums\PaymentHistoryStatus;
use App\Exceptions\PaymentRejectedException;
use App\Helpers\SmsHelper;
use App\Models\Downpayment;
use App\Models\FinancingRecord;
use App\Models\Payment;
use App\Models\UtilityBill;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Single entry point for applying a payment to a utility bill, downpayment or financing record.
 *
 * Every method locks the parent row, is idempotent by PayMongo payment id (null for office
 * payments), always writes a history row, and clears the parent's checkout id after an online payment.
 */
class PaymentRecorder
{
    /**
     * @param  float|null  $totalDue  When given (office payments), rejects overpayment and marks the bill
     *                                paid only once fully covered. When null (online checkout of the full
     *                                amount), the bill is marked paid.
     *
     * @throws PaymentRejectedException
     */
    public function recordUtilityPayment(
        UtilityBill $bill,
        float $amount,
        string $method,
        ?string $paymongoPaymentId = null,
        ?string $trn = null,
        $paidAt = null,
        ?float $totalDue = null
    ): Payment {
        $payment = $this->idempotent(Payment::class, $paymongoPaymentId, function () use ($bill, $amount, $method, $paymongoPaymentId, $trn, $paidAt, $totalDue) {
            $locked = UtilityBill::whereKey($bill->getKey())->lockForUpdate()->firstOrFail();

            if ($existing = $this->findByPaymongoId(Payment::class, $paymongoPaymentId)) {
                return $existing;
            }

            $totalPaid = (float) Payment::where('utility_bill_id', $locked->id)->sum('amount_paid');

            if ($totalDue !== null) {
                $remaining = round($totalDue - $totalPaid, 2);
                if ($remaining <= 0) {
                    throw new PaymentRejectedException('Bill is already fully paid.');
                }
                if ($amount > $remaining) {
                    throw new PaymentRejectedException('Payment amount exceeds the remaining balance.');
                }
            }

            $payment = Payment::create([
                'utility_bill_id' => $locked->id,
                'amount_paid' => $amount,
                'method' => $method,
                'trn' => $this->uniqueTrn(Payment::class, $trn ?? ('TRN-' . strtoupper(Str::random(8)))),
                'payment_date' => $paidAt ?? now(),
                'paymongo_payment_id' => $paymongoPaymentId,
            ]);

            $updates = [];
            if ($totalDue === null || ($totalPaid + $amount) >= $totalDue - 0.01) {
                $updates['status'] = BillStatus::Paid->value;
            } elseif (($totalPaid + $amount) > 0) {
                $updates['status'] = BillStatus::PartiallyPaid->value;
            }
            if ($paymongoPaymentId !== null) {
                $updates['paymongo_checkout_id'] = null;
                $updates['paymongo_checkout_url'] = null;
            }
            if ($updates) {
                $locked->update($updates);
            }

            return $payment;
        });

        $bill->refresh();

        if ($bill->user && function_exists('updateResidentBehavior')) {
            updateResidentBehavior($bill->user);
        }

        if ($payment->wasRecentlyCreated) {
            $this->notifyUtilityPayment($bill, $payment);
        }

        return $payment;
    }

    public function recordDownpaymentPayment(
        Downpayment $downpayment,
        float $amount,
        string $method,
        ?string $paymongoPaymentId = null,
        ?string $trn = null,
        $paidAt = null
    ): Payment {
        $history = $this->idempotent(Payment::class, $paymongoPaymentId, function () use ($downpayment, $amount, $method, $paymongoPaymentId, $trn, $paidAt) {
            $dp = Downpayment::whereKey($downpayment->getKey())->lockForUpdate()->firstOrFail();

            if ($existing = $this->findByPaymongoId(Payment::class, $paymongoPaymentId)) {
                return $existing;
            }

            $principalDue = round(min((float) ($dp->monthly_amortization ?? $amount), (float) $dp->balance), 2);
            $credit = ($dp->latePenaltyAmount($principalDue) > 0 && $amount > $principalDue)
                ? $principalDue
                : min($amount, (float) $dp->balance);

            $dp->amount += $credit;
            $dp->balance = round((float) $dp->balance - $credit, 2);
            if ($dp->balance <= 0) {
                $dp->status = DownpaymentStatus::FullyPaid->value;
                $dp->balance = 0;
            } else {
                $dp->status = DownpaymentStatus::GoodStanding->value;
            }
            $dp->due_date = Carbon::parse($dp->due_date)->addMonth();
            if ($paymongoPaymentId !== null) {
                $dp->paymongo_checkout_id = null;
            }
            $dp->save();

            return Payment::create([
                'downpayment_id' => $dp->id,
                'amount_paid' => $amount,
                'payment_date' => $paidAt ?? now(),
                'trn' => $this->uniqueTrn(Payment::class, $trn ?? strtoupper(Str::random(10))),
                'method' => $method,
                'status' => PaymentHistoryStatus::Paid->value,
                'paymongo_payment_id' => $paymongoPaymentId,
            ]);
        });

        $downpayment->refresh();

        if ($history->wasRecentlyCreated) {
            $this->notifyDownpaymentPayment($downpayment, $history);
        }

        return $history;
    }

    public function recordFinancingPayment(
        FinancingRecord $record,
        float $amount,
        string $method,
        ?string $paymongoPaymentId = null,
        ?string $trn = null,
        $paidAt = null
    ): Payment {
        $history = $this->idempotent(Payment::class, $paymongoPaymentId, function () use ($record, $amount, $method, $paymongoPaymentId, $trn, $paidAt) {
            $fin = FinancingRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if ($existing = $this->findByPaymongoId(Payment::class, $paymongoPaymentId)) {
                return $existing;
            }

            $fin->amount_paid += $amount;
            $fin->balance = max(0, $fin->receivables - $fin->amount_paid);
            if ($fin->balance <= 0 && $fin->status == FinancingStatus::Released->value) {
                $fin->status = FinancingStatus::Cleared->value;
            }
            if ($paymongoPaymentId !== null) {
                $fin->paymongo_checkout_id = null;
            }
            $fin->save();

            return Payment::create([
                'financing_record_id' => $fin->id,
                'amount_paid' => $amount,
                'payment_date' => $paidAt ?? now(),
                'trn' => $this->uniqueTrn(Payment::class, $trn ?? strtoupper(Str::random(10))),
                'status' => PaymentHistoryStatus::Paid->value,
                'method' => $method,
                'paymongo_payment_id' => $paymongoPaymentId,
            ]);
        });

        $record->refresh();

        if ($history->wasRecentlyCreated) {
            $this->notifyFinancingPayment($record, $history);
        }

        return $history;
    }

    /**
     * First payment with status "paid" from a checkout session's payments list.
     */
    public static function paidPayment(array $payments): ?array
    {
        return collect($payments)->first(function ($payment) {
            return ($payment['attributes']['status'] ?? '') === 'paid';
        });
    }

    /**
     * Idempotency key: the PayMongo payment id, falling back to its payment intent id.
     */
    public static function paymongoPaymentId(?array $payment, array $sessionAttributes = []): ?string
    {
        return $payment['id']
            ?? $payment['attributes']['payment_intent_id']
            ?? $sessionAttributes['payment_intent']['id']
            ?? $sessionAttributes['payment_intent_id']
            ?? null;
    }

    public static function methodFromSource(?string $sourceType, string $default): string
    {
        if ($sourceType === 'gcash') {
            return 'GCash';
        }

        return $sourceType ? ucfirst($sourceType) : $default;
    }

    /**
     * TRN for an online payment: "<payment intent or random>-<first 8 chars of the parent id>".
     */
    public static function onlineTrn(?string $paymentIntentId, string $parentId): string
    {
        return ($paymentIntentId ?: ('PM-' . strtoupper(Str::random(8)))) . '-' . substr($parentId, 0, 8);
    }

    /**
     * Runs the write in a transaction; if a concurrent request already stored the same PayMongo
     * payment (unique index violation), returns that row instead of failing.
     */
    private function idempotent(string $historyClass, ?string $paymongoPaymentId, callable $callback): Model
    {
        try {
            return DB::transaction($callback);
        } catch (UniqueConstraintViolationException $e) {
            if ($existing = $this->findByPaymongoId($historyClass, $paymongoPaymentId)) {
                return $existing;
            }
            throw $e;
        }
    }

    private function findByPaymongoId(string $historyClass, ?string $paymongoPaymentId): ?Model
    {
        if ($paymongoPaymentId === null) {
            return null;
        }

        $query = $historyClass::query();
        if (method_exists($historyClass, 'bootSoftDeletes')) {
            $query->withTrashed();
        }

        return $query->where('paymongo_payment_id', $paymongoPaymentId)->first();
    }

    private function uniqueTrn(string $historyClass, string $trn): string
    {
        $query = fn () => method_exists($historyClass, 'bootSoftDeletes')
            ? $historyClass::withTrashed()
            : $historyClass::query();

        $candidate = $trn;
        while ($query()->where('trn', $candidate)->exists()) {
            $candidate = $trn . '-' . strtoupper(Str::random(4));
        }

        return $candidate;
    }

    private function notifyUtilityPayment(UtilityBill $bill, Payment $payment): void
    {
        try {
            $bill->loadMissing(['user', 'lot.buyer']);

            $contact = $bill->user?->contact_number ?: $bill->lot?->buyer?->contact_number;
            $name = $bill->user?->name
                ?: ($bill->billed_to_name ?: ($bill->lot?->buyer ? trim($bill->lot->buyer->first_name . ' ' . $bill->lot->buyer->last_name) : 'Valued Resident'));
            $billTypeLabel = strtolower((string) $bill->type) === 'water' ? 'Water Bill' : 'Electricity Bill';
            $lotLabel = $bill->lot ? "Blk {$bill->lot->block} Lot {$bill->lot->lot_number}" : null;
            $refNo = $payment->trn ?: ('BILL-' . $bill->id);

            SmsHelper::sendPaymentConfirmationSms(
                $contact,
                $name,
                $billTypeLabel,
                (float) $payment->amount_paid,
                $lotLabel,
                (string) ($payment->method ?: 'Office Payment'),
                $payment->payment_date ?? now(),
                $refNo
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to send utility payment confirmation SMS: ' . $e->getMessage());
        }
    }

    private function notifyDownpaymentPayment(Downpayment $downpayment, Payment $payment): void
    {
        try {
            $downpayment->loadMissing(['reservation.buyerMasterList.user', 'reservation.user', 'reservation.lot']);

            $buyer = $downpayment->reservation?->buyerMasterList;
            $user = $downpayment->reservation?->user ?? $buyer?->user;
            $contact = $buyer?->contact_number ?: $user?->contact_number;
            $name = $buyer
                ? trim($buyer->first_name . ' ' . $buyer->last_name)
                : ($user?->name ?: 'Valued Buyer');
            $lot = $downpayment->reservation?->lot ?? $buyer?->lot;
            $lotLabel = $lot ? "Blk {$lot->block} Lot {$lot->lot_number}" : null;
            $refNo = $payment->trn ?: ('DP-' . str_pad((string) $downpayment->id, 4, '0', STR_PAD_LEFT));

            SmsHelper::sendPaymentConfirmationSms(
                $contact,
                $name,
                'Downpayment',
                (float) $payment->amount_paid,
                $lotLabel,
                (string) ($payment->method ?: 'Office Payment'),
                $payment->payment_date ?? now(),
                $refNo
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to send downpayment payment confirmation SMS: ' . $e->getMessage());
        }
    }

    private function notifyFinancingPayment(FinancingRecord $record, Payment $payment): void
    {
        try {
            $record->loadMissing(['buyerMasterList.user', 'lot']);

            $buyer = $record->buyerMasterList;
            $contact = $buyer?->contact_number ?: $buyer?->user?->contact_number;
            $name = $buyer
                ? trim($buyer->first_name . ' ' . $buyer->last_name)
                : ($buyer?->user?->name ?: 'Valued Buyer');
            $lot = $record->lot ?? $buyer?->lot;
            $lotLabel = $lot ? "Blk {$lot->block} Lot {$lot->lot_number}" : null;
            $refNo = $payment->trn ?: ('FIN-' . str_pad((string) $record->id, 4, '0', STR_PAD_LEFT));

            SmsHelper::sendPaymentConfirmationSms(
                $contact,
                $name,
                'Financing',
                (float) $payment->amount_paid,
                $lotLabel,
                (string) ($payment->method ?: 'Office Payment'),
                $payment->payment_date ?? now(),
                $refNo
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to send financing payment confirmation SMS: ' . $e->getMessage());
        }
    }
}
