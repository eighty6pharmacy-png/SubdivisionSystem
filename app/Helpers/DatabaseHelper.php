<?php

// Shared Incident Data Function for Simulation
if (!function_exists('getIncidents')) {
    function getIncidents() {
        try {
            $incidentCount = \Illuminate\Support\Facades\Schema::hasTable('incidents') ? \App\Models\Incident::count() : 0;
            if (\Illuminate\Support\Facades\Schema::hasTable('incidents') && $incidentCount > 0) {
                return \App\Models\Incident::with(['user', 'user.lots'])->orderBy('created_at', 'desc')->get()->map(function ($inc) {
                    $resName = $inc->reporter_name ?: 'Anonymous';
                    if ($inc->user) {
                        $role = $inc->user->role ?: 'Resident';
                        if ($role === 'Resident' && $inc->user->lots->count() > 0) {
                            $lot = $inc->user->lots->first();
                            $resName = 'Block ' . $lot->block . ', Lot ' . $lot->lot_number;
                        } else {
                            $resName = $inc->user->name ?: ($inc->reporter_name ?: 'Anonymous');
                        }
                    }
                    $photosArray = [];
                    if ($inc->image_url) {
                        $decoded = json_decode($inc->image_url, true);
                        $photosArray = is_array($decoded) ? $decoded : [$inc->image_url];
                    }

                    return [
                        'id' => $inc->id,
                        'sub' => $inc->subject,
                        'type' => $inc->type,
                        'res' => $resName,
                        'desc' => $inc->description,
                        'img' => count($photosArray) > 0 ? $photosArray[0] : null,
                        'photos' => $photosArray,
                        'video' => $inc->video_url,
                        'video_url' => $inc->video_url,
                        'admin_notes' => $inc->admin_notes,
                        'admin_reply' => $inc->admin_reply,
                        'replied_at' => $inc->replied_at ? $inc->replied_at->toIso8601String() : null,
                        'status' => $inc->status,
                        'date' => $inc->created_at ? $inc->created_at->toIso8601String() : now()->toIso8601String(),
                    ];
                })->toArray();
            }
        } catch (\Exception $e) {
        }
        return [];
    }
}

if (!function_exists('archiveOldAnnouncements')) {
    /**
     * Automatically archive announcements that are at least 1 month old.
     */
    function archiveOldAnnouncements(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('announcements')) {
            return;
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $cutoffDate = now($tz)->subMonth()->toDateString();

        \App\Models\Announcement::query()
            ->where(function ($q) {
                $q->where('status', '!=', 'Archived')
                  ->orWhereNull('status');
            })
            ->whereDate('publish_date', '<=', $cutoffDate)
            ->update(['status' => 'Archived']);
    }
}

if (!function_exists('getAnnouncements')) {
    function getAnnouncements() {
        try {
            archiveOldAnnouncements();
            if (\Illuminate\Support\Facades\Schema::hasTable('announcements') && \App\Models\Announcement::count() > 0) {
                return \App\Models\Announcement::all()->map(function ($ann) {
                    return [
                        'id' => $ann->id,
                        'title' => $ann->title,
                        'cat' => $ann->category,
                        'status' => $ann->status,
                        'date' => \Carbon\Carbon::parse($ann->publish_date)->format('Y-m-d'),
                        'content' => $ann->content,
                        'author' => $ann->author,
                    ];
                })->toArray();
            }
        } catch (\Exception $e) {} 
        return [];
}
}

if (!function_exists('getMonthlyChartData')) {
    function getMonthlyChartData($type) {
        $labels = [];
        $data = [];
        $colors = [];
        
        for ($i = 11; $i >= 0; $i--) {
            $date = \Carbon\Carbon::now()->subMonths($i);
            $labels[] = $date->format('M') . ($i === 0 ? ' (Now)' : '');
            
            $month = $date->format('m');
            $year = $date->format('Y');
            
            $sum = 0;
            if ($type === 'electricity' || $type === 'water') {
                if (\Illuminate\Support\Facades\Schema::hasTable('payments')) {
                    $sum = \App\Models\Payment::whereHas('utilityBill', function($q) use($type) {
                        $q->where('type', $type);
                    })->whereYear('payment_date', $year)->whereMonth('payment_date', $month)->sum('amount_paid');
                }
            } elseif ($type === 'reservation') {
                if (\Illuminate\Support\Facades\Schema::hasTable('reservations')) {
                    $sum = \App\Models\Reservation::whereYear('reservation_date', $year)->whereMonth('reservation_date', $month)->sum('amount');
                }
            } elseif ($type === 'downpayment') {
                if (\Illuminate\Support\Facades\Schema::hasTable('downpayments')) {
                    $sum = \App\Models\Downpayment::whereYear('created_at', $year)->whereMonth('created_at', $month)->sum('amount');
                }
            }
            $data[] = (float)$sum;
            
            if ($type === 'reservation' || $type === 'downpayment') {
                $colors[] = $i === 0 ? '#6366f1' : '#e2e8f0';
            } else {
                $colors[] = $i === 0 ? '#0284c7' : '#38bdf8';
            }
        }
        
        return [
            'labels' => $labels,
            'data' => $data,
            'colors' => $colors,
        ];
    }
}

