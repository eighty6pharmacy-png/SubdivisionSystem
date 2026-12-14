<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentRejectedException;
use App\Models\BankTransferReceipt;
use App\Models\BuyerMasterList;
use App\Models\Downpayment;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Models\UtilityBill;
use App\Notifications\WebAndPushNotification;
use App\Services\PaymentRecorder;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BankTransferReceiptController extends Controller
{
    /**
     * Resident uploads a bank transfer receipt for an Electricity or Water bill.
     */
    public function submitUtilityReceipt(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bill_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reference_number' => ['required', 'string', 'max:120'],
            'receipts' => ['required_without:receipt', 'array', 'min:1', 'max:3'],
            'receipts.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'receipt' => ['required_without:receipts', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], [
            'receipts.required_without' => 'Please upload at least 1 bank transfer receipt (up to 3 files).',
            'receipts.max' => 'You can upload a maximum of 3 receipt files.',
            'receipts.*.mimes' => 'Each receipt must be a JPG, PNG, WEBP image or PDF file.',
            'receipts.*.max' => 'Each receipt file must not exceed 5MB.',
            'receipt.required_without' => 'Please upload at least 1 bank transfer receipt (up to 3 files).',
            'receipt.mimes' => 'Receipt must be a JPG, PNG, WEBP image or PDF file.',
            'receipt.max' => 'Receipt file must not exceed 5MB.',
        ]);

        $bill = UtilityBill::with(['lot', 'user'])
            ->whereKey($validated['bill_id'])
            ->where('resident_id', Auth::id())
            ->first();

        if (! $bill) {
            return response()->json(['success' => false, 'message' => 'Bill not found or unauthorized.'], 404);
        }

        if (strtolower((string) $bill->status) === 'paid') {
            return response()->json(['success' => false, 'message' => 'This bill is already fully paid.'], 422);
        }

        $hasPending = BankTransferReceipt::where('utility_bill_id', $bill->id)
            ->where('status', 'pending')
            ->exists();

        if ($hasPending) {
            return response()->json([
                'success' => false,
                'message' => 'You already have a pending bank transfer receipt awaiting admin verification for this bill.',
            ], 422);
        }

        $totalDue = $this->calculateUtilityTotalDue($bill);
        $totalPaid = (float) Payment::where('utility_bill_id', $bill->id)->sum('amount_paid');
        $remaining = max(0.0, round($totalDue - $totalPaid, 2));

        if ($remaining <= 0) {
            return response()->json(['success' => false, 'message' => 'This bill has no remaining balance.'], 422);
        }

        $amount = round((float) $validated['amount'], 2);
        if ($amount > $remaining) {
            return response()->json([
                'success' => false,
                'message' => 'Amount exceeds the remaining balance due (₱' . number_format($remaining, 2) . ').',
            ], 422);
        }

        $storedPaths = $this->storeUploadedReceipts($request);
        $category = strtolower((string) $bill->type) === 'water' ? 'water' : 'electricity';

        $receipt = BankTransferReceipt::create([
            'user_id' => Auth::id(),
            'bill_category' => $category,
            'utility_bill_id' => $bill->id,
            'amount' => $amount,
            'bank_name' => 'Bank Transfer',
            'reference_number' => trim($validated['reference_number']),
            'notes' => null,
            'receipt_path' => json_encode($storedPaths),
            'status' => 'pending',
        ]);

        $payerName = Auth::user()?->name ?: 'A resident';
        $billLabel = $category === 'water' ? 'Water Bill' : 'Electricity Bill';
        $this->notifyAdmins(
            'New Bank Transfer Receipt',
            "{$payerName} submitted a bank transfer receipt of ₱" . number_format($amount, 2) . " for {$billLabel} (Ref: {$receipt->reference_number}).",
            'billing'
        );

        return response()->json([
            'success' => true,
            'message' => 'Bank transfer receipt uploaded! The admin will verify your payment shortly.',
            'receipt_id' => $receipt->id,
        ]);
    }

    /**
     * Buyer uploads a bank transfer receipt for a Downpayment installment.
     */
    public function submitDownpaymentReceipt(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'downpayment_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reference_number' => ['required', 'string', 'max:120'],
            'receipts' => ['required_without:receipt', 'array', 'min:1', 'max:3'],
            'receipts.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'receipt' => ['required_without:receipts', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], [
            'receipts.required_without' => 'Please upload at least 1 bank transfer receipt (up to 3 files).',
            'receipts.max' => 'You can upload a maximum of 3 receipt files.',
            'receipts.*.mimes' => 'Each receipt must be a JPG, PNG, WEBP image or PDF file.',
            'receipts.*.max' => 'Each receipt file must not exceed 5MB.',
            'receipt.required_without' => 'Please upload at least 1 bank transfer receipt (up to 3 files).',
            'receipt.mimes' => 'Receipt must be a JPG, PNG, WEBP image or PDF file.',
            'receipt.max' => 'Receipt file must not exceed 5MB.',
        ]);

        $buyer = BuyerMasterList::where('user_id', Auth::id())->first();
        if (! $buyer) {
            return response()->json(['success' => false, 'message' => 'Buyer account not found.'], 404);
        }

        $dp = Downpayment::with(['reservation.lot'])
            ->whereKey($validated['downpayment_id'])
            ->whereHas('reservation', fn ($q) => $q->where('buyer_id', $buyer->id))
            ->first();

        if (! $dp) {
            return response()->json(['success' => false, 'message' => 'Downpayment schedule not found or unauthorized.'], 404);
        }

        if ((float) $dp->balance <= 0) {
            return response()->json(['success' => false, 'message' => 'This downpayment is already fully paid.'], 422);
        }

        $hasPending = BankTransferReceipt::where('downpayment_id', $dp->id)
            ->where('status', 'pending')
            ->exists();

        if ($hasPending) {
            return response()->json([
                'success' => false,
                'message' => 'You already have a pending bank transfer receipt awaiting admin verification for this downpayment.',
            ], 422);
        }

        $principalDue = min((float) ($dp->monthly_amortization ?: $dp->balance), (float) $dp->balance);
        $penaltyDue = (float) $dp->latePenaltyAmount($principalDue);
        $maxAllowed = round((float) $dp->balance + $penaltyDue, 2);

        $amount = round((float) $validated['amount'], 2);
        if ($amount > $maxAllowed) {
            return response()->json([
                'success' => false,
                'message' => 'Amount exceeds the remaining balance due (₱' . number_format($maxAllowed, 2) . ').',
            ], 422);
        }

        $storedPaths = $this->storeUploadedReceipts($request);

        $receipt = BankTransferReceipt::create([
            'user_id' => Auth::id(),
            'bill_category' => 'downpayment',
            'downpayment_id' => $dp->id,
            'amount' => $amount,
            'bank_name' => 'Bank Transfer',
            'reference_number' => trim($validated['reference_number']),
            'notes' => null,
            'receipt_path' => json_encode($storedPaths),
            'status' => 'pending',
        ]);

        $payerName = trim($buyer->first_name . ' ' . $buyer->last_name) ?: (Auth::user()?->name ?: 'A buyer');
        $this->notifyAdmins(
            'New Bank Transfer Receipt',
            "{$payerName} submitted a bank transfer receipt of ₱" . number_format($amount, 2) . " for Downpayment (Ref: {$receipt->reference_number}).",
            'billing'
        );

        return response()->json([
            'success' => true,
            'message' => 'Bank transfer receipt uploaded! The admin will verify your payment shortly.',
            'receipt_id' => $receipt->id,
        ]);
    }

    /**
     * Admin verifies an uploaded bank transfer receipt and marks the bill as paid (Bank Transfer).
     * Records payment via PaymentRecorder (which updates portal & sends TextBee SMS confirmation).
     */
    public function approve(Request $request, $id, PaymentRecorder $recorder): JsonResponse
    {
        $request->validate([
            'amount' => ['nullable', 'numeric', 'min:0.01'],
        ]);

        try {
            $result = DB::transaction(function () use ($request, $id, $recorder) {
                $receipt = BankTransferReceipt::whereKey($id)->lockForUpdate()->firstOrFail();

                if ($receipt->status !== 'pending') {
                    throw new PaymentRejectedException('This bank transfer receipt has already been ' . $receipt->status . '.');
                }

                $amount = $request->filled('amount')
                    ? round((float) $request->input('amount'), 2)
                    : round((float) $receipt->amount, 2);

                $cleanRef = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string) $receipt->reference_number) ?: Str::random(8));
                $trn = 'BT-' . substr($cleanRef, 0, 28);

                if (in_array($receipt->bill_category, ['electricity', 'water'], true)) {
                    $bill = UtilityBill::findOrFail($receipt->utility_bill_id);
                    $totalDue = $this->calculateUtilityTotalDue($bill);

                    $payment = $recorder->recordUtilityPayment(
                        $bill,
                        $amount,
                        'Bank Transfer',
                        null,
                        $trn,
                        now(),
                        $totalDue
                    );
                } elseif ($receipt->bill_category === 'downpayment') {
                    $dp = Downpayment::findOrFail($receipt->downpayment_id);

                    $principalDue = min((float) ($dp->monthly_amortization ?: $dp->balance), (float) $dp->balance);
                    $penaltyDue = (float) $dp->latePenaltyAmount($principalDue);
                    $maxAllowed = round((float) $dp->balance + $penaltyDue, 2);

                    if ((float) $dp->balance <= 0) {
                        throw new PaymentRejectedException('This downpayment is already fully paid.');
                    }
                    if ($amount > $maxAllowed) {
                        throw new PaymentRejectedException('Payment amount exceeds the remaining downpayment balance.');
                    }

                    $payment = $recorder->recordDownpaymentPayment(
                        $dp,
                        $amount,
                        'Bank Transfer',
                        null,
                        $trn,
                        now()
                    );
                } else {
                    throw new PaymentRejectedException('Unsupported billing category for bank transfer receipt.');
                }

                $receipt->update([
                    'amount' => $amount,
                    'status' => 'approved',
                    'payment_id' => $payment->id,
                    'verified_by' => Auth::id(),
                    'verified_at' => now(),
                    'rejection_reason' => null,
                ]);

                return [
                    'receipt' => $receipt->fresh(['user']),
                    'payment' => $payment,
                    'amount' => $amount,
                ];
            });
        } catch (PaymentRejectedException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Bank transfer approval failed: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Failed to verify bank transfer receipt.'], 500);
        }

        $receipt = $result['receipt'];
        $payment = $result['payment'];
        $amount = $result['amount'];

        if ($receipt->user) {
            try {
                $billLabel = match ($receipt->bill_category) {
                    'water' => 'Water Bill',
                    'electricity' => 'Electricity Bill',
                    'downpayment' => 'Downpayment',
                    default => 'Billing',
                };
                $receipt->user->notify(new WebAndPushNotification(
                    'Bank Transfer Payment Verified',
                    "Your {$billLabel} bank transfer of ₱" . number_format($amount, 2) . " (Ref: {$payment->trn}) has been verified and marked as PAID.",
                    'billing'
                ));
            } catch (\Throwable $e) {
                Log::warning('Failed to notify user of bank transfer approval: ' . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Bank transfer verified and marked as PAID! Confirmation SMS sent to payer.',
            'trn' => $payment->trn,
        ]);
    }

    /**
     * Admin rejects an invalid or unmatched bank transfer receipt with a reason.
     */
    public function reject(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ], [
            'rejection_reason.required' => 'Please provide a reason for rejecting this receipt.',
        ]);

        try {
            $receipt = DB::transaction(function () use ($id, $validated) {
                $receipt = BankTransferReceipt::whereKey($id)->lockForUpdate()->firstOrFail();

                if ($receipt->status !== 'pending') {
                    throw new PaymentRejectedException('This bank transfer receipt has already been ' . $receipt->status . '.');
                }

                $receipt->update([
                    'status' => 'rejected',
                    'rejection_reason' => trim($validated['rejection_reason']),
                    'verified_by' => Auth::id(),
                    'verified_at' => now(),
                ]);

                return $receipt->fresh(['user']);
            });
        } catch (PaymentRejectedException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        if ($receipt->user) {
            try {
                $billLabel = match ($receipt->bill_category) {
                    'water' => 'Water Bill',
                    'electricity' => 'Electricity Bill',
                    'downpayment' => 'Downpayment',
                    default => 'Billing',
                };
                $receipt->user->notify(new WebAndPushNotification(
                    'Bank Transfer Receipt Rejected',
                    "Your {$billLabel} bank transfer receipt (Ref: {$receipt->reference_number}) was rejected: {$receipt->rejection_reason}. Please re-upload a valid receipt.",
                    'billing'
                ));
            } catch (\Throwable $e) {
                Log::warning('Failed to notify user of bank transfer rejection: ' . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Receipt rejected. The resident/buyer has been notified to re-upload.',
        ]);
    }

    /**
     * Fetch pending bank transfer receipts formatted for an admin billing page.
     */
    public static function pendingForCategory(string $category): array
    {
        $tz = config('app.timezone', 'Asia/Manila');

        return BankTransferReceipt::with([
            'user',
            'utilityBill.lot',
            'utilityBill.user',
            'downpayment.reservation.lot',
            'downpayment.reservation.buyerMasterList',
        ])
            ->where('bill_category', $category)
            ->where('status', 'pending')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (BankTransferReceipt $r) use ($tz) {
                $payerName = $r->user?->name ?: 'Unknown';
                $lotLabel = 'N/A';
                $billInfo = '';

                if ($r->utilityBill) {
                    $payerName = $r->utilityBill->user?->name ?: ($r->utilityBill->billed_to_name ?: $payerName);
                    $lot = $r->utilityBill->lot;
                    $lotLabel = $lot ? "Blk {$lot->block} Lot {$lot->lot_number}" : 'N/A';
                    $billInfo = ucfirst((string) $r->utilityBill->type) . ' Bill';
                    if ($r->utilityBill->billing_period) {
                        $billInfo .= ' (' . Carbon::parse($r->utilityBill->billing_period)->format('M Y') . ')';
                    }
                } elseif ($r->downpayment) {
                    $buyer = $r->downpayment->reservation?->buyerMasterList;
                    if ($buyer) {
                        $payerName = trim($buyer->first_name . ' ' . $buyer->last_name) ?: $payerName;
                    }
                    $lot = $r->downpayment->reservation?->lot;
                    $lotLabel = $lot ? "Blk {$lot->block} Lot {$lot->lot_number}" : 'N/A';
                    $billInfo = 'Downpayment (Bal: ₱' . number_format((float) $r->downpayment->balance, 2) . ')';
                }

                return [
                    'id' => $r->id,
                    'bill_category' => $r->bill_category,
                    'utility_bill_id' => $r->utility_bill_id,
                    'downpayment_id' => $r->downpayment_id,
                    'payer_name' => $payerName,
                    'lot_label' => $lotLabel,
                    'bill_info' => $billInfo,
                    'amount' => (float) $r->amount,
                    'bank_name' => $r->bank_name,
                    'reference_number' => $r->reference_number,
                    'notes' => $r->notes,
                    'receipt_url' => $r->receipt_url,
                    'receipt_files' => $r->receipt_files,
                    'is_pdf' => $r->is_pdf,
                    'submitted_at' => $r->created_at ? $r->created_at->timezone($tz)->format('M d, Y h:i A') : '',
                ];
            })
            ->values()
            ->all();
    }

    private function storeUploadedReceipts(Request $request): array
    {
        $paths = [];
        $files = $request->file('receipts');
        if (is_array($files) && count($files) > 0) {
            foreach (array_slice($files, 0, 3) as $file) {
                if ($file && $file->isValid()) {
                    $paths[] = $file->store('payment_receipts', 'public');
                }
            }
        } elseif ($request->hasFile('receipt') && $request->file('receipt')->isValid()) {
            $paths[] = $request->file('receipt')->store('payment_receipts', 'public');
        }

        return $paths;
    }

    private function calculateUtilityTotalDue(UtilityBill $bill): float
    {
        $tz = config('app.timezone', 'Asia/Manila');
        $totalDueBeforePenalty = (float) $bill->amount + (float) $bill->previous_balance;
        $isOverdue = ($bill->is_at_risk || ($bill->due_date && Carbon::parse($bill->due_date, $tz)->endOfDay()->isPast()))
            && strtolower((string) $bill->status) !== 'paid';
        $penaltyRatePercent = (float) (Setting::where('key', $bill->type . '_penalty')->value('value') ?: 5);
        $penalty = $isOverdue ? round($totalDueBeforePenalty * ($penaltyRatePercent / 100), 2) : 0.0;

        return round($totalDueBeforePenalty + $penalty, 2);
    }

    private function notifyAdmins(string $title, string $message, string $type): void
    {
        try {
            $admins = User::role('Admin')->get();
            foreach ($admins as $admin) {
                $admin->notify(new WebAndPushNotification($title, $message, $type));
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to notify admins of bank transfer receipt: ' . $e->getMessage());
        }
    }
}
