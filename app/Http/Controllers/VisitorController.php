<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Visitor;
use App\Models\VisitorLocationLog;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class VisitorController extends Controller
{
    private const LOCATION_LOG_MIN_METERS = 12.0;
    private const LOCATION_LOG_HEARTBEAT_SECONDS = 180;
    private const LOCATION_LOG_GPS_OFF_SECONDS = 30;

    // For Admin / Guard viewing all visitors, or Resident viewing their own
    public function index()
    {
        if (!auth()->check()) {
            return response()->json(['error' => 'Unauthenticated.'], 401);
        }

        $query = Visitor::with('host.lots')->withCount('locationLogs')->orderBy('updated_at', 'desc');
        
        if (auth()->user()->hasRole('Resident')) {
            $query->where('resident_id', auth()->id());
        }

        $today = now()->setTimezone(config('app.timezone', 'Asia/Manila'))->startOfDay();

        $visitors = $query->get()->map(function ($vis) use ($today) {
            $block = 'N/A';
            $lotNum = 'N/A';
            $hostName = 'Unknown';
            
            if ($vis->host) {
                $hostName = $vis->host->name;
                if ($vis->host->lots->count() > 0) {
                    $lot = $vis->host->lots->first();
                    $block = $lot->block;
                    $lotNum = $lot->lot_number;
                }
            } elseif ($vis->host_name) {
                $hostName = $vis->host_name;
            }

            $status = $vis->status;
            if (in_array($status, ['Pending', 'Awaiting Admin Approval', 'Approved'], true)) {
                try {
                    if ($vis->validity === 'Today') {
                        $createdDay = $vis->created_at?->copy()->setTimezone(config('app.timezone', 'Asia/Manila'))->startOfDay();
                        if ($createdDay && $today->isAfter($createdDay)) {
                            $status = 'Expired';
                        }
                    } elseif (!empty($vis->validity)) {
                        $validDate = \Carbon\Carbon::parse($vis->validity, config('app.timezone', 'Asia/Manila'))->startOfDay();
                        if ($today->isAfter($validDate)) {
                            $status = 'Expired';
                        }
                    }
                } catch (\Throwable $e) {
                    // Keep original status if validity cannot be parsed
                }
            }

            return [
                'id' => $vis->id,
                'db_id' => $vis->id,
                'pin' => in_array($status, ['Rejected', 'Expired'], true) ? null : $vis->pin,
                'visitor' => $vis->visitor_name,
                'contact_number' => $vis->contact_number,
                'access_token' => in_array($status, ['Rejected', 'Expired'], true) ? null : $vis->access_token,
                'host' => $hostName,
                'block' => $block,
                'lot' => $lotNum,
                'purpose' => $vis->purpose,
                'validity' => $vis->validity,
                'status' => $status,
                'arrival_time' => $vis->arrival_time,
                'exit_time' => $vis->exit_time,
                'house_arrived_at' => $vis->house_arrived_at,
                'left_house_at' => $vis->left_house_at,
                'type' => $vis->type,
                'plate_number' => $vis->plate_number,
                'visitor_address' => $vis->visitor_address,
                'guard_name' => $vis->guard_name,
                'location_logs_count' => (int) ($vis->location_logs_count ?? 0),
                'date' => $vis->updated_at->format('Y-m-d'),
                'date_formatted' => $vis->updated_at->format('M d, Y'),
            ];
        })->toArray();

        return response()->json($visitors);
    }

    // For Resident requesting a code or Guard logging Walk-in
    public function store(Request $request)
    {
        if ($request->filled('contact_number')) {
            $cleanedContact = preg_replace('/[\s-]+/', '', trim((string) $request->input('contact_number')));
            $request->merge(['contact_number' => $cleanedContact === '' ? null : $cleanedContact]);
        } else {
            $request->merge(['contact_number' => null]);
        }

        $request->validate([
            'visitor_name' => 'required|string|max:255',
            'contact_number' => ['nullable', 'string', 'regex:/^(09\d{9}|\+639\d{9}|639\d{9})$/'],
            'purpose' => 'required|string',
            'validity' => 'required|string',
            'type' => 'required|string',
            'visitor_address' => 'nullable|string',
        ], [
            'contact_number.regex' => 'Use a valid Philippine mobile number: 09XXXXXXXXX or +639XXXXXXXXX.',
        ]);

        $isWalkIn = $request->type === 'Walk-in';

        $data = [
            'resident_id' => $isWalkIn ? null : auth()->id(),
            'host_name' => $isWalkIn ? ($request->input('host_name') ?: 'Main Gate Walk-in') : (auth()->user()?->name ?? 'Resident Host'),
            'visitor_name' => $request->visitor_name,
            'contact_number' => $request->contact_number,
            'access_token' => Str::random(32),
            'purpose' => $request->purpose,
            'validity' => $request->validity,
            'type' => $request->type,
            'plate_number' => $request->input('plate_number') ?: 'N/A',
            'visitor_address' => $request->visitor_address,
            'status' => $isWalkIn ? 'Entered' : 'Pending',
            'arrival_time' => $isWalkIn ? \Carbon\Carbon::now()->setTimezone(config('app.timezone', 'Asia/Manila'))->format('h:i A') : null,
        ];

        if ($isWalkIn && auth()->check()) {
            $data['guard_name'] = auth()->user()->name;
            if (auth()->user()->guardAccount) {
                $data['guard_id'] = auth()->user()->id;
            }
        }

        $visitor = Visitor::create($data);

        // Notify Admins if it is a pending request (from a resident)
        if (!$isWalkIn) {
            $admins = User::role('Admin')->get();
            foreach ($admins as $admin) {
                $admin->notify(new \App\Notifications\WebAndPushNotification(
                    'New Visitor Request',
                    'A new visitor request has been submitted by ' . (auth()->user()->name ?? 'a resident') . ' for ' . $visitor->visitor_name,
                    'visitor'
                ));
            }
        }

        return response()->json(['success' => true, 'id' => $visitor->id]);
    }

    // For Admin approving a code
    public function approve($id)
    {
        if (!auth()->check() || !auth()->user()->hasRole('Admin')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. Only administrators can approve visitor requests.'], 403);
        }

        $visitor = Visitor::whereKey($id)->with('host.lots')->firstOrFail();
        
        if ($visitor->status !== 'Pending') {
            return response()->json(['success' => false, 'message' => 'Already processed']);
        }

        $pin = (string)rand(100000, 999999);
        $token = $visitor->access_token ?: Str::random(32);

        $visitor->update([
            'status' => 'Approved',
            'pin' => $pin,
            'access_token' => $token,
        ]);

        $passUrl = url('/v/' . $token);

        // Always notify the resident in-app (web & push notification)
        if ($visitor->host) {
            $visitor->host->notify(new \App\Notifications\WebAndPushNotification(
                'Visitor Approved',
                "Your visitor request for {$visitor->visitor_name} has been approved. PIN: {$pin}",
                'visitor'
            ));
        }

        $destText = '';
        if ($visitor->host && $visitor->host->lots->count() > 0) {
            $lot = $visitor->host->lots->first();
            $destText = "Block {$lot->block}, Lot {$lot->lot_number}";
        }
        $placeInfo = 'Althesa Subdivision (Zone 1, Tagbong, Pili, Camarines Sur)' . ($destText ? " - {$destText}" : '');

        // SMS Dispatch Logic: Send exactly ONE SMS to prevent duplicates and multiple prompts.
        // If the resident provided the visitor's mobile number, send directly to the visitor.
        // Otherwise, send to the resident host so they have the PIN.
        $smsSent = false;
        if (!empty($visitor->contact_number)) {
            $visName = $visitor->visitor_name;
            $hostName = $visitor->host ? $visitor->host->name : ($visitor->host_name ?: 'Resident Host');
            $visitorMessage = "{$placeInfo}: Hello {$visName}, your visitor pass from {$hostName} is Approved! Gate PIN: {$pin}.";

            try {
                $smsSent = (bool) \App\Helpers\SmsHelper::sendSms($visitor->contact_number, $visitorMessage);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed sending visitor SMS: ' . $e->getMessage());
            }
        } elseif ($visitor->host && !empty($visitor->host->contact_number)) {
            $visName = $visitor->visitor_name;
            $message = "{$placeInfo}: Visitor request for {$visName} is Approved. Gate PIN: {$pin}.";

            try {
                $smsSent = (bool) \App\Helpers\SmsHelper::sendSms($visitor->host->contact_number, $message);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed sending host SMS: ' . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'pin' => $pin,
            'pass_url' => $passUrl,
            'access_token' => $token,
            'sms_sent' => $smsSent,
        ]);
    }

    private function isPassLinkExpired(Visitor $visitor): bool
    {
        return $visitor->created_at !== null && $visitor->created_at->copy()->addDays(3)->isPast();
    }

    // Direct Access Route for Visitors (from SMS Link - no PIN input required)
    public function showDirectPass(string $token)
    {
        $visitor = Visitor::where('access_token', $token)->with('host.lots')->first();

        if (!$visitor || $this->isPassLinkExpired($visitor)) {
            return response()->view('visitor.pass', [
                'notFound' => true,
                'visitor' => null,
                'token' => $token,
                'destination' => 'Unknown',
                'endNode' => null,
                'hostName' => 'Unknown',
            ], $visitor ? 410 : 404);
        }

        $dest = 'Unknown';
        $endNode = null;
        if ($visitor->host && $visitor->host->lots->count() > 0) {
            $lot = $visitor->host->lots->first();
            $dest = 'Block ' . $lot->block . ', Lot ' . $lot->lot_number;
            $endNode = 'B' . $lot->block . ' L' . $lot->lot_number;
        }

        return view('visitor.pass', [
            'notFound' => false,
            'visitor' => $visitor,
            'token' => $token,
            'destination' => $dest,
            'endNode' => $endNode,
            'hostName' => $visitor->host?->name ?? ($visitor->host_name ?: 'Subdivision Resident'),
        ]);
    }

    // Polling Endpoint to check if Guard has validated the PIN
    public function checkDirectPassStatus(string $token)
    {
        $visitor = Visitor::where('access_token', $token)->with('host.lots')->first();

        if (!$visitor || $this->isPassLinkExpired($visitor)) {
            return response()->json([
                'success' => false,
                'message' => $visitor ? 'Visitor pass link has expired.' : 'Visitor pass not found.',
            ], $visitor ? 410 : 404);
        }

        $dest = 'Unknown';
        $endNode = null;
        if ($visitor->host && $visitor->host->lots->count() > 0) {
            $lot = $visitor->host->lots->first();
            $dest = 'Block ' . $lot->block . ', Lot ' . $lot->lot_number;
            $endNode = 'B' . $lot->block . ' L' . $lot->lot_number;
        }

        return response()->json([
            'success' => true,
            'status' => $visitor->status,
            'visitor_name' => $visitor->visitor_name,
            'destination' => $dest,
            'endNode' => $endNode,
            'pin' => $visitor->pin,
            'validity' => $visitor->validity,
            'host_name' => $visitor->host?->name ?? ($visitor->host_name ?: 'Subdivision Resident'),
            'arrival_time' => $visitor->arrival_time,
            'exit_time' => $visitor->exit_time,
        ]);
    }
    
    // For Guard / Routing page validating PIN
    public function validatePin(Request $request)
    {
        $request->validate(['pin' => 'required|string']);
        
        $source = $request->input('source', 'visitor');
        $today = now()->setTimezone(config('app.timezone', 'Asia/Manila'))->startOfDay();

        $visitor = Visitor::where('pin', $request->pin)
            ->whereIn('status', ['Approved', 'Entered']) // Can view route even if already entered
            ->with('host.lots')
            ->first();

        if ($visitor) {
            try {
                if ($visitor->validity !== 'Today') {
                    $validDate = \Carbon\Carbon::parse($visitor->validity)->startOfDay();
                    if (!$validDate->equalTo($today)) {
                        if ($today->isBefore($validDate)) {
                            return response()->json(['success' => false, 'message' => 'This PIN is only valid on ' . $visitor->validity . '.']);
                        } else {
                            return response()->json(['success' => false, 'message' => 'This PIN has expired (was valid only on ' . $visitor->validity . ').']);
                        }
                    }
                }
            } catch (\Exception $e) {
                // Ignore parsing errors, assume valid if unparseable
            }
            
            $dest = 'Unknown';
            $block = 'N/A';
            $lotNum = 'N/A';
            $hostName = 'Unknown';

            if ($visitor->host) {
                $hostName = $visitor->host->name;
                if ($visitor->host->lots->count() > 0) {
                    $lot = $visitor->host->lots->first();
                    $block = (string)$lot->block;
                    $lotNum = (string)$lot->lot_number;
                    $dest = 'Block ' . $block . ', Lot ' . $lotNum;
                }
            } elseif ($visitor->host_name) {
                $hostName = $visitor->host_name;
                $dest = $visitor->host_name;
            }

            if (empty($visitor->access_token)) {
                $visitor->access_token = Str::random(32);
                $visitor->save();
            }

            return response()->json([
                'success' => true,
                'is_appointment' => false,
                'visitor_id' => $visitor->id,
                'db_id' => $visitor->id,
                'access_token' => $visitor->access_token,
                'visitor_name' => $visitor->visitor_name,
                'host_name' => $hostName,
                'block' => $block,
                'lot' => $lotNum,
                'destination' => $dest,
                'status' => $visitor->status,
                'arrival_time' => $visitor->arrival_time,
                'plate_number' => $visitor->plate_number,
                'purpose' => $visitor->purpose,
                'contact_number' => $visitor->contact_number,
                'visitor_address' => $visitor->visitor_address,
                'type' => $visitor->type,
                'validity' => $visitor->validity,
            ]);
        }

        $appointment = \App\Models\Appointment::where('pin', $request->pin)
            ->whereIn('status', ['Scheduled', 'Completed'])
            ->first();

        if ($appointment) {
            try {
                $appointmentDate = \Carbon\Carbon::parse($appointment->date)->startOfDay();
                if (!$appointmentDate->equalTo($today)) {
                    if ($today->isBefore($appointmentDate)) {
                        return response()->json(['success' => false, 'message' => 'This PIN is only valid on ' . $appointmentDate->format('M d, Y') . '.']);
                    } else {
                        return response()->json(['success' => false, 'message' => 'This PIN has expired (was valid only on ' . $appointmentDate->format('M d, Y') . ').']);
                    }
                }
            } catch (\Exception $e) {
                // Ignore parsing errors, assume valid if unparseable
            }

            $existingVis = \App\Models\Visitor::where('pin', $appointment->pin)->first();

            return response()->json([
                'success' => true,
                'is_appointment' => true,
                'visitor_id' => $existingVis?->id ?? $appointment->id,
                'db_id' => $existingVis?->id ?? $appointment->id,
                'appointment_id' => $appointment->id,
                'visitor_name' => $appointment->client_name,
                'host_name' => 'Management Office',
                'block' => 'N/A',
                'lot' => 'N/A',
                'destination' => 'Management Office',
                'status' => $appointment->status === 'Completed' ? 'Entered' : 'Approved',
                'arrival_time' => $existingVis?->arrival_time,
                'plate_number' => $existingVis?->plate_number ?? 'N/A',
                'appointment_type' => $appointment->type,
                'appointment_time' => $appointment->time,
            ]);
        }

        return response()->json(['success' => false, 'message' => 'Invalid or expired PIN.']);
    }
    
    // For Guard marking visitor as Entered
    public function markEntered(Request $request, $id)
    {
        if (!auth()->check() || !auth()->user()->hasAnyRole(['Admin', 'Security Guard'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. Only guards or administrators can record visitor entry.'], 403);
        }

        $visitor = Visitor::where('id', $id)->firstOrFail();
        $isFirstEntry = ($visitor->status !== 'Entered');
        $updateData = [];

        if ($isFirstEntry) {
            $updateData['status'] = 'Entered';
            $updateData['arrival_time'] = \Carbon\Carbon::now()->setTimezone(config('app.timezone', 'Asia/Manila'))->format('h:i A');
        }
        
        if ($request->filled('plate_number') && $request->plate_number !== 'N/A') {
            $updateData['plate_number'] = $request->plate_number;
        }

        if (auth()->check() && empty($visitor->guard_id)) {
            $updateData['guard_id'] = auth()->user()->id;
            $updateData['guard_name'] = auth()->user()->name;
        }

        if (!empty($updateData)) {
            $visitor->update($updateData);
        }

        // Notify Admins only on first entry
        if ($isFirstEntry) {
            $admins = User::role('Admin')->get();
            foreach ($admins as $admin) {
                $admin->notify(new \App\Notifications\WebAndPushNotification(
                    'Visitor Entered',
                    "Visitor {$visitor->visitor_name} has entered the gate.",
                    'visitor'
                ));
            }
        }

        return response()->json([
            'success' => true,
            'status' => $visitor->status,
            'arrival_time' => $visitor->arrival_time,
            'plate_number' => $visitor->plate_number,
        ]);
    }

    // For Guard marking visitor as Exited (removes from live monitoring & records exit time)
    public function markExited(Request $request, $id)
    {
        if (!auth()->check() || !auth()->user()->hasAnyRole(['Admin', 'Security Guard'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. Only guards or administrators can record visitor exit.'], 403);
        }

        $visitor = Visitor::where('id', $id)->firstOrFail();

        if ($visitor->status !== 'Exited') {
            $tz = config('app.timezone', 'Asia/Manila');
            $updateData = [
                'status' => 'Exited',
                'exit_time' => \Carbon\Carbon::now()->setTimezone($tz)->format('h:i A'),
            ];

            if (empty($visitor->guard_id)) {
                $updateData['guard_id'] = auth()->user()->id;
                $updateData['guard_name'] = auth()->user()->name;
            }

            $visitor->update($updateData);

            if ($visitor->current_lat !== null && $visitor->current_lng !== null) {
                $this->recordLocationLogIfNeeded(
                    $visitor,
                    (float) $visitor->current_lat,
                    (float) $visitor->current_lng,
                    (bool) $visitor->is_at_destination,
                    'exit'
                );
            }
        }

        return response()->json([
            'success' => true,
            'status' => $visitor->status,
            'arrival_time' => $visitor->arrival_time,
            'exit_time' => $visitor->exit_time,
        ]);
    }

    // For Admin rejecting a code
    public function reject($id)
    {
        if (!auth()->check() || !auth()->user()->hasRole('Admin')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. Only administrators can reject visitor requests.'], 403);
        }

        $visitor = Visitor::whereKey($id)->with('host.lots')->firstOrFail();
        
        if (!in_array($visitor->status, ['Pending', 'Awaiting Admin Approval'], true)) {
            return response()->json(['success' => false, 'message' => 'Already processed']);
        }

        $visitor->update([
            'status' => 'Rejected',
            'pin' => null,
        ]);

        if ($visitor->host) {
            $visitor->host->notify(new \App\Notifications\WebAndPushNotification(
                'Visitor Request Rejected',
                "Your visitor request for {$visitor->visitor_name} has been rejected by administration.",
                'visitor'
            ));
        }

        return response()->json(['success' => true]);
    }

    private function formatLiveVisitorPayload(Visitor $visitor): array
    {
        $tz = config('app.timezone', 'Asia/Manila');
        $block = 'N/A';
        $lotNum = 'N/A';
        $dest = 'General';
        if ($visitor->host && $visitor->host->lots->count() > 0) {
            $lot = $visitor->host->lots->first();
            $block = $lot->block;
            $lotNum = $lot->lot_number;
            $dest = 'Block ' . $block . ', Lot ' . $lotNum;
        }

        $enteredMs = null;
        if (!empty($visitor->arrival_time)) {
            try {
                $dateStr = ($visitor->updated_at ?? now())->copy()->setTimezone($tz)->toDateString();
                $enteredMs = \Carbon\Carbon::parse("{$dateStr} {$visitor->arrival_time}", $tz)->getTimestampMs();
            } catch (\Throwable $e) {
                $enteredMs = $visitor->created_at?->getTimestampMs();
            }
        }

        return [
            'visitor_id' => $visitor->id,
            'visitor_name' => $visitor->visitor_name,
            'token' => $visitor->access_token,
            'type' => $visitor->type,
            'lat' => $visitor->current_lat !== null ? (float) $visitor->current_lat : null,
            'lng' => $visitor->current_lng !== null ? (float) $visitor->current_lng : null,
            'destination' => $dest,
            'block' => $block,
            'lot' => $lotNum,
            'host_name' => $visitor->host?->name ?? ($visitor->host_name ?: 'Subdivision Resident'),
            'plate_number' => $visitor->plate_number ?: 'N/A',
            'status' => $visitor->status,
            'arrival_time' => $visitor->arrival_time,
            'is_at_destination' => (bool) $visitor->is_at_destination,
            'house_arrived_at' => $visitor->house_arrived_at,
            'left_house_at' => $visitor->left_house_at,
            'last_ping_at' => $visitor->last_ping_at ? $visitor->last_ping_at->setTimezone($tz)->format('h:i:s A') : null,
            'last_ping_ms' => $visitor->last_ping_at ? $visitor->last_ping_at->getTimestampMs() : null,
            'entered_ms' => $enteredMs,
        ];
    }

    private function isWithinSubdivisionBounds(float $lat, float $lng): bool
    {
        // Althesa Subdivision real-world geofence bounds (with ~35m GPS perimeter tolerance)
        return $lat >= 13.5427 && $lat <= 13.5472
            && $lng >= 123.2547 && $lng <= 123.2591;
    }

    private function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);

        return 2 * $earthRadius * asin(min(1.0, sqrt($a)));
    }

    private function recordLocationLogIfNeeded(
        Visitor $visitor,
        float $lat,
        float $lng,
        bool $isAtDestination,
        ?string $forcedEvent = null
    ): void {
        $now = now();

        if ($forcedEvent !== null) {
            VisitorLocationLog::create([
                'visitor_id' => $visitor->id,
                'lat' => $lat,
                'lng' => $lng,
                'event_type' => $forcedEvent,
                'is_at_destination' => $isAtDestination,
                'recorded_at' => $now,
            ]);
            return;
        }

        $lastLog = VisitorLocationLog::where('visitor_id', $visitor->id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();

        if (!$lastLog) {
            VisitorLocationLog::create([
                'visitor_id' => $visitor->id,
                'lat' => $lat,
                'lng' => $lng,
                'event_type' => 'entry',
                'is_at_destination' => $isAtDestination,
                'recorded_at' => $now,
            ]);
            return;
        }

        $movedMeters = $this->haversineMeters((float) $lastLog->lat, (float) $lastLog->lng, $lat, $lng);
        $elapsedSeconds = $lastLog->recorded_at ? $lastLog->recorded_at->diffInSeconds($now) : self::LOCATION_LOG_HEARTBEAT_SECONDS;

        // If visitor was en route (not yet at destination) and went >= 30s without a ping, log the GPS Off dropout
        if (
            !$lastLog->is_at_destination
            && $lastLog->event_type !== 'gps_off'
            && $lastLog->recorded_at
            && $elapsedSeconds >= self::LOCATION_LOG_GPS_OFF_SECONDS
        ) {
            VisitorLocationLog::create([
                'visitor_id' => $visitor->id,
                'lat' => (float) $lastLog->lat,
                'lng' => (float) $lastLog->lng,
                'event_type' => 'gps_off',
                'is_at_destination' => false,
                'recorded_at' => $lastLog->recorded_at->copy()->addSeconds(self::LOCATION_LOG_GPS_OFF_SECONDS),
            ]);
        }

        if ($movedMeters >= self::LOCATION_LOG_MIN_METERS) {
            VisitorLocationLog::create([
                'visitor_id' => $visitor->id,
                'lat' => $lat,
                'lng' => $lng,
                'event_type' => 'movement',
                'is_at_destination' => $isAtDestination,
                'recorded_at' => $now,
            ]);
        } elseif ($elapsedSeconds >= self::LOCATION_LOG_HEARTBEAT_SECONDS) {
            VisitorLocationLog::create([
                'visitor_id' => $visitor->id,
                'lat' => $lat,
                'lng' => $lng,
                'event_type' => 'heartbeat',
                'is_at_destination' => $isAtDestination,
                'recorded_at' => $now,
            ]);
        }
    }

    // Visitor transmits live GPS coordinates
    public function updateLocation(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
            'is_at_destination' => 'nullable|boolean',
            'has_left_house' => 'nullable|boolean',
        ]);

        $visitor = Visitor::where('access_token', $request->token)->with('host.lots')->first();
        if (!$visitor) {
            return response()->json(['error' => 'Invalid visitor token'], 404);
        }

        if (in_array($visitor->status, ['Exited', 'Rejected'], true)) {
            return response()->json([
                'success' => false,
                'stopped' => true,
                'status' => $visitor->status,
            ]);
        }

        if ($visitor->status !== 'Entered') {
            return response()->json([
                'success' => true,
                'ignored' => true,
                'reason' => 'not_entered',
            ]);
        }

        if (!$this->isWithinSubdivisionBounds((float) $request->lat, (float) $request->lng)) {
            return response()->json([
                'success' => true,
                'ignored' => true,
                'reason' => 'outside_subdivision',
            ]);
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $nowTimeStr = \Carbon\Carbon::now()->setTimezone($tz)->format('h:i A');
        $isAtDest = (bool) $request->input('is_at_destination', false);
        $hasLeftHouse = (bool) $request->input('has_left_house', false);
        $finalAtDest = $isAtDest || (bool) $visitor->is_at_destination;

        $updatePayload = [
            'current_lat' => $request->lat,
            'current_lng' => $request->lng,
            'last_ping_at' => now(),
            'is_at_destination' => $finalAtDest,
        ];

        $justArrivedHouse = ($finalAtDest && empty($visitor->house_arrived_at));
        if ($justArrivedHouse) {
            $updatePayload['house_arrived_at'] = $nowTimeStr;
        }

        $justLeftHouse = ($finalAtDest && $hasLeftHouse && empty($visitor->left_house_at));
        if ($justLeftHouse) {
            $updatePayload['left_house_at'] = $nowTimeStr;
        }

        $visitor->update($updatePayload);

        $forcedEvent = null;
        if ($justArrivedHouse) {
            $forcedEvent = 'arrived_house';
        } elseif ($justLeftHouse) {
            $forcedEvent = 'left_house';
        }

        $this->recordLocationLogIfNeeded(
            $visitor,
            (float) $request->lat,
            (float) $request->lng,
            $finalAtDest,
            $forcedEvent
        );

        $payload = $this->formatLiveVisitorPayload($visitor);

        try {
            event(new \App\Events\VisitorLocationUpdated($payload));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Pusher broadcast warning: ' . $e->getMessage());
        }

        return response()->json(['success' => true]);
    }

    // Guard portal retrieves current live visitors with known locations
    public function getLiveVisitors()
    {
        if (!auth()->check()) {
            return response()->json(['error' => 'Unauthenticated.'], 401);
        }

        $todayStr = \Carbon\Carbon::now()->setTimezone(config('app.timezone', 'Asia/Manila'))->format('Y-m-d');

        $visitors = Visitor::with('host.lots')
            ->where('status', 'Entered')
            ->whereDate('updated_at', $todayStr)
            ->get()
            ->filter(fn ($vis) => $vis->current_lat !== null
                && $vis->current_lng !== null
                && $this->isWithinSubdivisionBounds((float) $vis->current_lat, (float) $vis->current_lng))
            ->values()
            ->map(fn ($vis) => $this->formatLiveVisitorPayload($vis));

        return response()->json($visitors);
    }

    // Admin & Guard: Retrieve timestamped GPS audit trail for a specific visitor
    public function locationLogs($id)
    {
        if (!auth()->check() || !auth()->user()->hasAnyRole(['Admin', 'Security Guard'])) {
            return response()->json(['error' => 'Unauthorized.'], 403);
        }

        $visitor = Visitor::with('host.lots')->findOrFail($id);
        $tz = config('app.timezone', 'Asia/Manila');

        $destination = 'Main Gate / Subdivision';
        if ($visitor->host && $visitor->host->lots->count() > 0) {
            $lot = $visitor->host->lots->first();
            $destination = 'Block ' . $lot->block . ', Lot ' . $lot->lot_number;
        } elseif ($visitor->host_name) {
            $destination = $visitor->host_name;
        }

        $logs = VisitorLocationLog::where('visitor_id', $visitor->id)
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get()
            ->map(function (VisitorLocationLog $log) use ($tz) {
                $dt = $log->recorded_at?->copy()->setTimezone($tz);
                return [
                    'id' => $log->id,
                    'lat' => (float) $log->lat,
                    'lng' => (float) $log->lng,
                    'event_type' => $log->event_type,
                    'is_at_destination' => (bool) $log->is_at_destination,
                    'recorded_at' => $dt?->toIso8601String(),
                    'time_formatted' => $dt ? $dt->format('h:i:s A') : 'N/A',
                    'date_formatted' => $dt ? $dt->format('M d, Y') : 'N/A',
                ];
            })
            ->values();

        return response()->json([
            'visitor' => [
                'id' => $visitor->id,
                'visitor_name' => $visitor->visitor_name,
                'host_name' => $visitor->host?->name ?? ($visitor->host_name ?: 'Subdivision Resident'),
                'destination' => $destination,
                'status' => $visitor->status,
                'plate_number' => $visitor->plate_number ?: 'N/A',
                'arrival_time' => $visitor->arrival_time,
                'house_arrived_at' => $visitor->house_arrived_at,
                'left_house_at' => $visitor->left_house_at,
                'exit_time' => $visitor->exit_time,
            ],
            'count' => $logs->count(),
            'logs' => $logs,
        ]);
    }

    // Admin & Guard: Generate PDF Report for a Visitor's GPS Audit Trail (stream inline for view-first preview, or download)
    public function locationAuditReportPdf(Request $request, $id)
    {
        if (!auth()->check() || !auth()->user()->hasAnyRole(['Admin', 'Security Guard'])) {
            abort(403, 'Unauthorized');
        }

        $visitor = Visitor::with('host.lots')->findOrFail($id);
        $tz = config('app.timezone', 'Asia/Manila');
        $download = $request->boolean('download');

        $destination = 'Main Gate / Subdivision';
        if ($visitor->host && $visitor->host->lots->count() > 0) {
            $lot = $visitor->host->lots->first();
            $destination = 'Block ' . $lot->block . ', Lot ' . $lot->lot_number;
        } elseif ($visitor->host_name) {
            $destination = $visitor->host_name;
        }

        $eventLabels = [
            'entry'         => 'First Ping (Entered)',
            'movement'      => 'Moved',
            'gps_off'       => 'GPS Off (Signal Lost)',
            'heartbeat'     => 'Stationary',
            'arrived_house' => 'Arrived at House',
            'left_house'    => 'Left House',
            'exit'          => 'Exited Gate',
        ];

        $logs = VisitorLocationLog::where('visitor_id', $visitor->id)
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get()
            ->map(function (VisitorLocationLog $log) use ($tz, $eventLabels) {
                $dt = $log->recorded_at?->copy()->setTimezone($tz);
                return [
                    'id'                => $log->id,
                    'lat'               => (float) $log->lat,
                    'lng'               => (float) $log->lng,
                    'event_type'        => $log->event_type,
                    'event_label'       => $eventLabels[$log->event_type] ?? ucfirst(str_replace('_', ' ', (string) $log->event_type)),
                    'is_at_destination' => (bool) $log->is_at_destination,
                    'date_formatted'    => $dt ? $dt->format('M d, Y') : 'N/A',
                    'time_formatted'    => $dt ? $dt->format('h:i:s A') : 'N/A',
                ];
            })
            ->values()
            ->toArray();

        $stats = [
            'total_points' => count($logs),
            'movements'    => collect($logs)->where('event_type', 'movement')->count(),
            'gps_off'      => collect($logs)->where('event_type', 'gps_off')->count(),
            'stationary'   => collect($logs)->where('event_type', 'heartbeat')->count(),
        ];

        $visitorInfo = [
            'id'               => $visitor->id,
            'visitor_name'     => $visitor->visitor_name,
            'host_name'        => $visitor->host?->name ?? ($visitor->host_name ?: 'Subdivision Resident'),
            'destination'      => $destination,
            'status'           => $visitor->status,
            'purpose'          => $visitor->purpose ?: '—',
            'plate_number'     => $visitor->plate_number ?: 'N/A',
            'guard_name'       => $visitor->guard_name ?: 'Gate Guard',
            'arrival_time'     => $visitor->arrival_time ?: '—',
            'house_arrived_at' => $visitor->house_arrived_at ?: '—',
            'left_house_at'    => $visitor->left_house_at ?: '—',
            'exit_time'        => $visitor->exit_time ?: '—',
        ];

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'portrait');
        $pdf->loadView('admin.visitors.location_audit_pdf', [
            'visitor'     => $visitorInfo,
            'logs'        => $logs,
            'stats'       => $stats,
            'generatedAt' => now($tz)->format('F d, Y - h:i A'),
            'refNo'       => 'REP-GPS-' . $visitor->id . '-' . now($tz)->format('Ymd-His'),
        ]);

        $fileName = 'Visitor_' . $visitor->id . '_GPS_Audit_Report_' . now($tz)->format('Y-m-d') . '.pdf';
        return $download ? $pdf->download($fileName) : $pdf->stream($fileName);
    }

    // Shared PDF Report for Admin & Guard Visitor History
    public function reportPdf(Request $request)
    {
        if (!auth()->check() || !auth()->user()->hasAnyRole(['Admin', 'Security Guard'])) {
            abort(403, 'Unauthorized');
        }

        $status = strtolower($request->input('status', 'all'));
        $dateRange = $request->input('date_range', 'all');
        $sort = $request->input('sort', 'date_desc');
        $download = $request->boolean('download');

        $visitors = Visitor::with('host.lots')->orderBy('updated_at', 'desc')->get()->map(function ($vis) {
            $block = 'N/A';
            $lotNum = 'N/A';
            $hostName = 'Unknown';

            if ($vis->host) {
                $hostName = $vis->host->name;
                if ($vis->host->lots->count() > 0) {
                    $lot = $vis->host->lots->first();
                    $block = $lot->block;
                    $lotNum = $lot->lot_number;
                }
            } elseif ($vis->host_name) {
                $hostName = $vis->host_name;
            }

            return [
                'id' => $vis->id,
                'pin' => $vis->pin,
                'visitor' => $vis->visitor_name,
                'contact_number' => $vis->contact_number,
                'host' => $hostName,
                'block' => $block,
                'lot' => $lotNum,
                'purpose' => $vis->purpose,
                'validity' => $vis->validity,
                'status' => $vis->status,
                'arrival_time' => $vis->arrival_time,
                'exit_time' => $vis->exit_time,
                'house_arrived_at' => $vis->house_arrived_at,
                'left_house_at' => $vis->left_house_at,
                'guard_name' => $vis->guard_name,
                'date' => $vis->updated_at ? $vis->updated_at->format('Y-m-d') : '',
                'date_formatted' => $vis->updated_at ? $vis->updated_at->format('M d, Y') : '',
            ];
        });

        if ($status !== 'all') {
            $visitors = $visitors->filter(function ($v) use ($status) {
                $cur = strtolower($v['status'] ?? '');
                if ($status === 'pending') {
                    return in_array($cur, ['pending', 'awaiting admin approval']);
                }
                if ($status === 'rejected') {
                    return !in_array($cur, ['pending', 'awaiting admin approval', 'approved', 'entered', 'exited']);
                }
                return $cur === $status;
            });
        }

        if ($dateRange !== 'all') {
            $now = \Carbon\Carbon::now('Asia/Manila');
            $visitors = $visitors->filter(function ($v) use ($dateRange, $now) {
                if (empty($v['date'])) return false;
                $d = \Carbon\Carbon::parse($v['date'], 'Asia/Manila');
                return match ($dateRange) {
                    'today' => $d->isSameDay($now),
                    'this_week' => $d->between($now->copy()->startOfWeek(), $now->copy()->endOfWeek()),
                    'this_month' => $d->isSameMonth($now),
                    'last_month' => $d->isSameMonth($now->copy()->subMonth()),
                    default => true,
                };
            });
        }

        $sorted = match ($sort) {
            'date_asc' => $visitors->sortBy(fn($v) => strtotime($v['date'] ?? 0)),
            'date_desc' => $visitors->sortByDesc(fn($v) => strtotime($v['date'] ?? 0)),
            'id_asc' => $visitors->sortBy('id'),
            'id_desc' => $visitors->sortByDesc('id'),
            'visitor_asc' => $visitors->sortBy('visitor', SORT_NATURAL | SORT_FLAG_CASE),
            'host_asc' => $visitors->sortBy('host', SORT_NATURAL | SORT_FLAG_CASE),
            default => $visitors->sortByDesc(fn($v) => strtotime($v['date'] ?? 0)),
        };

        $visitorsArr = $sorted->values()->toArray();

        $stats = [
            'total' => count($visitorsArr),
            'pending' => collect($visitorsArr)->filter(fn($v) => in_array(strtolower($v['status'] ?? ''), ['pending', 'awaiting admin approval']))->count(),
            'approved' => collect($visitorsArr)->filter(fn($v) => strtolower($v['status'] ?? '') === 'approved')->count(),
            'entered' => collect($visitorsArr)->filter(fn($v) => strtolower($v['status'] ?? '') === 'entered')->count(),
            'exited' => collect($visitorsArr)->filter(fn($v) => strtolower($v['status'] ?? '') === 'exited')->count(),
            'rejected' => collect($visitorsArr)->filter(fn($v) => !in_array(strtolower($v['status'] ?? ''), ['pending', 'awaiting admin approval', 'approved', 'entered', 'exited']))->count(),
        ];

        $sortLabels = [
            'date_desc' => 'Date (Newest First)',
            'date_asc' => 'Date (Oldest First)',
            'id_asc' => 'Request ID (Ascending)',
            'id_desc' => 'Request ID (Descending)',
            'visitor_asc' => 'Visitor Name (A to Z)',
            'host_asc' => 'Host Name (A to Z)',
        ];
        $sortLabel = $sortLabels[$sort] ?? 'Date (Newest First)';

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'landscape');
        $pdf->loadView('admin.visitors.report_pdf', [
            'visitors' => $visitorsArr,
            'stats' => $stats,
            'status' => $status,
            'dateRange' => $dateRange,
            'sort' => $sort,
            'sortLabel' => $sortLabel,
            'generatedAt' => now('Asia/Manila')->format('F d, Y - h:i A'),
            'refNo' => 'REP-VIS-' . date('Ymd-His'),
        ]);

        $fileName = 'Visitor_Access_Report_' . date('Y-m-d') . '.pdf';
        return $download ? $pdf->download($fileName) : $pdf->stream($fileName);
    }
}
