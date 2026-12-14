<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankTransferReceipt extends Model
{
    protected $fillable = [
        'user_id',
        'bill_category',
        'utility_bill_id',
        'downpayment_id',
        'payment_id',
        'amount',
        'bank_name',
        'reference_number',
        'notes',
        'receipt_path',
        'status',
        'verified_by',
        'verified_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'verified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function utilityBill(): BelongsTo
    {
        return $this->belongsTo(UtilityBill::class);
    }

    public function downpayment(): BelongsTo
    {
        return $this->belongsTo(Downpayment::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function getReceiptUrlAttribute(): string
    {
        return '/storage/' . ltrim((string) $this->receipt_path, '/');
    }

    public function getIsPdfAttribute(): bool
    {
        return str_ends_with(strtolower((string) $this->receipt_path), '.pdf');
    }
}
