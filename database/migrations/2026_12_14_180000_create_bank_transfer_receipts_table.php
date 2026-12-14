<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_transfer_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('bill_category', 30)->index(); // electricity, water, downpayment
            $table->foreignId('utility_bill_id')->nullable()->constrained('utility_bills')->cascadeOnDelete();
            $table->foreignId('downpayment_id')->nullable()->constrained('downpayments')->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('bank_name', 100);
            $table->string('reference_number', 120);
            $table->text('notes')->nullable();
            $table->string('receipt_path');
            $table->string('status', 20)->default('pending')->index(); // pending, approved, rejected
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_transfer_receipts');
    }
};
