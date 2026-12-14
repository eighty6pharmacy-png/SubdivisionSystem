<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('visitor_location_logs')) {
            return;
        }

        Schema::create('visitor_location_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visitor_id')->constrained('visitors')->cascadeOnDelete();
            $table->decimal('lat', 10, 8);
            $table->decimal('lng', 11, 8);
            $table->string('event_type', 32)->default('movement');
            $table->boolean('is_at_destination')->default(false);
            $table->timestamp('recorded_at')->useCurrent();

            $table->index(['visitor_id', 'recorded_at'], 'vll_visitor_recorded_idx');
            $table->index('recorded_at', 'vll_recorded_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_location_logs');
    }
};
