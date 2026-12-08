<?php

use App\Enums\FinancingStatus;
use App\Enums\ReservationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('financing_records')) {
            return;
        }

        // Replace UNIQUE(buyer_id) with UNIQUE(buyer_id, lot_id) so a buyer with
        // multiple active downpayment lots has one financing record per lot.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE financing_records DROP CONSTRAINT IF EXISTS financing_records_buyer_id_unique');
            DB::statement('DROP INDEX IF EXISTS financing_records_buyer_id_unique');
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS financing_records_buyer_lot_unique ON financing_records (buyer_id, lot_id)');
        } else {
            Schema::table('financing_records', function (Blueprint $table) {
                $table->dropUnique(['buyer_id']);
                $table->unique(['buyer_id', 'lot_id'], 'financing_records_buyer_lot_unique');
            });
        }

        // Backfill missing financing_records for existing active downpayment lots
        if (Schema::hasTable('reservations') && Schema::hasTable('downpayments') && Schema::hasTable('lots')) {
            $activeDps = DB::table('downpayments')
                ->join('reservations', 'reservations.id', '=', 'downpayments.reservation_id')
                ->leftJoin('lots', 'lots.id', '=', 'reservations.lot_id')
                ->whereNull('downpayments.deleted_at')
                ->whereNull('reservations.deleted_at')
                ->where('reservations.status', '!=', ReservationStatus::Cancelled->value)
                ->whereNotNull('reservations.buyer_id')
                ->whereNotNull('reservations.lot_id')
                ->select(
                    'reservations.buyer_id',
                    'reservations.lot_id',
                    'reservations.amount as reservation_fee',
                    'downpayments.amount as dp_paid',
                    'downpayments.balance as dp_balance',
                    'lots.contract_price as lot_contract_price'
                )
                ->get();

            $now = now();
            foreach ($activeDps as $dp) {
                $exists = DB::table('financing_records')
                    ->where('buyer_id', $dp->buyer_id)
                    ->where('lot_id', $dp->lot_id)
                    ->exists();

                if ($exists) {
                    continue;
                }

                $contractPrice = (float) ($dp->lot_contract_price ?? 0);
                $netDp = (float) ($dp->dp_paid ?? 0) + (float) ($dp->dp_balance ?? 0);
                $equity = round($netDp + (float) ($dp->reservation_fee ?? 0), 2);
                $amtDueForFinancing = max(0, round($contractPrice - $equity, 2));

                DB::table('financing_records')->insert([
                    'buyer_id' => $dp->buyer_id,
                    'lot_id' => $dp->lot_id,
                    'contract_price' => $contractPrice,
                    'total_consideration' => $contractPrice,
                    'paid_by_vendee_equity' => $equity,
                    'mbrdc_amt_due_for_financing' => $amtDueForFinancing,
                    'receivables' => $amtDueForFinancing,
                    'amount_paid' => 0,
                    'balance' => $amtDueForFinancing,
                    'status' => FinancingStatus::Pending->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('financing_records')) {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE financing_records DROP CONSTRAINT IF EXISTS financing_records_buyer_lot_unique');
            DB::statement('DROP INDEX IF EXISTS financing_records_buyer_lot_unique');
        } else {
            Schema::table('financing_records', function (Blueprint $table) {
                $table->dropUnique('financing_records_buyer_lot_unique');
            });
        }
    }
};
