<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Log;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sms:utility-due')->dailyAt('06:00');
Schedule::command('sms:buyer-due')->dailyAt('06:00');
Schedule::command('sms:reservation-expiry')->dailyAt('06:00');

Schedule::call(function () {
    expirePastAppointments();
})->everyFifteenMinutes();

Schedule::call(function () {
    archiveOldAnnouncements();
})->daily();

Artisan::command('visitors:prune-location-logs {--days=90 : Retention window in days}', function () {
    $days = max(1, (int) $this->option('days'));
    $cutoff = now()->subDays($days);
    $deleted = \App\Models\VisitorLocationLog::where('recorded_at', '<', $cutoff)->delete();
    $this->info("Pruned {$deleted} visitor location log(s) older than {$days} days.");
    Log::info("Pruned {$deleted} visitor location log(s) older than {$days} days.");
})->purpose('Delete visitor GPS audit logs older than the configured retention period');

Schedule::command('visitors:prune-location-logs --days=' . max(1, (int) env('VISITOR_LOCATION_RETENTION_DAYS', 90)))
    ->dailyAt('02:30');
