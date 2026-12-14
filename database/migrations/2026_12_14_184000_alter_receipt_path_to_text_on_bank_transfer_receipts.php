<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transfer_receipts', function (Blueprint $table) {
            $table->text('receipt_path')->change();
        });
    }

    public function down(): void
    {
        Schema::table('bank_transfer_receipts', function (Blueprint $table) {
            $table->string('receipt_path')->change();
        });
    }
};