if (!function_exists('getRecentPayers')) {
    function getRecentPayers($type, $limit = 8) {
        $items = [];
        try {
            if ($type === 'electricity' || $type === 'water') {
                if (\Illuminate\Support\Facades\Schema::hasTable('payments')) {
                    $payments = \App\Models\Payment::with(['utilityBill.user', 'utilityBill.lot'])
                        ->whereHas('utilityBill', function ($q) use ($type) {
                            $q->where('type', $type);
                        })
                        ->where('amount_paid', '>', 0)
                        ->orderByDesc('payment_date')
                        ->orderByDesc('id')
                        ->limit($limit)
                        ->get();

                    foreach ($payments as $p) {
                        $ub = $p->utilityBill;
                        if (!$ub) continue;
                        $lotLabel = $ub->lot
                            ? "Blk {$ub->lot->block} Lot {$ub->lot->lot_number}"
                            : ($ub->lot_number ? "Lot {$ub->lot_number}" : 'N/A');
                        $payerName = trim((string) ($ub->billed_to_name ?: ($ub->user?->name ?: 'Resident')));
                        $dt = $p->payment_date ?: $p->created_at;
                        $items[] = [
                            'name' => $payerName !== '' ? $payerName : 'Resident',
                            'lot' => $lotLabel,
                            'amount' => round((float) $p->amount_paid, 2),
                            'date' => $dt ? \Carbon\Carbon::parse($dt)->format('M d, Y') : 'N/A',
                            'method' => $p->method ?: 'Cash',
                        ];
                    }
                }

                // Fallback to utility_bills if no Payment records exist yet
                if (empty($items) && \Illuminate\Support\Facades\Schema::hasTable('utility_bills')) {
                    $bills = \App\Models\UtilityBill::with(['user', 'lot'])
                        ->where('type', $type)
                        ->where('total_paid', '>', 0)
                        ->orderByDesc('updated_at')
                        ->limit($limit)
                        ->get();

                    foreach ($bills as $ub) {
                        $lotLabel = $ub->lot
                            ? "Blk {$ub->lot->block} Lot {$ub->lot->lot_number}"
                            : ($ub->lot_number ? "Lot {$ub->lot_number}" : 'N/A');
                        $payerName = trim((string) ($ub->billed_to_name ?: ($ub->user?->name ?: 'Resident')));
                        $items[] = [
                            'name' => $payerName !== '' ? $payerName : 'Resident',
                            'lot' => $lotLabel,
                            'amount' => round((float) $ub->total_paid, 2),
                            'date' => $ub->updated_at ? $ub->updated_at->format('M d, Y') : 'N/A',
                            'method' => 'Recorded',
                        ];
                    }
                }
            } elseif ($type === 'downpayment') {
                if (\Illuminate\Support\Facades\Schema::hasTable('payments')) {
                    $payments = \App\Models\Payment::with(['downpayment.reservation.buyerMasterList', 'downpayment.reservation.lot'])
                        ->whereNotNull('downpayment_id')
                        ->where('amount_paid', '>', 0)
                        ->orderByDesc('payment_date')
                        ->orderByDesc('id')
                        ->limit($limit)
                        ->get();

                    foreach ($payments as $p) {
                        $dp = $p->downpayment;
                        $res = $dp?->reservation;
                        $bml = $res?->buyerMasterList;
                        $lot = $res?->lot;
                        $payerName = $bml
                            ? trim(($bml->first_name ?? '') . ' ' . ($bml->last_name ?? ''))
                            : ($res?->client_name ?? 'Buyer');
                        $lotLabel = $lot
                            ? "Blk {$lot->block} Lot {$lot->lot_number}"
                            : 'N/A';
                        $dt = $p->payment_date ?: $p->created_at;
                        $items[] = [
                            'name' => $payerName !== '' ? $payerName : 'Buyer',
                            'lot' => $lotLabel,
                            'amount' => round((float) $p->amount_paid, 2),
                            'date' => $dt ? \Carbon\Carbon::parse($dt)->format('M d, Y') : 'N/A',
                            'method' => $p->method ?: 'Cash',
                        ];
                    }
                }

                // Fallback to downpayments table if no Payment records exist yet
                if (empty($items) && \Illuminate\Support\Facades\Schema::hasTable('downpayments')) {
                    $dps = \App\Models\Downpayment::with(['reservation.buyerMasterList', 'reservation.lot'])
                        ->where('amount', '>', 0)
                        ->orderByDesc('updated_at')
                        ->limit($limit)
                        ->get();

                    foreach ($dps as $dp) {
                        $res = $dp->reservation;
                        $bml = $res?->buyerMasterList;
                        $lot = $res?->lot;
                        $payerName = $bml
                            ? trim(($bml->first_name ?? '') . ' ' . ($bml->last_name ?? ''))
                            : ($res?->client_name ?? 'Buyer');
                        $lotLabel = $lot
                            ? "Blk {$lot->block} Lot {$lot->lot_number}"
                            : 'N/A';
                        $items[] = [
                            'name' => $payerName !== '' ? $payerName : 'Buyer',
                            'lot' => $lotLabel,
                            'amount' => round((float) $dp->amount, 2),
                            'date' => $dp->updated_at ? $dp->updated_at->format('M d, Y') : 'N/A',
                            'method' => 'Recorded',
                        ];
                    }
                }
            }
        } catch (\Exception $e) {
            return [];
        }

        return $items;
    }
}

if (!function_exists('getLotMonthlyChartData')) {
    function getLotMonthlyChartData($lotId, $type, $bills = null) {
        if ($bills === null) {
            $bills = \App\Models\UtilityBill::where('lot_id', $lotId)
                ->where('type', $type)
                ->orderBy('created_at', 'desc')
                ->limit(12)
                ->get();
        }
            
        $history = [];
        $latestDate = $bills->first() ? $bills->first()->created_at : now();
        
        for ($i = 11; $i >= 0; $i--) {
            $date = $latestDate->copy()->subMonths($i);
            $bill = $bills->first(function($b) use ($date) {
                return $b->created_at->year == $date->year && $b->created_at->month == $date->month;
            });
            $history[] = [
                'label' => $date->format('M Y'),
                'value' => $bill ? (float)$bill->usage_value : 0
            ];
        }
        return $history;
    }
}

if (!function_exists('getLotMonthlyAmountChartData')) {
    function getLotMonthlyAmountChartData($lotId, $type, $bills = null) {
        if ($bills === null) {
            $bills = \App\Models\UtilityBill::where('lot_id', $lotId)
                ->where('type', $type)
                ->orderBy('created_at', 'desc')
                ->limit(12)
                ->get();
        }
            
        $history = [];
        $latestDate = $bills->first() ? $bills->first()->created_at : now();
        
        for ($i = 11; $i >= 0; $i--) {
            $date = $latestDate->copy()->subMonths($i);
            $bill = $bills->first(function($b) use ($date) {
                return $b->created_at->year == $date->year && $b->created_at->month == $date->month;
            });
            $history[] = [
                'label' => $date->format('M Y'),
                'value' => $bill ? (float)$bill->amount : 0
            ];
        }
        return $history;
    }
}


if (!function_exists('updateResidentBehavior')) {
    function updateResidentBehavior(\App\Models\User $user) {
        $bills = \App\Models\UtilityBill::with(['payments' => function ($q) {
            $q->whereNull('deleted_at')->orderByDesc('payment_date')->orderByDesc('id');
        }])->where('resident_id', $user->id)->get();

        if ($bills->isEmpty()) {
            \App\Models\ResidentAccount::updateOrCreate(
                ['user_id' => $user->id],
                ['payment_behavior' => 'Not available yet']
            );
            $user->unsetRelation('residentAccount');
            return;
        }

        $scores = [];
        foreach ($bills as $bill) {
            if ($bill->status === 'paid') {
                $latestPayment = $bill->payments->first();
                $paidRaw = $latestPayment?->payment_date ?? $latestPayment?->created_at;
                if (!$paidRaw || !$bill->due_date) {
                    continue;
                }
                $paidDay = \Carbon\Carbon::parse($paidRaw)->startOfDay();
                $dueDay = \Carbon\Carbon::parse($bill->due_date)->startOfDay();

                if ($paidDay->lt($dueDay)) {
                    $scores[] = 3; // Early
                } elseif ($paidDay->equalTo($dueDay)) {
                    $scores[] = 2; // On-Time
                } else {
                    $scores[] = 1; // Late
                }
            } elseif ($bill->due_date && \Carbon\Carbon::parse($bill->due_date)->endOfDay()->isPast()) {
                // Only count unpaid bills as Late once their due date has actually passed;
                // upcoming/pending unpaid bills must NOT be counted as "On-Time".
                $scores[] = 1;
            }
        }

        if (count($scores) === 0) {
            $behavior = 'Not available yet';
        } else {
            $avg = array_sum($scores) / count($scores);
            if ($avg > 2.5) {
                $behavior = 'Early';
            } elseif ($avg >= 1.5) {
                $behavior = 'On-Time';
            } else {
                $behavior = 'Late';
            }
        }

        \App\Models\ResidentAccount::updateOrCreate(
            ['user_id' => $user->id],
            ['payment_behavior' => $behavior]
        );
        $user->unsetRelation('residentAccount');
    }
}

