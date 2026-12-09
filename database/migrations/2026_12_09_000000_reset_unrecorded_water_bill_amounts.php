<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('utility_bills')) {
            return;
        }

        $query = DB::table('utility_bills')
            ->where('type', 'water')
            ->where('status', '!=', 'paid')
            ->where('usage_value', 0)
            ->where(function ($q) {
                $q->whereNull('current_reading')
                  ->orWhere('current_reading', 0);
            })
            ->where('amount', '>', 0);

        if (Schema::hasTable('payments')) {
            $query->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('payments')
                    ->whereColumn('payments.utility_bill_id', 'utility_bills.id');
            });
        }

        $query->update([
            'amount' => 0,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // One-way data cleanup for unrecorded water bills erroneously charged the minimum rate.
    }
};
