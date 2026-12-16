<?php

use App\Models\User;
use App\Models\Visitor;
use App\Models\VisitorLocationLog;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const SAMPLE_VISITOR_NAME = 'Juan Dela Cruz (Sample GPS Audit)';

    public function up(): void
    {
        if (!Schema::hasTable('visitors') || !Schema::hasTable('visitor_location_logs')) {
            return;
        }

        if (Visitor::where('visitor_name', self::SAMPLE_VISITOR_NAME)->exists()) {
            return;
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $visitDate = Carbon::now($tz)->startOfDay();

        // Prefer a resident assigned to Block 14, Lot 3 (matches the road route), otherwise any resident with a lot
        $host = User::whereHas('lots', function ($q) {
            $q->where('block', '14')->where('lot_number', '3');
        })->with('lots')->first();

        if (!$host) {
            $host = User::whereHas('lots')->with('lots')->first();
        }

        $guard = null;
        try {
            $guard = User::role('Security Guard')->first();
        } catch (\Throwable $e) {
            $guard = null;
        }

        $visitor = Visitor::create([
            'resident_id'       => $host?->id,
            'host_name'         => $host?->name ?? 'Resident Host',
            'guard_id'          => $guard?->id,
            'guard_name'        => $guard?->name ?? 'Main Gate Guard',
            'visitor_name'      => self::SAMPLE_VISITOR_NAME,
            'contact_number'    => '09171234567',
            'access_token'      => Str::random(32),
            'pin'               => '482915',
            'purpose'           => 'Family Visit (Sample GPS Demo)',
            'validity'          => $visitDate->format('Y-m-d'),
            'type'              => 'Pre-registered',
            'plate_number'      => 'ABC 1234',
            'visitor_address'   => 'Pili, Camarines Sur',
            'status'            => 'Exited',
            'arrival_time'      => '02:05 PM',
            'house_arrived_at'  => '02:07 PM',
            'left_house_at'     => '02:32 PM',
            'exit_time'         => '02:34 PM',
            'current_lat'       => 13.545990,
            'current_lng'       => 123.256170,
            'is_at_destination' => true,
            'last_ping_at'      => $visitDate->copy()->setTime(14, 34, 15),
        ]);

        $points = [
            ['time' => [14, 5, 12],  'lat' => 13.545994, 'lng' => 123.256166, 'event' => 'entry',         'at_dest' => false],
            ['time' => [14, 5, 45],  'lat' => 13.545806, 'lng' => 123.256262, 'event' => 'movement',      'at_dest' => false],
            ['time' => [14, 6, 18],  'lat' => 13.545618, 'lng' => 123.256359, 'event' => 'movement',      'at_dest' => false],
            ['time' => [14, 6, 54],  'lat' => 13.545684, 'lng' => 123.256840, 'event' => 'movement',      'at_dest' => false],
            ['time' => [14, 7, 30],  'lat' => 13.545749, 'lng' => 123.257320, 'event' => 'arrived_house', 'at_dest' => true],
            ['time' => [14, 15, 30], 'lat' => 13.545752, 'lng' => 123.257318, 'event' => 'heartbeat',     'at_dest' => true],
            ['time' => [14, 32, 10], 'lat' => 13.545690, 'lng' => 123.256850, 'event' => 'left_house',    'at_dest' => true],
            ['time' => [14, 33, 5],  'lat' => 13.545630, 'lng' => 123.256370, 'event' => 'movement',      'at_dest' => true],
            ['time' => [14, 34, 15], 'lat' => 13.545990, 'lng' => 123.256170, 'event' => 'exit',          'at_dest' => true],
        ];

        foreach ($points as $p) {
            VisitorLocationLog::create([
                'visitor_id'        => $visitor->id,
                'lat'               => $p['lat'],
                'lng'               => $p['lng'],
                'event_type'        => $p['event'],
                'is_at_destination' => $p['at_dest'],
                'recorded_at'       => $visitDate->copy()->setTime($p['time'][0], $p['time'][1], $p['time'][2]),
            ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('visitors')) {
            return;
        }

        Visitor::where('visitor_name', self::SAMPLE_VISITOR_NAME)->delete();
    }
};