if (!function_exists('getValidBillingCycles')) {
    function getValidBillingCycles($type) {
        if (!\Illuminate\Support\Facades\Schema::hasTable('utility_bills')) return [];
        $dates = \App\Models\UtilityBill::where('type', $type)
            ->select('billing_period', 'created_at')
            ->orderByRaw('COALESCE(billing_period, created_at) DESC')
            ->get()
            ->map(function ($bill) {
                $raw = $bill->billing_period ?: $bill->created_at;
                $dt = \Carbon\Carbon::parse($raw);
                return [
                    'cycle' => $dt->format('Y-m'),
                    'label' => $dt->format('F Y'),
                ];
            })
            ->unique('cycle')
            ->values();
        if ($dates->isEmpty()) {
            return [];
        }
        return $dates->toArray();
    }
}
if (!function_exists('getElectricalBills')) {
    function getElectricalBills($cycle = null, $includeHistory = true, $userId = null, $lotId = null) {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('users')) {
                // Check if any electricity bills exist at all
                if (!\App\Models\UtilityBill::where('type', 'electricity')->exists()) {
                    return [];
                }
                
                $query = \App\Models\User::role('Resident')->with(['residentAccount', 'lots', 'utilityBills' => function($q) {
                    $q->where('type', 'electricity')->orderByRaw('COALESCE(billing_period, created_at) DESC')->with('payments');
                }]);
                
                if ($userId) {
                    $query->where('id', $userId);
                }
                
                $residents = $query->get();

                $tz = config('app.timezone', 'Asia/Manila');
                $elecRate = (float) (\App\Models\Setting::find('elec_rate')?->value ?? 10);
                $elecPenaltyRate = (float) (\App\Models\Setting::find('electricity_penalty')?->value ?? 5);
                
                return $residents->map(function ($resident) use ($cycle, $includeHistory, $lotId, $tz, $elecRate, $elecPenaltyRate) {
                    $lot = ($lotId ? $resident->lots->firstWhere('id', $lotId) : null) ?? $resident->lots->first();
                    $billsForLot = $resident->utilityBills->filter(fn($b) => !$lot || $b->lot_id == $lot->id);
                    
                    if ($cycle) {
                        $dt = \Carbon\Carbon::createFromFormat('Y-m', $cycle);
                        $bill = $billsForLot->first(function($b) use ($dt) {
                            $targetDate = $b->billing_period ? \Carbon\Carbon::parse($b->billing_period) : $b->created_at;
                            return $targetDate && $targetDate->year == $dt->year && $targetDate->month == $dt->month;
                        });
                    } else {
                        $bill = $billsForLot->sortByDesc(fn($b) => $b->billing_period ? \Carbon\Carbon::parse($b->billing_period)->timestamp : $b->created_at->timestamp)->first();
                    }
                    
                    $allPayments = collect();
                    foreach ($billsForLot as $ub) {
                        if ($ub->type === 'electricity') {
                            foreach ($ub->payments as $p) {
                                $allPayments->push([
                                    'month' => \Carbon\Carbon::parse($p->payment_date)->format('M Y'),
                                    'amount' => (float) $p->amount_paid,
                                    'status' => 'Paid',
                                    'date' => \Carbon\Carbon::parse($p->payment_date)->format('M d, Y h:i A'),
                                    'trn' => $p->trn,
                                    'method' => $p->method,
                                    'timestamp' => \Carbon\Carbon::parse($p->payment_date)->timestamp,
                                ]);
                            }
                        }
                    }
                    
                    $payments = $allPayments->sortByDesc('timestamp')->values()->toArray();
                    
                    $billIndex = $bill ? $billsForLot->values()->search(fn($b) => $b->id === $bill->id) : false;
                    $previousBill = $billIndex !== false ? $billsForLot->values()->get($billIndex + 1) : null;

                    $baseAmount = $bill ? (float) $bill->amount : 0.0;
                    $previousBalance = $bill ? (float) $bill->previous_balance : 0.0;
                    $amountBeforeDue = $baseAmount + $previousBalance;
                    $totalPaid = $bill ? (float) $bill->payments->sum('amount_paid') : 0.0;

                    $isPastDue = $bill && $bill->due_date && \Carbon\Carbon::parse($bill->due_date, $tz)->endOfDay()->isPast();
                    $rawStatus = $bill ? strtolower((string) $bill->status) : 'unpaid';
                    $isAtRisk = $bill ? (($bill->is_at_risk || $isPastDue) && $rawStatus !== 'paid') : false;

                    $penaltyAmount = round($amountBeforeDue * ($elecPenaltyRate / 100), 2);
                    $amountAfterDue = round($amountBeforeDue + $penaltyAmount, 2);
                    $effectiveTotalDue = $isAtRisk ? $amountAfterDue : $amountBeforeDue;
                    $remainingBalance = max(0.0, round($effectiveTotalDue - $totalPaid, 2));

                    if (!$bill) {
                        $effectiveStatus = 'unpaid';
                    } elseif ($rawStatus === 'paid' || ($totalPaid > 0 && $effectiveTotalDue > 0 && $remainingBalance <= 0.01)) {
                        $effectiveStatus = 'paid';
                        $isAtRisk = false;
                        $remainingBalance = 0.0;
                    } elseif ($rawStatus === 'partially_paid' || $totalPaid > 0) {
                        $effectiveStatus = 'partially_paid';
                    } else {
                        $effectiveStatus = $bill->status ?: 'unpaid';
                    }

                    $recentLotBills = ($lot && $includeHistory) ? \App\Models\UtilityBill::where('lot_id', $lot->id)
                        ->where('type', 'electricity')
                        ->orderBy('created_at', 'desc')
                        ->limit(12)
                        ->get() : null;

                    return [
                        'id' => $bill ? $bill->id : 'NEW-' . $resident->id,
                        'db_id' => $bill ? $bill->id : null,
                        'resident_id' => $resident->id,
                        'lot' => $lot ? 'B' . $lot->block . ' L' . $lot->lot_number : 'N/A',
                        'block' => $lot ? $lot->block : 'N/A',
                        'lot_number' => $lot ? $lot->lot_number : null,
                        'resident' => $resident->name,
                        'provider_managed' => $lot ? $lot->provider_managed : false,
                        'amount' => $effectiveTotalDue,
                        'amount_before_due' => $amountBeforeDue,
                        'amount_after_due' => $amountAfterDue,
                        'penalty_rate' => $elecPenaltyRate,
                        'penalty_amount' => $penaltyAmount,
                        'applied_penalty' => $isAtRisk ? $penaltyAmount : 0.0,
                        'remaining_balance' => $remainingBalance,
                        'usage' => number_format((float)($bill ? $bill->usage_value : 0), 2) . ' kWh',
                        'prev_reading' => (float)($bill ? $bill->previous_reading : 0),
                        'prev_reading_date' => ($bill && $bill->previous_reading_date) ? \Carbon\Carbon::parse($bill->previous_reading_date)->format('M d, Y') : ($previousBill ? \Carbon\Carbon::parse($previousBill->created_at)->format('M d, Y') : 'N/A'),
                        'prev_reading_date_raw' => ($bill && $bill->previous_reading_date) ? \Carbon\Carbon::parse($bill->previous_reading_date)->format('Y-m-d') : null,
                        'curr_reading' => (float)($bill ? $bill->current_reading : 0),
                        'curr_reading_date' => ($bill && $bill->current_reading_date) ? \Carbon\Carbon::parse($bill->current_reading_date)->format('M d, Y') : (($bill && $bill->created_at) ? \Carbon\Carbon::parse($bill->created_at)->format('M d, Y') : 'N/A'),
                        'curr_reading_date_raw' => ($bill && $bill->current_reading_date) ? \Carbon\Carbon::parse($bill->current_reading_date)->format('Y-m-d') : null,
                        'previous_balance' => $previousBalance,
                        'total_paid' => $totalPaid,
                        'usage_kwh' => (float)($bill ? $bill->usage_value : 0),
                        'rate' => $elecRate,
                        'base_amount' => $baseAmount,
                        'status' => $effectiveStatus,
                        'due' => ($bill && $bill->due_date) ? \Carbon\Carbon::parse($bill->due_date)->format('Y-m-d') : 'N/A',
                        'issued_date' => ($bill && $bill->created_at) ? \Carbon\Carbon::parse($bill->created_at)->format('Y-m-d') : 'N/A',
                        'paid_date' => ($bill && $effectiveStatus === 'paid') ? $bill->updated_at->format('Y-m-d') : null,
                        'method' => ($bill && $bill->payments->count() > 0) ? ($bill->payments->sortByDesc('created_at')->first()->method ?? 'Office') : null,
                        'usage_history' => ($lot && $includeHistory) ? getLotMonthlyChartData($lot->id, 'electricity', $recentLotBills) : [],
                        'amount_history' => ($lot && $includeHistory) ? getLotMonthlyAmountChartData($lot->id, 'electricity', $recentLotBills) : [],
                        'at_risk' => $isAtRisk,
                        'payment_history' => $payments,
                        'payment_behavior' => $resident->payment_behavior,
                        'audit_log' => [['action' => 'Statement Generated', 'date' => \Carbon\Carbon::now()->format('Y-m-d h:i A'), 'user' => 'System']],
                    ];
                })->sort(function ($a, $b) {
                    $ba = (string)($a['block'] ?? '');
                    $bb = (string)($b['block'] ?? '');
                    if ($ba === 'N/A' || $ba === '') return 1;
                    if ($bb === 'N/A' || $bb === '') return -1;
                    $cmp = strnatcasecmp($ba, $bb);
                    if ($cmp !== 0) return $cmp;
                    return strnatcasecmp((string)($a['lot_number'] ?? ''), (string)($b['lot_number'] ?? ''));
                })->values()->toArray();
            }
        } catch (\Exception $e) {} 
        return [];
    }
}

