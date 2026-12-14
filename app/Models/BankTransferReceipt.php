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

    public function getReceiptFilesAttribute(): array
    {
        $raw = (string) ($this->receipt_path ?? '');
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        $paths = is_array($decoded) ? $decoded : [$raw];

        return collect($paths)
            ->filter(fn ($p) => is_string($p) && trim($p) !== '')
            ->map(function (string $path) {
                $clean = ltrim($path, '/');
                $url = str_starts_with($clean, 'storage/') ? '/' . $clean : '/storage/' . $clean;
                return [
                    'url' => $url,
                    'is_pdf' => str_ends_with(strtolower($clean), '.pdf'),
                ];
            })
            ->values()
            ->all();
    }

    public function getReceiptUrlAttribute(): string
    {
        $files = $this->receipt_files;
        return $files[0]['url'] ?? '';
    }

    public function getIsPdfAttribute(): bool
    {
        $files = $this->receipt_files;
        return (bool) ($files[0]['is_pdf'] ?? false);
    }
}
