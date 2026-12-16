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

        $tz = config('app.timezone', 'Asia/Manila');
        $visitDate = Carbon::now($tz)->startOfDay();

        $visitor = Visitor::where('visitor_name', self::SAMPLE_VISITOR_NAME)->first();

        if (!$visitor) {
            $host = User::whereHas('lots', function ($q) {
                $q->where('block', '14')->where('lot_number', '3');
            })->with('lots')->first() ?: User::whereHas('lots')->with('lots')->first();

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
                'house_arrived_at'  => '02:06 PM',
                'left_house_at'     => '02:18 PM',
                'exit_time'         => '02:18 PM',
                'current_lat'       => 13.545994,
                'current_lng'       => 123.256166,
                'is_at_destination' => true,
                'last_ping_at'      => $visitDate->copy()->setTime(14, 18, 45),
            ]);
        } else {
            $visitor->update([
                'status'            => 'Exited',
                'arrival_time'      => '02:05 PM',
                'house_arrived_at'  => '02:06 PM',
                'left_house_at'     => '02:18 PM',
                'exit_time'         => '02:18 PM',
                'current_lat'       => 13.545994,
                'current_lng'       => 123.256166,
                'is_at_destination' => true,
                'last_ping_at'      => $visitDate->copy()->setTime(14, 18, 45),
            ]);

            VisitorLocationLog::where('visitor_id', $visitor->id)->delete();
        }

        // Exact real-world coordinates computed from entrance_point.geojson, roads.geojson, and houses.geojson (Block 14, Lot 3)
        // Movement spacing: ~18–22m every 4–6s | GPS Off dropout: 42s gap (>30s threshold) | Stationary heartbeat: 180s (3 min)
        $points = [
            ['time' => [14, 5, 0],   'lat' => 13.545994, 'lng' => 123.256166, 'event' => 'entry',         'at_dest' => false],
            ['time' => [14, 5, 4],   'lat' => 13.545918, 'lng' => 123.256224, 'event' => 'movement',      'at_dest' => false],
            ['time' => [14, 5, 10],  'lat' => 13.545760, 'lng' => 123.256346, 'event' => 'movement',      'at_dest' => false],
            ['time' => [14, 5, 16],  'lat' => 13.545600, 'lng' => 123.256465, 'event' => 'movement',      'at_dest' => false],
            ['time' => [14, 5, 21],  'lat' => 13.545489, 'lng' => 123.256588, 'event' => 'movement',      'at_dest' => false],
            ['time' => [14, 5, 27],  'lat' => 13.545614, 'lng' => 123.256746, 'event' => 'movement',      'at_dest' => false],
            ['time' => [14, 5, 57],  'lat' => 13.545614, 'lng' => 123.256746, 'event' => 'gps_off',       'at_dest' => false],
            ['time' => [14, 6, 14],  'lat' => 13.545741, 'lng' => 123.256902, 'event' => 'movement',      'at_dest' => false],
            ['time' => [14, 6, 20],  'lat' => 13.545868, 'lng' => 123.257058, 'event' => 'movement',      'at_dest' => false],
            ['time' => [14, 6, 26],  'lat' => 13.545995, 'lng' => 123.257214, 'event' => 'movement',      'at_dest' => false],
            ['time' => [14, 6, 34],  'lat' => 13.545947, 'lng' => 123.257273, 'event' => 'arrived_house', 'at_dest' => true],
            ['time' => [14, 9, 34],  'lat' => 13.545948, 'lng' => 123.257272, 'event' => 'heartbeat',     'at_dest' => true],
            ['time' => [14, 18, 10], 'lat' => 13.545995, 'lng' => 123.257214, 'event' => 'left_house',    'at_dest' => true],
            ['time' => [14, 18, 28], 'lat' => 13.545489, 'lng' => 123.256588, 'event' => 'movement',      'at_dest' => true],
            ['time' => [14, 18, 45], 'lat' => 13.545994, 'lng' => 123.256166, 'event' => 'exit',          'at_dest' => true],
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
        // Keep sample record intact on rollback of coordinate refresh
    }
};