if (!function_exists('getWaterBills')) {
    function getWaterBills($cycle = null, $includeHistory = true, $userId = null, $lotId = null) {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('users')) {
                // Check if any water bills exist at all
                if (!\App\Models\UtilityBill::where('type', 'water')->exists()) {
                    return [];
                }

                $query = \App\Models\User::role('Resident')->with(['residentAccount', 'lots', 'utilityBills' => function($q) {
                    $q->where('type', 'water')->orderByRaw('COALESCE(billing_period, created_at) DESC')->with('payments');
                }]);
                
                if ($userId) {
                    $query->where('id', $userId);
                }
                
                $residents = $query->get();

                $minWaterM3Setting = \App\Models\Setting::find('water_min_m3');
                $minWaterM3 = $minWaterM3Setting ? (float)$minWaterM3Setting->value : 10;
                
                $minWaterRateSetting = \App\Models\Setting::find('water_min_rate');
                $minWaterRate = $minWaterRateSetting ? (float)$minWaterRateSetting->value : 250;
                
                $currentRateSetting = \App\Models\Setting::find('water_rate');
                $currentRate = $currentRateSetting ? (float)$currentRateSetting->value : 15;

                $waterPenaltyRate = (float) (\App\Models\Setting::find('water_penalty')?->value ?? 5);
                $tz = config('app.timezone', 'Asia/Manila');
                
                return $residents->map(function ($resident) use ($cycle, $includeHistory, $lotId, $minWaterM3, $minWaterRate, $currentRate, $waterPenaltyRate, $tz) {
                    $lot = ($lotId ? $resident->lots->firstWhere('id', $lotId) : null) ?? $resident->lots->first();
                    $billsForLot = $resident->utilityBills->filter(fn($b) => !$lot || $b->lot_id == $lot->id);
                    
                    if ($cycle) {
                        $dt = \Carbon\Carbon::createFromFormat('Y-m', $cycle);
                        $bill = $billsForLot->first(function($b) use ($dt) {
                            $targetDate = $b->billing_period ? \Carbon\Carbon::parse($b->billing_period) : $b->created_at;
                            return $targetDate && $targetDate->year == $dt->year && $targetDate->month == $dt->month;
                        });
                    } else {
                        $bill = $billsForLot->sortByDesc(fn($b) => $b->billing_period ? \Carbon\Carbon::parse($b->billing_period)->timestamp : $b->created_at->timestamp)->first();
                    }
                    
                    $allPayments = collect();
                    foreach ($billsForLot as $ub) {
                        if ($ub->type === 'water') {
                            foreach ($ub->payments as $p) {
                                $allPayments->push([
                                    'month' => \Carbon\Carbon::parse($p->payment_date)->format('M Y'),
                                    'amount' => (float) $p->amount_paid,
                                    'status' => 'Paid',
                                    'date' => \Carbon\Carbon::parse($p->payment_date)->format('M d, Y h:i A'),
                                    'trn' => $p->trn,
                                    'method' => $p->method,
                                    'timestamp' => \Carbon\Carbon::parse($p->payment_date)->timestamp,
                                ]);
                            }
                        }
                    }
                    
                    $payments = $allPayments->sortByDesc('timestamp')->values()->toArray();
                    
                    $excessUsage = $bill ? max(0, (float)$bill->usage_value - $minWaterM3) : 0;
                    $appliedRate = ($bill && $excessUsage > 0 && (float)$bill->amount > $minWaterRate)
                        ? round(((float)$bill->amount - $minWaterRate) / $excessUsage, 2)
                        : $currentRate;
                    
                    $billIndex = $bill ? $billsForLot->values()->search(fn($b) => $b->id === $bill->id) : false;
                    $previousBill = $billIndex !== false ? $billsForLot->values()->get($billIndex + 1) : null;

                    $baseAmount = $bill ? (float) $bill->amount : 0.0;
                    $previousBalance = $bill ? (float) $bill->previous_balance : 0.0;
                    $amountBeforeDue = $baseAmount + $previousBalance;
                    $totalPaid = $bill ? (float) $bill->payments->sum('amount_paid') : 0.0;

                    $isPastDue = $bill && $bill->due_date && \Carbon\Carbon::parse($bill->due_date, $tz)->endOfDay()->isPast();
                    $rawStatus = $bill ? strtolower((string) $bill->status) : 'unpaid';
                    $isAtRisk = $bill ? (($bill->is_at_risk || $isPastDue) && $rawStatus !== 'paid') : false;

                    $penaltyAmount = round($amountBeforeDue * ($waterPenaltyRate / 100), 2);
                    $amountAfterDue = round($amountBeforeDue + $penaltyAmount, 2);
                    $effectiveTotalDue = $isAtRisk ? $amountAfterDue : $amountBeforeDue;
                    $remainingBalance = max(0.0, round($effectiveTotalDue - $totalPaid, 2));

                    if (!$bill) {
                        $effectiveStatus = 'unpaid';
                    } elseif ($rawStatus === 'paid' || ($totalPaid > 0 && $effectiveTotalDue > 0 && $remainingBalance <= 0.01)) {
                        $effectiveStatus = 'paid';
                        $isAtRisk = false;
                        $remainingBalance = 0.0;
                    } elseif ($rawStatus === 'partially_paid' || $totalPaid > 0) {
                        $effectiveStatus = 'partially_paid';
                    } else {
                        $effectiveStatus = $bill->status ?: 'unpaid';
                    }

                    $recentLotBills = ($lot && $includeHistory) ? \App\Models\UtilityBill::where('lot_id', $lot->id)
                        ->where('type', 'water')
                        ->orderBy('created_at', 'desc')
                        ->limit(12)
                        ->get() : null;

                    return [
                        'id' => $bill ? $bill->id : 'NEW-' . $resident->id,
                        'db_id' => $bill ? $bill->id : null,
                        'resident_id' => $resident->id,
                        'lot' => $lot ? 'B' . $lot->block . ' L' . $lot->lot_number : 'N/A',
                        'block' => $lot ? $lot->block : 'N/A',
                        'lot_number' => $lot ? $lot->lot_number : null,
                        'resident' => $resident->name,
                        'amount' => $effectiveTotalDue,
                        'amount_before_due' => $amountBeforeDue,
                        'amount_after_due' => $amountAfterDue,
                        'penalty_rate' => $waterPenaltyRate,
                        'penalty_amount' => $penaltyAmount,
                        'applied_penalty' => $isAtRisk ? $penaltyAmount : 0.0,
                        'remaining_balance' => $remainingBalance,
                        'usage' => number_format((float)($bill ? $bill->usage_value : 0), 2) . ' m³',
                        'usage_m3' => (float)($bill ? $bill->usage_value : 0),
                        'prev_reading' => (float)($bill ? $bill->previous_reading : 0),
                        'prev_reading_date' => ($bill && $bill->previous_reading_date) ? \Carbon\Carbon::parse($bill->previous_reading_date)->format('M d, Y') : ($previousBill ? \Carbon\Carbon::parse($previousBill->created_at)->format('M d, Y') : 'N/A'),
                        'prev_reading_date_raw' => ($bill && $bill->previous_reading_date) ? \Carbon\Carbon::parse($bill->previous_reading_date)->format('Y-m-d') : null,
                        'curr_reading' => (float)($bill ? $bill->current_reading : 0),
                        'curr_reading_date' => ($bill && $bill->current_reading_date) ? \Carbon\Carbon::parse($bill->current_reading_date)->format('M d, Y') : (($bill && $bill->created_at) ? \Carbon\Carbon::parse($bill->created_at)->format('M d, Y') : 'N/A'),
                        'curr_reading_date_raw' => ($bill && $bill->current_reading_date) ? \Carbon\Carbon::parse($bill->current_reading_date)->format('Y-m-d') : null,
                        'previous_balance' => $previousBalance,
                        'total_paid' => $totalPaid,
                        'usage_cbm' => (float)($bill ? $bill->usage_value : 0),
                        'min_m3' => $minWaterM3,
                        'min_rate' => $minWaterRate,
                        'excess_rate' => $appliedRate,
                        'base_amount' => $baseAmount,
                        'status' => $effectiveStatus,
                        'due' => ($bill && $bill->due_date) ? \Carbon\Carbon::parse($bill->due_date)->format('Y-m-d') : 'N/A',
                        'issued_date' => ($bill && $bill->created_at) ? \Carbon\Carbon::parse($bill->created_at)->format('Y-m-d') : 'N/A',
                        'paid_date' => ($bill && $effectiveStatus === 'paid') ? $bill->updated_at->format('Y-m-d') : null,
                        'method' => ($bill && $bill->payments->count() > 0) ? ($bill->payments->sortByDesc('created_at')->first()->method ?? 'Office') : null,
                        'usage_history' => ($lot && $includeHistory) ? getLotMonthlyChartData($lot->id, 'water', $recentLotBills) : [],
                        'amount_history' => ($lot && $includeHistory) ? getLotMonthlyAmountChartData($lot->id, 'water', $recentLotBills) : [],
                        'at_risk' => $isAtRisk,
                        'payment_history' => $payments,
                        'payment_behavior' => $resident->payment_behavior,
                        'audit_log' => [['action' => 'Statement Generated', 'date' => \Carbon\Carbon::now()->format('Y-m-d h:i A'), 'user' => 'System']],
                    ];
                })->sort(function ($a, $b) {
                    $ba = (string)($a['block'] ?? '');
                    $bb = (string)($b['block'] ?? '');
                    if ($ba === 'N/A' || $ba === '') return 1;
                    if ($bb === 'N/A' || $bb === '') return -1;
                    $cmp = strnatcasecmp($ba, $bb);
                    if ($cmp !== 0) return $cmp;
                    return strnatcasecmp((string)($a['lot_number'] ?? ''), (string)($b['lot_number'] ?? ''));
                })->values()->toArray();
            }
        } catch (\Exception $e) {} 
        return [];
    }
}

