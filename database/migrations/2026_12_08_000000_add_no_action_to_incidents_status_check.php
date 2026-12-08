<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE incidents DROP CONSTRAINT IF EXISTS incidents_status_check');
        DB::statement("ALTER TABLE incidents ADD CONSTRAINT incidents_status_check CHECK (status IN ('no_action', 'pending', 'progress', 'resolved', 'Open / Pending', 'In Progress', 'Resolved'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::table('incidents')->where('status', 'no_action')->update(['status' => 'pending']);
        DB::statement('ALTER TABLE incidents DROP CONSTRAINT IF EXISTS incidents_status_check');
        DB::statement("ALTER TABLE incidents ADD CONSTRAINT incidents_status_check CHECK (status IN ('pending', 'progress', 'resolved', 'Open / Pending', 'In Progress', 'Resolved'))");
    }
};