if (!function_exists('calculateBillingStats')) {
    function calculateBillingStats($type) {
        $stats = [
            '2025' => array_fill_keys(['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'], 0),
            '2026' => array_fill_keys(['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'], 0),
            'today_paid' => 0,
            'percentages' => [
                'Early Payers' => 0,
                'On-Time' => 0,
                'Late / At Risk' => 0
            ]
        ];

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('utility_bills')) {
                $payments = \Illuminate\Support\Facades\DB::table('payments')
                    ->join('utility_bills', 'payments.utility_bill_id', '=', 'utility_bills.id')
                    ->where('utility_bills.type', $type)
                    ->whereNotNull('payments.payment_date')
                    ->select('payments.payment_date', 'payments.amount_paid')
                    ->get();

                $todayStr = now()->toDateString();
                foreach ($payments as $p) {
                    $dt = \Carbon\Carbon::parse($p->payment_date);
                    $year = $dt->format('Y');
                    $month = $dt->format('M');
                    if (isset($stats[$year][$month])) {
                        $stats[$year][$month] += (float) $p->amount_paid;
                    }
                    if ($dt->toDateString() === $todayStr) {
                        $stats['today_paid'] += (float) $p->amount_paid;
                    }
                }

                $residents = \App\Models\ResidentAccount::query()
                    ->whereHas('user', fn ($q) => $q->role('Resident'))
                    ->select('user_id', 'payment_behavior')
                    ->get();
                $total = $residents->count();
                if ($total > 0) {
                    $early = $residents->whereIn('payment_behavior', ['Early', 'Early Payer'])->count();
                    $onTime = $residents->whereIn('payment_behavior', ['On-Time', 'On-Time Payer'])->count();
                    $late = $residents->whereIn('payment_behavior', ['Late Payer', 'At Risk', 'Late'])->count();
                    
                    $totalBehavior = $early + $onTime + $late;
                    if ($totalBehavior > 0) {
                        $stats['percentages'] = [
                            'Early Payers' => round(($early / $totalBehavior) * 100),
                            'On-Time' => round(($onTime / $totalBehavior) * 100),
                            'Late / At Risk' => round(($late / $totalBehavior) * 100)
                        ];
                    }
                }
            }
        } catch (\Exception $e) {}
        
        return $stats;
    }
}

if (!function_exists('getReservationFees')) {
    function getReservationFees() {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('reservations') && \App\Models\Reservation::count() > 0) {
                return \App\Models\Reservation::with(['lot', 'buyerMasterList'])
                    ->withExists('downpayments')
                    ->where('amount', '>', 0)
                    ->orderByDesc('reservation_date')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get()
                    ->map(function ($res) {
                    return [
                        'id' => $res->id,
                        'buyer_id' => $res->buyer_id,
                        'buyer' => ($res->buyerMasterList ? trim($res->buyerMasterList->first_name . ' ' . $res->buyerMasterList->last_name) : null) ?: ($res->notes ?? 'Guest'),
                        'contact' => $res->buyerMasterList->contact_number ?? '0917-000-0000',
                        'block' => $res->lot->block ?? 'N/A',
                        'lot' => $res->lot->lot_number ?? 'N/A',
                        'amount' => $res->amount,
                        'date' => \Carbon\Carbon::parse($res->reservation_date)->format('Y-m-d'),
                        'deadline' => $res->deadline_date ? \Carbon\Carbon::parse($res->deadline_date)->format('Y-m-d') : null,
                        'expiry_reminder_5d_sent_at' => $res->expiry_reminder_5d_sent_at?->format('M d, Y h:i A'),
                        'expired_reminder_sent_at' => $res->expired_reminder_sent_at?->format('M d, Y h:i A'),
                        'status' => $res->status === 'Converted' ? \App\Enums\ReservationStatus::Reserved->value : $res->status,
                        'has_downpayment' => (bool) ($res->downpayments_exists ?? false),
                        'agent' => 'Admin',
                        'notes' => 'Database record',
                    ];
                })->toArray();
            }
        } catch (\Exception $e) {} 
        return [];
    }
}

if (!function_exists('getDownpaymentFees')) {
    function getDownpaymentFees() {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('downpayments') && \App\Models\Downpayment::count() > 0) {
                return \App\Models\Downpayment::with(['reservation.lot', 'reservation.buyerMasterList.financingRecords'])
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get()
                    ->map(function (\App\Models\Downpayment $dp) {
                    $res = $dp->reservation;
                    $bml = $res?->buyerMasterList;
                    $histories = \Illuminate\Support\Facades\DB::table('payments')->where('downpayment_id', $dp->id)->whereNull('deleted_at')->orderBy('created_at', 'asc')->get();
                    $N = $histories->count();
                    $currentDueDate = $dp->due_date ? \Carbon\Carbon::parse($dp->due_date)->startOfDay() : null;
                    $today = now()->startOfDay();
                    $fullyPaid = $dp->status === 'Fully Paid';

                    $classify = function ($paidAt, $dueAt) {
                        if (!$paidAt || !$dueAt) {
                            return 'Not available yet';
                        }
                        $paid = \Carbon\Carbon::parse($paidAt)->startOfDay();
                        $due = \Carbon\Carbon::parse($dueAt)->startOfDay();
                        if ($paid->lt($due)) {
                            return 'Early';
                        }
                        if ($paid->equalTo($due)) {
                            return 'On-Time';
                        }
                        return 'Late';
                    };

                    $historyData = $histories->map(function ($h, $index) use ($N, $currentDueDate, $classify) {
                        $dueAt = null;
                        $dueDateStr = 'N/A';
                        if ($currentDueDate) {
                            $dueAt = $currentDueDate->copy()->subMonths($N - $index);
                            $dueDateStr = $dueAt->format('M d, Y');
                        }

                        return [
                            'id' => $h->id,
                            'trn' => $h->trn,
                            'payment_method' => $h->method ?? 'Office Payment',
                            'month' => $dueDateStr,
                            'amount' => (float) $h->amount_paid,
                            'status' => $h->status,
                            'behavior' => $classify($h->payment_date, $dueAt),
                            'date' => \Carbon\Carbon::parse($h->payment_date)->format('M d, Y h:i A'),
                        ];
                    })->reverse()->values()->toArray();

                    $amortization = (float) ($dp->monthly_amortization ?? 15000);
                    $months_to_pay = (int) ($dp->months_to_pay ?? 24);
                    $monthsPaid = $histories->count();
                    $remainingMonths = max(0, $months_to_pay - $monthsPaid);

                    $missed = 0;
                    $unpaidSchedule = [];
                    if (!$fullyPaid && $currentDueDate && $currentDueDate->lt($today) && $remainingMonths > 0) {
                        $cursor = $currentDueDate->copy();
                        $leftover = (float) $dp->balance;
                        while ($cursor->lt($today) && $missed < $remainingMonths && $leftover > 0) {
                            $expected = min($amortization, $leftover);
                            $penaltyAmt = $dp->latePenaltyAmount($expected, $cursor);
                            $unpaidSchedule[] = [
                                'due' => $cursor->format('M d, Y'),
                                'due_iso' => $cursor->format('Y-m-d'),
                                'amount' => round($expected + $penaltyAmt, 2),
                                'principal' => round($expected, 2),
                                'penalty' => $penaltyAmt,
                                'status' => 'Unpaid',
                                'behavior' => 'Late',
                            ];
                            $leftover -= $expected;
                            $missed++;
                            $cursor->addMonth();
                        }
                    }

                    $overdueDays = 0;
                    if ($missed > 0 && $currentDueDate) {
                        $overdueDays = (int) $currentDueDate->diffInDays($today);
                    }

                    $scores = [];
                    foreach ($historyData as $row) {
                        if ($row['behavior'] === 'Early') {
                            $scores[] = 3;
                        } elseif ($row['behavior'] === 'On-Time') {
                            $scores[] = 2;
                        } elseif ($row['behavior'] === 'Late') {
                            $scores[] = 1;
                        }
                    }
                    for ($i = 0; $i < $missed; $i++) {
                        $scores[] = 1;
                    }
                    if (count($scores) === 0) {
                        $paymentBehavior = 'Not available yet';
                    } else {
                        $avg = array_sum($scores) / count($scores);
                        if ($avg > 2.5) {
                            $paymentBehavior = 'Early';
                        } elseif ($avg >= 1.5) {
                            $paymentBehavior = 'On-Time';
                        } else {
                            $paymentBehavior = 'Late';
                        }
                    }

                    if ($bml) {
                        $buyerName = trim(implode(' ', array_filter([
                            $bml->first_name,
                            $bml->middle_name,
                            $bml->last_name,
                        ])));
                    } else {
                        $buyerName = $res?->notes ?? 'Guest';
                    }

                    $balanceLeft = (float) $dp->balance;
                    $histArray = $histories->values()->all();
                    $firstInstallmentDue = null;
                    if ($currentDueDate) {
                        $firstInstallmentDue = $currentDueDate->copy()->subMonths($monthsPaid);
                    } elseif ($dp->contract_date) {
                        $firstInstallmentDue = \Carbon\Carbon::parse($dp->contract_date)->startOfDay()->addMonth();
                    }

                    $installmentLedger = [];
                    $nextPayable = null;
                    if ($firstInstallmentDue) {
                        $runningBalance = $balanceLeft;
                        for ($i = 0; $i < $months_to_pay; $i++) {
                            $dueAt = $firstInstallmentDue->copy()->addMonths($i);
                            $dueIso = $dueAt->format('Y-m-d');
                            $dueLabel = $dueAt->format('M d, Y');

                            if ($i < $monthsPaid) {
                                $h = $histArray[$i] ?? null;
                                $dueAtForBehavior = $currentDueDate
                                    ? $currentDueDate->copy()->subMonths($N - $i)
                                    : $dueAt;
                                $paidAmount = $h ? (float) ($h->amount_paid ?? $amortization) : $amortization;
                                $principalPaid = $paidAmount > ($amortization + 0.009)
                                    ? round($amortization, 2)
                                    : round($paidAmount, 2);
                                $penaltyPaid = round($paidAmount - $principalPaid, 2);
                                $installmentLedger[] = [
                                    'index' => $i + 1,
                                    'due_iso' => $dueIso,
                                    'due_label' => $dueLabel,
                                    'amount' => $paidAmount,
                                    'principal' => $principalPaid,
                                    'penalty' => $penaltyPaid,
                                    'status' => 'Paid',
                                    'behavior' => $h ? $classify($h->payment_date, $dueAtForBehavior) : 'Not available yet',
                                    'history_id' => $h->id ?? null,
                                    'trn' => $h->trn ?? null,
                                    'payment_method' => $h->method ?? 'Office Payment',
                                    'paid_at' => $h ? \Carbon\Carbon::parse($h->payment_date)->format('M d, Y h:i A') : null,
                                    'is_next' => false,
                                ];
                                continue;
                            }

                            if ($fullyPaid || $runningBalance <= 0) {
                                continue;
                            }

                            $slotsLeft = $months_to_pay - $i;
                            $expected = $slotsLeft === 1
                                ? round($runningBalance, 2)
                                : round(min($amortization, $runningBalance), 2);

                            $status = $dueAt->lt($today) ? 'Unpaid' : 'Upcoming';
                            $penaltyAmt = $status === 'Unpaid' ? $dp->latePenaltyAmount($expected, $dueAt) : 0;
                            $totalDue = round($expected + $penaltyAmt, 2);
                            $isNext = $nextPayable === null;
                            if ($isNext) {
                                $nextPayable = [
                                    'index' => $i + 1,
                                    'due_iso' => $dueIso,
                                    'due_label' => $dueLabel,
                                    'amount' => $totalDue,
                                    'principal' => $expected,
                                    'penalty' => $penaltyAmt,
                                ];
                            }

                            $installmentLedger[] = [
                                'index' => $i + 1,
                                'due_iso' => $dueIso,
                                'due_label' => $dueLabel,
                                'amount' => $totalDue,
                                'principal' => $expected,
                                'penalty' => $penaltyAmt,
                                'status' => $status,
                                'behavior' => $status === 'Unpaid' ? 'Late' : null,
                                'history_id' => null,
                                'trn' => null,
                                'payment_method' => null,
                                'paid_at' => null,
                                'is_next' => $isNext,
                            ];
                            $runningBalance -= $expected;
                        }
                    }

                    if (!$fullyPaid && $nextPayable === null && $currentDueDate && $balanceLeft > 0) {
                        $principalDue = round(min($amortization, $balanceLeft), 2);
                        $penaltyAmt = $dp->latePenaltyAmount($principalDue, $currentDueDate);
                        $nextPayable = [
                            'index' => $monthsPaid + 1,
                            'due_iso' => $currentDueDate->format('Y-m-d'),
                            'due_label' => $currentDueDate->format('M d, Y'),
                            'amount' => round($principalDue + $penaltyAmt, 2),
                            'principal' => $principalDue,
                            'penalty' => $penaltyAmt,
                        ];
                    }

                    return [
                        'id' => $dp->id,
                        'buyer' => $buyerName !== '' ? $buyerName : 'Guest',
                        'contact' => $bml?->contact_number ?? 'N/A',
                        'tcp' => (float) ($bml?->financingRecords?->firstWhere('lot_id', $res?->lot_id)?->contract_price ?? $res?->lot?->contract_price ?? 0),
                        'penalty_percentage' => (float) ($dp->penalty_percentage ?? 0),
                        'block' => $res?->lot?->block ?? 'N/A',
                        'lot' => $res?->lot?->lot_number ?? 'N/A',
                        'total_dp' => (float) ($dp->amount + $dp->balance),
                        'paid_amount' => (float) $dp->amount,
                        'monthly_amortization' => $amortization,
                        'months_paid' => $monthsPaid,
                        'total_months' => $months_to_pay,
                        'status' => $dp->status,
                        'payment_behavior' => $paymentBehavior,
                        'missed_months' => $missed,
                        'overdue_days' => $overdueDays,
                        'unpaid_schedule' => $unpaidSchedule,
                        'next_due' => $dp->due_date ? \Carbon\Carbon::parse($dp->due_date)->format('Y-m-d') : 'N/A',
                        'last_payment' => $dp->updated_at ? \Carbon\Carbon::parse($dp->updated_at)->format('Y-m-d') : 'N/A',
                        'contract_date' => $dp->contract_date ? \Carbon\Carbon::parse($dp->contract_date)->format('Y-m-d') : 'N/A',
                        'history' => $historyData,
                        'installment_ledger' => $installmentLedger,
                        'next_payable' => $nextPayable,
                    ];
                })->toArray();
            }
        } catch (\Exception $e) {}
        return [];
    }
}



if (!function_exists('getLotStatus')) {
    function getLotStatus() {
        return [
            ['lot' => 'B1 L5', 'managed' => true, 'provider' => 'Subdivision'],
            ['lot' => 'B2 L12', 'managed' => true, 'provider' => 'Subdivision'],
            ['lot' => 'B3 L8', 'managed' => true, 'provider' => 'Subdivision'],
            ['lot' => 'A1 L4', 'managed' => false, 'provider' => 'CASURECO'],
            ['lot' => 'A2 L1', 'managed' => false, 'provider' => 'CASURECO'],
            ['lot' => 'C1 L10', 'managed' => true, 'provider' => 'Subdivision'],
        ];
    }
}



if (!function_exists('getUsers')) {
    function getUsers() {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('users') && \App\Models\User::count() > 0) {
                return \App\Models\User::with(['lots'])->get()->map(function ($u) {
                    $role = $u->role ?: 'Resident';
                    $meta = 'N/A';
                    if ($role === 'Resident' && $u->lots->count() > 0) {
                        $meta = $u->lots->map(fn($l) => 'Block ' . $l->block . ', Lot ' . $l->lot_number)->implode(' | ');
                    } elseif ($role === 'Security Guard') {
                        $meta = 'Badge #' . rand(10, 99);
                    } elseif ($role === 'Finance Officer') {
                        $meta = 'Chief Accountant';
                    }
                    return [
                        'db_id' => $u->id,
                        'id' => $u->id,
                        'name' => $u->name,
                        'contact_number' => $u->contact_number,
                        'role' => $role,
                        'email' => $u->email,
                        'status' => $u->status,
                        'joined' => $u->joined_at ? \Carbon\Carbon::parse($u->joined_at)->format('Y-m-d') : null,
                        'meta' => $meta,
                        'block' => isset($lot) ? $lot->block : '',
                        'lot' => isset($lot) ? $lot->lot_number : '',
                        'pin' => rand(100000, 999999),
                    ];
                })->toArray();
            }
        } catch (\Exception $e) {
            // Ignore DB errors if not setup yet
        }

        return [
            // Residents
            ['id' => 'USR-1001', 'name' => 'Juan Dela Cruz', 'role' => 'Resident', 'email' => 'juan@gmail.com', 'status' => 'Active', 'joined' => '2024-01-15', 'meta' => 'Block 1, Lot 5', 'pin' => '884219'],
            ['id' => 'USR-1002', 'name' => 'Maria Santos', 'role' => 'Resident', 'email' => 'maria@gmail.com', 'status' => 'Active', 'joined' => '2024-02-20', 'meta' => 'Block 2, Lot 12', 'pin' => '729104'],
            ['id' => 'USR-1003', 'name' => 'Ricardo Reyes', 'role' => 'Resident', 'email' => 'ricardo@gmail.com', 'status' => 'Active', 'joined' => '2024-03-05', 'meta' => 'Block 3, Lot 8'],
            
            // Security Guards
            ['id' => 'USR-2001', 'name' => 'Sgt. Robert Miller', 'role' => 'Security Guard', 'email' => 'robert.guard@althesa.com', 'status' => 'Active', 'joined' => '2023-10-10', 'meta' => 'Badge #042'],
            ['id' => 'USR-2002', 'name' => 'Officer Jane Doe', 'role' => 'Security Guard', 'email' => 'jane.guard@althesa.com', 'status' => 'Active', 'joined' => '2023-12-05', 'meta' => 'Badge #088'],
            
            // Finance Officer (Single Lead)
            ['id' => 'USR-3001', 'name' => 'CPA Michael Tan', 'role' => 'Finance Officer', 'email' => 'michael.finance@althesa.com', 'status' => 'Active', 'joined' => '2023-11-20', 'meta' => 'Chief Accountant'],
            
            ['id' => 'USR-1004', 'name' => 'Elena Gomez', 'role' => 'Resident', 'email' => 'elena@gmail.com', 'status' => 'Archived', 'joined' => '2023-11-12', 'meta' => 'Block 1, Lot 22'],
        ];
    }
}

if (!function_exists('appointmentBookingError')) {
    /**
     * A same-day slot must start at least one hour from now. Past slots are closed too.
     */
    function appointmentBookingError(string $date, string $time): ?string
    {
        $tz = config('app.timezone', 'Asia/Manila');
        try {
            $slotAt = \Carbon\Carbon::parse($date.' '.$time, $tz);
        } catch (\Throwable) {
            return 'Please select a valid appointment time slot.';
        }

        $now = now($tz);
        if ($slotAt->lte($now)) {
            return 'That time slot has already passed. Please choose a later time.';
        }
        if ($slotAt->lt($now->copy()->addHour())) {
            return 'Please choose a time at least 1 hour from now.';
        }

        return null;
    }
}

if (!function_exists('sendAppointmentCancellationEmail')) {
    function sendAppointmentCancellationEmail(\App\Models\Appointment $apt, string $reason): void
    {
        if (empty($apt->email)) {
            return;
        }

        try {
            $name = e($apt->client_name);
            $safeReason = e($reason);
            \Illuminate\Support\Facades\Mail::send([], [], function ($message) use ($apt, $name, $safeReason) {
                $message->to($apt->email)
                    ->subject('Appointment Cancellation Notice — Althesa Subdivision')
                    ->html("
                        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 16px; background: #ffffff;'>
                            <div style='background: #dc2626; padding: 20px; border-radius: 12px; text-align: center;'>
                                <h2 style='color: #ffffff; margin: 0;'>Althesa Subdivision</h2>
                                <p style='color: #fef2f2; margin: 4px 0 0 0; font-size: 13px;'>Appointment Status Update</p>
                            </div>
                            <div style='padding: 20px 0;'>
                                <p style='font-size: 16px; color: #0f172a;'>Dear <strong>{$name}</strong>,</p>
                                <p style='color: #475569;'>We regret to inform you that your appointment request has been cancelled.</p>
                                <div style='background: #fef2f2; padding: 16px; border-radius: 12px; border-left: 4px solid #dc2626; margin: 20px 0;'>
                                    <p style='margin: 0; color: #991b1b;'><strong>Reason:</strong> {$safeReason}</p>
                                </div>
                                <p style='color: #475569;'>If you would like to reschedule, please visit our website and submit a new booking request.</p>
                            </div>
                            <div style='border-top: 1px solid #e2e8f0; padding-top: 16px; font-size: 12px; color: #94a3b8; text-align: center;'>
                                Althesa Subdivision Management Office
                            </div>
                        </div>
                    ");
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Failed to send cancellation email: '.$e->getMessage());
        }
    }
}

if (!function_exists('expirePastAppointments')) {
    /**
     * Cancel pending and scheduled appointments whose start time has already passed, then email the client.
     */
    function expirePastAppointments(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('appointments')) {
            return;
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $now = now($tz);
        $open = \App\Models\Appointment::query()
            ->whereIn('status', [
                \App\Enums\AppointmentStatus::Pending->value,
                \App\Enums\AppointmentStatus::Scheduled->value,
            ])
            ->whereDate('date', '<=', $now->toDateString())
            ->get();

        foreach ($open as $apt) {
            $date = $apt->date instanceof \Carbon\CarbonInterface
                ? $apt->date->format('Y-m-d')
                : (string) $apt->date;
            try {
                $slotAt = \Carbon\Carbon::parse($date.' '.$apt->time, $tz);
            } catch (\Throwable) {
                continue;
            }
            if ($slotAt->gt($now)) {
                continue;
            }

            $apt->update(['status' => \App\Enums\AppointmentStatus::Cancelled->value]);
            sendAppointmentCancellationEmail($apt, 'The appointment time has already passed.');
        }
    }
}

if (!function_exists('getAppointments')) {
    function getAppointments() {
        try {
            expirePastAppointments();
            if (\Illuminate\Support\Facades\Schema::hasTable('appointments') && \App\Models\Appointment::count() > 0) {
                return \App\Models\Appointment::orderBy('created_at', 'desc')->get()->map(function ($apt) {
                    return [
                        'id' => $apt->id,
                        'client' => $apt->client_name,
                        'first_name' => $apt->first_name,
                        'middle_name' => $apt->middle_name,
                        'last_name' => $apt->last_name,
                        'contact' => $apt->contact_number,
                        'email' => $apt->email,
                        'date' => \Carbon\Carbon::parse($apt->date)->format('Y-m-d'),
                        'time' => $apt->time,
                        'status' => $apt->status,
                        'type' => $apt->type,
                        'notes' => $apt->notes,
                        'report' => $apt->report,
                    ];
                })->toArray();
            }
        } catch (\Exception $e) {} 
        return [];
    }
}

if (!function_exists('getOnDutyGuardEmergencyContact')) {
    /**
     * Resolves the emergency contact number for the resident emergency call button.
     * Prioritizes the active Security Guard currently on scheduled duty, falling back
     * to guards scheduled today, any active guard, or the subdivision administrator.
     *
     * @return array{phone: ?string, name: string, is_guard: bool, role_label: string, guard_id: ?int, shift: ?string}
     */
    function getOnDutyGuardEmergencyContact(?\Carbon\Carbon $time = null): array {
        try {
            $time = $time ? $time->copy()->setTimezone('Asia/Manila') : now('Asia/Manila');

            if (\Illuminate\Support\Facades\Schema::hasTable('users')) {
                // 1. Fetch active Security Guards with contact numbers
                $guards = \App\Models\User::role('Security Guard')
                    ->where('status', '!=', 'Archived')
                    ->whereNotNull('contact_number')
                    ->where('contact_number', '!=', '')
                    ->with('guardAccount')
                    ->get();

                // 2. Check if any guard is currently on duty right now
                foreach ($guards as $guard) {
                    if ($guard->guardAccount) {
                        $activeShift = $guard->guardAccount->getActiveDutyShift($time);
                        if ($activeShift) {
                            $shiftType = $activeShift['shift'] ?? 'day';
                            $shiftLabel = ucfirst($shiftType) . ' Shift';

                            return [
                                'phone' => $guard->contact_number,
                                'name' => $guard->name,
                                'is_guard' => true,
                                'role_label' => "Security Guard on Duty ({$shiftLabel})",
                                'guard_id' => $guard->id,
                                'shift' => $shiftType,
                            ];
                        }
                    }
                }

                // 3. Fallback: Any guard scheduled today
                $today = $time->format('l');
                foreach ($guards as $guard) {
                    if ($guard->guardAccount && $guard->guardAccount->getShiftForDay($today)) {
                        $shiftConfig = $guard->guardAccount->getShiftForDay($today);
                        $shiftType = $shiftConfig['shift'] ?? ($guard->guardAccount->shift_type ?? 'day');
                        $shiftLabel = ucfirst($shiftType) . ' Shift';

                        return [
                            'phone' => $guard->contact_number,
                            'name' => $guard->name,
                            'is_guard' => true,
                            'role_label' => "Security Guard (Scheduled Today - {$shiftLabel})",
                            'guard_id' => $guard->id,
                            'shift' => $shiftType,
                        ];
                    }
                }

                // 4. Fallback: Any active Security Guard
                if ($guards->isNotEmpty()) {
                    $fallback = $guards->first();
                    return [
                        'phone' => $fallback->contact_number,
                        'name' => $fallback->name,
                        'is_guard' => true,
                        'role_label' => 'Security Guard (Main Gate)',
                        'guard_id' => $fallback->id,
                        'shift' => $fallback->guardAccount?->shift_type ?? 'day',
                    ];
                }

                // 5. Fallback: Subdivision Admin
                $admin = \App\Models\User::role('Admin')
                    ->where('status', '!=', 'Archived')
                    ->whereNotNull('contact_number')
                    ->where('contact_number', '!=', '')
                    ->first();

                if ($admin) {
                    return [
                        'phone' => $admin->contact_number,
                        'name' => $admin->name,
                        'is_guard' => false,
                        'role_label' => 'Subdivision Admin Hotline',
                        'guard_id' => null,
                        'shift' => null,
                    ];
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Failed resolving on-duty guard emergency contact: ' . $e->getMessage());
        }

        return [
            'phone' => null,
            'name' => 'Security Station',
            'is_guard' => false,
            'role_label' => 'Emergency Hotline',
            'guard_id' => null,
            'shift' => null,
        ];
    }
}

