<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/home', function () {
    $user = \Illuminate\Support\Facades\Auth::user();
    if (!$user)
        return redirect('/login');
    if ($user->must_change_password)
        return redirect()->route('password.first-login');
    return redirect($user->dashboardPath());
});

Route::get('/appointment', function () {
    expirePastAppointments();

    return view('appointment');
});

if (!function_exists('subdivisionLockoutResponse')) {
    function subdivisionLockoutResponse(string $key, int $maxAttempts, string $reason): ?\Illuminate\Http\JsonResponse
    {
        if (!\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return null;
        }

        $seconds = \Illuminate\Support\Facades\RateLimiter::availableIn($key);
        $minutes = max(1, (int) ceil($seconds / 60));
        $wait = $minutes === 1 ? '1 minute' : $minutes.' minutes';

        return response()->json([
            'success' => false,
            'message' => $reason.' Please wait '.$wait.' and try again.',
            'retry_after_seconds' => $seconds,
        ], 429);
    }
}

if (!function_exists('subdivisionOtpCacheKey')) {
    function subdivisionOtpCacheKey(string $email): string
    {
        return 'otp_'.strtolower(trim($email));
    }
}

if (!function_exists('subdivisionOtpMatches')) {
    function subdivisionOtpMatches(string $email, string $otp): bool
    {
        $cached = \Illuminate\Support\Facades\Cache::get(subdivisionOtpCacheKey($email));
        $given = hash('sha256', trim($otp));

        return is_string($cached) && strlen($cached) === strlen($given) && hash_equals($cached, $given);
    }
}

Route::get('/login', function (\Illuminate\Http\Request $request) {
    if (\Illuminate\Support\Facades\Auth::check()) {
        \Illuminate\Support\Facades\Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
    return view('login');
})->name('login');

Route::post('/login', function (\Illuminate\Http\Request $request) {
    $credentials = $request->validate([
        'email' => ['required', 'email'],
        'password' => ['required'],
    ]);

    $loginKey = 'login|'.strtolower($credentials['email']).'|'.$request->ip();
    if ($locked = subdivisionLockoutResponse($loginKey, 5, 'Too many failed sign-in attempts.')) {
        return $locked;
    }

    if (\Illuminate\Support\Facades\Auth::attempt($credentials)) {
        \Illuminate\Support\Facades\RateLimiter::clear($loginKey);
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user->status === 'Archived') {
            \Illuminate\Support\Facades\Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return response()->json([
                'success' => false,
                'message' => 'Your account has been archived. Please contact administration.',
            ], 403);
        }

        $request->session()->regenerate();

        $target = $user->must_change_password
            ? route('password.first-login')
            : $user->dashboardPath();

        return response()->json(['success' => true, 'redirect' => $target]);
    }

    \Illuminate\Support\Facades\RateLimiter::hit($loginKey, 15 * 60);
    if ($locked = subdivisionLockoutResponse($loginKey, 5, 'Too many failed sign-in attempts.')) {
        return $locked;
    }

    $left = max(0, 5 - \Illuminate\Support\Facades\RateLimiter::attempts($loginKey));

    return response()->json([
        'success' => false,
        'message' => 'Email or password is incorrect. '.$left.' attempt'.($left === 1 ? '' : 's').' left before a 15-minute pause.',
        'attempts_left' => $left,
    ], 401);
});

Route::post('/logout', function (\Illuminate\Http\Request $request) {
    \Illuminate\Support\Facades\Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();
    return redirect('/login');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/first-login/password', function () {
        $user = \Illuminate\Support\Facades\Auth::user();
        if (! $user->must_change_password) {
            return redirect($user->dashboardPath());
        }

        return view('auth.first-login-password', ['user' => $user]);
    })->name('password.first-login');

    Route::post('/first-login/password', function (\Illuminate\Http\Request $request) {
        $user = \Illuminate\Support\Facades\Auth::user();

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
        ], [
            'password.required' => 'Please enter your new password.',
            'password.min' => 'Your new password must be at least 8 characters long.',
            'password.confirmed' => 'The two passwords do not match. Please re-type to confirm.',
            'password.regex' => 'Your new password must include at least one letter and one number.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        if (\Illuminate\Support\Facades\Hash::check($request->password, (string) $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Your new password must be different from your temporary password.',
                'errors' => ['password' => ['Your new password must be different from your temporary password.']],
            ], 422);
        }

        $user->update([
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
            'must_change_password' => false,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Your new password is saved! Taking you to your portal now...',
            'redirect' => $user->dashboardPath(),
        ]);
    })->name('password.first-login.update');
});

Route::post('/forgot-password', function (\Illuminate\Http\Request $request) {
    $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
    $request->validate([
        'email' => 'required|email',
    ], [
        'email.required' => 'Please enter your email address.',
        'email.email' => 'Please enter a valid email address.',
    ]);

    $email = $request->input('email');
    $emailKey = 'pw-reset-email|'.$email;
    $ipKey = 'pw-reset-ip|'.$request->ip();

    if ($locked = subdivisionLockoutResponse($ipKey, 10, 'Too many password reset requests.')) {
        return $locked;
    }

    \Illuminate\Support\Facades\RateLimiter::hit($ipKey, 60 * 60);

    $user = \App\Models\User::whereRaw('LOWER(email) = ?', [$email])->first();

    if (!$user) {
        return response()->json([
            'success' => false,
            'message' => 'This email address is not registered in our system.',
            'errors' => ['email' => ['This email address is not registered in our system.']],
        ], 422);
    }

    if ($user->status === 'Archived') {
        return response()->json([
            'success' => false,
            'message' => 'Your account has been archived. Please contact administration.',
        ], 403);
    }

    if ($locked = subdivisionLockoutResponse($emailKey, 3, 'Too many password reset requests for this email.')) {
        return $locked;
    }

    \Illuminate\Support\Facades\RateLimiter::hit($emailKey, 60 * 60);

    $otp = sprintf('%06d', random_int(0, 999999));
    \Illuminate\Support\Facades\Cache::put(subdivisionOtpCacheKey($email), hash('sha256', $otp), now()->addMinutes(15));

    try {
        \Illuminate\Support\Facades\Mail::send([], [], function ($message) use ($user, $otp) {
            $message->to($user->email)
                ->subject('Password Reset OTP — Althesa Subdivision')
                ->html("
                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 16px; background: #ffffff;'>
                        <div style='background: #3b82f6; padding: 20px; border-radius: 12px; text-align: center;'>
                            <h2 style='color: #ffffff; margin: 0;'>Althesa Subdivision</h2>
                            <p style='color: #eff6ff; margin: 4px 0 0 0; font-size: 13px;'>Password Reset Request</p>
                        </div>
                        <div style='padding: 20px 0;'>
                            <p style='font-size: 16px; color: #0f172a;'>Hello <strong>{$user->name}</strong>,</p>
                            <p style='color: #475569;'>We received a request to reset your password. Use the following One-Time Password (OTP) to proceed.</p>
                            <div style='background: #eff6ff; border: 2px dashed #3b82f6; padding: 20px; border-radius: 12px; text-align: center; margin: 20px 0;'>
                                <span style='font-size: 13px; color: #1d4ed8; text-transform: uppercase; font-weight: 700;'>Your Reset OTP</span>
                                <div style='font-size: 36px; font-weight: 800; color: #1d4ed8; letter-spacing: 6px; margin-top: 8px;'>{$otp}</div>
                            </div>
                            <p style='color: #475569; font-size: 13px;'>This OTP will expire in 15 minutes. If you did not request a password reset, please ignore this email.</p>
                        </div>
                        <div style='border-top: 1px solid #e2e8f0; padding-top: 16px; font-size: 12px; color: #94a3b8; text-align: center;'>
                            Althesa Subdivision Management Office
                        </div>
                    </div>
                ");
        });
    } catch (\Exception $e) {
        \Illuminate\Support\Facades\Log::error('Failed to send OTP email: ' . $e->getMessage());
        return response()->json(['success' => false, 'message' => 'Failed to send email.']);
    }

    return response()->json(['success' => true, 'message' => 'A 6-digit verification code has been sent to your email. It expires in 15 minutes.']);
});

Route::post('/verify-otp', function (\Illuminate\Http\Request $request) {
    $request->validate([
        'email' => 'required|email',
        'otp' => 'required|string'
    ]);

    $email = strtolower(trim($request->email));
    $verifyKey = 'otp-verify|'.$email.'|'.$request->ip();
    if ($locked = subdivisionLockoutResponse($verifyKey, 5, 'Too many incorrect codes.')) {
        \Illuminate\Support\Facades\Cache::forget(subdivisionOtpCacheKey($email));

        return $locked;
    }

    if (subdivisionOtpMatches($email, $request->otp)) {
        \Illuminate\Support\Facades\RateLimiter::clear($verifyKey);

        return response()->json(['success' => true]);
    }

    \Illuminate\Support\Facades\RateLimiter::hit($verifyKey, 15 * 60);
    if ($locked = subdivisionLockoutResponse($verifyKey, 5, 'Too many incorrect codes.')) {
        \Illuminate\Support\Facades\Cache::forget(subdivisionOtpCacheKey($email));

        return $locked;
    }

    return response()->json(['success' => false, 'message' => 'Invalid or expired code.']);
});

Route::post('/reset-password', function (\Illuminate\Http\Request $request) {
    $request->validate([
        'email' => 'required|email',
        'otp' => 'required|string',
        'password' => 'required|string|min:8'
    ]);

    $email = strtolower(trim($request->email));
    $verifyKey = 'otp-verify|'.$email.'|'.$request->ip();
    if ($locked = subdivisionLockoutResponse($verifyKey, 5, 'Too many incorrect codes.')) {
        \Illuminate\Support\Facades\Cache::forget(subdivisionOtpCacheKey($email));

        return $locked;
    }

    if (subdivisionOtpMatches($email, $request->otp)) {
        $user = \App\Models\User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user) {
            $user->password = $request->password;
            $user->must_change_password = false;
            $user->save();
            \Illuminate\Support\Facades\Cache::forget(subdivisionOtpCacheKey($email));
            \Illuminate\Support\Facades\RateLimiter::clear($verifyKey);

            return response()->json(['success' => true]);
        }
    }

    \Illuminate\Support\Facades\RateLimiter::hit($verifyKey, 15 * 60);

    return response()->json(['success' => false, 'message' => 'Failed to reset password. The code may be invalid or expired.']);
});

// getVisitorPins() removed, now using API endpoints and controller

// Resident Routes
Route::prefix('resident')->middleware(['auth', 'web', 'role:Resident', 'sync_paymongo'])->group(function () {

    Route::post('/api/billing/pay', function (\Illuminate\Http\Request $request) {
        $billId = $request->input('bill_id');
        $bill = \App\Models\UtilityBill::whereKey($billId)
            ->where('resident_id', \Illuminate\Support\Facades\Auth::id())
            ->where('status', '!=', 'paid')
            ->first();

        if (!$bill) {
            return response()->json(['success' => false, 'message' => 'Bill not found, unauthorized, or already paid.'], 404);
        }

        if ($bill->paymongo_checkout_id) {
            try {
                $sessionCheck = \Illuminate\Support\Facades\Http::withHeaders([
                    'accept' => 'application/json',
                    'authorization' => 'Basic ' . base64_encode(config('services.paymongo.secret_key') . ':')
                ])->get('https://api.paymongo.com/v1/checkout_sessions/' . $bill->paymongo_checkout_id);

                if ($sessionCheck->successful()) {
                    $sessionData = $sessionCheck->json();
                    $sessionStatus = $sessionData['data']['attributes']['status'] ?? '';

                    if ($sessionStatus === 'paid') {
                        $sessionAttributes = $sessionData['data']['attributes'] ?? [];
                        $paidPayment = \App\Services\PaymentRecorder::paidPayment($sessionAttributes['payments'] ?? []);
                        if ($paidPayment) {
                            $method = \App\Services\PaymentRecorder::methodFromSource($paidPayment['attributes']['source']['type'] ?? '', 'GCash');
                            $trn = \App\Services\PaymentRecorder::onlineTrn($paidPayment['attributes']['payment_intent_id'] ?? null, (string) $bill->id);
                            $exactAmount = isset($paidPayment['attributes']['amount']) ? ($paidPayment['attributes']['amount'] / 100) : ($bill->amount + $bill->previous_balance);
                            $paidAt = isset($paidPayment['attributes']['paid_at']) ? \Carbon\Carbon::createFromTimestamp($paidPayment['attributes']['paid_at'], config('app.timezone')) : now();

                            app(\App\Services\PaymentRecorder::class)->recordUtilityPayment(
                                $bill,
                                (float) $exactAmount,
                                $method,
                                \App\Services\PaymentRecorder::paymongoPaymentId($paidPayment, $sessionAttributes),
                                $trn,
                                $paidAt
                            );
                        }
                        return response()->json(['success' => false, 'message' => 'Bill has already been paid.'], 400);
                    }

                    if ($sessionStatus === 'active' && !empty($bill->paymongo_checkout_url)) {
                        return response()->json(['success' => true, 'checkout_url' => $bill->paymongo_checkout_url]);
                    }
                }
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::warning('PayMongo session check error: ' . $e->getMessage());
            }

            $bill->update([
                'paymongo_checkout_id' => null,
                'paymongo_checkout_url' => null,
            ]);
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $totalDueBeforePenalty = (float) $bill->amount + (float) $bill->previous_balance;
        $isOverdue = ($bill->is_at_risk || ($bill->due_date && \Carbon\Carbon::parse($bill->due_date, $tz)->endOfDay()->isPast())) && strtolower((string) $bill->status) !== 'paid';
        $penaltyRatePercent = (float) (\App\Models\Setting::where('key', $bill->type . '_penalty')->value('value') ?: 5);
        $penalty = $isOverdue ? round($totalDueBeforePenalty * ($penaltyRatePercent / 100), 2) : 0.0;
        $totalDue = round($totalDueBeforePenalty + $penalty, 2);
        $totalPaid = (float) \App\Models\Payment::where('utility_bill_id', $bill->id)->sum('amount_paid');
        $remainingBalance = max(0.0, round($totalDue - $totalPaid, 2));

        if ($remainingBalance <= 0) {
            return response()->json(['success' => false, 'message' => 'Bill has already been paid.'], 400);
        }

        $lineItems = [];
        if ($totalPaid > 0) {
            $lineItems[] = [
                'currency' => 'PHP',
                'amount' => (int) round($remainingBalance * 100),
                'name' => ucfirst($bill->type) . ' Bill (Remaining Balance)',
                'quantity' => 1
            ];
        } else {
            $usageAmount = (float) $bill->amount;
            if ($usageAmount > 0) {
                $lineItems[] = [
                    'currency' => 'PHP',
                    'amount' => (int) round($usageAmount * 100),
                    'name' => ucfirst($bill->type) . ' Usage',
                    'quantity' => 1
                ];
            }

            if ($bill->previous_balance > 0) {
                $lineItems[] = [
                    'currency' => 'PHP',
                    'amount' => (int) round($bill->previous_balance * 100),
                    'name' => 'Previous Balance',
                    'quantity' => 1
                ];
            }

            if ($penalty > 0) {
                $lineItems[] = [
                    'currency' => 'PHP',
                    'amount' => (int) round($penalty * 100),
                    'name' => 'Late Penalty Fee',
                    'quantity' => 1
                ];
            }
        }

        if (empty($lineItems)) {
            return response()->json(['success' => false, 'message' => 'Bill amount is 0.'], 400);
        }

        $response = \Illuminate\Support\Facades\Http::withHeaders([
            'accept' => 'application/json',
            'content-type' => 'application/json',
            'authorization' => 'Basic ' . base64_encode(config('services.paymongo.secret_key') . ':')
        ])->post('https://api.paymongo.com/v1/checkout_sessions', [
                    'data' => [
                        'attributes' => [
                            'send_email_receipt' => true,
                            'show_description' => true,
                            'show_line_items' => true,
                            'line_items' => $lineItems,
                            'payment_method_types' => ['gcash', 'paymaya', 'card', 'grab_pay', 'qrph'],
                            'success_url' => request()->getSchemeAndHttpHost() . '/resident/' . $bill->type . '?payment=success',
                            'cancel_url' => request()->getSchemeAndHttpHost() . '/resident/' . $bill->type . '?payment=cancelled',
                            'description' => 'Subdivision ' . ucfirst($bill->type) . ' Bill',
                            'reference_number' => (string) $bill->id
                        ]
                    ]
                ]);

        if ($response->successful()) {
            $data = $response->json();
            $checkoutUrl = $data['data']['attributes']['checkout_url'];
            $checkoutId = $data['data']['id'];

            $bill->update([
                'paymongo_checkout_id' => $checkoutId,
                'paymongo_checkout_url' => $checkoutUrl
            ]);

            return response()->json(['success' => true, 'checkout_url' => $checkoutUrl]);
        }

        \Illuminate\Support\Facades\Log::error('PayMongo Checkout Error: ' . json_encode($response->json()));
        return response()->json(['success' => false, 'message' => 'Failed to connect to payment gateway.', 'error' => $response->json()], 500);
    });

    Route::post('/api/billing/bank-transfer', [\App\Http\Controllers\BankTransferReceiptController::class, 'submitUtilityReceipt']);
});

Route::post('/api/webhooks/paymongo', function (\Illuminate\Http\Request $request) {
    \Illuminate\Support\Facades\Log::info('Webhook received', $request->all());

    $signatureHeader = $request->header('Paymongo-Signature');
    $secret = config('services.paymongo.webhook_secret');

    if (!$signatureHeader || !$secret) {
        \Illuminate\Support\Facades\Log::error('Webhook missing auth', ['header' => $signatureHeader, 'secret_exists' => !!$secret]);
        return response()->json(['error' => 'Unauthorized'], 401);
    }

    // Parse signature header
    $signatureParts = explode(',', $signatureHeader);
    $t = explode('=', $signatureParts[0])[1] ?? '';
    $te = explode('=', $signatureParts[1])[1] ?? '';
    $li = explode('=', $signatureParts[2])[1] ?? '';

    $payload = $t . '.' . $request->getContent();
    $signature = hash_hmac('sha256', $payload, $secret);

    if ($signature !== $te && $signature !== $li) {
        // Log the failure for debugging, but in a real app block it.
        // For testing, we might want to bypass strict checking if keys are mismatched during dev, 
        // but since security is paramount here, we enforce it strictly.
        \Illuminate\Support\Facades\Log::warning('PayMongo Signature Mismatch', ['header' => $signatureHeader, 'calculated' => $signature]);
        return response()->json(['error' => 'Invalid signature'], 401);
    }

    $event = $request->input('data.attributes.type');

    if ($event === 'checkout_session.payment.paid') {
        $paymentData = $request->input('data.attributes.data.attributes');
        $billId = $paymentData['reference_number'] ?? null;
        $recorder = app(\App\Services\PaymentRecorder::class);

        $payments = $paymentData['payments'] ?? [];
        $paidPayment = \App\Services\PaymentRecorder::paidPayment($payments);
        $paymongoPaymentId = \App\Services\PaymentRecorder::paymongoPaymentId($paidPayment ?? ($payments[0] ?? null), $paymentData ?? []);
        $sourceType = $paidPayment['attributes']['source']['type'] ?? ($paymentData['source']['type'] ?? '');
        $paymentIntentId = $paidPayment['attributes']['payment_intent_id'] ?? ($paymentData['payment_intent_id'] ?? null);

        if (str_starts_with($billId, 'DP-')) {
            $dpId = substr($billId, 3);
            $dp = \App\Models\Downpayment::find($dpId);
            if ($dp) {
                $amountPaid = isset($paymentData['payments'][0]['attributes']['amount']) ? ($paymentData['payments'][0]['attributes']['amount'] / 100) : (isset($paymentData['amount']) ? ($paymentData['amount'] / 100) : $dp->monthly_amortization);
                $paidAt = isset($paidPayment['attributes']['paid_at']) ? \Carbon\Carbon::createFromTimestamp($paidPayment['attributes']['paid_at'], config('app.timezone')) : (isset($paymentData['paid_at']) ? \Carbon\Carbon::createFromTimestamp($paymentData['paid_at'], config('app.timezone')) : now());

                $recorder->recordDownpaymentPayment(
                    $dp,
                    (float) $amountPaid,
                    \App\Services\PaymentRecorder::methodFromSource($sourceType, 'Online Payment'),
                    $paymongoPaymentId,
                    \App\Services\PaymentRecorder::onlineTrn($paymentIntentId, $dp->id),
                    $paidAt
                );
                \Illuminate\Support\Facades\Log::info('Webhook marked DP ' . $dp->id . ' as paid.');
            }
        } elseif (str_starts_with($billId, 'FIN-')) {
            $finId = substr($billId, 4);
            $fin = \App\Models\FinancingRecord::find($finId);
            if ($fin) {
                $amountPaid = isset($paymentData['payments'][0]['attributes']['amount']) ? ($paymentData['payments'][0]['attributes']['amount'] / 100) : (isset($paymentData['amount']) ? ($paymentData['amount'] / 100) : $fin->balance);
                $paidAt = isset($paidPayment['attributes']['paid_at']) ? \Carbon\Carbon::createFromTimestamp($paidPayment['attributes']['paid_at'], config('app.timezone')) : (isset($paymentData['paid_at']) ? \Carbon\Carbon::createFromTimestamp($paymentData['paid_at'], config('app.timezone')) : now());

                $recorder->recordFinancingPayment(
                    $fin,
                    (float) $amountPaid,
                    \App\Services\PaymentRecorder::methodFromSource($sourceType, 'Online Payment'),
                    $paymongoPaymentId,
                    \App\Services\PaymentRecorder::onlineTrn($paymentIntentId, $fin->id),
                    $paidAt
                );
                \Illuminate\Support\Facades\Log::info('Webhook marked FIN ' . $fin->id . ' as paid.');
            }
        } else {
            $billKey = str_starts_with((string) $billId, 'BILL-') ? substr($billId, 5) : $billId;
            $bill = \App\Models\UtilityBill::find($billKey);
            if ($bill && $bill->status !== \App\Enums\BillStatus::Paid->value) {
                if ($paidPayment || ($paymentData['status'] ?? '') === 'paid') {
                    $amountPaid = isset($paidPayment['attributes']['amount']) ? ($paidPayment['attributes']['amount'] / 100) : (isset($paymentData['amount']) ? ($paymentData['amount'] / 100) : ($bill->amount + $bill->previous_balance));
                    $paidAt = isset($paidPayment['attributes']['paid_at']) ? \Carbon\Carbon::createFromTimestamp($paidPayment['attributes']['paid_at'], config('app.timezone')) : (isset($paymentData['paid_at']) ? \Carbon\Carbon::createFromTimestamp($paymentData['paid_at'], config('app.timezone')) : now());

                    $recorder->recordUtilityPayment(
                        $bill,
                        (float) $amountPaid,
                        \App\Services\PaymentRecorder::methodFromSource($sourceType, 'GCash'),
                        $paymongoPaymentId,
                        \App\Services\PaymentRecorder::onlineTrn($paymentIntentId, (string) $bill->id),
                        $paidAt
                    );
                    \Illuminate\Support\Facades\Log::info('Webhook marked bill ' . $bill->id . ' as paid.');
                }
            }
        }
    }

    return response()->json(['success' => true]);
});

// Guard Security Portal Routes
Route::prefix('guard')->middleware(['auth', 'role:Security Guard|Admin'])->group(function () {
    Route::get('/dashboard', function () {
        return view('guard.dashboard');
    });
    Route::get('/map', function () {
        return view('guard.map');
    });
    Route::get('/history', function () {
        $pins = json_decode(app(\App\Http\Controllers\VisitorController::class)->index()->getContent(), true);
        return view('guard.history', compact('pins'));
    });
    Route::get('/visitors/report/pdf', [\App\Http\Controllers\VisitorController::class, 'reportPdf'])->name('guard.visitors.report.pdf');
    Route::get('/profile', function () {
        return view('guard.profile');
    })->name('guard.profile');
    Route::put('/profile/password', function (\Illuminate\Http\Request $request) {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first()
            ], 422);
        }

        \Illuminate\Support\Facades\Auth::user()->update([
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
            'must_change_password' => false,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully.'
        ]);
    });
});

// API Routes for Visitors
Route::post('/api/validate-pin', [\App\Http\Controllers\VisitorController::class, 'validatePin']);
Route::post('/api/visitor/location', [\App\Http\Controllers\VisitorController::class, 'updateLocation']);
Route::middleware(['auth'])->group(function () {
    Route::get('/api/visitors', [\App\Http\Controllers\VisitorController::class, 'index']);
    Route::get('/api/visitors/{id}/location-logs', [\App\Http\Controllers\VisitorController::class, 'locationLogs']);
    Route::get('/api/visitors/{id}/location-logs/report-pdf', [\App\Http\Controllers\VisitorController::class, 'locationAuditReportPdf'])->name('visitors.location-audit.report.pdf');
    Route::get('/api/guard/live-visitors', [\App\Http\Controllers\VisitorController::class, 'getLiveVisitors']);
    Route::post('/api/visitors', [\App\Http\Controllers\VisitorController::class, 'store']);
    Route::put('/api/visitors/{id}/approve', [\App\Http\Controllers\VisitorController::class, 'approve']);
    Route::put('/api/visitors/{id}/reject', [\App\Http\Controllers\VisitorController::class, 'reject']);
    Route::put('/api/visitors/{id}/enter', [\App\Http\Controllers\VisitorController::class, 'markEntered']);
    Route::put('/api/visitors/{id}/exit', [\App\Http\Controllers\VisitorController::class, 'markExited']);
});

Route::post('/api/appointments', function (\Illuminate\Http\Request $request) {
    // ── Real reCAPTCHA v2 Server-Side Verification ──────────────────────────
    $token = $request->input('recaptcha_token');
    if (!$token) {
        return response()->json(['success' => false, 'message' => 'Please complete the reCAPTCHA verification.'], 422);
    }

    $verify = \Illuminate\Support\Facades\Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
        'secret'   => env('RECAPTCHA_SECRET_KEY'),
        'response' => $token,
        'remoteip' => $request->ip(),
    ]);

    if (!$verify->json('success')) {
        return response()->json(['success' => false, 'message' => 'reCAPTCHA verification failed. Please try again.'], 422);
    }
    // ────────────────────────────────────────────────────────────────────────

    $normalizedContact = preg_replace('/[\s\-().]/', '', (string) $request->input('contact_number'));
    $request->merge([
        'contact_number' => $normalizedContact,
        'email' => trim((string) $request->input('email')),
    ]);

    $allowedTimes = [
        '09:00 AM', '10:00 AM', '11:00 AM', '01:00 PM',
        '02:00 PM', '03:00 PM', '04:00 PM', '05:00 PM',
    ];

    $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
        'first_name' => 'required|string|max:100',
        'middle_name' => 'required|string|max:100',
        'last_name' => 'required|string|max:100',
        'email' => ['required', 'email:rfc,dns', function (string $attribute, mixed $value, \Closure $fail) {
            $domain = substr(strrchr(strtolower((string) $value), '@') ?: '', 1);
            if ($domain === '' || (!checkdnsrr($domain, 'MX') && !checkdnsrr($domain, 'A'))) {
                $fail('That email domain does not appear to accept mail. Please use a real, active email address.');
            }
        }],
        'contact_number' => ['required', 'regex:/^(09\d{9}|\+639\d{9}|639\d{9})$/'],
        'date' => 'required|date|after_or_equal:today',
        'time' => ['required', \Illuminate\Validation\Rule::in($allowedTimes)],
        'status' => ['nullable', \Illuminate\Validation\Rule::in(\App\Enums\AppointmentStatus::values())],
    ], [
        'first_name.required' => 'First Name is required.',
        'middle_name.required' => 'Middle Name is required.',
        'last_name.required' => 'Last Name is required.',
        'email.required' => 'Email Address is required.',
        'email.email' => 'Please enter a real email address on a domain that can receive mail (Gmail, Outlook, company mail, etc.).',
        'contact_number.required' => 'Contact / Mobile Number is required.',
        'contact_number.regex' => 'Use a Philippine mobile number: 09XXXXXXXXX or +639XXXXXXXXX.',
        'date.required' => 'Preferred Date is required.',
        'time.required' => 'Preferred Time is required.',
        'date.after_or_equal' => 'Preferred date cannot be in the past.',
        'time.in' => 'Please select a valid appointment time slot.',
    ]);
    if ($validator->fails()) {
        return response()->json([
            'success' => false,
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422);
    }

    $tz = config('app.timezone', 'Asia/Manila');
    $appointmentDate = \Carbon\Carbon::parse($request->input('date'), $tz)->startOfDay();
    if ($bookingError = appointmentBookingError($request->input('date'), $request->input('time'))) {
        return response()->json([
            'success' => false,
            'message' => $bookingError,
        ], 422);
    }
    expirePastAppointments();

    $unavailableDates = json_decode(\App\Models\Setting::where('key', 'unavailable_dates')->value('value') ?? '[]', true) ?: [];
    $dateYmd = $appointmentDate->format('Y-m-d');
    $datePretty = $appointmentDate->format('M j, Y');
    foreach ($unavailableDates as $blocked) {
        if ($blocked === $dateYmd || $blocked === $datePretty) {
            return response()->json([
                'success' => false,
                'message' => 'This date is unavailable. Please select another date.',
            ], 422);
        }
    }

    $alreadyTaken = \App\Models\Appointment::query()
        ->whereDate('date', $dateYmd)
        ->where('time', $request->input('time'))
        ->where('status', '!=', \App\Enums\AppointmentStatus::Cancelled->value)
        ->exists();
    if ($alreadyTaken) {
        return response()->json([
            'success' => false,
            'message' => 'An appointment is already scheduled on this time and day. Please select a different date or time slot.',
        ], 422);
    }

    $apt = \App\Models\Appointment::create([
        'first_name'     => $request->input('first_name'),
        'middle_name'    => $request->input('middle_name'),
        'last_name'      => $request->input('last_name'),
        'contact_number' => $normalizedContact,
        'email'          => $request->input('email'),
        'type'           => $request->input('type'),
        'date'           => $appointmentDate,
        'time'           => $request->input('time'),
        'status'         => $request->input('status') ?: \App\Enums\AppointmentStatus::Pending->value,
        'notes'          => $request->input('notes'),
    ]);
    
    $admins = \App\Models\User::role('Admin')->get();
    foreach ($admins as $admin) {
        $admin->notify(new \App\Notifications\WebAndPushNotification(
            'New Appointment Request',
            "{$apt->client_name} requested a {$apt->type} appointment for " . \Carbon\Carbon::parse($apt->date)->format('M d, Y') . " at {$apt->time}.",
            'appointment'
        ));
    }
    
    return response()->json(['success' => true]);
})->middleware('throttle:20,1');

Route::get('/api/address/regions', [\App\Http\Controllers\AddressApiController::class, 'regions']);
Route::get('/api/address/provinces', [\App\Http\Controllers\AddressApiController::class, 'allProvinces']);
Route::get('/api/address/provinces/{regionCode}', [\App\Http\Controllers\AddressApiController::class, 'provinces']);
Route::get('/api/address/cities/{code}', [\App\Http\Controllers\AddressApiController::class, 'cities']);
Route::get('/api/address/barangays/{cityCode}', [\App\Http\Controllers\AddressApiController::class, 'barangays']);
Route::put('/api/incidents/{id}/status', function (\Illuminate\Http\Request $request, $id) {
    $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
        'status' => ['required', \Illuminate\Validation\Rule::in(\App\Enums\IncidentStatus::values())],
    ]);
    if ($validator->fails()) {
        return response()->json(['success' => false, 'message' => 'Invalid incident status. Allowed: ' . implode(', ', \App\Enums\IncidentStatus::values()) . '.'], 422);
    }

    $inc = \App\Models\Incident::whereKey($id)->first();
    if ($inc) {
        $inc->update(['status' => $request->input('status')]);
        if ($inc->user) {
            $inc->user->notify(new \App\Notifications\WebAndPushNotification(
                'Incident Report Update',
                "Your incident report '{$inc->subject}' status has been updated to: {$request->input('status')}.",
                'incident'
            ));
            try {
                \App\Helpers\SmsHelper::sendIncidentUpdateSms($inc, (string) $request->input('status'), null);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed to send incident status SMS: ' . $e->getMessage());
            }
        }
        return response()->json(['success' => true]);
    }
    return response()->json(['success' => false], 404);
})->middleware(['auth', 'role:Admin|Security Guard']);

Route::put('/api/appointments/{id}/email', function (\Illuminate\Http\Request $request, $id) {
    $apt = \App\Models\Appointment::whereKey($id)->first();
    if ($apt) {
        $apt->update(['email' => $request->input('email')]);
        return response()->json(['success' => true]);
    }
    return response()->json(['success' => false], 404);
});
Route::put('/api/appointments/{id}/status', function (\Illuminate\Http\Request $request, $id) {
    $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
        'status' => ['required', \Illuminate\Validation\Rule::in(\App\Enums\AppointmentStatus::values())],
    ]);
    if ($validator->fails()) {
        return response()->json(['success' => false, 'message' => 'Invalid appointment status. Allowed: ' . implode(', ', \App\Enums\AppointmentStatus::values()) . '.'], 422);
    }

    $apt = \App\Models\Appointment::whereKey($id)->first();
    if ($apt) {
        $oldStatus = $apt->status;
        $apt->update([
            'status' => $request->input('status'),
            'report' => $request->input('report', $apt->report)
        ]);
        
        $createdVisitorId = null;
        if ($request->input('status') === 'Completed' && $oldStatus !== 'Completed') {
            $vis = \App\Models\Visitor::create([
                'resident_id' => null,
                'visitor_name' => $apt->client_name,
                'pin' => $apt->pin,
                'purpose' => 'Appointment: ' . $apt->type,
                'validity' => \Carbon\Carbon::parse($apt->date)->format('Y-m-d') . ' ' . $apt->time,
                'arrival_time' => \Carbon\Carbon::now()->setTimezone(config('app.timezone', 'Asia/Manila'))->format('h:i A'),
                'status' => 'Entered',
                'plate_number' => $request->input('plate_number', 'N/A'),
                'type' => 'Appointment',
                'visitor_address' => 'N/A',
                'guard_id' => auth()->user()?->guardAccount ? auth()->id() : null,
                'guard_name' => auth()->check() ? auth()->user()->name : 'Guard',
            ]);
            $createdVisitorId = $vis->id;
        } elseif ($request->input('status') === 'Completed') {
            $existingVis = \App\Models\Visitor::where('pin', $apt->pin)->first();
            $createdVisitorId = $existingVis?->id;
        }

        if ($request->input('status') === 'Scheduled' && $oldStatus !== 'Scheduled' && !empty($apt->email)) {
            try {
                $name = $apt->client_name;
                $date = \Carbon\Carbon::parse($apt->date)->format('F j, Y');
                $pin = $request->input('pin', rand(100000, 999999));
                $apt->update(['pin' => $pin]);
                \Illuminate\Support\Facades\Mail::send([], [], function ($message) use ($apt, $name, $date, $pin) {
                    $message->to($apt->email)
                        ->subject('🎉 Appointment Approved & Gate Access PIN — Althesa Subdivision')
                        ->html("
                            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 16px; background: #ffffff;'>
                                <div style='background: #059669; padding: 20px; border-radius: 12px; text-align: center;'>
                                    <h2 style='color: #ffffff; margin: 0;'>Althesa Subdivision</h2>
                                    <p style='color: #ecfdf5; margin: 4px 0 0 0; font-size: 13px;'>Appointment Approved</p>
                                </div>
                                <div style='padding: 20px 0;'>
                                    <p style='font-size: 16px; color: #0f172a;'>Hello <strong>{$name}</strong>,</p>
                                    <p style='color: #475569;'>Great news! Your appointment request for <strong>{$date}</strong> has been approved by the subdivision management office.</p>
                                    <div style='background: #ecfdf5; border: 2px dashed #059669; padding: 20px; border-radius: 12px; text-align: center; margin: 20px 0;'>
                                        <span style='font-size: 13px; color: #047857; text-transform: uppercase; font-weight: 700;'>Your Gate Entry Viewing PIN</span>
                                        <div style='font-size: 36px; font-weight: 800; color: #047857; letter-spacing: 6px; margin-top: 8px;'>{$pin}</div>
                                    </div>
                                    <p style='color: #475569;'>Please present this 6-digit PIN to the security guard at Gate 1 upon your arrival.</p>
                                </div>
                                <div style='border-top: 1px solid #e2e8f0; padding-top: 16px; font-size: 12px; color: #94a3b8; text-align: center;'>
                                    Althesa Subdivision Security & Management
                                </div>
                            </div>
                        ");
                });
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Failed to send approval email: ' . $e->getMessage());
            }
        } elseif ($request->input('status') === 'Cancelled' && $oldStatus !== 'Cancelled') {
            sendAppointmentCancellationEmail($apt, $request->input('reason', 'Schedule conflict / fully booked.'));
        }
    }
    return response()->json(['success' => true, 'visitor_id' => $createdVisitorId]);
});

// GIS API Route
Route::get('/api/lots', [\App\Http\Controllers\GisController::class, 'getLotsData']);

// Admin Routes
Route::prefix('admin')->middleware(['auth', 'role:Admin'])->group(function () {
    Route::get('/dashboard', function () {
        // 1. Open Incidents
        $openIncidentsCount = 0;
        if (\Illuminate\Support\Facades\Schema::hasTable('incidents')) {
            $openIncidentsCount = \App\Models\Incident::where('status', '!=', 'resolved')->count();
        }

        // 2. Appointments Today
        $appointmentsTodayCount = 0;
        if (\Illuminate\Support\Facades\Schema::hasTable('appointments')) {
            $appointmentsTodayCount = \Illuminate\Support\Facades\DB::table('appointments')
                ->whereDate('date', \Carbon\Carbon::today())
                ->count();
        }

        // 2b. Visitors Today
        $visitorsTodayCount = 0;
        if (\Illuminate\Support\Facades\Schema::hasTable('visitors')) {
            $today = \Carbon\Carbon::today();
            $visitorsTodayCount = \App\Models\Visitor::whereDate('created_at', $today)->count();
        }

        // 3. Total Residents
        $totalResidentsCount = 0;
        if (\Illuminate\Support\Facades\Schema::hasTable('users')) {
            $totalResidentsCount = \App\Models\User::role('Resident')->count();
        }

        // 4. Revenue This Month
        $currentMonth = \Carbon\Carbon::now()->month;
        $currentYear = \Carbon\Carbon::now()->year;
        
        $monthlyRevenue = \App\Models\Payment::whereMonth('created_at', $currentMonth)
            ->whereYear('created_at', $currentYear)
            ->sum('amount_paid');

        // 5. Monthly Sales Chart Data (Last 12 Months) with Source Breakdown
        $monthlySalesData = [];
        $monthlySalesLabels = [];
        $monthlySalesBySource = [
            'downpayment' => [],
            'financing' => [],
            'utility' => [],
            'counts' => [],
        ];
        $peakAmount = -1;
        $peakMonthLabel = '—';

        for ($i = 11; $i >= 0; $i--) {
            $monthDate = \Carbon\Carbon::now()->subMonths($i);
            $m = $monthDate->month;
            $y = $monthDate->year;
            $label = $monthDate->format('M');
            $monthlySalesLabels[] = $label;

            $monthPayments = \App\Models\Payment::whereMonth('created_at', $m)
                ->whereYear('created_at', $y)
                ->get(['amount_paid', 'utility_bill_id', 'downpayment_id', 'financing_record_id']);

            $dpSum = (float) $monthPayments->whereNotNull('downpayment_id')->sum('amount_paid');
            $finSum = (float) $monthPayments->whereNotNull('financing_record_id')->sum('amount_paid');
            $utilSum = (float) $monthPayments->whereNotNull('utility_bill_id')->sum('amount_paid');
            $totalSum = (float) $monthPayments->sum('amount_paid');

            $monthlySalesData[] = round($totalSum, 2);
            $monthlySalesBySource['downpayment'][] = round($dpSum, 2);
            $monthlySalesBySource['financing'][] = round($finSum, 2);
            $monthlySalesBySource['utility'][] = round($utilSum, 2);
            $monthlySalesBySource['counts'][] = $monthPayments->count();

            if ($totalSum > $peakAmount) {
                $peakAmount = $totalSum;
                $peakMonthLabel = $monthDate->format('M Y');
            }
        }

        $annualSalesTotal = array_sum($monthlySalesData);
        $lastMonthRevenue = count($monthlySalesData) >= 2 ? (float) $monthlySalesData[count($monthlySalesData) - 2] : 0.0;
        $momChange = $lastMonthRevenue > 0
            ? round((($monthlyRevenue - $lastMonthRevenue) / $lastMonthRevenue) * 100, 1)
            : null;
        $salesSummary = [
            'annual_total' => round($annualSalesTotal, 2),
            'monthly_avg' => round($annualSalesTotal / 12, 2),
            'this_month' => round((float) $monthlyRevenue, 2),
            'last_month' => round($lastMonthRevenue, 2),
            'mom_change' => $momChange,
            'peak_month' => $peakAmount > 0 ? $peakMonthLabel : '—',
            'peak_amount' => $peakAmount > 0 ? round($peakAmount, 2) : 0.0,
        ];

        // 5b. Recent Payers & Payment History (locates exact payment paid)
        $recentPayments = \App\Models\Payment::with([
            'utilityBill.user',
            'utilityBill.lot',
            'downpayment.reservation.buyerMasterList',
            'downpayment.reservation.lot',
            'financingRecord.buyerMasterList',
            'financingRecord.lot',
        ])
            ->orderByRaw('COALESCE(payment_date, created_at) DESC')
            ->take(15)
            ->get()
            ->map(function (\App\Models\Payment $p) {
                $payer = 'Walk-in / Resident';
                $category = 'other';
                $categoryLabel = 'Payment';
                $specificPayment = 'General Payment';
                $lotLabel = null;
                $targetUrl = '/admin/dashboard';

                if ($p->utilityBill) {
                    $ub = $p->utilityBill;
                    $payer = $ub->billed_to_name ?: ($ub->user?->name ?: 'Resident');
                    $isWater = strtolower((string) $ub->type) === 'water';
                    $category = $isWater ? 'water' : 'electricity';
                    $categoryLabel = $isWater ? 'Water' : 'Electricity';
                    $period = $ub->billing_period
                        ? \Carbon\Carbon::parse($ub->billing_period)->format('M Y')
                        : ($ub->created_at ? $ub->created_at->format('M Y') : '');
                    $specificPayment = ($isWater ? 'Water Bill' : 'Electricity Bill') . ($period ? " ({$period})" : '');
                    if ($ub->lot) {
                        $lotLabel = "Blk {$ub->lot->block} Lot {$ub->lot->lot_number}";
                    }
                    $targetUrl = $isWater ? '/admin/water' : '/admin/billing';
                } elseif ($p->downpayment) {
                    $dp = $p->downpayment;
                    $res = $dp->reservation;
                    $bml = $res?->buyerMasterList;
                    if ($bml) {
                        $payer = trim(implode(' ', array_filter([$bml->first_name, $bml->middle_name, $bml->last_name])));
                    } elseif ($res?->notes) {
                        $payer = $res->notes;
                    }
                    $category = 'downpayment';
                    $categoryLabel = 'Downpayment';
                    $specificPayment = 'Downpayment Installment';
                    if ($res?->lot) {
                        $lotLabel = "Blk {$res->lot->block} Lot {$res->lot->lot_number}";
                    }
                    $targetUrl = '/admin/downpayment-fee';
                } elseif ($p->financingRecord) {
                    $fin = $p->financingRecord;
                    $bml = $fin->buyerMasterList;
                    if ($bml) {
                        $payer = trim(implode(' ', array_filter([$bml->first_name, $bml->middle_name, $bml->last_name])));
                    }
                    $category = 'financing';
                    $categoryLabel = 'Financing';
                    $methodLabel = $fin->financing_method ? " ({$fin->financing_method})" : '';
                    $specificPayment = "Financing Amortization{$methodLabel}";
                    if ($fin->lot) {
                        $lotLabel = "Blk {$fin->lot->block} Lot {$fin->lot->lot_number}";
                    }
                    $targetUrl = '/admin/financing';
                }

                $paidDate = $p->payment_date ?: $p->created_at;

                return [
                    'id' => $p->id,
                    'payer' => $payer,
                    'category' => $category,
                    'category_label' => $categoryLabel,
                    'specific_payment' => $specificPayment,
                    'lot_label' => $lotLabel,
                    'target_url' => $targetUrl,
                    'amount' => (float) $p->amount_paid,
                    'method' => $p->method ?: 'Office Payment',
                    'trn' => $p->trn,
                    'paid_at' => $paidDate ? \Carbon\Carbon::parse($paidDate)->format('M d, Y · h:i A') : '—',
                    'paid_ago' => $paidDate ? \Carbon\Carbon::parse($paidDate)->diffForHumans() : '',
                ];
            })
            ->values()
            ->all();

        // 6. Payment Status (Utility Bills)
        $billsPaid = \Illuminate\Support\Facades\DB::table('utility_bills')->where('status', 'paid')->count();
        $billsPending = \Illuminate\Support\Facades\DB::table('utility_bills')->where('status', 'pending')->count();
        $billsOverdue = \Illuminate\Support\Facades\DB::table('utility_bills')->where('status', 'overdue')->count();
        $totalBills = $billsPaid + $billsPending + $billsOverdue;
        $collectionPercent = $totalBills > 0 ? round(($billsPaid / $totalBills) * 100) : 0;

        // 7. Notifications
        $notifications = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('incidents')) {
             $incidents = \App\Models\Incident::orderByDesc('created_at')->take(3)->get()->map(function($i) {
                  return [
                      'type' => 'incident',
                      'title' => 'New Incident Submitted',
                      'desc' => $i->title . ' - ' . \Illuminate\Support\Str::limit($i->description, 30),
                      'timestamp' => $i->created_at,
                      'time' => $i->created_at->diffForHumans(),
                      'color' => 'var(--danger)',
                  ];
             });
             $notifications = $notifications->merge($incidents);
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('appointments')) {
             $appointments = \Illuminate\Support\Facades\DB::table('appointments')->orderByDesc('created_at')->take(3)->get()->map(function($a) {
                  return [
                      'type' => 'appointment',
                      'title' => 'New Appointment Booked',
                      'desc' => \Illuminate\Support\Str::limit($a->type ?? 'No purpose specified', 30),
                      'timestamp' => \Carbon\Carbon::parse($a->created_at),
                      'time' => \Carbon\Carbon::parse($a->created_at)->diffForHumans(),
                      'color' => 'var(--accent)',
                  ];
             });
             $notifications = $notifications->merge($appointments);
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('visitors')) {
             $visitors = \Illuminate\Support\Facades\DB::table('visitors')->orderByDesc('created_at')->take(3)->get()->map(function($v) {
                  return [
                      'type' => 'visitor',
                      'title' => 'New Visitor Request',
                      'desc' => \Illuminate\Support\Str::limit($v->purpose ?? 'No purpose specified', 30),
                      'timestamp' => \Carbon\Carbon::parse($v->created_at),
                      'time' => \Carbon\Carbon::parse($v->created_at)->diffForHumans(),
                      'color' => 'var(--success)',
                  ];
             });
             $notifications = $notifications->merge($visitors);
        }
        $notifications = $notifications->sortByDesc('timestamp')->take(5);

        // 8. Today's Appointments List
        $todaysAppointmentsList = \App\Models\Appointment::query()->whereDate('date', \Carbon\Carbon::today())
            ->orderBy('time')
            ->get();

        // 9. Full Dataset for Dashboard Interactive Calendars
        $dashboardIncidents = getIncidents();
        $dashboardAppointments = getAppointments();

        // 10. Utility Consumption & Billed Revenue Analytics (Electricity & Water)
        $utilityMonthsLabels = [];
        $elecUsageSeries = [];
        $elecAmountSeries = [];
        $waterUsageSeries = [];
        $waterAmountSeries = [];

        $allUtilityBills = \Illuminate\Support\Facades\Schema::hasTable('utility_bills')
            ? (\Illuminate\Support\Facades\Schema::hasTable('payments')
                ? \App\Models\UtilityBill::withSum('payments', 'amount_paid')->get()
                : \App\Models\UtilityBill::all())
            : collect();

        for ($i = 11; $i >= 0; $i--) {
            $monthDate = \Carbon\Carbon::now()->subMonths($i);
            $mKey = $monthDate->format('Y-m');
            $utilityMonthsLabels[] = $monthDate->format('M');

            $mElecBills = $allUtilityBills->where('type', 'electricity')->filter(function ($b) use ($mKey) {
                $raw = $b->billing_period ?: $b->created_at;
                return $raw && \Carbon\Carbon::parse($raw)->format('Y-m') === $mKey;
            });
            $elecUsageSeries[] = round((float) $mElecBills->sum('usage_value'), 2);
            $elecAmountSeries[] = round((float) $mElecBills->sum('amount'), 2);

            $mWaterBills = $allUtilityBills->where('type', 'water')->filter(function ($b) use ($mKey) {
                $raw = $b->billing_period ?: $b->created_at;
                return $raw && \Carbon\Carbon::parse($raw)->format('Y-m') === $mKey;
            });
            $waterUsageSeries[] = round((float) $mWaterBills->sum('usage_value'), 2);
            $waterAmountSeries[] = round((float) $mWaterBills->sum('amount'), 2);
        }

        $elecBillsAll = $allUtilityBills->where('type', 'electricity');
        $waterBillsAll = $allUtilityBills->where('type', 'water');

        $curMonthKey = \Carbon\Carbon::now()->format('Y-m');
        $curElecBills = $elecBillsAll->filter(function ($b) use ($curMonthKey) {
            $raw = $b->billing_period ?: $b->created_at;
            return $raw && \Carbon\Carbon::parse($raw)->format('Y-m') === $curMonthKey;
        });
        $curWaterBills = $waterBillsAll->filter(function ($b) use ($curMonthKey) {
            $raw = $b->billing_period ?: $b->created_at;
            return $raw && \Carbon\Carbon::parse($raw)->format('Y-m') === $curMonthKey;
        });

        $elecRate = (float) (\App\Models\Setting::find('elec_rate')?->value ?? 13);
        $waterRate = (float) (\App\Models\Setting::find('water_rate')?->value ?? 15);

        $sumUtilityPaid = function ($bills): float {
            return (float) $bills->sum(function ($bill) {
                $paid = (float) ($bill->payments_sum_amount_paid ?? 0);
                if ($paid <= 0 && strtolower((string) $bill->status) === 'paid') {
                    return (float) $bill->amount;
                }
                return $paid;
            });
        };

        $elecSummary = [
            'rate' => $elecRate,
            'total_usage' => (float) $elecBillsAll->sum('usage_value'),
            'total_billed' => (float) $elecBillsAll->sum('amount'),
            'total_paid' => $sumUtilityPaid($elecBillsAll),
            'current_usage' => (float) $curElecBills->sum('usage_value'),
            'current_billed' => (float) $curElecBills->sum('amount'),
            'paid_count' => $elecBillsAll->where('status', 'paid')->count(),
            'pending_count' => $elecBillsAll->whereIn('status', ['unpaid', 'pending', 'overdue'])->count(),
        ];

        $waterSummary = [
            'rate' => $waterRate,
            'total_usage' => (float) $waterBillsAll->sum('usage_value'),
            'total_billed' => (float) $waterBillsAll->sum('amount'),
            'total_paid' => $sumUtilityPaid($waterBillsAll),
            'current_usage' => (float) $curWaterBills->sum('usage_value'),
            'current_billed' => (float) $curWaterBills->sum('amount'),
            'paid_count' => $waterBillsAll->where('status', 'paid')->count(),
            'pending_count' => $waterBillsAll->whereIn('status', ['unpaid', 'pending', 'overdue'])->count(),
        ];

        \App\Models\Reservation::cancelExpiredUnpaid();
        $reservationItems = collect(getReservationFees());
        $resActiveItems = $reservationItems->whereIn('status', ['Reserved', 'Pending']);
        $resCancelledItems = $reservationItems->where('status', 'Cancelled');
        $resConvertedCount = $resActiveItems->where('has_downpayment', true)->count();
        $resCollected = (float) $reservationItems->where('status', '!=', 'Cancelled')->sum('amount');
        $reservationStatusSummary = [
            'active' => $resActiveItems->count(),
            'cancelled' => $resCancelledItems->count(),
            'total_count' => $reservationItems->count(),
            'converted_count' => $resConvertedCount,
            'total_collected' => round($resCollected, 2),
        ];

        $downpaymentItems = collect(getDownpaymentFees());
        $dpTotalAmount = (float) $downpaymentItems->sum('total_dp');
        $dpTotalCollected = (float) $downpaymentItems->sum('paid_amount');
        $dpTotalBalance = max(0, $dpTotalAmount - $dpTotalCollected);
        $dpCollectionRate = $dpTotalAmount > 0 ? round(($dpTotalCollected / $dpTotalAmount) * 100, 1) : 0;
        $downpaymentStatusSummary = [
            'fully_paid' => $downpaymentItems->where('status', 'Fully Paid')->count(),
            'on_schedule' => $downpaymentItems->filter(fn($dp) => ($dp['status'] ?? '') !== 'Fully Paid' && (int) ($dp['missed_months'] ?? 0) === 0)->count(),
            'overdue' => $downpaymentItems->filter(fn($dp) => ($dp['status'] ?? '') !== 'Fully Paid' && (int) ($dp['missed_months'] ?? 0) > 0)->count(),
            'total_count' => $downpaymentItems->count(),
            'fully_paid_count' => $downpaymentItems->where('status', 'Fully Paid')->count(),
            'total_amount' => round($dpTotalAmount, 2),
            'total_collected' => round($dpTotalCollected, 2),
            'total_balance' => round($dpTotalBalance, 2),
            'collection_rate' => $dpCollectionRate,
        ];

        $financeLinked = \App\Models\FinancingRecord::withActiveDownpayment();
        $financeRecordsAll = (clone $financeLinked)->get(['status', 'total_amt_due', 'amount_paid', 'balance', 'financing_method']);
        $finTotalDue = (float) $financeRecordsAll->sum('total_amt_due');
        $finTotalPaid = (float) $financeRecordsAll->sum('amount_paid');
        $finTotalBalance = (float) $financeRecordsAll->sum('balance');
        $finCollectionRate = $finTotalDue > 0 ? round(($finTotalPaid / $finTotalDue) * 100, 1) : 0;
        $financeStatusSummary = [
            'pending' => $financeRecordsAll->where('status', 'Pending')->count(),
            'processing' => $financeRecordsAll->where('status', 'Processing')->count(),
            'released' => $financeRecordsAll->where('status', 'Released')->count(),
            'cleared' => $financeRecordsAll->where('status', 'Cleared')->count(),
            'total_count' => $financeRecordsAll->count(),
            'total_due' => round($finTotalDue, 2),
            'total_paid' => round($finTotalPaid, 2),
            'total_balance' => round($finTotalBalance, 2),
            'collection_rate' => $finCollectionRate,
        ];

        return view('admin.dashboard', compact(
            'openIncidentsCount', 
            'appointmentsTodayCount', 
            'visitorsTodayCount',
            'totalResidentsCount', 
            'monthlyRevenue',
            'monthlySalesLabels',
            'monthlySalesData',
            'monthlySalesBySource',
            'salesSummary',
            'recentPayments',
            'billsPaid',
            'billsPending',
            'billsOverdue',
            'totalBills',
            'collectionPercent',
            'todaysAppointmentsList',
            'notifications',
            'dashboardIncidents',
            'dashboardAppointments',
            'utilityMonthsLabels',
            'elecUsageSeries',
            'elecAmountSeries',
            'waterUsageSeries',
            'waterAmountSeries',
            'elecSummary',
            'waterSummary',
            'reservationStatusSummary',
            'downpaymentStatusSummary',
            'financeStatusSummary'
        ));
    });

    // Master List System
    Route::get('/buyer-master-list/report/pdf', [\App\Http\Controllers\Admin\BuyerMasterListController::class, 'reportPdf'])->name('admin.buyer-master-list.report.pdf');
    Route::resource('buyer-master-list', \App\Http\Controllers\Admin\BuyerMasterListController::class);
    Route::post('buyer-master-list/{id}/generate-account', [\App\Http\Controllers\Admin\BuyerMasterListController::class, 'generateAccount'])->name('buyer.generate-account');
    Route::post('buyer-master-list/{id}/restore', [\App\Http\Controllers\Admin\BuyerMasterListController::class, 'restore'])->name('buyer.restore');
    Route::get('/buyer-master-list/{id}/export-msvs', [\App\Http\Controllers\Admin\BuyerMasterListController::class, 'exportMsvs'])->name('admin.buyer.export.msvs');
    Route::get('/buyer-master-list/{id}/export-bvs', [\App\Http\Controllers\Admin\BuyerMasterListController::class, 'exportBvs'])->name('admin.buyer.export.bvs');
    Route::get('/buyer-master-list/{id}/export-housing-loan', [\App\Http\Controllers\Admin\BuyerMasterListController::class, 'exportHousingLoan'])->name('admin.buyer.export.housing_loan');
    Route::get('/buyer-master-list/{id}/export-buyer-conformity', [\App\Http\Controllers\Admin\BuyerMasterListController::class, 'exportBuyerConformity'])->name('admin.buyer.export.buyer_conformity');

    // User Management System
    Route::get('/users', function () {
        $users = \App\Models\User::with(['lots', 'buyerMasterList.lot', 'guardAccount'])->get()->map(function (\App\Models\User $u) {
            $role = $u->role ?: 'Resident';
            $lot = $u->lots->first() ?? $u->buyerMasterList?->lot;
            $guard = $u->guardAccount;
            $scheduleDays = $guard ? ($guard->schedule_days ?? []) : [];
            $shiftType = $guard->shift_type ?? 'day';
            $shiftStart = $guard->shift_start ?? '06:00:00';
            $shiftEnd = $guard->shift_end ?? '18:00:00';
            $activeDutyShift = $guard ? $guard->getActiveDutyShift() : null;
            $isOnDuty = $activeDutyShift !== null;
            $activeShiftLabel = $activeDutyShift ? ucfirst($activeDutyShift['shift']) . ' Shift' : null;

            $meta = '';
            if ($u->lots->isNotEmpty()) {
                $meta = $u->lots->map(fn($l) => 'Block ' . $l->block . ', Lot ' . $l->lot_number)->implode(' | ');
            } elseif ($lot) {
                $meta = 'Block ' . $lot->block . ', Lot ' . $lot->lot_number;
            } elseif ($role === 'Security Guard') {
                $meta = $guard ? $guard->formatted_schedule : 'No Schedule Set';
            }

            return [
                'id' => 'USR-' . $u->id,
                'db_id' => $u->id,
                'name' => $u->name,
                'first_name' => $u->first_name,
                'middle_name' => $u->middle_name,
                'last_name' => $u->last_name,
                'email' => $u->email,
                'role' => $role,
                'status' => $u->status ?? 'Active',
                'joined' => $u->created_at->format('Y-m-d'),
                'contact_number' => $u->contact_number,
                'block' => $lot ? $lot->block : '',
                'lot' => $lot ? $lot->lot_number : '',
                'lots' => $u->lots->map(fn($l) => [
                    'id' => $l->id,
                    'block' => $l->block,
                    'lot_number' => $l->lot_number,
                ])->toArray(),
                'meta' => $meta,
                'schedule_days' => $scheduleDays,
                'shift_type' => $shiftType,
                'shift_start' => $shiftStart ? substr($shiftStart, 0, 5) : '06:00',
                'shift_end' => $shiftEnd ? substr($shiftEnd, 0, 5) : '18:00',
                'is_on_duty' => $isOnDuty,
                'active_shift_label' => $activeShiftLabel,
            ];
        })->toArray();
        return view('admin.users.index', ['users' => $users]);
    });
    Route::get('/users/report/pdf', function (\Illuminate\Http\Request $request) {
        $role = $request->input('role', 'all');
        $status = $request->input('status', 'all');
        $sort = $request->input('sort', 'name_asc');
        $download = $request->boolean('download');

        $query = \App\Models\User::with(['lots', 'buyerMasterList.lot', 'guardAccount']);

        if ($status === 'Active') {
            $query->where(function ($q) {
                $q->where('status', 'Active')->orWhereNull('status');
            });
        } elseif ($status === 'Archived') {
            $query->where('status', 'Archived');
        }

        if ($role !== 'all' && filled($role)) {
            $query->role($role);
        }

        $allRaw = $query->get();

        $allRaw = match ($sort) {
            'name_desc' => $allRaw->sortByDesc('name', SORT_NATURAL | SORT_FLAG_CASE),
            'date_asc' => $allRaw->sortBy(fn($u) => $u->created_at?->timestamp ?? 0),
            'date_desc' => $allRaw->sortByDesc(fn($u) => $u->created_at?->timestamp ?? 0),
            'id_asc' => $allRaw->sortBy('id', SORT_NATURAL),
            'id_desc' => $allRaw->sortByDesc('id', SORT_NATURAL),
            default => $allRaw->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE),
        };

        $sortLabels = [
            'name_asc' => 'Alphabetical (Name A-Z)',
            'name_desc' => 'Alphabetical (Name Z-A)',
            'date_asc' => 'Date Joined (Earliest to Latest)',
            'date_desc' => 'Date Joined (Latest to Earliest)',
            'id_asc' => 'User ID (Ascending)',
            'id_desc' => 'User ID (Descending)',
        ];
        $sortLabel = $sortLabels[$sort] ?? 'Alphabetical (Name A-Z)';

        $users = $allRaw->map(function (\App\Models\User $u) {
            $role = $u->role ?: 'Resident';
            $lot = $u->lots->first() ?? $u->buyerMasterList?->lot;
            $guard = $u->guardAccount;

            $meta = '';
            if ($u->lots->isNotEmpty()) {
                $meta = $u->lots->map(fn($l) => 'Blk ' . $l->block . ', Lot ' . $l->lot_number)->implode(' | ');
            } elseif ($lot) {
                $meta = 'Blk ' . $lot->block . ', Lot ' . $lot->lot_number;
            } elseif ($role === 'Security Guard') {
                $meta = $guard ? $guard->formatted_schedule : 'No Schedule';
            }

            return [
                'id' => 'USR-' . $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $role,
                'status' => $u->status ?? 'Active',
                'contact_number' => $u->contact_number ?: 'N/A',
                'meta' => $meta ?: '—',
                'joined' => $u->created_at ? $u->created_at->format('M d, Y') : '—',
            ];
        })->values()->toArray();

        $usersColl = collect($users);
        $stats = [
            'total' => $usersColl->count(),
            'residents' => $usersColl->where('role', 'Resident')->count(),
            'guards' => $usersColl->where('role', 'Security Guard')->count(),
            'finance' => $usersColl->where('role', 'Finance Officer')->count(),
            'admins' => $usersColl->where('role', 'Admin')->count(),
            'buyers' => $usersColl->where('role', 'Buyer')->count(),
            'active' => $usersColl->where('status', 'Active')->count(),
            'archived' => $usersColl->where('status', 'Archived')->count(),
        ];

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'landscape');
        $pdf->loadView('admin.users.report_pdf', [
            'users' => $users,
            'stats' => $stats,
            'role' => $role,
            'status' => $status,
            'sort' => $sort,
            'sortLabel' => $sortLabel,
            'generatedAt' => now()->format('F d, Y - h:i A'),
            'refNo' => 'REP-USR-' . date('Ymd-His'),
        ]);

        $fileName = 'User_Management_Report_' . date('Y-m-d') . '.pdf';
        return $download ? $pdf->download($fileName) : $pdf->stream($fileName);
    })->name('admin.users.report.pdf');
    Route::post('/users/import', [\App\Http\Controllers\Admin\UserImportController::class, 'import']);
    Route::get('/users/import/template', [\App\Http\Controllers\Admin\UserImportController::class, 'downloadTemplate']);
    Route::post('/users', function (\Illuminate\Http\Request $request) {
        $normalizedContact = preg_replace('/[\s\-().]/', '', (string) $request->input('contact_number'));
        $request->merge([
            'contact_number' => $normalizedContact,
            'email' => trim((string) $request->input('email')),
            'middle_name' => trim((string) $request->input('middle_name')),
        ]);

        $validated = $request->validate([
            'first_name' => 'required_without:name|nullable|string|max:255',
            'middle_name' => 'required_with:first_name|string|max:255',
            'last_name' => 'required_without:name|nullable|string|max:255',
            'name' => 'required_without:first_name|nullable|string|max:255',
            'email' => ['required', 'email:rfc,dns', \Illuminate\Validation\Rule::unique('users', 'email')->whereNull('deleted_at'), function (string $attribute, mixed $value, \Closure $fail) {
                $domain = substr(strrchr(strtolower((string) $value), '@') ?: '', 1);
                if ($domain === '' || (!checkdnsrr($domain, 'MX') && !checkdnsrr($domain, 'A'))) {
                    $fail('That email domain does not appear to accept mail. Please use a real, active email address.');
                }
            }],
            'contact_number' => ['required', 'regex:/^(09\d{9}|\+639\d{9}|639\d{9})$/'],
            'role' => 'required|string',
            'status' => 'required|string',
            'password' => 'required|string|min:6',
            'block' => 'required_if:role,Resident|integer',
            'lot' => 'required_if:role,Resident|integer',
        ], [
            'middle_name.required_with' => 'Middle Name is mandatory (initial or name).',
            'middle_name.required' => 'Middle Name is mandatory (initial or name).',
            'email.required' => 'Email Address is required.',
            'email.email' => 'Please enter a real email address on a domain that can receive mail (Gmail, Outlook, company mail, etc.).',
            'contact_number.required' => 'Contact / Mobile Number is required.',
            'contact_number.regex' => 'Use a Philippine mobile number: 09XXXXXXXXX or +639XXXXXXXXX.',
        ]);

        $userAttributes = [
            'email' => $validated['email'],
            'contact_number' => $validated['contact_number'] ?? null,
            'password' => \Illuminate\Support\Facades\Hash::make($validated['password']),
            'must_change_password' => true,
        ];
        if (! empty($validated['first_name'])) {
            $userAttributes['first_name'] = $validated['first_name'];
            $userAttributes['middle_name'] = trim((string) ($validated['middle_name'] ?? '')) ?: null;
            $userAttributes['last_name'] = $validated['last_name'] ?? null;
        } else {
            $userAttributes['name'] = $validated['name'];
        }
        $user = \App\Models\User::create($userAttributes);
        $user->assignRole($validated['role']);

        if (($validated['role'] ?? '') === 'Resident' && ! empty($validated['block']) && ! empty($validated['lot'])) {
            $lot = \App\Models\Lot::firstOrCreate([
                'block' => (string) $validated['block'],
                'lot_number' => (string) $validated['lot'],
            ]);
            $user->lots()->attach($lot->id);
            $lot->update(['status' => 'Occupied']);
        }

        if (($validated['role'] ?? '') === 'Security Guard') {
            $days = $request->input('schedule_days');
            if (is_string($days)) {
                $days = json_decode($days, true);
            }
            $user->guardAccount()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'schedule_days' => is_array($days) ? $days : [],
                    'shift_type' => $request->input('shift_type', 'day'),
                    'shift_start' => $request->input('shift_start', '06:00:00'),
                    'shift_end' => $request->input('shift_end', '18:00:00'),
                ]
            );
        }

        try {
            \Illuminate\Support\Facades\Mail::to($validated['email'])->send(
                new \App\Mail\NewUserCredentialsMail($user, $validated['password'], $validated['role'])
            );
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to send email to new user: ' . $e->getMessage());
        }

        return response()->json(['success' => true]);
    });
    Route::put('/users/{id}', function (\Illuminate\Http\Request $request, $id) {
        $user = \App\Models\User::find($id);
        if ($user) {
            if ($user->status === 'Archived') {
                return response()->json(['success' => false, 'message' => 'Archived users cannot be edited.'], 403);
            }

            $normalizedContact = preg_replace('/[\s\-().]/', '', (string) $request->input('contact_number'));
            $request->merge([
                'contact_number' => $normalizedContact,
                'email' => trim((string) $request->input('email', $user->email)),
                'middle_name' => trim((string) $request->input('middle_name', $user->middle_name)),
            ]);

            $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
                'first_name' => 'required_without:name|nullable|string|max:255',
                'middle_name' => 'required_with:first_name|string|max:255',
                'last_name' => 'required_without:name|nullable|string|max:255',
                'name' => 'required_without:first_name|nullable|string|max:255',
                'email' => ['required', 'email:rfc,dns', \Illuminate\Validation\Rule::unique('users', 'email')->whereNull('deleted_at')->ignore($user->id), function (string $attribute, mixed $value, \Closure $fail) {
                    $domain = substr(strrchr(strtolower((string) $value), '@') ?: '', 1);
                    if ($domain === '' || (!checkdnsrr($domain, 'MX') && !checkdnsrr($domain, 'A'))) {
                        $fail('That email domain does not appear to accept mail. Please use a real, active email address.');
                    }
                }],
                'contact_number' => ['required', 'regex:/^(09\d{9}|\+639\d{9}|639\d{9})$/'],
                'block' => 'nullable|integer',
                'lot' => 'nullable|integer',
            ], [
                'middle_name.required_with' => 'Middle Name is mandatory (initial or name).',
                'middle_name.required' => 'Middle Name is mandatory (initial or name).',
                'email.required' => 'Email Address is required.',
                'email.email' => 'Please enter a real email address on a domain that can receive mail (Gmail, Outlook, company mail, etc.).',
                'contact_number.required' => 'Contact / Mobile Number is required.',
                'contact_number.regex' => 'Use a Philippine mobile number: 09XXXXXXXXX or +639XXXXXXXXX.',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                    'errors' => $validator->errors(),
                ], 422);
            }

            $validated = $validator->validated();
            if (! empty($validated['first_name'])) {
                $user->first_name = $validated['first_name'];
                $user->middle_name = trim((string) ($validated['middle_name'] ?? '')) ?: null;
                $user->last_name = $validated['last_name'] ?? null;
            } else {
                $user->name = $validated['name'];
            }
            $user->email = $validated['email'];
            $user->contact_number = $validated['contact_number'];
            $user->save();

            if ($request->has('role')) {
                $reason = $user->refusalForRoleChange((string) $request->input('role'));
                if ($reason) {
                    return response()->json(['success' => false, 'message' => $reason], 422);
                }
                $user->syncRoles([$request->input('role')]);
            }
            $roleName = $request->input('role') ?: $user->role;
            if ($roleName === 'Resident') {
                if ($request->has('lots_payload')) {
                    $lotData = $request->input('lots_payload');
                    if (is_string($lotData)) {
                        $lotData = json_decode($lotData, true);
                    }
                    if (is_array($lotData)) {
                        $lotIds = [];
                        foreach ($lotData as $item) {
                            if (!empty($item['block']) && !empty($item['lot'])) {
                                $l = \App\Models\Lot::firstOrCreate([
                                    'block' => (string) $item['block'],
                                    'lot_number' => (string) $item['lot'],
                                ]);
                                $l->update(['status' => 'Occupied']);
                                $lotIds[] = $l->id;
                            } elseif (!empty($item['id'])) {
                                $lotIds[] = $item['id'];
                            }
                        }
                        if (!empty($lotIds)) {
                            $user->lots()->sync(array_unique($lotIds));
                        }
                    }
                } elseif ($request->has('block') && $request->has('lot')) {
                    if (!empty($request->input('block')) && !empty($request->input('lot'))) {
                        $lot = \App\Models\Lot::firstOrCreate([
                            'block' => (string) $request->input('block'),
                            'lot_number' => (string) $request->input('lot'),
                        ]);
                        $lot->update(['status' => 'Occupied']);
                        $user->lots()->sync([$lot->id]);
                    }
                } elseif ($user->lots()->count() === 0 && $user->buyerMasterList?->lot_id) {
                    $buyerLot = \App\Models\Lot::find($user->buyerMasterList->lot_id);
                    if ($buyerLot) {
                        $buyerLot->update(['status' => 'Occupied']);
                        $user->lots()->syncWithoutDetaching([$buyerLot->id]);
                    }
                }
            }
            if ($roleName === 'Security Guard') {
                $days = $request->input('schedule_days');
                if (is_string($days)) {
                    $days = json_decode($days, true);
                }
                if ($days !== null || $request->has('shift_type')) {
                    $user->guardAccount()->updateOrCreate(
                        ['user_id' => $user->id],
                        [
                            'schedule_days' => is_array($days) ? $days : ($user->guardAccount?->schedule_days ?? []),
                            'shift_type' => $request->input('shift_type', $user->guardAccount?->shift_type ?? 'day'),
                            'shift_start' => $request->input('shift_start', $user->guardAccount?->shift_start ?? '06:00:00'),
                            'shift_end' => $request->input('shift_end', $user->guardAccount?->shift_end ?? '18:00:00'),
                        ]
                    );
                }
            }
            return response()->json(['success' => true]);
        }
        return response()->json(['success' => false], 404);
    });
    Route::put('/users/{id}/archive', function ($id) {
        $user = \App\Models\User::find($id);
        if ($user) {
            foreach ($user->lots as $lot) {
                $lot->update(['status' => 'Vacant House']);
            }
            $user->update(['status' => 'Archived']);
            return response()->json(['success' => true]);
        }
        return response()->json(['success' => false], 404);
    });
    Route::put('/users/{id}/restore', function ($id) {
        $user = \App\Models\User::find($id);
        if ($user) {
            foreach ($user->lots as $lot) {
                $lot->update(['status' => 'Occupied']);
            }
            $user->update(['status' => 'Active']);
            return response()->json(['success' => true]);
        }
        return response()->json(['success' => false], 404);
    });
    Route::post('/users/{id}/convert-to-resident', function (\Illuminate\Http\Request $request, $id) {
        $user = \App\Models\User::with(['buyerMasterList.lot', 'lots'])->find($id);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found.'], 404);
        }
        if ($user->status === 'Archived') {
            return response()->json(['success' => false, 'message' => 'Archived users cannot be converted.'], 403);
        }
        if (! $user->hasRole('Buyer')) {
            return response()->json(['success' => false, 'message' => 'Only Buyer accounts can be converted to Resident.'], 422);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $request) {
            $user->syncRoles(['Resident']);

            $lot = null;
            if ($request->filled('block') && $request->filled('lot')) {
                $lot = \App\Models\Lot::firstOrCreate([
                    'block' => (string) $request->input('block'),
                    'lot_number' => (string) $request->input('lot'),
                ]);
            } elseif ($user->buyerMasterList?->lot_id) {
                $lot = \App\Models\Lot::find($user->buyerMasterList->lot_id);
            }

            if ($lot) {
                $lot->update(['status' => 'Occupied']);
                $user->lots()->syncWithoutDetaching([$lot->id]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Buyer converted to Resident. Buyer records remain preserved.',
        ]);
    });
    Route::get('/residents', function () {
        return redirect('/admin/users');
    });
    Route::get('/billing/report/pdf', function (\Illuminate\Http\Request $request) {
        $cycle = $request->input('cycle');
        $status = strtolower($request->input('status', 'all'));
        $sort = $request->input('sort', 'name_asc');
        $download = $request->boolean('download');

        $bills = collect(getElectricalBills($cycle, false));

        if ($status !== 'all') {
            $bills = $bills->filter(function ($b) use ($status) {
                return strtolower($b['status'] ?? '') === $status;
            });
        }

        $sorted = match ($sort) {
            'name_desc' => $bills->sortByDesc('resident', SORT_NATURAL | SORT_FLAG_CASE),
            'amount_desc' => $bills->sortByDesc(fn($b) => (float)($b['amount'] ?? 0)),
            'amount_asc' => $bills->sortBy(fn($b) => (float)($b['amount'] ?? 0)),
            'usage_desc' => $bills->sortByDesc(fn($b) => (float)($b['usage_kwh'] ?? 0)),
            'usage_asc' => $bills->sortBy(fn($b) => (float)($b['usage_kwh'] ?? 0)),
            'due_asc' => $bills->sortBy(fn($b) => strtotime($b['due'] ?? 0)),
            'due_desc' => $bills->sortByDesc(fn($b) => strtotime($b['due'] ?? 0)),
            default => $bills->sortBy('resident', SORT_NATURAL | SORT_FLAG_CASE),
        };

        $billsArr = $sorted->values()->toArray();

        $totalBilled = collect($billsArr)->sum('amount');
        $totalCollected = collect($billsArr)->sum('total_paid');
        $colRate = $totalBilled > 0 ? round(($totalCollected / $totalBilled) * 100, 1) : 0;

        $stats = [
            'total' => count($billsArr),
            'total_billed' => $totalBilled,
            'total_collected' => $totalCollected,
            'total_usage' => collect($billsArr)->sum('usage_kwh'),
            'collection_rate' => $colRate,
        ];

        $validCycles = getValidBillingCycles('electricity');
        $cycleObj = collect($validCycles)->firstWhere('cycle', $cycle) ?? collect($validCycles)->first();
        $cycleLabel = $cycleObj['label'] ?? ($cycle ?: 'Current Active Cycle');

        $sortLabels = [
            'name_asc' => 'Alphabetical (Resident A-Z)',
            'name_desc' => 'Alphabetical (Resident Z-A)',
            'amount_desc' => 'Billed Amount (Highest First)',
            'amount_asc' => 'Billed Amount (Lowest First)',
            'usage_desc' => 'Electricity Consumption (Highest First)',
            'usage_asc' => 'Electricity Consumption (Lowest First)',
            'due_asc' => 'Due Date (Earliest to Latest)',
            'due_desc' => 'Due Date (Latest to Earliest)',
        ];
        $sortLabel = $sortLabels[$sort] ?? 'Alphabetical (Resident A-Z)';

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'landscape');
        $pdf->loadView('admin.billing.report_pdf', [
            'bills' => $billsArr,
            'stats' => $stats,
            'status' => $status,
            'cycle' => $cycle,
            'cycleLabel' => $cycleLabel,
            'sort' => $sort,
            'sortLabel' => $sortLabel,
            'generatedAt' => now()->format('F d, Y - h:i A'),
            'refNo' => 'REP-ELC-' . date('Ymd-His'),
        ]);

        $fileName = 'Electricity_Billing_Report_' . date('Y-m-d') . '.pdf';
        return $download ? $pdf->download($fileName) : $pdf->stream($fileName);
    })->name('admin.billing.report.pdf');

    $dispatchPendingUtilityDueSms = static function () {
        $hasPending = \App\Models\UtilityBill::query()
            ->whereIn('status', ['unpaid', 'partially_paid'])
            ->whereNotNull('due_date')
            ->whereRaw('(COALESCE(amount, 0) + COALESCE(previous_balance, 0)) > 0')
            ->whereNotExists(function ($sub) {
                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('utility_bills as newer_bills')
                    ->whereColumn('newer_bills.lot_id', 'utility_bills.lot_id')
                    ->whereColumn('newer_bills.type', 'utility_bills.type')
                    ->whereNull('newer_bills.deleted_at')
                    ->whereRaw('COALESCE(newer_bills.billing_period, newer_bills.created_at) > COALESCE(utility_bills.billing_period, utility_bills.created_at)');
            })
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNull('reminder_5d_sent_at')
                        ->whereDate('due_date', now()->addDays(5)->toDateString());
                })->orWhere(function ($sub) {
                    $sub->whereNull('overdue_reminder_sent_at')
                        ->whereDate('due_date', now()->subDays(1)->toDateString());
                });
            })
            ->exists();

        if ($hasPending && \Illuminate\Support\Facades\Cache::add('utility_due_sms_dispatch_lock', true, now()->addMinutes(5))) {
            dispatch(function () {
                try {
                    \Illuminate\Support\Facades\Artisan::call('sms:utility-due');
                } finally {
                    \Illuminate\Support\Facades\Cache::forget('utility_due_sms_dispatch_lock');
                }
            })->afterResponse();
        }
    };

    Route::get('/billing', function () use ($dispatchPendingUtilityDueSms) {
        $dispatchPendingUtilityDueSms();
        $bills = getElectricalBills(request('cycle'), false);
        $lots = getLotStatus();
        $validCycles = getValidBillingCycles('electricity');

        // Consistent Simulated Statistical Data for Graphing (Reliable)
        $yearly_stats = calculateBillingStats('electricity');

        return view('admin.billing.index', [
            'bills' => $bills,
            'lots' => $lots,
            'stats' => $yearly_stats,
            'validCycles' => $validCycles,
            'pendingBankTransfers' => \App\Http\Controllers\BankTransferReceiptController::pendingForCategory('electricity'),
        ]);
    });

    Route::get('/water/report/pdf', function (\Illuminate\Http\Request $request) {
        $cycle = $request->input('cycle');
        $status = strtolower($request->input('status', 'all'));
        $sort = $request->input('sort', 'name_asc');
        $download = $request->boolean('download');

        $bills = collect(getWaterBills($cycle, false));

        if ($status !== 'all') {
            $bills = $bills->filter(function ($b) use ($status) {
                return strtolower($b['status'] ?? '') === $status;
            });
        }

        $sorted = match ($sort) {
            'name_desc' => $bills->sortByDesc('resident', SORT_NATURAL | SORT_FLAG_CASE),
            'amount_desc' => $bills->sortByDesc(fn($b) => (float)($b['amount'] ?? 0)),
            'amount_asc' => $bills->sortBy(fn($b) => (float)($b['amount'] ?? 0)),
            'usage_desc' => $bills->sortByDesc(fn($b) => (float)($b['usage_cbm'] ?? 0)),
            'usage_asc' => $bills->sortBy(fn($b) => (float)($b['usage_cbm'] ?? 0)),
            'due_asc' => $bills->sortBy(fn($b) => strtotime($b['due'] ?? 0)),
            'due_desc' => $bills->sortByDesc(fn($b) => strtotime($b['due'] ?? 0)),
            default => $bills->sortBy('resident', SORT_NATURAL | SORT_FLAG_CASE),
        };

        $billsArr = $sorted->values()->toArray();

        $totalBilled = collect($billsArr)->sum('amount');
        $totalCollected = collect($billsArr)->sum('total_paid');
        $colRate = $totalBilled > 0 ? round(($totalCollected / $totalBilled) * 100, 1) : 0;

        $stats = [
            'total' => count($billsArr),
            'total_billed' => $totalBilled,
            'total_collected' => $totalCollected,
            'total_usage' => collect($billsArr)->sum('usage_cbm'),
            'collection_rate' => $colRate,
        ];

        $validCycles = getValidBillingCycles('water');
        $cycleObj = collect($validCycles)->firstWhere('cycle', $cycle) ?? collect($validCycles)->first();
        $cycleLabel = $cycleObj['label'] ?? ($cycle ?: 'Current Active Cycle');

        $sortLabels = [
            'name_asc' => 'Alphabetical (Resident A-Z)',
            'name_desc' => 'Alphabetical (Resident Z-A)',
            'amount_desc' => 'Billed Amount (Highest First)',
            'amount_asc' => 'Billed Amount (Lowest First)',
            'usage_desc' => 'Water Consumption (Highest First)',
            'usage_asc' => 'Water Consumption (Lowest First)',
            'due_asc' => 'Due Date (Earliest to Latest)',
            'due_desc' => 'Due Date (Latest to Earliest)',
        ];
        $sortLabel = $sortLabels[$sort] ?? 'Alphabetical (Resident A-Z)';

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'landscape');
        $pdf->loadView('admin.water.report_pdf', [
            'bills' => $billsArr,
            'stats' => $stats,
            'status' => $status,
            'cycle' => $cycle,
            'cycleLabel' => $cycleLabel,
            'sort' => $sort,
            'sortLabel' => $sortLabel,
            'generatedAt' => now()->format('F d, Y - h:i A'),
            'refNo' => 'REP-WAT-' . date('Ymd-His'),
        ]);

        $fileName = 'Water_Billing_Report_' . date('Y-m-d') . '.pdf';
        return $download ? $pdf->download($fileName) : $pdf->stream($fileName);
    })->name('admin.water.report.pdf');

    Route::get('/water', function () use ($dispatchPendingUtilityDueSms) {
        $dispatchPendingUtilityDueSms();
        $yearly_stats = calculateBillingStats('water');
        $validCycles = getValidBillingCycles('water');
        return view('admin.water.index', [
            'bills' => getWaterBills(request('cycle'), false),
            'stats' => $yearly_stats,
            'validCycles' => $validCycles,
            'pendingBankTransfers' => \App\Http\Controllers\BankTransferReceiptController::pendingForCategory('water'),
        ]);
    });

    Route::post('/reservation-fee', function (\Illuminate\Http\Request $request) {
        $buyerId = $request->input('buyer_master_list_id') ?: $request->input('buyer_id');
        $buyer = \App\Models\BuyerMasterList::find($buyerId);
        if (! $buyer) {
            return response()->json(['success' => false, 'message' => 'Select a buyer from the Master List.'], 422);
        }

        $lot = null;
        if ($request->filled('lot_id')) {
            $lot = \App\Models\Lot::find($request->input('lot_id'));
        } elseif ($request->filled('block') && ($request->filled('lot') || $request->filled('lot_number') || $request->filled('lot_no'))) {
            $block = (string) $request->input('block');
            $lotNum = (string) ($request->input('lot') ?? $request->input('lot_number') ?? $request->input('lot_no'));
            $lot = \App\Models\Lot::firstOrCreate(
                ['block' => $block, 'lot_number' => $lotNum],
                ['status' => \App\Enums\LotStatus::Available->value, 'provider_managed' => false]
            );
        } elseif ($buyer->lot) {
            $lot = $buyer->lot;
        }

        if (! $lot) {
            return response()->json([
                'success' => false,
                'message' => 'Please select a block and lot to reserve.',
            ], 422);
        }

        $hasActiveRes = \App\Models\Reservation::where('lot_id', $lot->id)
            ->whereIn('status', \App\Enums\ReservationStatus::activeValues())
            ->exists();
        if ($hasActiveRes || in_array($lot->status, [\App\Enums\LotStatus::Reserved->value, \App\Enums\LotStatus::Occupied->value], true)) {
            return response()->json([
                'success' => false,
                'message' => "Block {$lot->block} Lot {$lot->lot_number} is already reserved or occupied. Please choose an available lot.",
            ], 422);
        }

        $deadlineDate = null;
        if ($request->filled('months')) {
            $months = filter_var($request->input('months'), FILTER_VALIDATE_INT);
            if ($months === false || $months < 1 || $months > 3) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please select a valid number of months (1 to 3).',
                ], 422);
            }
            $deadlineDate = now()->addMonthsNoOverflow($months);
        } elseif ($request->filled('deadline_date')) {
            $deadlineDate = \Carbon\Carbon::parse($request->input('deadline_date'));
        }

        $name = trim($buyer->first_name . ' ' . $buyer->last_name);
        $contact = $buyer->contact_number;

        try {
            $res = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $buyer, $lot, $name, $contact, $deadlineDate) {
                $rawAmount = str_replace(',', '', (string) ($request->input('amount') ?? '20000'));
                $amount = is_numeric($rawAmount) ? (float) $rawAmount : 20000;

                $res = \App\Models\Reservation::create([
                    'lot_id' => $lot->id,
                    'buyer_master_list_id' => $buyer->id,
                    'status' => \App\Enums\ReservationStatus::Reserved->value,
                    'reservation_date' => now(),
                    'deadline_date' => $deadlineDate,
                    'amount' => $amount,
                    'notes' => ($name ?: 'New Buyer') . ' | ' . ($contact ?: 'N/A')
                ]);

                $lot->update(['status' => \App\Enums\LotStatus::Reserved->value]);

                return $res;
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            return response()->json(['success' => false, 'message' => 'Lot already has an active reservation.'], 422);
        }

        if ((float) $res->amount > 0) {
            try {
                $buyerContact = $contact ?: $buyer->user?->contact_number;
                \App\Helpers\SmsHelper::sendPaymentConfirmationSms(
                    $buyerContact,
                    $name ?: 'Valued Buyer',
                    'Reservation Fee',
                    (float) $res->amount,
                    "Blk {$lot->block} Lot {$lot->lot_number}",
                    'Office Payment',
                    $res->reservation_date ?? now(),
                    'RES-' . str_pad((string) $res->id, 4, '0', STR_PAD_LEFT)
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed to send reservation payment confirmation SMS: ' . $e->getMessage());
            }
        }

        return response()->json(['success' => true, 'id' => $res->id]);
    });

    Route::put('/reservation-fee/{id}', function (\Illuminate\Http\Request $request, $id) {
        $res = \App\Models\Reservation::with('lot')->findOrFail($id);

        if ($res->status === \App\Enums\ReservationStatus::Cancelled->value) {
            return response()->json([
                'success' => false,
                'message' => 'Cancelled reservations cannot be edited.',
            ], 422);
        }

        $buyerId = $request->input('buyer_master_list_id') ?: $request->input('buyer_id');
        $buyer = \App\Models\BuyerMasterList::find($buyerId);
        if (! $buyer) {
            return response()->json(['success' => false, 'message' => 'Select a buyer from the Master List.'], 422);
        }

        $block = trim((string) $request->input('block', ''));
        $lotNum = trim((string) ($request->input('lot') ?? $request->input('lot_number') ?? $request->input('lot_no') ?? ''));
        if ($block === '' || $lotNum === '') {
            return response()->json(['success' => false, 'message' => 'Please select a block and lot.'], 422);
        }

        $newLot = \App\Models\Lot::firstOrCreate(
            ['block' => $block, 'lot_number' => $lotNum],
            ['status' => \App\Enums\LotStatus::Available->value, 'provider_managed' => false]
        );

        if ((string) $newLot->id !== (string) $res->lot_id) {
            $hasActiveRes = \App\Models\Reservation::where('lot_id', $newLot->id)
                ->where('id', '!=', $res->id)
                ->whereIn('status', \App\Enums\ReservationStatus::activeValues())
                ->exists();
            if ($hasActiveRes || in_array($newLot->status, [\App\Enums\LotStatus::Reserved->value, \App\Enums\LotStatus::Occupied->value], true)) {
                return response()->json([
                    'success' => false,
                    'message' => "Block {$newLot->block} Lot {$newLot->lot_number} is already reserved or occupied. Please choose an available lot.",
                ], 422);
            }
        }

        $rawAmount = str_replace(',', '', (string) ($request->input('amount') ?? '0'));
        $amount = is_numeric($rawAmount) ? (float) $rawAmount : 0;
        if ($amount <= 0) {
            return response()->json(['success' => false, 'message' => 'Please enter a valid reservation fee amount.'], 422);
        }

        $deadlineDate = $res->deadline_date;
        if ($request->filled('months')) {
            $months = filter_var($request->input('months'), FILTER_VALIDATE_INT);
            if ($months === false || $months < 1 || $months > 3) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please select a valid number of months (1 to 3).',
                ], 422);
            }
            $baseDate = $res->reservation_date ? \Carbon\Carbon::parse($res->reservation_date) : now();
            $deadlineDate = $baseDate->copy()->addMonthsNoOverflow($months);
        } elseif ($request->filled('deadline_date')) {
            $deadlineDate = \Carbon\Carbon::parse($request->input('deadline_date'));
        }

        $name = trim($buyer->first_name . ' ' . $buyer->last_name);
        $contact = $buyer->contact_number;

        \Illuminate\Support\Facades\DB::transaction(function () use ($res, $buyer, $newLot, $amount, $deadlineDate, $name, $contact) {
            $oldLotId = $res->lot_id;

            $res->update([
                'lot_id' => $newLot->id,
                'buyer_master_list_id' => $buyer->id,
                'amount' => $amount,
                'deadline_date' => $deadlineDate,
                'notes' => ($name ?: 'New Buyer') . ' | ' . ($contact ?: 'N/A'),
            ]);

            if ((string) $oldLotId !== (string) $newLot->id) {
                $newLot->update(['status' => \App\Enums\LotStatus::Reserved->value]);
                if ($oldLotId) {
                    $stillHeld = \App\Models\BuyerMasterList::where('lot_id', $oldLotId)->exists()
                        || \App\Models\Reservation::where('lot_id', $oldLotId)
                            ->whereIn('status', \App\Enums\ReservationStatus::activeValues())
                            ->exists();
                    if (! $stillHeld) {
                        \App\Models\Lot::whereKey($oldLotId)->update(['status' => \App\Enums\LotStatus::Available->value]);
                    }
                }
            }
        });

        return response()->json(['success' => true, 'message' => 'Reservation updated successfully.']);
    });

    Route::post('/reservation-fee/cancel', function (\Illuminate\Http\Request $request) {
        $res = \App\Models\Reservation::whereKey($request->input('id'))->first();
        if ($res) {
            $res->update(['status' => \App\Enums\ReservationStatus::Cancelled->value]);
            if ($res->lot) {
                $res->lot->update(['status' => \App\Enums\LotStatus::Available->value]);
            }
            return response()->json(['success' => true]);
        }
        return response()->json(['success' => false], 404);
    });

    Route::post('/reservation-fee/send-reminder-sms', function (\Illuminate\Http\Request $request) {
        $res = \App\Models\Reservation::with(['lot', 'buyerMasterList', 'user'])
            ->whereKey($request->input('id'))
            ->first();

        if (! $res) {
            return response()->json(['success' => false, 'message' => 'Reservation not found.'], 404);
        }

        if ($res->status === \App\Enums\ReservationStatus::Cancelled->value) {
            return response()->json(['success' => false, 'message' => 'SMS reminders are only available for active reservations.'], 422);
        }

        $phone = trim((string) ($res->buyerMasterList->contact_number ?? $res->user->contact_number ?? ''));
        if ($phone === '') {
            return response()->json(['success' => false, 'message' => 'No contact number found for this buyer.'], 422);
        }

        $buyerName = trim((string) (
            $res->buyerMasterList->first_name
            ?? $res->user->first_name
            ?? 'Valued Buyer'
        ));
        $lotLabel = $res->lot ? "Block {$res->lot->block}, Lot {$res->lot->lot_number}" : 'your reserved lot';

        if ($res->deadline_date) {
            $deadline = \Carbon\Carbon::parse($res->deadline_date)->startOfDay();
            $today = now()->startOfDay();
            $deadlineStr = $deadline->format('M d, Y');

            if ($deadline->lt($today)) {
                $msg = "URGENT - Althesa Subd: Hi {$buyerName}, your reservation for {$lotLabel} expired on {$deadlineStr}. Please contact the Admin office immediately to renew or proceed with your downpayment.";
            } elseif ($deadline->equalTo($today)) {
                $msg = "URGENT - Althesa Subd: Hi {$buyerName}, your lot reservation for {$lotLabel} expires TODAY ({$deadlineStr}). Please complete your downpayment or contact the Admin office immediately.";
            } else {
                $daysLeft = (int) $today->diffInDays($deadline);
                $dayUnit = $daysLeft === 1 ? 'day' : 'days';
                $msg = "Althesa Subd Reminder: Hi {$buyerName}, your lot reservation for {$lotLabel} will expire in {$daysLeft} {$dayUnit} on {$deadlineStr}. Please complete your downpayment or contact the Admin office to avoid cancellation.";
            }
        } else {
            $msg = "Althesa Subd Reminder: Hi {$buyerName}, this is a friendly reminder regarding your active lot reservation for {$lotLabel}. Please contact the Admin office to proceed with your downpayment.";
        }

        $sent = \App\Helpers\SmsHelper::sendSms($phone, $msg);

        if ($sent) {
            return response()->json(['success' => true, 'message' => "SMS reminder sent to {$phone}."]);
        }

        return response()->json(['success' => false, 'message' => 'Failed to send SMS. Check TextBee SMS gateway configuration or logs.'], 500);
    });

    Route::post('/downpayment-fee', function (\Illuminate\Http\Request $request) {
        $buyerId = $request->input('buyer_master_list_id');
        if (! $buyerId) {
            return response()->json(['success' => false, 'message' => 'Please select a buyer from the Master List.'], 422);
        }

        $contractAmount = $request->input('contract_amount');
        $rawDigits = preg_replace('/\D/', '', (string) $contractAmount);
        if (empty($rawDigits) || strlen($rawDigits) < 6 || (float) $contractAmount <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Unit Price (TCP) must be a valid number of at least 6 digits (minimum ₱100,000).'
            ], 422);
        }

        $monthsToPay = (int) $request->input('months_to_pay', 24);
        if ($monthsToPay < 1) {
            return response()->json(['success' => false, 'message' => 'Months to pay must be at least 1 month.'], 422);
        }

        $penalty = (float) $request->input('penalty_percentage', 0);
        if ($penalty < 0) {
            return response()->json(['success' => false, 'message' => 'Penalty percentage cannot be negative.'], 422);
        }
        
        // Check duplication on this specific reservation or lot
        if ($request->filled('reservation_id')) {
            $existingRes = \App\Models\Reservation::where('id', $request->input('reservation_id'))
                ->whereHas('downpayments')
                ->first();
            if ($existingRes) {
                return response()->json(['success' => false, 'message' => 'This reservation already has an active downpayment schedule.'], 403);
            }
        }

        $block = $request->input('block');
        $lotNumber = $request->input('lot');
        $lotId = null;
        if ($block && $lotNumber) {
            $lotId = \App\Models\Lot::where('block', (string) $block)
                ->where('lot_number', (string) $lotNumber)
                ->value('id');
            if ($lotId) {
                $alreadyHasDp = \App\Models\Downpayment::whereHas('reservation', function ($q) use ($lotId, $buyerId) {
                    $q->where('lot_id', $lotId)->where('buyer_id', $buyerId);
                })->exists();
                if ($alreadyHasDp) {
                    return response()->json(['success' => false, 'message' => 'This lot already has an active downpayment schedule.'], 403);
                }
            }
        }

        $resQuery = \App\Models\Reservation::where('buyer_id', $buyerId)
            ->whereIn('status', [
                \App\Enums\ReservationStatus::Reserved->value,
                \App\Enums\ReservationStatus::Pending->value,
            ])
            ->whereDoesntHave('downpayments')
            ->orderByDesc('created_at');

        if ($request->filled('reservation_id')) {
            $resQuery->whereKey($request->input('reservation_id'));
        } elseif ($lotId) {
            $resQuery->where('lot_id', $lotId);
        }

        $res = $resQuery->first();
        if (! $res) {
            $buyer = \App\Models\BuyerMasterList::find($buyerId);
            $block = $block ?: ($buyer?->block_no ?: '1');
            $lotNumber = $lotNumber ?: ($buyer?->lot_no ?: '1');

            $lot = \App\Models\Lot::firstOrCreate(
                ['block' => (string) $block, 'lot_number' => (string) $lotNumber],
                ['status' => \App\Enums\LotStatus::Reserved->value, 'provider_managed' => false]
            );

            $res = \App\Models\Reservation::create([
                'buyer_id' => $buyerId,
                'lot_id' => $lot->id,
                'amount' => 0,
                'status' => \App\Enums\ReservationStatus::Reserved->value,
                'reservation_date' => now(),
                'notes' => $buyer ? "{$buyer->first_name} {$buyer->last_name}" : 'New Buyer'
            ]);
        }

        try {
            $dp = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $buyerId, $res, $monthsToPay) {
                if ($res->status === 'Converted') {
                    $res->status = \App\Enums\ReservationStatus::Reserved->value;
                    $res->save();
                }

                $contract = (float) ($request->input('contract_amount') ?? 0);
                $reservationFee = (float) ($res->amount ?? 0);
                $dpPercentage = (float) ($request->input('dp_percentage') ?? 0);

                if ($dpPercentage > 0 && $contract > 0) {
                    $grossDp = round($contract * ($dpPercentage / 100), 2);
                    $netDp = max(0, round($grossDp - $reservationFee, 2));
                } else {
                    $netDp = max(0, round((float) ($request->input('dpAmount') ?? 0), 2));
                    $grossDp = round($netDp + $reservationFee, 2);
                }
                $monthlyAmortization = $monthsToPay > 0 ? round($netDp / $monthsToPay, 2) : 0;

                $dp = \App\Models\Downpayment::create([
                    'reservation_id' => $res->id,
                    'amount' => 0,
                    'balance' => $netDp,
                    'due_date' => \Carbon\Carbon::parse($request->input('nextDate') ?? now()->addMonth()),
                    'status' => \App\Enums\DownpaymentStatus::GoodStanding->value,
                    'monthly_amortization' => $monthlyAmortization,
                    'months_to_pay' => $monthsToPay,
                    'contract_date' => $request->input('contract_date') ? \Carbon\Carbon::parse($request->input('contract_date')) : now(),
                    'penalty_percentage' => $request->input('penalty_percentage') ?? 0
                ]);

                // "Client First" Workflow: Sync back the newly established contract details to the Masterlist
                $buyer = \App\Models\BuyerMasterList::find($request->input('buyer_master_list_id'));
                if ($buyer) {
                    $lotId = \App\Models\Lot::where('block', $request->input('block'))
                        ->where('lot_number', $request->input('lot'))
                        ->value('id') ?? $res->lot_id;
                    $buyer->lot_id = $lotId;
                    $buyer->save();

                    $equity = $grossDp;
                    $record = \App\Models\FinancingRecord::firstOrNew([
                        'buyer_id' => $buyer->id,
                        'lot_id' => $lotId,
                    ]);
                    if (!$record->exists) {
                        $record->status = \App\Enums\FinancingStatus::Pending->value;
                    }
                    $record->contract_price = $contract;
                    $record->total_consideration = $contract
                        + (float) $record->mbrdc_add_fees
                        + (float) $record->other_exp_annotation
                        + (float) $record->improvements_fee;
                    $record->paid_by_vendee_equity = $equity;
                    $record->mbrdc_amt_due_for_financing = $record->total_consideration - $equity;
                    $retentionOnHold = $record->retention_on_hold === null ? true : (bool) $record->retention_on_hold;
                    $totalDeductions = (float) $record->inspection_fee
                        + ($retentionOnHold ? (float) $record->retention_fee : 0)
                        + (float) $record->sri_mri
                        + (float) $record->pag_ibig_non_life
                        + (float) $record->interim_mri;
                    $record->total_amt_due = $totalDeductions;
                    $record->net_loan_proceeds = (float) $record->loan_release - $totalDeductions;
                    $record->receivables = max(0, (float) $record->mbrdc_amt_due_for_financing - (float) $record->loan_release + (float) $record->additional_bill_of_materials + (float) $record->mbrdc_turn_over_fee);
                    $record->balance = max(0, (float) $record->receivables - (float) $record->amount_paid);
                    $record->save();
                }

                return $dp;
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            return response()->json(['success' => false, 'message' => 'This lot already has an active reservation, or this reservation already has a downpayment schedule.'], 422);
        }

        return response()->json(['success' => true, 'id' => $dp->id]);
    });

    Route::post('/downpayment-fee/pay', function (\Illuminate\Http\Request $request) {
        $dp = \App\Models\Downpayment::whereKey($request->input('id'))->first();
        if ($dp) {
            $rawDate = $request->input('payment_date');
            $paidAt = now();
            if ($rawDate) {
                $parsed = \Carbon\Carbon::parse($rawDate);
                if (strlen(trim($rawDate)) <= 10) {
                    $parsed->setTime(now()->hour, now()->minute, now()->second);
                }
                $paidAt = $parsed;
            }

            $history = app(\App\Services\PaymentRecorder::class)->recordDownpaymentPayment(
                $dp,
                (float) $request->input('amount'),
                'Office Payment',
                null,
                null,
                $paidAt
            );

            return response()->json([
                'success' => true,
                'trn' => $history->trn,
                'id' => $history->id,
                'next_due' => $dp->due_date ? \Carbon\Carbon::parse($dp->due_date)->format('Y-m-d') : null
            ]);
        }
        return response()->json(['success' => false], 404);
    });

    Route::get('/reservation-fee/report/pdf', function (\Illuminate\Http\Request $request) {
        $status = strtolower($request->input('status', 'all'));
        $block = $request->input('block');
        $sort = $request->input('sort', 'name_asc');
        $download = $request->boolean('download');

        $bills = collect(getReservationFees());

        if ($status !== 'all') {
            $bills = $bills->filter(function ($b) use ($status) {
                return strtolower($b['status']) === $status;
            });
        }

        if ($block && $block !== 'all') {
            $bills = $bills->filter(function ($b) use ($block) {
                return (string) $b['block'] === (string) $block;
            });
        }

        $sorted = match ($sort) {
            'name_desc' => $bills->sortByDesc('buyer', SORT_NATURAL | SORT_FLAG_CASE),
            'date_asc' => $bills->sortBy(fn($b) => strtotime($b['date'] ?? 0)),
            'date_desc' => $bills->sortByDesc(fn($b) => strtotime($b['date'] ?? 0)),
            'amount_desc' => $bills->sortByDesc(fn($b) => (float)($b['amount'] ?? 0)),
            'amount_asc' => $bills->sortBy(fn($b) => (float)($b['amount'] ?? 0)),
            'id_asc' => $bills->sortBy('id'),
            'id_desc' => $bills->sortByDesc('id'),
            default => $bills->sortBy('buyer', SORT_NATURAL | SORT_FLAG_CASE),
        };

        $billsArr = $sorted->values()->toArray();

        $stats = [
            'total' => count($billsArr),
            'active' => collect($billsArr)->filter(fn($b) => in_array(strtolower($b['status']), ['active', 'reserved', 'pending']))->count(),
            'cancelled' => collect($billsArr)->filter(fn($b) => strtolower($b['status']) === 'cancelled')->count(),
            'total_amount' => collect($billsArr)->filter(fn($b) => strtolower($b['status']) !== 'cancelled')->sum('amount'),
        ];

        $sortLabels = [
            'name_asc' => 'Alphabetical (Name A-Z)',
            'name_desc' => 'Alphabetical (Name Z-A)',
            'date_asc' => 'Date Reserved (Earliest to Latest)',
            'date_desc' => 'Date Reserved (Latest to Earliest)',
            'amount_desc' => 'Amount Paid (Highest First)',
            'amount_asc' => 'Amount Paid (Lowest First)',
            'id_asc' => 'Reservation ID (Ascending)',
            'id_desc' => 'Reservation ID (Descending)',
        ];
        $sortLabel = $sortLabels[$sort] ?? 'Alphabetical (Name A-Z)';

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'landscape');
        $pdf->loadView('admin.reservation-fee.report_pdf', [
            'bills' => $billsArr,
            'stats' => $stats,
            'status' => $status,
            'block' => $block,
            'sort' => $sort,
            'sortLabel' => $sortLabel,
            'generatedAt' => now()->format('F d, Y - h:i A'),
            'refNo' => 'REP-RES-' . date('Ymd-His'),
        ]);

        $fileName = 'Reservation_Fee_Report_' . date('Y-m-d') . '.pdf';
        return $download ? $pdf->download($fileName) : $pdf->stream($fileName);
    })->name('admin.reservation-fee.report.pdf');

    Route::get('/reservation-fee/{id}/receipt', [\App\Http\Controllers\Admin\ReservationReceiptController::class, 'pdf'])->name('admin.reservation-fee.receipt');
    Route::get('/reservation-fee/{id}/receipt-data', [\App\Http\Controllers\Admin\ReservationReceiptController::class, 'showData'])->name('admin.reservation-fee.receipt-data');
    Route::put('/reservation-fee/{id}/receipt-data', [\App\Http\Controllers\Admin\ReservationReceiptController::class, 'updateData'])->name('admin.reservation-fee.receipt-data.update');

    Route::get('/reservation-fee', function () {
        \App\Models\Reservation::where('status', 'Converted')
            ->update(['status' => \App\Enums\ReservationStatus::Reserved->value]);

        // Check for pending 5-day-before-expiry & 1-day-overdue SMS reminders BEFORE
        // auto-cancelling expired reservations so 1-day-overdue notices still fire.
        $hasPendingAutoSms = \App\Models\Reservation::query()
            ->whereNotNull('deadline_date')
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->whereIn('status', [
                            \App\Enums\ReservationStatus::Pending->value,
                            \App\Enums\ReservationStatus::Reserved->value,
                        ])
                        ->whereNull('expiry_reminder_5d_sent_at')
                        ->whereDate('deadline_date', now()->addDays(5)->toDateString());
                })->orWhere(function ($sub) {
                    $sub->whereIn('status', [
                            \App\Enums\ReservationStatus::Pending->value,
                            \App\Enums\ReservationStatus::Reserved->value,
                            \App\Enums\ReservationStatus::Cancelled->value,
                        ])
                        ->whereNull('expired_reminder_sent_at')
                        ->whereDate('deadline_date', now()->subDays(1)->toDateString())
                        ->whereDoesntHave('downpayments', fn ($dp) => $dp->where('amount', '>', 0));
                });
            })
            ->exists();

        if ($hasPendingAutoSms && \Illuminate\Support\Facades\Cache::add('reservation_expiry_sms_dispatch_lock', true, now()->addMinutes(5))) {
            dispatch(function () {
                try {
                    // SendReservationExpirySMS sends the SMS first and then calls Reservation::cancelExpiredUnpaid().
                    \Illuminate\Support\Facades\Artisan::call('sms:reservation-expiry');
                } finally {
                    \Illuminate\Support\Facades\Cache::forget('reservation_expiry_sms_dispatch_lock');
                }
            })->afterResponse();
        } else {
            \App\Models\Reservation::cancelExpiredUnpaid();
        }

        $yearly_stats = [
            '2026' => [
                'May' => 400000,
                'Jun' => 400000,
                'Jul' => 400000,
                'Aug' => 400000,
                'Sep' => 400000,
                'Oct' => 400000,
                'Nov' => 400000,
                'Dec' => 400000,
                'Jan' => 400000,
                'Feb' => 400000,
                'Mar' => 400000,
                'Apr' => 400000
            ],
            'today_paid' => 40000.00
        ];
        
        // Fetch all master list buyers for selection (supports multiple lot purchases)
        $masterListBuyers = \App\Models\BuyerMasterList::with(['user', 'reservations.lot'])
            ->get()
            ->sortBy(fn ($buyer) => $buyer->last_name)
            ->values();

        $availableLots = \App\Models\Lot::where('status', \App\Enums\LotStatus::Available->value)
            ->whereDoesntHave('reservations', function ($q) {
                $q->whereIn('status', \App\Enums\ReservationStatus::activeValues());
            })
            ->orderBy('block')
            ->orderBy('lot_number')
            ->get();

        return view('admin.reservation-fee.index', [
            'bills' => getReservationFees(),
            'stats' => $yearly_stats,
            'masterListBuyers' => $masterListBuyers,
            'availableLots' => $availableLots
        ]);
    });

    Route::get('/downpayment-fee/report/pdf', function (\Illuminate\Http\Request $request) {
        $term = $request->input('term', 'all');
        $block = $request->input('block');
        $sort = $request->input('sort', 'name_asc');
        $download = $request->boolean('download');

        $bills = collect(getDownpaymentFees());

        if ($term !== 'all') {
            $bills = $bills->filter(function ($b) use ($term) {
                return (string) ($b['total_months'] ?? '') === (string) $term;
            });
        }

        if ($block && $block !== 'all') {
            $bills = $bills->filter(function ($b) use ($block) {
                return (string) ($b['block'] ?? '') === (string) $block;
            });
        }

        $sorted = match ($sort) {
            'name_desc' => $bills->sortByDesc('buyer', SORT_NATURAL | SORT_FLAG_CASE),
            'paid_desc' => $bills->sortByDesc(fn($b) => (float)($b['paid_amount'] ?? 0)),
            'paid_asc' => $bills->sortBy(fn($b) => (float)($b['paid_amount'] ?? 0)),
            'balance_desc' => $bills->sortByDesc(fn($b) => (float)(($b['total_dp'] ?? 0) - ($b['paid_amount'] ?? 0))),
            'date_asc' => $bills->sortBy(fn($b) => strtotime($b['next_due'] ?? 0)),
            'date_desc' => $bills->sortByDesc(fn($b) => strtotime($b['next_due'] ?? 0)),
            'id_asc' => $bills->sortBy('id'),
            'id_desc' => $bills->sortByDesc('id'),
            default => $bills->sortBy('buyer', SORT_NATURAL | SORT_FLAG_CASE),
        };

        $billsArr = $sorted->values()->toArray();

        $stats = [
            'total' => count($billsArr),
            'total_dp' => collect($billsArr)->sum('total_dp'),
            'total_paid' => collect($billsArr)->sum('paid_amount'),
            'total_balance' => collect($billsArr)->sum(fn($b) => (float)(($b['total_dp'] ?? 0) - ($b['paid_amount'] ?? 0))),
            'fully_paid' => collect($billsArr)->where('status', 'Fully Paid')->count(),
        ];

        $sortLabels = [
            'name_asc' => 'Alphabetical (Name A-Z)',
            'name_desc' => 'Alphabetical (Name Z-A)',
            'paid_desc' => 'Paid Amount (Highest First)',
            'paid_asc' => 'Paid Amount (Lowest First)',
            'balance_desc' => 'Remaining Balance (Highest First)',
            'date_asc' => 'Next Due Date (Earliest to Latest)',
            'date_desc' => 'Next Due Date (Latest to Earliest)',
            'id_asc' => 'Contract ID (Ascending)',
            'id_desc' => 'Contract ID (Descending)',
        ];
        $sortLabel = $sortLabels[$sort] ?? 'Alphabetical (Name A-Z)';

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'landscape');
        $pdf->loadView('admin.downpayment-fee.report_pdf', [
            'bills' => $billsArr,
            'stats' => $stats,
            'term' => $term,
            'block' => $block,
            'sort' => $sort,
            'sortLabel' => $sortLabel,
            'generatedAt' => now()->format('F d, Y - h:i A'),
            'refNo' => 'REP-DP-' . date('Ymd-His'),
        ]);

        $fileName = 'Downpayment_Fee_Report_' . date('Y-m-d') . '.pdf';
        return $download ? $pdf->download($fileName) : $pdf->stream($fileName);
    })->name('admin.downpayment-fee.report.pdf');

    Route::get('/downpayment-fee', function () {
        $yearly_stats = [
            '2026' => [
                'May' => 300000,
                'Jun' => 300000,
                'Jul' => 300000,
                'Aug' => 300000,
                'Sep' => 300000,
                'Oct' => 300000,
                'Nov' => 300000,
                'Dec' => 300000,
                'Jan' => 300000,
                'Feb' => 300000,
                'Mar' => 300000,
                'Apr' => 300000
            ],
            'today_paid' => 15000.00
        ];
        
        \App\Models\Reservation::where('status', 'Converted')
            ->update(['status' => \App\Enums\ReservationStatus::Reserved->value]);
        \App\Models\Reservation::cancelExpiredUnpaid();

        $hasPendingDownpaymentSms = \App\Models\Downpayment::query()
            ->where('balance', '>', 0)
            ->whereNotNull('due_date')
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNull('reminder_5d_sent_at')
                        ->whereDate('due_date', now()->addDays(5)->toDateString());
                })->orWhere(function ($sub) {
                    $sub->whereNull('overdue_reminder_sent_at')
                        ->whereDate('due_date', now()->subDays(1)->toDateString());
                });
            })
            ->exists();

        if ($hasPendingDownpaymentSms && \Illuminate\Support\Facades\Cache::add('buyer_due_sms_dispatch_lock', true, now()->addMinutes(5))) {
            dispatch(function () {
                try {
                    \Illuminate\Support\Facades\Artisan::call('sms:buyer-due');
                } finally {
                    \Illuminate\Support\Facades\Cache::forget('buyer_due_sms_dispatch_lock');
                }
            })->afterResponse();
        }

        // Fetch only buyers from the Master List who have an active reservation without a downpayment yet
        $readyReservationFilter = function ($q) {
            $q->whereDoesntHave('downpayments')
              ->whereIn('status', [
                  \App\Enums\ReservationStatus::Reserved->value,
                  \App\Enums\ReservationStatus::Pending->value,
              ]);
        };

        $masterListBuyers = \App\Models\BuyerMasterList::whereHas('reservations', $readyReservationFilter)
            ->with([
                'lot',
                'financingRecord',
                'reservations' => function ($q) use ($readyReservationFilter) {
                    $readyReservationFilter($q);
                    $q->with('lot')->orderByDesc('created_at');
                }
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->values();

        return view('admin.downpayment-fee.index', [
            'bills' => getDownpaymentFees(),
            'stats' => $yearly_stats,
            'masterListBuyers' => $masterListBuyers,
            'pendingBankTransfers' => \App\Http\Controllers\BankTransferReceiptController::pendingForCategory('downpayment'),
        ]);
    });
    Route::get('/appointments/report/pdf', function (\Illuminate\Http\Request $request) {
        $status = $request->input('status', 'all');
        $dateRange = $request->input('date_range', 'all');
        $sort = $request->input('sort', 'date_desc');
        $download = $request->boolean('download');

        $appointments = collect(getAppointments());

        if ($status !== 'all') {
            $appointments = $appointments->filter(function ($apt) use ($status) {
                return strtolower($apt['status'] ?? '') === strtolower($status);
            });
        }

        if ($dateRange !== 'all') {
            $now = \Carbon\Carbon::now('Asia/Manila');
            $appointments = $appointments->filter(function ($apt) use ($dateRange, $now) {
                if (empty($apt['date'])) return false;
                $d = \Carbon\Carbon::parse($apt['date'], 'Asia/Manila');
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
            'date_asc' => $appointments->sortBy(fn($a) => strtotime(($a['date'] ?? '') . ' ' . ($a['time'] ?? ''))),
            'date_desc' => $appointments->sortByDesc(fn($a) => strtotime(($a['date'] ?? '') . ' ' . ($a['time'] ?? ''))),
            'id_asc' => $appointments->sortBy('id'),
            'id_desc' => $appointments->sortByDesc('id'),
            'client_asc' => $appointments->sortBy('client', SORT_NATURAL | SORT_FLAG_CASE),
            'client_desc' => $appointments->sortByDesc('client', SORT_NATURAL | SORT_FLAG_CASE),
            default => $appointments->sortByDesc(fn($a) => strtotime(($a['date'] ?? '') . ' ' . ($a['time'] ?? ''))),
        };

        $appointmentsArr = $sorted->values()->toArray();

        $stats = [
            'total' => count($appointmentsArr),
            'pending' => collect($appointmentsArr)->filter(fn($a) => strtolower($a['status'] ?? '') === 'pending')->count(),
            'scheduled' => collect($appointmentsArr)->filter(fn($a) => strtolower($a['status'] ?? '') === 'scheduled')->count(),
            'completed' => collect($appointmentsArr)->filter(fn($a) => strtolower($a['status'] ?? '') === 'completed')->count(),
            'cancelled' => collect($appointmentsArr)->filter(fn($a) => strtolower($a['status'] ?? '') === 'cancelled')->count(),
        ];

        $sortLabels = [
            'date_desc' => 'Schedule Date (Newest First)',
            'date_asc' => 'Schedule Date (Oldest First)',
            'id_asc' => 'Inquiry ID (Ascending)',
            'id_desc' => 'Inquiry ID (Descending)',
            'client_asc' => 'Client Name (A to Z)',
            'client_desc' => 'Client Name (Z to A)',
        ];
        $sortLabel = $sortLabels[$sort] ?? 'Schedule Date (Newest First)';

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'landscape');
        $pdf->loadView('admin.appointments.report_pdf', [
            'appointments' => $appointmentsArr,
            'stats' => $stats,
            'status' => $status,
            'dateRange' => $dateRange,
            'sort' => $sort,
            'sortLabel' => $sortLabel,
            'generatedAt' => now('Asia/Manila')->format('F d, Y - h:i A'),
            'refNo' => 'REP-APT-' . date('Ymd-His'),
        ]);

        $fileName = 'Appointment_Management_Report_' . date('Y-m-d') . '.pdf';
        return $download ? $pdf->download($fileName) : $pdf->stream($fileName);
    })->name('admin.appointments.report.pdf');

    Route::get('/appointments', function () {
        return view('admin.appointments.index', ['appointments' => getAppointments()]);
    });
    Route::get('/incidents/report/pdf', function (\Illuminate\Http\Request $request) {
        $category = strtolower($request->input('category', 'all'));
        $status = strtolower($request->input('status', 'all'));
        $sort = $request->input('sort', 'date_desc');
        $download = $request->boolean('download');

        $incidents = collect(getIncidents());

        if ($category !== 'all') {
            $incidents = $incidents->filter(function ($inc) use ($category) {
                return strtolower($inc['type'] ?? '') === $category;
            });
        }

        if ($status !== 'all') {
            $incidents = $incidents->filter(function ($inc) use ($status) {
                $curStatus = strtolower($inc['status'] ?? 'progress');
                if ($curStatus === 'pending') $curStatus = 'progress';
                return $curStatus === $status;
            });
        }

        $sorted = match ($sort) {
            'date_asc' => $incidents->sortBy(fn($inc) => strtotime($inc['date'] ?? 0)),
            'date_desc' => $incidents->sortByDesc(fn($inc) => strtotime($inc['date'] ?? 0)),
            'id_asc' => $incidents->sortBy('id'),
            'id_desc' => $incidents->sortByDesc('id'),
            'sub_asc' => $incidents->sortBy('sub', SORT_NATURAL | SORT_FLAG_CASE),
            'sub_desc' => $incidents->sortByDesc('sub', SORT_NATURAL | SORT_FLAG_CASE),
            'res_asc' => $incidents->sortBy('res', SORT_NATURAL | SORT_FLAG_CASE),
            'res_desc' => $incidents->sortByDesc('res', SORT_NATURAL | SORT_FLAG_CASE),
            default => $incidents->sortByDesc(fn($inc) => strtotime($inc['date'] ?? 0)),
        };

        $incidentsArr = $sorted->values()->toArray();

        $stats = [
            'total' => count($incidentsArr),
            'progress' => collect($incidentsArr)->filter(fn($i) => strtolower($i['status'] ?? '') !== 'resolved')->count(),
            'resolved' => collect($incidentsArr)->filter(fn($i) => strtolower($i['status'] ?? '') === 'resolved')->count(),
            'security' => collect($incidentsArr)->filter(fn($i) => strtolower($i['type'] ?? '') === 'security')->count(),
            'maintenance_utilities' => collect($incidentsArr)->filter(fn($i) => in_array(strtolower($i['type'] ?? ''), ['maintenance', 'utilities']))->count(),
        ];

        $sortLabels = [
            'date_desc' => 'Date & Time (Newest First)',
            'date_asc' => 'Date & Time (Oldest First)',
            'id_asc' => 'Ticket ID (Ascending)',
            'id_desc' => 'Ticket ID (Descending)',
            'sub_asc' => 'Subject (A to Z)',
            'sub_desc' => 'Subject (Z to A)',
            'res_asc' => 'Reported By (A to Z)',
            'res_desc' => 'Reported By (Z to A)',
        ];
        $sortLabel = $sortLabels[$sort] ?? 'Date & Time (Newest First)';

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'landscape');
        $pdf->loadView('admin.incidents.report_pdf', [
            'incidents' => $incidentsArr,
            'stats' => $stats,
            'category' => $category,
            'status' => $status,
            'sort' => $sort,
            'sortLabel' => $sortLabel,
            'generatedAt' => now()->format('F d, Y - h:i A'),
            'refNo' => 'REP-INC-' . date('Ymd-His'),
        ]);

        $fileName = 'Incident_Management_Report_' . date('Y-m-d') . '.pdf';
        return $download ? $pdf->download($fileName) : $pdf->stream($fileName);
    })->name('admin.incidents.report.pdf');

    Route::get('/incidents', function () {
        return view('admin.incidents.index', ['incidents' => getIncidents()]);
    });
    Route::get('/incidents/{id}', function ($id) {
        $inc = \App\Models\Incident::with(['user.roles', 'user.lots'])->find($id);
        if (!$inc) {
            abort(404);
        }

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

        $incident = [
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
            'created_at' => $inc->created_at,
        ];

        return view('admin.incidents.show', ['inc' => $incident, 'id' => $id]);
    });

    Route::put('/incidents/{id}/status', function (\Illuminate\Http\Request $request, $id) {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'status' => ['required', \Illuminate\Validation\Rule::in([\App\Enums\IncidentStatus::Progress->value, \App\Enums\IncidentStatus::Resolved->value])],
            'admin_reply' => 'nullable|string|max:5000',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Invalid incident status.'], 422);
        }

        $inc = \App\Models\Incident::findOrFail($id);
        $updates = ['status' => $request->input('status')];
        $replyText = $request->filled('admin_reply') ? trim((string) $request->input('admin_reply')) : '';
        $replySaved = false;
        if ($replyText !== '' && $replyText !== (string) ($inc->admin_reply ?? '')) {
            $updates['admin_reply'] = $replyText;
            $updates['replied_at'] = now();
            $replySaved = true;
        }
        $inc->update($updates);

        if ($inc->user) {
            $statusLabel = $request->input('status') === 'resolved' ? 'Resolved' : 'In Progress';
            $message = "Your incident report '{$inc->subject}' status has been updated to: {$statusLabel}.";
            if ($replySaved) {
                $message .= ' Admin replied: ' . \Illuminate\Support\Str::limit($replyText, 120);
            }
            $inc->user->notify(new \App\Notifications\WebAndPushNotification(
                'Incident Report Update',
                $message,
                'incident'
            ));
            try {
                \App\Helpers\SmsHelper::sendIncidentUpdateSms(
                    $inc,
                    (string) $request->input('status'),
                    $replySaved ? $replyText : null
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed to send incident status/reply SMS: ' . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'admin_reply' => $inc->admin_reply,
            'replied_at' => $inc->replied_at ? $inc->replied_at->toIso8601String() : null,
        ]);
    });

    Route::post('/incidents/{id}/notes', function (\Illuminate\Http\Request $request, $id) {
        $request->validate([
            'admin_notes' => 'nullable|string|max:5000',
        ]);

        $inc = \App\Models\Incident::findOrFail($id);
        $inc->update(['admin_notes' => $request->input('admin_notes')]);

        return response()->json(['success' => true]);
    });

    Route::post('/incidents/{id}/reply', function (\Illuminate\Http\Request $request, $id) {
        $validated = $request->validate([
            'admin_reply' => 'required|string|max:5000',
        ], [
            'admin_reply.required' => 'Please enter a reply message before sending.',
        ]);

        $inc = \App\Models\Incident::findOrFail($id);
        $replyText = trim($validated['admin_reply']);
        $inc->update([
            'admin_reply' => $replyText,
            'replied_at' => now(),
        ]);

        if ($inc->user) {
            $inc->user->notify(new \App\Notifications\WebAndPushNotification(
                'Admin Reply to Your Incident',
                "Admin replied to '{$inc->subject}': " . \Illuminate\Support\Str::limit($replyText, 120),
                'incident'
            ));
            try {
                \App\Helpers\SmsHelper::sendIncidentUpdateSms($inc, null, $replyText);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed to send incident reply SMS: ' . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'admin_reply' => $inc->admin_reply,
            'replied_at' => $inc->replied_at ? $inc->replied_at->toIso8601String() : null,
        ]);
    });
    Route::get('/announcements/report/pdf', function (\Illuminate\Http\Request $request) {
        $status = strtolower($request->input('status', 'all'));
        $dateRange = $request->input('date_range', 'all');
        $sort = $request->input('sort', 'date_desc');
        $download = $request->boolean('download');

        $announcements = collect(getAnnouncements());

        if ($status !== 'all') {
            $announcements = $announcements->filter(function ($ann) use ($status) {
                return strtolower($ann['status'] ?? '') === $status;
            });
        }

        if ($dateRange !== 'all') {
            $now = \Carbon\Carbon::now('Asia/Manila');
            $announcements = $announcements->filter(function ($ann) use ($dateRange, $now) {
                if (empty($ann['date'])) return false;
                $d = \Carbon\Carbon::parse($ann['date'], 'Asia/Manila');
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
            'date_asc' => $announcements->sortBy(fn($a) => strtotime($a['date'] ?? 0)),
            'date_desc' => $announcements->sortByDesc(fn($a) => strtotime($a['date'] ?? 0)),
            'title_asc' => $announcements->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE),
            'title_desc' => $announcements->sortByDesc('title', SORT_NATURAL | SORT_FLAG_CASE),
            'author_asc' => $announcements->sortBy('author', SORT_NATURAL | SORT_FLAG_CASE),
            default => $announcements->sortByDesc(fn($a) => strtotime($a['date'] ?? 0)),
        };

        $announcementsArr = $sorted->values()->toArray();

        $stats = [
            'total' => count($announcementsArr),
            'published' => collect($announcementsArr)->filter(fn($a) => strtolower($a['status'] ?? '') === 'published')->count(),
            'archived' => collect($announcementsArr)->filter(fn($a) => strtolower($a['status'] ?? '') === 'archived')->count(),
        ];

        $sortLabels = [
            'date_desc' => 'Publish Date (Newest First)',
            'date_asc' => 'Publish Date (Oldest First)',
            'title_asc' => 'Title (A to Z)',
            'title_desc' => 'Title (Z to A)',
            'author_asc' => 'Author (A to Z)',
        ];
        $sortLabel = $sortLabels[$sort] ?? 'Publish Date (Newest First)';

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'landscape');
        $pdf->loadView('admin.announcements.report_pdf', [
            'announcements' => $announcementsArr,
            'stats' => $stats,
            'status' => $status,
            'dateRange' => $dateRange,
            'sort' => $sort,
            'sortLabel' => $sortLabel,
            'generatedAt' => now('Asia/Manila')->format('F d, Y - h:i A'),
            'refNo' => 'REP-ANN-' . date('Ymd-His'),
        ]);

        $fileName = 'Announcement_Management_Report_' . date('Y-m-d') . '.pdf';
        return $download ? $pdf->download($fileName) : $pdf->stream($fileName);
    })->name('admin.announcements.report.pdf');

    Route::get('/announcements', function () {
        return view('admin.announcements.index', ['announcements' => getAnnouncements()]);
    });

    Route::post('/announcements', function (\Illuminate\Http\Request $request) {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string',
            'content' => 'required|string',
        ]);

        $admin = \Illuminate\Support\Facades\Auth::user();

        $ann = \App\Models\Announcement::create([
            'title' => $validated['title'],
            'category' => $validated['category'],
            'content' => $validated['content'],
            'author' => $admin->name ?? 'Admin',
            'admin_id' => $admin->id,
            'status' => 'Published',
            'publish_date' => now(),
        ]);

        $now = now();
        $residentUserIds = \App\Models\ResidentAccount::query()->pluck('user_id')->filter()->values()->all();
        $recipientRows = array_map(fn ($residentId) => [
            'announcement_id' => $ann->id,
            'resident_id' => $residentId,
            'created_at' => $now,
            'updated_at' => $now,
        ], $residentUserIds);
        if ($recipientRows !== []) {
            \Illuminate\Support\Facades\DB::table('announcement_recipients')->insert($recipientRows);

            $pushTitle = 'New Announcement: ' . $ann->title;
            $pushBody = \Illuminate\Support\Str::limit(trim(strip_tags($ann->content)), 140);

            $dbNotifPayload = json_encode([
                'title' => $pushTitle,
                'message' => $pushBody,
                'category' => 'announcement',
            ]);
            $notifRows = array_map(fn ($residentId) => [
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => \App\Notifications\WebAndPushNotification::class,
                'notifiable_type' => \App\Models\User::class,
                'notifiable_id' => $residentId,
                'data' => $dbNotifPayload,
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ], $residentUserIds);
            \Illuminate\Support\Facades\DB::table('notifications')->insert($notifRows);
            \App\Helpers\PushNotificationHelper::send($pushTitle, $pushBody, $residentUserIds);
        }

        \App\Jobs\SendAnnouncementEmails::dispatch($ann);

        return response()->json(['success' => true, 'message' => 'Announcement posted and emails sent.']);
    });
    Route::get('/visitors/report/pdf', [\App\Http\Controllers\VisitorController::class, 'reportPdf'])->name('admin.visitors.report.pdf');

    Route::get('/visitors', function () {
        return view('admin.visitors.index');
    });
    Route::get('/gis', function () {
        return view('admin.gis.index'); });
    Route::post('/gis/update-occupancy', function (\Illuminate\Http\Request $request) {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'status' => ['required', \Illuminate\Validation\Rule::in(\App\Enums\LotStatus::values())],
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Invalid lot status. Allowed: ' . implode(', ', \App\Enums\LotStatus::values()) . '.'], 422);
        }

        $lot = \App\Models\Lot::firstOrCreate(
            ['block' => $request->input('block'), 'lot_number' => $request->input('lot')]
        );

        $occupiedByResident = $lot->users()->where(function ($q) {
            $q->where('status', '!=', 'Archived')->orWhereNull('status');
        })->exists();
        if ($occupiedByResident) {
            return response()->json(['success' => false, 'message' => 'Lot is occupied and cannot be changed.'], 403);
        }

        $lot->update(['status' => $request->input('status')]);
        return response()->json(['success' => true]);
    });

    Route::post('/gis/update-lot-details', function (\Illuminate\Http\Request $request) {
        $validated = $request->validate([
            'block' => 'required|string|max:50',
            'lot' => 'required|string|max:50',
            'contract_price' => 'required|numeric|gt:0',
            'lot_area' => 'required|numeric|gt:0',
            'floor_area' => 'required|numeric|gt:0',
            'description' => 'required|string|min:2|max:2000',
            'tct_no' => ['nullable', 'string', 'max:255', 'regex:/^(?=.*[a-zA-Z0-9])[a-zA-Z0-9\-\/\.\s#]+$/'],
            'pid' => ['nullable', 'string', 'max:255', 'regex:/^(?=.*[a-zA-Z0-9])[a-zA-Z0-9\-\/\.\s#]+$/'],
            'tax_dec_no' => ['nullable', 'string', 'max:255', 'regex:/^(?=.*[a-zA-Z0-9])[a-zA-Z0-9\-\/\.\s#]+$/'],
        ], [
            'contract_price.required' => 'Total Contract Price (TCP) is required.',
            'contract_price.gt' => 'Total Contract Price (TCP) must be greater than 0.',
            'lot_area.required' => 'Lot Area is required.',
            'lot_area.gt' => 'Lot Area must be greater than 0.',
            'floor_area.required' => 'Floor Area is required.',
            'floor_area.gt' => 'Floor Area must be greater than 0.',
            'tct_no.regex' => 'TCT No. contains invalid characters.',
            'pid.regex' => 'PID contains invalid characters.',
            'tax_dec_no.regex' => 'Tax Declaration No. contains invalid characters.',
            'description.required' => 'Property Description is required.',
            'description.min' => 'Property Description must be at least 2 characters.',
        ]);

        $lot = \App\Models\Lot::firstOrCreate(
            ['block' => (string) $validated['block'], 'lot_number' => (string) $validated['lot']],
            ['status' => \App\Enums\LotStatus::VacantLot->value]
        );

        $lot->update([
            'contract_price' => $validated['contract_price'],
            'lot_area' => $validated['lot_area'],
            'floor_area' => $validated['floor_area'],
            'description' => trim($validated['description']),
            'tct_no' => isset($validated['tct_no']) && trim((string) $validated['tct_no']) !== '' ? trim((string) $validated['tct_no']) : null,
            'pid' => isset($validated['pid']) && trim((string) $validated['pid']) !== '' ? trim((string) $validated['pid']) : null,
            'tax_dec_no' => isset($validated['tax_dec_no']) && trim((string) $validated['tax_dec_no']) !== '' ? trim((string) $validated['tax_dec_no']) : null,
        ]);

        return response()->json([
            'success' => true,
            'lot' => $lot->fresh(),
        ]);
    });

    // Financing System
    Route::post('/api/bank-transfers/{id}/approve', [\App\Http\Controllers\BankTransferReceiptController::class, 'approve']);
    Route::post('/api/bank-transfers/{id}/reject', [\App\Http\Controllers\BankTransferReceiptController::class, 'reject']);

    Route::get('financing/report/pdf', [\App\Http\Controllers\FinancingRecordController::class, 'reportPdf'])->name('admin.financing.report.pdf');
    Route::resource('financing', \App\Http\Controllers\FinancingRecordController::class);
    Route::post('financing/{id}/pay', [\App\Http\Controllers\FinancingRecordController::class, 'recordPayment'])->name('financing.pay');
    Route::get('financing/receipt/{paymentId}', [\App\Http\Controllers\FinancingRecordController::class, 'downloadReceipt'])->name('financing.receipt');
});

Route::post('/api/settings', function (\Illuminate\Http\Request $request) {
    if ($request->has('water_rate')) {
        \App\Models\Setting::updateOrCreate(['key' => 'water_rate'], ['value' => $request->input('water_rate')]);
    }
    if ($request->has('elec_rate')) {
        \App\Models\Setting::updateOrCreate(['key' => 'elec_rate'], ['value' => $request->input('elec_rate')]);
    }
    if ($request->has('unavailable_dates')) {
        \App\Models\Setting::updateOrCreate(
            ['key' => 'unavailable_dates'],
            ['value' => json_encode($request->input('unavailable_dates'))]
        );
    }
    return response()->json(['success' => true]);
});

// Buyer Routes
Route::prefix('buyer')->middleware(['auth', 'role:Buyer|Resident', 'sync_paymongo'])->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\BuyerPortalController::class, 'index'])->name('buyer.dashboard');
    Route::get('/payments', [\App\Http\Controllers\BuyerPortalController::class, 'payments'])->name('buyer.payments');
    Route::get('/payments/downpayment/history', [\App\Http\Controllers\BuyerPortalController::class, 'dpHistory'])->name('buyer.payments.dp.history');
    Route::get('/payments/downpayment/receipt/{id}', [\App\Http\Controllers\BuyerPortalController::class, 'downloadDpReceipt'])->name('buyer.payments.dp.receipt');
    Route::get('/payments/financing/receipt/{id}', [\App\Http\Controllers\BuyerPortalController::class, 'downloadFinancingReceipt'])->name('buyer.payments.financing.receipt');
    Route::post('/api/downpayment/pay', [\App\Http\Controllers\BuyerPortalController::class, 'payDownpayment']);
    Route::post('/api/downpayment/bank-transfer', [\App\Http\Controllers\BankTransferReceiptController::class, 'submitDownpaymentReceipt']);
    Route::post('/api/financing/pay', [\App\Http\Controllers\BuyerPortalController::class, 'payFinancing']);
    Route::get('/profile', function () {
        if (\Illuminate\Support\Facades\Auth::user()?->hasRole('Resident')) {
            return redirect('/resident/profile');
        }
        return view('buyer.profile');
    })->name('buyer.profile');
    Route::put('/profile/password', function (\Illuminate\Http\Request $request) {
        if (\Illuminate\Support\Facades\Auth::user()?->hasRole('Resident')) {
            return response()->json([
                'success' => false,
                'message' => 'Please update your password from the Resident Profile page.'
            ], 403);
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first()
            ], 422);
        }

        \Illuminate\Support\Facades\Auth::user()->update([
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
            'must_change_password' => false,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully.'
        ]);
    });
});

// Resident Portal Routes
Route::prefix('resident')->middleware(['auth', 'role:Resident', 'sync_paymongo'])->group(function () {
    $buildEmptyBill = function(string $type, $user, $lot = null) {
        $lot = $lot ?: ($user ? $user->lots()->first() : null);
        $unit = $type === 'electricity' ? 'kWh' : 'm³';
        $emptyHistory = array_map(function($i) {
            return [
                'label' => date('M Y', strtotime("-$i months")),
                'value' => 0
            ];
        }, range(11, 0));

        return [
            'id' => 'N/A',
            'db_id' => null,
            'resident_id' => $user?->id,
            'lot' => $lot ? 'B' . $lot->block . ' L' . $lot->lot_number : 'N/A',
            'block' => $lot ? $lot->block : 'N/A',
            'resident' => $user?->name ?? 'Resident',
            'period' => 'N/A',
            'provider_managed' => $lot ? $lot->provider_managed : false,
            'amount' => 0,
            'amount_before_due' => 0,
            'amount_after_due' => 0,
            'penalty_rate' => 5,
            'penalty_amount' => 0,
            'applied_penalty' => 0,
            'remaining_balance' => 0,
            'usage' => '0 ' . $unit,
            'usage_' . ($type === 'electricity' ? 'kwh' : 'cubic') => 0,
            'usage_cbm' => 0,
            'base_amount' => 0,
            'previous_balance' => 0,
            'total_paid' => 0,
            'status' => 'no-bill',
            'due' => 'N/A',
            'paid_date' => null,
            'method' => null,
            'usage_history' => $emptyHistory,
            'amount_history' => $emptyHistory,
            'at_risk' => false,
            'payment_history' => [],
            'payment_behavior' => 'Not available yet',
            'audit_log' => [],
            'rate' => 0,
            'prev' => 0,
            'curr' => 0,
            'prev_reading' => 0,
            'curr_reading' => 0,
            'prev_reading_date' => 'N/A',
            'curr_reading_date' => 'N/A',
        ];
    };

    Route::get('/dashboard', function () use ($buildEmptyBill) {
        $user = \Illuminate\Support\Facades\Auth::user();
        $lots = $user->lots;
        $selectedLotId = request('lot_id') ?: session('resident_selected_lot_id');
        if ($selectedLotId && !$lots->contains('id', $selectedLotId)) {
            $selectedLotId = null;
        }
        if (!$selectedLotId) {
            $selectedLotId = $lots->first()?->id;
        }
        if ($selectedLotId) {
            session(['resident_selected_lot_id' => $selectedLotId]);
        }
        $selectedLot = $lots->firstWhere('id', $selectedLotId) ?? $lots->first();

        $elecBills = getElectricalBills(request('cycle'), true, $user->id, $selectedLotId);
        $waterBills = getWaterBills(request('cycle'), true, $user->id, $selectedLotId);

        $elecBill = collect($elecBills)->first(function($b) use ($user) {
            return (isset($b['resident_id']) && $b['resident_id'] === $user->id) || ($b['resident'] ?? '') === $user->name;
        }) ?? $buildEmptyBill('electricity', $user, $selectedLot);

        $waterBill = collect($waterBills)->first(function($b) use ($user) {
            return (isset($b['resident_id']) && $b['resident_id'] === $user->id) || ($b['resident'] ?? '') === $user->name;
        }) ?? $buildEmptyBill('water', $user, $selectedLot);

        $activeIncidentsCount = \App\Models\Incident::where('resident_id', $user->id)
            ->where('status', '!=', 'resolved')
            ->count();

        archiveOldAnnouncements();
        $announcements = \App\Models\Announcement::where(function ($q) {
            $q->where('status', '!=', 'Archived')->orWhereNull('status');
        })->orderBy('created_at', 'desc')->take(10)->get();

        $now = \Carbon\Carbon::now();
        $calendarBillsQuery = \App\Models\UtilityBill::where('resident_id', $user->id)
            ->whereNotNull('due_date')
            ->whereYear('due_date', $now->year)
            ->whereMonth('due_date', $now->month);
        if ($selectedLotId) {
            $calendarBillsQuery->where(function ($q) use ($selectedLotId) {
                $q->where('lot_id', $selectedLotId)->orWhereNull('lot_id');
            });
        }
        $calendarEvents = $calendarBillsQuery->orderBy('due_date')->get()->map(function ($b) {
            $isPaid = strtolower((string) $b->status) === 'paid';
            $due = \Carbon\Carbon::parse($b->due_date);
            $isOverdue = !$isPaid && $due->isPast() && !$due->isToday();
            $totalAmount = (float) $b->amount + (float) ($b->previous_balance ?? 0);
            $remaining = max(0, $totalAmount - (float) ($b->total_paid ?? 0));
            $displayAmt = $isPaid ? (float) ($b->total_paid ?: $totalAmount) : ($remaining > 0 ? $remaining : $totalAmount);
            $isWater = strtolower((string) $b->type) === 'water';

            return [
                'id' => 'bill-' . $b->id,
                'title' => ($isWater ? '💧 Water' : '⚡ Elec') . ($isPaid ? ' Paid' : ' Due') . ' • ₱' . number_format($displayAmt, 2),
                'start' => $due->format('Y-m-d'),
                'url' => $isWater ? '/resident/water' : '/resident/electricity',
                'backgroundColor' => $isPaid ? '#dcfce7' : ($isOverdue ? '#fee2e2' : ($isWater ? '#e0f2fe' : '#fef3c7')),
                'borderColor' => $isPaid ? '#10b981' : ($isOverdue ? '#ef4444' : ($isWater ? '#0284c7' : '#f59e0b')),
                'textColor' => $isPaid ? '#065f46' : ($isOverdue ? '#991b1b' : ($isWater ? '#075985' : '#92400e')),
                'extendedProps' => [
                    'type' => $isWater ? 'Water' : 'Electricity',
                    'status' => $isPaid ? 'Paid' : ($isOverdue ? 'Overdue' : 'Due'),
                    'amount' => $displayAmt,
                    'period' => $b->billing_period ? \Carbon\Carbon::parse($b->billing_period)->format('M Y') : $due->format('M Y'),
                ],
            ];
        })->values();

        return view('resident.dashboard', [
            'elecBill' => $elecBill,
            'waterBill' => $waterBill,
            'activeIncidentsCount' => $activeIncidentsCount,
            'announcements' => $announcements,
            'lots' => $lots,
            'selectedLot' => $selectedLot,
            'selectedLotId' => $selectedLotId,
            'calendarEvents' => $calendarEvents,
        ]);
    });
    Route::get('/profile', function () {
        return view('resident.profile');
    });
    Route::put('/profile/password', function (\Illuminate\Http\Request $request) {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.required' => 'Please enter your current password.',
            'current_password.current_password' => 'Your current password is incorrect. Please check and try again.',
            'password.required' => 'Please enter a new password.',
            'password.min' => 'New password must be at least 8 characters long.',
            'password.confirmed' => 'Confirm New Password does not match your new password.',
            'password.different' => 'New password must be different from your current password.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        \Illuminate\Support\Facades\Auth::user()->update([
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
            'must_change_password' => false,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully.'
        ]);
    });
    Route::get('/map', function () {
        $user = \Illuminate\Support\Facades\Auth::user();
        $lots = $user ? $user->lots()->get() : collect();
        $selectedLotId = request('lot_id') ?: session('resident_selected_lot_id');
        if ($selectedLotId && !$lots->contains('id', $selectedLotId)) {
            $selectedLotId = null;
        }
        if (!$selectedLotId) {
            $selectedLotId = $lots->first()?->id;
        }
        if ($selectedLotId) {
            session(['resident_selected_lot_id' => $selectedLotId]);
        }
        $selectedLot = $lots->firstWhere('id', $selectedLotId) ?? $lots->first();

        return view('resident.map', compact('lots', 'selectedLot'));
    });
    Route::get('/visitors', function () {
        return view('resident.visitors.index');
    });

    Route::get('/bills/history/{type}', function ($type) {
        if (!in_array($type, ['electricity', 'water'])) abort(404);
        
        $user = \Illuminate\Support\Facades\Auth::user();
        
        $latestBill = \App\Models\UtilityBill::where('resident_id', $user->id)
            ->where('type', $type)
            ->orderBy('created_at', 'desc')
            ->first();
            
        $query = \App\Models\UtilityBill::with('payments')
            ->where('resident_id', $user->id)
            ->where('type', $type)
            ->orderBy('created_at', 'desc');
        if (request('lot_id')) {
            $query->where('lot_id', request('lot_id'));
        }
        // Allow residents access to all their statements (both paid and unpaid)
        $bills = $query->get();
        return view('resident.history', compact('bills', 'type'));
    });

    Route::get('/bills/history/{type}/pdf/{id}', function ($type, $id) {
        $bill = \App\Models\UtilityBill::with(['user', 'lot', 'payments'])->findOrFail($id);
        $user = \Illuminate\Support\Facades\Auth::user();
        $userLotIds = $user->lots()->pluck('lots.id');
        $isOwner = ($bill->resident_id === $user->id) || ($userLotIds->contains($bill->lot_id));
        if (!$isOwner) abort(403);
        
        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'portrait');
        $pdf->loadView('resident.bill_pdf', compact('bill'));
        $isPaid = strtolower((string) $bill->status) === 'paid';
        $prefix = $isPaid ? 'Receipt_' : 'Statement_of_Account_';
        return $pdf->stream($prefix . $type . '_' . \Carbon\Carbon::parse($bill->created_at)->format('Y_m') . '.pdf');
    });

    Route::get('/electricity', function () use ($buildEmptyBill) {
        $user = \Illuminate\Support\Facades\Auth::user();
        $lots = $user->lots;
        $selectedLotId = request('lot_id') ?: session('resident_selected_lot_id');
        if ($selectedLotId && !$lots->contains('id', $selectedLotId)) {
            $selectedLotId = null;
        }
        if (!$selectedLotId) {
            $selectedLotId = $lots->first()?->id;
        }
        if ($selectedLotId) {
            session(['resident_selected_lot_id' => $selectedLotId]);
        }
        $selectedLot = $lots->firstWhere('id', $selectedLotId) ?? $lots->first();

        $elecBills = getElectricalBills(request('cycle'), true, $user->id, $selectedLotId);
        $providerManaged = $selectedLot ? $selectedLot->provider_managed : false;

        $elecBill = collect($elecBills)->first(function($b) use ($user) {
            return (isset($b['resident_id']) && $b['resident_id'] === $user->id) || ($b['resident'] ?? '') === $user->name;
        }) ?? $buildEmptyBill('electricity', $user, $selectedLot);

        return view('resident.electricity', [
            'elecBill' => $elecBill,
            'lots' => $lots,
            'selectedLot' => $selectedLot,
            'selectedLotId' => $selectedLotId,
        ]);
    });
    Route::get('/water', function () use ($buildEmptyBill) {
        $user = \Illuminate\Support\Facades\Auth::user();
        $lots = $user->lots;
        $selectedLotId = request('lot_id') ?: session('resident_selected_lot_id');
        if ($selectedLotId && !$lots->contains('id', $selectedLotId)) {
            $selectedLotId = null;
        }
        if (!$selectedLotId) {
            $selectedLotId = $lots->first()?->id;
        }
        if ($selectedLotId) {
            session(['resident_selected_lot_id' => $selectedLotId]);
        }
        $selectedLot = $lots->firstWhere('id', $selectedLotId) ?? $lots->first();

        $waterBills = getWaterBills(request('cycle'), true, $user->id, $selectedLotId);

        $waterBill = collect($waterBills)->first(function($b) use ($user) {
            return (isset($b['resident_id']) && $b['resident_id'] === $user->id) || ($b['resident'] ?? '') === $user->name;
        }) ?? $buildEmptyBill('water', $user, $selectedLot);

        return view('resident.water', [
            'waterBill' => $waterBill,
            'lots' => $lots,
            'selectedLot' => $selectedLot,
            'selectedLotId' => $selectedLotId,
        ]);
    });

    Route::get('/incidents', function () {
        $user = \Illuminate\Support\Facades\Auth::user();
        $reports = \App\Models\Incident::where('resident_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get();
        $dutyContact = getOnDutyGuardEmergencyContact();
        $admin = \App\Models\User::role('Admin')->whereNotNull('contact_number')->first();
        $adminPhone = $dutyContact['phone'] ?: ($admin?->contact_number ?? null);

        return view('resident.incidents', [
            'incidents' => $reports,
            'adminPhone' => $adminPhone,
            'dutyContact' => $dutyContact,
        ]);
    });
    Route::post('/incidents', function (\Illuminate\Http\Request $request) {
        $validated = $request->validate([
            'subject' => 'required|string|max:255',
            'type' => 'required|string|max:100',
            'description' => 'required|string',
            'incident_date' => 'nullable|string|max:100',
            'photos' => 'nullable',
            'photos.*' => 'nullable|file|image|mimes:jpeg,png,jpg,webp,gif|max:5120',
            'video' => 'nullable|file|mimes:mp4,webm,mov,quicktime|max:102400',
        ]);

        $imageUrls = [];

        // 1. Handle multipart photo files
        if ($request->hasFile('photos')) {
            $uploadedPhotos = $request->file('photos');
            if (is_array($uploadedPhotos)) {
                foreach ($uploadedPhotos as $photoFile) {
                    if (count($imageUrls) >= 3) break;
                    if ($photoFile && $photoFile->isValid()) {
                        $storedPath = $photoFile->store('incidents', 'public');
                        $imageUrls[] = '/storage/' . $storedPath;
                    }
                }
            }
        }

        // 2. Fallback: Handle base64 photos if sent as JSON payload
        $base64Photos = $request->input('photos');
        if (empty($imageUrls) && is_array($base64Photos) && count($base64Photos) > 0) {
            foreach ($base64Photos as $photo) {
                if (count($imageUrls) >= 3) break;
                if (is_string($photo) && preg_match('/^data:image\/(\w+);base64,/', $photo, $type)) {
                    $photoData = substr($photo, strpos($photo, ',') + 1);
                    $type = strtolower($type[1]);
                    if (in_array($type, ['jpg', 'jpeg', 'gif', 'png', 'webp'])) {
                        $photoData = str_replace(' ', '+', $photoData);
                        $photoDecoded = base64_decode($photoData);
                        if ($photoDecoded !== false) {
                            $filename = 'incidents/' . \Illuminate\Support\Str::random(20) . '.' . $type;
                            \Illuminate\Support\Facades\Storage::disk('public')->put($filename, $photoDecoded);
                            $imageUrls[] = '/storage/' . $filename;
                        }
                    }
                }
            }
        }

        // 3. Handle video upload
        $videoUrl = null;
        if ($request->hasFile('video') && $request->file('video')->isValid()) {
            $videoPath = $request->file('video')->store('incidents/videos', 'public');
            $videoUrl = '/storage/' . $videoPath;
        }

        $occurredDate = null;
        if (!empty($request->input('incident_date'))) {
            try {
                $occurredDate = \Carbon\Carbon::parse($request->input('incident_date'));
            } catch (\Exception $e) {}
        }

        $desc = $validated['description'];
        if ($occurredDate) {
            $desc = "[Occurred: " . $occurredDate->format('M d, Y h:i A') . "]\n\n" . $desc;
        }

        $inc = \App\Models\Incident::create([
            'subject' => $validated['subject'],
            'type' => $validated['type'],
            'description' => $desc,
            'status' => \App\Enums\IncidentStatus::NoAction->value,
            'resident_id' => \Illuminate\Support\Facades\Auth::id(),
            'reporter_name' => \Illuminate\Support\Facades\Auth::user()?->name,
            'image_url' => count($imageUrls) > 0 ? json_encode($imageUrls) : null,
            'video_url' => $videoUrl,
        ]);

        if ($occurredDate) {
            $inc->created_at = $occurredDate;
            $inc->save();
        }
        
        $admins = \App\Models\User::role('Admin')->get();
        foreach ($admins as $admin) {
            $admin->notify(new \App\Notifications\WebAndPushNotification(
                'New Incident Report',
                'A new incident report "' . $inc->subject . '" has been submitted by a resident.',
                'incident'
            ));

            if (
                strtolower((string) ($admin->status ?? '')) !== 'archived'
                && !empty($admin->email)
                && !str_ends_with($admin->email, '@buyers.invalid')
            ) {
                try {
                    \Illuminate\Support\Facades\Mail::to($admin->email)->send(
                        new \App\Mail\NewIncidentReportedMail($inc)
                    );
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning(
                        'Failed to send new incident email to ' . $admin->email . ': ' . $e->getMessage()
                    );
                }
            }
        }

        return response()->json([
            'success' => true,
            'id' => $inc->id,
            'reference_id' => 'INC-' . str_pad($inc->id, 5, '0', STR_PAD_LEFT),
        ]);
    });

    Route::put('/incidents/{id}/status', function (\Illuminate\Http\Request $request, $id) {
        $user = \Illuminate\Support\Facades\Auth::user();
        if (!$user->hasAnyRole(['Admin', 'Security Guard'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. Only administration can update incident statuses.'], 403);
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'status' => ['required', \Illuminate\Validation\Rule::in([\App\Enums\IncidentStatus::Progress->value, \App\Enums\IncidentStatus::Resolved->value])],
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Invalid incident status. Allowed: ' . implode(', ', \App\Enums\IncidentStatus::values()) . '.'], 422);
        }

        $inc = \App\Models\Incident::whereKey($id)->first();
        if ($inc) {
            $inc->update(['status' => $request->input('status')]);
            if ($inc->user) {
                $inc->user->notify(new \App\Notifications\WebAndPushNotification(
                    'Incident Report Update',
                    "Your incident report '{$inc->subject}' status has been updated to: {$request->input('status')}.",
                    'incident'
                ));
                try {
                    \App\Helpers\SmsHelper::sendIncidentUpdateSms($inc, (string) $request->input('status'), null);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Failed to send incident status SMS: ' . $e->getMessage());
                }
            }
            return response()->json(['success' => true]);
        }
        return response()->json(['success' => false, 'message' => 'Incident not found.'], 404);
    });
    Route::get('/notifications', function () {
        $user = \Illuminate\Support\Facades\Auth::user();
        $user->unreadNotifications->markAsRead();
        
        $announcements = \App\Models\Announcement::orderBy('created_at', 'desc')->get();
        $systemNotifications = $user->notifications()->get();
        
        return view('resident.notifications', [
            'announcements' => $announcements,
            'systemNotifications' => $systemNotifications
        ]);
    });
});

Route::get('/visitor-pin', function () {
    return view('visitor-pin');
});

Route::get('/routing-guide', function () {
    return view('visitor.routing');
});

// Highway Navigation Route Proxy (100% Free, cached highway routing)
Route::get('/api/navigation/highway-route', [\App\Http\Controllers\HighwayNavigationController::class, 'getRoute'])->name('navigation.highway-route');

// Direct Visitor Pass Route (from SMS Link - no manual PIN input required)
Route::get('/v/{token}', [\App\Http\Controllers\VisitorController::class, 'showDirectPass'])->name('visitor.direct-pass');
Route::get('/api/v/{token}/status', [\App\Http\Controllers\VisitorController::class, 'checkDirectPassStatus'])->name('visitor.direct-pass.status');

// Finance Officer Portal Routes
Route::prefix('finance')->middleware(['auth', 'role:Finance Officer'])->group(function () {
    Route::get('/dashboard', function () {
        $elecCycles = getValidBillingCycles('electricity');
        $waterCycles = getValidBillingCycles('water');

        $initialUtility = request('utility') === 'water' ? 'water' : 'elec';
        $activeCycles = $initialUtility === 'water' ? $waterCycles : $elecCycles;

        $requestedCycle = request('cycle');
        $cycle = null;
        if (is_string($requestedCycle) && preg_match('/^\d{4}-\d{2}$/', $requestedCycle)) {
            $cycle = $requestedCycle;
        }

        if (!empty($activeCycles)) {
            $hasRequestedCycle = $cycle && collect($activeCycles)->contains('cycle', $cycle);
            if (!$hasRequestedCycle) {
                $cycle = $activeCycles[0]['cycle'];
            }
        } else {
            $cycle = null;
        }

        try {
            $dt = $cycle ? \Carbon\Carbon::createFromFormat('Y-m', $cycle)->startOfMonth() : now()->startOfMonth();
        } catch (\Exception $e) {
            $dt = now()->startOfMonth();
            $cycle = !empty($activeCycles) ? $activeCycles[0]['cycle'] : null;
        }

        $lots = \App\Models\Lot::has('users')->with([
            'users',
            'utilityBills' => function ($q) {
                $q->orderByRaw('COALESCE(billing_period, created_at) DESC');
            }
        ])->get()->sort(function ($a, $b) {
            $cmp = strnatcasecmp((string) $a->block, (string) $b->block);
            if ($cmp !== 0) return $cmp;
            return strnatcasecmp((string) $a->lot_number, (string) $b->lot_number);
        })->values();

        $houses = [];
        foreach ($lots as $lot) {
            $user = $lot->users->first();
            $elecBills = $lot->utilityBills->where('type', 'electricity');
            $waterBills = $lot->utilityBills->where('type', 'water');

            $elec_bill = $elecBills->filter(function ($b) use ($dt) {
                $c = \Carbon\Carbon::parse($b->billing_period ?: $b->created_at);
                return $c->year == $dt->year && $c->month == $dt->month;
            })->first();

            $water_bill = $waterBills->filter(function ($b) use ($dt) {
                $c = \Carbon\Carbon::parse($b->billing_period ?: $b->created_at);
                return $c->year == $dt->year && $c->month == $dt->month;
            })->first();

            // Electricity Baseline & Readings
            $prev_elec = 0.0;
            $curr_elec = null;
            $is_baseline_elec = false;
            $is_elec_billed = false;
            if ($elec_bill) {
                $prev_elec = (float)($elec_bill->previous_reading ?? 0);
                $has_valid_elec_reading = ($elec_bill->current_reading !== null && (float)$elec_bill->current_reading > 0 && (float)$elec_bill->current_reading >= (float)$elec_bill->previous_reading);
                $is_elec_billed = ((float)$elec_bill->usage_value > 0 || $has_valid_elec_reading);
                $curr_elec = $is_elec_billed ? (float)$elec_bill->current_reading : null;
                $priorElecBill = $elecBills->filter(function ($b) use ($dt) {
                    $c = \Carbon\Carbon::parse($b->billing_period ?: $b->created_at);
                    return $c->lt($dt);
                })->first();
                if (!$priorElecBill || $prev_elec == 0) {
                    $is_baseline_elec = true;
                }
            } else {
                $latest_elec = $elecBills->first();
                if ($latest_elec) {
                    $prev_elec = (float)($latest_elec->current_reading ?? $latest_elec->previous_reading ?? 0);
                } else {
                    $is_baseline_elec = true;
                }
            }

            // Water Baseline & Readings
            $prev_water = 0.0;
            $curr_water = null;
            $is_baseline_water = false;
            $is_water_billed = false;
            if ($water_bill) {
                $prev_water = (float)($water_bill->previous_reading ?? 0);
                $has_valid_water_reading = ($water_bill->current_reading !== null && (float)$water_bill->current_reading > 0 && (float)$water_bill->current_reading >= (float)$water_bill->previous_reading);
                $is_water_billed = ((float)$water_bill->usage_value > 0 || $has_valid_water_reading);
                $curr_water = $is_water_billed ? (float)$water_bill->current_reading : null;
                $priorWaterBill = $waterBills->filter(function ($b) use ($dt) {
                    $c = \Carbon\Carbon::parse($b->billing_period ?: $b->created_at);
                    return $c->lt($dt);
                })->first();
                if (!$priorWaterBill || $prev_water == 0) {
                    $is_baseline_water = true;
                }
            } else {
                $latest_water = $waterBills->first();
                if ($latest_water) {
                    $prev_water = (float)($latest_water->current_reading ?? $latest_water->previous_reading ?? 0);
                } else {
                    $is_baseline_water = true;
                }
            }

            // Status resolution - Finance Officer portal only tracks Pending vs Billed (payment tracking is admin-only)
            $elec_status = ($elec_bill && $is_elec_billed) ? 'Billed' : 'Pending';
            $water_status = ($water_bill && $is_water_billed) ? 'Billed' : 'Pending';

            $houses[] = [
                'block' => $lot->block,
                'lot' => $lot->lot_number,
                'elec_status' => $elec_status,
                'water_status' => $water_status,
                'has_elec_bill' => (bool)$elec_bill,
                'has_water_bill' => (bool)$water_bill,
                'prev_elec' => $prev_elec,
                'curr_elec' => $curr_elec,
                'is_baseline_elec' => $is_baseline_elec,
                'prev_water' => $prev_water,
                'curr_water' => $curr_water,
                'is_baseline_water' => $is_baseline_water,
                'prev_balance_elec' => (float)($elec_bill?->previous_balance ?? 0),
                'prev_balance_water' => (float)($water_bill?->previous_balance ?? 0),
                'resident' => $user?->name ?? 'Occupied',
                'provider_managed' => (bool)$lot->provider_managed
            ];
        }

        usort($houses, function ($a, $b) {
            $cmp = strnatcasecmp((string) ($a['block'] ?? ''), (string) ($b['block'] ?? ''));
            if ($cmp !== 0) return $cmp;
            return strnatcasecmp((string) ($a['lot'] ?? ''), (string) ($b['lot'] ?? ''));
        });

        return view('finance.dashboard', [
            'houses' => $houses,
            'validCycles' => $activeCycles,
            'elecCycles' => $elecCycles,
            'waterCycles' => $waterCycles,
            'currentCycle' => $cycle,
            'initialUtility' => $initialUtility,
        ]);
    });

    Route::post('/api/billing/reading', function (\Illuminate\Http\Request $request) {
        $type = $request->input('type');
        if (!in_array($type, ['electricity', 'water'])) {
            return response()->json(['success' => false, 'message' => 'Invalid utility type.'], 422);
        }

        $lotStr = $request->input('lot');
        $blockStr = $request->input('block');

        $lot = \App\Models\Lot::where('block', $blockStr)->where('lot_number', $lotStr)->first();
        if (!$lot) {
            return response()->json(['success' => false, 'message' => 'Lot not found.'], 404);
        }

        if ($type === 'electricity' && $lot->provider_managed) {
            return response()->json(['success' => false, 'message' => 'Electricity for this lot is directly managed by CASURECO and cannot be billed.'], 422);
        }

        $cycle = $request->input('cycle');
        if (empty($cycle) || !is_string($cycle) || !preg_match('/^\d{4}-\d{2}$/', $cycle)) {
            return response()->json(['success' => false, 'message' => 'Invalid or missing billing cycle.'], 422);
        }
        try {
            $dt = \Carbon\Carbon::createFromFormat('Y-m', $cycle)->startOfMonth();
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Invalid billing cycle format.'], 422);
        }

        $bill = \App\Models\UtilityBill::where('lot_id', $lot->id)
            ->where('type', $type)
            ->where(function ($q) use ($dt) {
                $q->whereDate('billing_period', $dt->toDateString())
                  ->orWhere(function ($sub) use ($dt) {
                      $sub->whereNull('billing_period')
                          ->whereYear('created_at', $dt->year)
                          ->whereMonth('created_at', $dt->month);
                  });
            })->first();

        if (!$bill) {
            $cycleExists = \App\Models\UtilityBill::where('type', $type)
                ->where(function ($q) use ($dt) {
                    $q->whereDate('billing_period', $dt->toDateString())
                      ->orWhere(function ($sub) use ($dt) {
                          $sub->whereNull('billing_period')
                              ->whereYear('created_at', $dt->year)
                              ->whereMonth('created_at', $dt->month);
                      });
                })->exists();

            $message = $cycleExists
                ? "Cannot input reading: Block {$blockStr}, Lot {$lotStr} does not have a {$type} bill in the {$dt->format('F Y')} cycle."
                : "Cannot input reading: Admin has not generated a billing cycle for {$dt->format('F Y')}.";

            return response()->json(['success' => false, 'message' => $message], 403);
        }

        if ($bill->status === \App\Enums\BillStatus::Paid->value) {
            return response()->json(['success' => false, 'message' => 'This bill has already been marked as Paid. Readings cannot be modified.'], 422);
        }

        $prevReading = round((float) $request->input('previous_reading', $bill->previous_reading ?? 0), 2);
        $currReading = round((float) $request->input('current_reading', 0), 2);

        if ($currReading < $prevReading) {
            return response()->json([
                'success' => false,
                'message' => "Current reading ({$currReading}) cannot be lower than previous reading ({$prevReading})."
            ], 422);
        }

        $usage = round($currReading - $prevReading, 2);

        // Rates & Min Tier Calculation
        if ($type === 'water') {
            $minWaterM3 = (float) (\App\Models\Setting::find('water_min_m3')?->value ?? 10);
            $minWaterRate = (float) (\App\Models\Setting::find('water_min_rate')?->value ?? 250);
            $rate = (float) (\App\Models\Setting::find('water_rate')?->value ?? 15);

            if ($usage <= $minWaterM3) {
                $amount = $minWaterRate;
            } else {
                $amount = round($minWaterRate + (($usage - $minWaterM3) * $rate), 2);
            }
        } else {
            $rate = (float) (\App\Models\Setting::find('elec_rate')?->value ?? 10);
            $amount = round($usage * $rate, 2);
        }

        // Update Bill preserving Admin Due Date
        $updateData = [
            'previous_reading' => $prevReading,
            'current_reading' => $currReading,
            'current_reading_date' => now()->toDateString(),
            'usage_value' => $usage,
            'amount' => $amount,
        ];

        if (!$bill->due_date) {
            $updateData['due_date'] = $dt->copy()->addDays(30)->toDateString();
        }

        $bill->update($updateData);

        $user = $lot->users->first();
        if ($user) {
            updateResidentBehavior($user);

            if (!empty($user->contact_number)) {
                $dueDateStr = $bill->due_date ? \Carbon\Carbon::parse($bill->due_date)->format('M d, Y') : $dt->copy()->addDays(30)->format('M d, Y');
                $amtStr = number_format($amount, 2);
                $totalDue = round($amount + (float)$bill->previous_balance, 2);
                $totalStr = number_format($totalDue, 2);

                $msg = "Althesa Subd: Your {$type} bill for {$dt->format('M Y')} is P{$amtStr}";
                if ((float)$bill->previous_balance > 0) {
                    $msg .= " (Total due with arrears: P{$totalStr})";
                }
                $msg .= ". Due on {$dueDateStr}. Please settle on time to avoid penalties.";

                \App\Helpers\SmsHelper::sendSms($user->contact_number, $msg);
            }
        }

        return response()->json([
            'success' => true,
            'bill' => [
                'previous_reading' => $prevReading,
                'current_reading' => $currReading,
                'usage' => $usage,
                'amount' => $amount,
                'previous_balance' => (float)$bill->previous_balance,
                'total_due' => round($amount + (float)$bill->previous_balance, 2),
                'due_date' => $bill->due_date ? \Carbon\Carbon::parse($bill->due_date)->format('M d, Y') : null
            ]
        ]);
    });

    Route::get('/profile', function () {
        return view('finance.profile');
    })->name('finance.profile');

    Route::put('/profile/password', function (\Illuminate\Http\Request $request) {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first()
            ], 422);
        }

        \Illuminate\Support\Facades\Auth::user()->update([
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
            'must_change_password' => false,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully.'
        ]);
    });
});

/* =========================================================================
   PHASE 4 ROUTES
   ========================================================================= */

Route::get('/admin/api/billing/cycle-status', function (\Illuminate\Http\Request $request) {
    $type = $request->input('type', 'electricity');
    if (!in_array($type, ['electricity', 'water'])) {
        return response()->json(['success' => false, 'message' => 'Invalid utility type.'], 422);
    }

    $tz = config('app.timezone', 'Asia/Manila');

    $latestBill = \App\Models\UtilityBill::where('type', $type)
        ->orderByRaw('COALESCE(billing_period, created_at) DESC')
        ->first();

    $lotsQuery = \App\Models\Lot::has('users')->with('users');
    if ($type === 'electricity') {
        $lotsQuery->where('provider_managed', false);
    }
    $eligibleLots = $lotsQuery->get();
    $totalEligibleLots = $eligibleLots->count();
    $eligibleLotIds = $eligibleLots->pluck('id')->all();

    $settings = [
        'rate' => (float)(\App\Models\Setting::find($type === 'electricity' ? 'elec_rate' : 'water_rate')?->value ?? ($type === 'electricity' ? 10 : 30)),
        'penalty' => (float)(\App\Models\Setting::find($type . '_penalty')?->value ?? 5),
        'water_min_m3' => (float)(\App\Models\Setting::find('water_min_m3')?->value ?? 10),
        'water_min_rate' => (float)(\App\Models\Setting::find('water_min_rate')?->value ?? 250),
    ];

    if (!$latestBill) {
        $now = now($tz);
        $suggestedPrev = $now->copy()->subMonth()->format('Y-m-d');
        $suggestedCurr = $now->format('Y-m-d');
        $suggestedDue = $now->copy()->addDays(15)->format('Y-m-d');
        return response()->json([
            'success' => true,
            'has_active_cycle' => false,
            'active_cycle' => null,
            'next_cycle' => [
                'label' => $now->format('F Y'),
                'period' => $now->startOfMonth()->toDateString(),
                'suggested_prev_date' => $suggestedPrev,
                'suggested_curr_date' => $suggestedCurr,
                'suggested_due_date' => $suggestedDue,
                'already_generated' => false,
            ],
            'settings' => $settings,
        ]);
    }

    $activePeriodRaw = $latestBill->billing_period ?: $latestBill->created_at;
    $activePeriod = \Carbon\Carbon::parse($activePeriodRaw, $tz)->startOfMonth();

    $activeBills = \App\Models\UtilityBill::where('type', $type)
        ->where(function ($q) use ($activePeriod) {
            $q->whereDate('billing_period', $activePeriod->toDateString())
              ->orWhere(function ($sub) use ($activePeriod) {
                  $sub->whereNull('billing_period')
                      ->whereYear('created_at', $activePeriod->year)
                      ->whereMonth('created_at', $activePeriod->month);
              });
        })->get();

    $billedLotIds = $activeBills->pluck('lot_id')->all();

    $unrecordedReadingsCount = $activeBills->where('status', '!=', 'paid')->filter(function ($b) {
        return $b->current_reading === null || $b->current_reading == 0;
    })->count();

    $lastCurrDate = $latestBill->current_reading_date 
        ? \Carbon\Carbon::parse($latestBill->current_reading_date, $tz) 
        : $activePeriod->copy()->endOfMonth();

    $nextPrevDate = $lastCurrDate->format('Y-m-d');
    $nextCurrDate = $lastCurrDate->copy()->addMonth()->format('Y-m-d');
    $nextDueDate = \Carbon\Carbon::parse($nextCurrDate, $tz)->addDays(15)->format('Y-m-d');
    $nextBillingPeriod = \Carbon\Carbon::parse($nextCurrDate, $tz)->startOfMonth()->toDateString();
    $nextCycleLabel = \Carbon\Carbon::parse($nextBillingPeriod, $tz)->format('F Y');

    $nextCycleExists = \App\Models\UtilityBill::where('type', $type)
        ->whereDate('billing_period', $nextBillingPeriod)
        ->exists();

    return response()->json([
        'success' => true,
        'has_active_cycle' => true,
        'active_cycle' => [
            'label' => $activePeriod->format('F Y'),
            'period' => $activePeriod->toDateString(),
            'total_lots' => $totalEligibleLots,
            'billed_lots' => count($billedLotIds),
            'unrecorded_readings_count' => $unrecordedReadingsCount,
            'prev_reading_date' => $latestBill->previous_reading_date ? \Carbon\Carbon::parse($latestBill->previous_reading_date)->format('Y-m-d') : null,
            'curr_reading_date' => $latestBill->current_reading_date ? \Carbon\Carbon::parse($latestBill->current_reading_date)->format('Y-m-d') : null,
            'due_date' => $latestBill->due_date ? \Carbon\Carbon::parse($latestBill->due_date)->format('Y-m-d') : null,
        ],
        'next_cycle' => [
            'label' => $nextCycleLabel,
            'period' => $nextBillingPeriod,
            'suggested_prev_date' => $nextPrevDate,
            'suggested_curr_date' => $nextCurrDate,
            'suggested_due_date' => $nextDueDate,
            'already_generated' => $nextCycleExists,
        ],
        'settings' => $settings,
    ]);
});

Route::post('/admin/api/billing/generate', function (\Illuminate\Http\Request $request) {
    $type = $request->input('type'); // 'electricity' or 'water'
    if (!in_array($type, ['electricity', 'water'])) {
        return response()->json(['success' => false, 'message' => 'Invalid utility type.'], 422);
    }

    $rate = $request->input('rate');
    $penalty = $request->input('penalty', 5);
    $prevDate = $request->input('prev_date');
    $currDate = $request->input('curr_date');
    $dueDate = $request->input('due_date');

    $waterMinM3 = $request->input('water_min_m3');
    $waterMinRate = $request->input('water_min_rate');

    if (!$prevDate || !$currDate || !$dueDate) {
        return response()->json(['success' => false, 'message' => 'Please select previous reading, current reading, and due dates.'], 422);
    }

    $tz = config('app.timezone', 'Asia/Manila');
    try {
        $prev = \Carbon\Carbon::parse($prevDate, $tz)->startOfDay();
        $curr = \Carbon\Carbon::parse($currDate, $tz)->startOfDay();
        $due = \Carbon\Carbon::parse($dueDate, $tz)->startOfDay();
    } catch (\Exception $e) {
        return response()->json(['success' => false, 'message' => 'One or more dates are invalid.'], 422);
    }

    if ($prev->gte($curr)) {
        return response()->json(['success' => false, 'message' => 'Previous reading date must be before the current reading date.'], 422);
    }
    if ($due->lt($curr)) {
        return response()->json(['success' => false, 'message' => 'Due date must be on or after the current reading date.'], 422);
    }

    $latestBillForType = \App\Models\UtilityBill::where('type', $type)
        ->orderByRaw('COALESCE(billing_period, created_at) DESC')
        ->first();

    $billingPeriod = $curr->copy()->startOfMonth()->toDateString();
    $cycleLabel = \Carbon\Carbon::parse($billingPeriod, $tz)->format('F Y');

    if ($latestBillForType) {
        $latestPeriodRaw = $latestBillForType->billing_period ?: $latestBillForType->created_at;
        $activePeriod = \Carbon\Carbon::parse($latestPeriodRaw, $tz)->startOfMonth();

        if ($curr->lt($activePeriod)) {
            return response()->json([
                'success' => false,
                'message' => 'Current reading date cannot be in a past billing month. Earliest allowed: ' . $activePeriod->format('M j, Y') . '.',
            ], 422);
        }
    }

    $lock = \Illuminate\Support\Facades\Cache::lock("billing_gen_{$type}", 15);
    if (!$lock->get()) {
        return response()->json(['success' => false, 'message' => 'A cycle generation is already in progress. Please wait a moment.'], 429);
    }

    try {
        if ($rate !== null && is_numeric($rate)) {
            $settingKey = $type === 'electricity' ? 'elec_rate' : 'water_rate';
            \App\Models\Setting::updateOrCreate(['key' => $settingKey], ['value' => (float)$rate]);
        }
        if ($penalty !== null && is_numeric($penalty)) {
            \App\Models\Setting::updateOrCreate(['key' => $type . '_penalty'], ['value' => (float)$penalty]);
        }
        if ($type === 'water') {
            if ($waterMinM3 !== null && is_numeric($waterMinM3)) {
                \App\Models\Setting::updateOrCreate(['key' => 'water_min_m3'], ['value' => (float)$waterMinM3]);
            }
            if ($waterMinRate !== null && is_numeric($waterMinRate)) {
                \App\Models\Setting::updateOrCreate(['key' => 'water_min_rate'], ['value' => (float)$waterMinRate]);
            }
        }

        $lots = \App\Models\Lot::has('users')->with('users')->get();
        $generatedCount = 0;
        $alreadyExistingCount = 0;
        $skippedCasureco = 0;

        \Illuminate\Support\Facades\DB::transaction(function () use (
            $lots, $type, $billingPeriod, $prevDate, $currDate, $dueDate, $penalty, $tz,
            &$generatedCount, &$alreadyExistingCount, &$skippedCasureco
        ) {
            foreach ($lots as $lot) {
                if ($type === 'electricity' && $lot->provider_managed) {
                    $skippedCasureco++;
                    continue;
                }

                $existingBill = \App\Models\UtilityBill::where('lot_id', $lot->id)
                    ->where('type', $type)
                    ->whereDate('billing_period', $billingPeriod)
                    ->exists();

                if ($existingBill) {
                    $alreadyExistingCount++;
                    continue;
                }

                $user = $lot->users->first();

                $lastBill = \App\Models\UtilityBill::where('lot_id', $lot->id)
                    ->where('type', $type)
                    ->whereDate('billing_period', '<', $billingPeriod)
                    ->orderByRaw('COALESCE(billing_period, created_at) DESC')
                    ->first();

                // Safe previous reading carryover (protect meter baseline)
                $prevReading = 0;
                if ($lastBill) {
                    if ($lastBill->current_reading !== null && $lastBill->current_reading > 0) {
                        $prevReading = $lastBill->current_reading;
                    } elseif ($lastBill->previous_reading > 0) {
                        $prevReading = $lastBill->previous_reading;
                    }
                }

                // Overdue-aware carried balance
                $carriedBalance = 0;
                if ($lastBill && $lastBill->status !== 'paid') {
                    $totalDueBeforePenalty = (float)$lastBill->amount + (float)$lastBill->previous_balance;
                    $penaltyAmt = 0;
                    $isOverdue = $lastBill->due_date && \Carbon\Carbon::parse($lastBill->due_date, $tz)->endOfDay()->isPast();
                    if ($isOverdue || $lastBill->is_at_risk) {
                        $penaltyRatePercent = (float)($penalty ?? (\App\Models\Setting::where('key', $type . '_penalty')->value('value') ?: 5));
                        $penaltyAmt = $totalDueBeforePenalty * ($penaltyRatePercent / 100);
                    }
                    $totalPaid = (float)\App\Models\Payment::where('utility_bill_id', $lastBill->id)->sum('amount_paid');
                    $carriedBalance = max(0, ($totalDueBeforePenalty + $penaltyAmt) - $totalPaid);
                }

                try {
                    $bill = \App\Models\UtilityBill::create([
                        'type' => $type,
                        'resident_id' => $user?->id,
                        'billed_to_name' => $user?->name,
                        'lot_id' => $lot->id,
                        'previous_reading' => $prevReading,
                        'previous_reading_date' => $prevDate,
                        'current_reading_date' => $currDate,
                        'current_reading' => 0,
                        'usage_value' => 0,
                        'amount' => 0,
                        'previous_balance' => $carriedBalance,
                        'due_date' => $dueDate,
                        'status' => \App\Enums\BillStatus::Unpaid->value,
                        'is_at_risk' => false,
                        'billing_period' => $billingPeriod,
                    ]);
                    if ($currDate) {
                        $bill->created_at = \Carbon\Carbon::parse($currDate, $tz)->startOfDay();
                        $bill->save();
                    }
                    $generatedCount++;
                } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                    $alreadyExistingCount++;
                }
            }
        });

        if ($generatedCount === 0) {
            if ($skippedCasureco > 0 && $alreadyExistingCount === 0) {
                return response()->json(['success' => false, 'message' => 'No bills generated. All assigned lots are managed by CASURECO.']);
            }
            if ($alreadyExistingCount > 0) {
                return response()->json([
                    'success' => true,
                    'already_exists' => true,
                    'message' => "The billing cycle for {$cycleLabel} is already active with all eligible lots generated. No duplicates created.",
                    'generated_count' => 0
                ]);
            }
            return response()->json(['success' => false, 'message' => 'No eligible residents are currently assigned to lots for this utility.']);
        }

        $successMsg = "Successfully generated {$generatedCount} bills for the new {$cycleLabel} cycle.";

        return response()->json([
            'success' => true,
            'message' => $successMsg,
            'generated_count' => $generatedCount,
            'cycle' => \Carbon\Carbon::parse($billingPeriod)->format('Y-m')
        ]);
    } finally {
        optional($lock)->release();
    }
});

Route::post('/admin/api/billing/adjust-cycle', function (\Illuminate\Http\Request $request) {
    $type = $request->input('type'); // 'electricity' or 'water'
    $rate = $request->input('rate');
    $penalty = $request->input('penalty');
    $prevDate = $request->input('prev_date');
    $currDate = $request->input('curr_date');
    $dueDate = $request->input('due_date');
    $cycle = $request->input('cycle');

    $waterMinM3 = $request->input('water_min_m3');
    $waterMinRate = $request->input('water_min_rate');

    if (!$type || !in_array($type, ['electricity', 'water'])) {
        return response()->json(['success' => false, 'message' => 'Invalid utility type.'], 422);
    }

    if (!$prevDate || !$currDate || !$dueDate) {
        return response()->json(['success' => false, 'message' => 'Please provide previous reading, current reading, and due dates.'], 422);
    }

    $tz = config('app.timezone', 'Asia/Manila');
    try {
        $prev = \Carbon\Carbon::parse($prevDate, $tz)->startOfDay();
        $curr = \Carbon\Carbon::parse($currDate, $tz)->startOfDay();
        $due = \Carbon\Carbon::parse($dueDate, $tz)->startOfDay();
    } catch (\Exception $e) {
        return response()->json(['success' => false, 'message' => 'One or more dates are invalid.'], 422);
    }

    if ($prev->gte($curr)) {
        return response()->json(['success' => false, 'message' => 'Previous reading date must be before the current reading date.'], 422);
    }
    if ($due->lt($curr)) {
        return response()->json(['success' => false, 'message' => 'Due date must be on or after the current reading date.'], 422);
    }

    // 1. Update Global Settings
    if ($rate !== null && is_numeric($rate)) {
        $settingKey = $type === 'electricity' ? 'elec_rate' : 'water_rate';
        \App\Models\Setting::updateOrCreate(['key' => $settingKey], ['value' => (float)$rate]);
    }
    if ($penalty !== null && is_numeric($penalty)) {
        \App\Models\Setting::updateOrCreate(['key' => $type . '_penalty'], ['value' => (float)$penalty]);
    }
    if ($type === 'water') {
        if ($waterMinM3 !== null && is_numeric($waterMinM3)) {
            \App\Models\Setting::updateOrCreate(['key' => 'water_min_m3'], ['value' => (float)$waterMinM3]);
        }
        if ($waterMinRate !== null && is_numeric($waterMinRate)) {
            \App\Models\Setting::updateOrCreate(['key' => 'water_min_rate'], ['value' => (float)$waterMinRate]);
        }
    }

    // 2. Locate bills for the target active cycle
    $billsQuery = \App\Models\UtilityBill::where('type', $type);
    if ($cycle) {
        try {
            $dt = \Carbon\Carbon::createFromFormat('Y-m', $cycle)->startOfMonth();
            $billsQuery->where(function ($q) use ($dt) {
                $q->whereDate('billing_period', $dt->toDateString())
                  ->orWhere(function ($sub) use ($dt) {
                      $sub->whereNull('billing_period')
                          ->whereYear('created_at', $dt->year)
                          ->whereMonth('created_at', $dt->month);
                  });
            });
        } catch (\Exception $e) {
            // fallback
        }
    } else {
        $latest = \App\Models\UtilityBill::where('type', $type)
            ->orderByRaw('COALESCE(billing_period, created_at) DESC')
            ->first();
        if ($latest) {
            $latestPeriod = \Carbon\Carbon::parse($latest->billing_period ?: $latest->created_at, $tz)->startOfMonth();
            $billsQuery->where(function ($q) use ($latestPeriod) {
                $q->whereDate('billing_period', $latestPeriod->toDateString())
                  ->orWhere(function ($sub) use ($latestPeriod) {
                      $sub->whereNull('billing_period')
                          ->whereYear('created_at', $latestPeriod->year)
                          ->whereMonth('created_at', $latestPeriod->month);
                  });
            });
        }
    }

    $bills = $billsQuery->get();
    $updatedCount = 0;

    $effRate = (float)($rate ?? ($type === 'electricity' ? \App\Models\Setting::find('elec_rate')?->value ?? 10 : \App\Models\Setting::find('water_rate')?->value ?? 30));
    $effMinM3 = (float)($waterMinM3 ?? \App\Models\Setting::find('water_min_m3')?->value ?? 10);
    $effMinRate = (float)($waterMinRate ?? \App\Models\Setting::find('water_min_rate')?->value ?? 250);

    foreach ($bills as $bill) {
        $bill->previous_reading_date = $prevDate;
        $bill->current_reading_date = $currDate;
        $bill->due_date = $dueDate;

        // Recalculate amount only for unpaid bills that already have a recorded meter reading
        if ($bill->status !== 'paid') {
            $hasRecordedReading = ((float)$bill->usage_value > 0)
                || ($bill->current_reading !== null && (float)$bill->current_reading > 0 && (float)$bill->current_reading >= (float)$bill->previous_reading);

            if ($hasRecordedReading) {
                if ($type === 'electricity') {
                    $bill->amount = round((float)$bill->usage_value * $effRate, 2);
                } else {
                    $usage = (float)$bill->usage_value;
                    $bill->amount = round($usage <= $effMinM3 ? $effMinRate : $effMinRate + (($usage - $effMinM3) * $effRate), 2);
                }
            } else {
                $bill->amount = 0;
            }
        }

        $bill->save();
        $updatedCount++;
    }

    return response()->json([
        'success' => true,
        'message' => ucfirst($type) . " cycle parameters and {$updatedCount} bills updated successfully."
    ]);
});

Route::post('/admin/api/billing/disconnect', function (\Illuminate\Http\Request $request) {
    $lotNumber = $request->input('lot');
    $lot = $request->filled('block')
        ? \App\Models\Lot::where('block', $request->input('block'))->where('lot_number', $lotNumber)->first()
        : null;
    if ($lot) {
        $lot->provider_managed = true;
        $lot->save();
        return response()->json(['success' => true]);
    }
    return response()->json(['success' => false, 'message' => 'Lot not found.'], 404);
});

Route::post('/admin/api/billing/reconnect', function (\Illuminate\Http\Request $request) {
    $lotNumber = $request->input('lot');
    $lot = $request->filled('block')
        ? \App\Models\Lot::where('block', $request->input('block'))->where('lot_number', $lotNumber)->first()
        : null;
    if ($lot) {
        $lot->provider_managed = false;
        $lot->save();
        return response()->json(['success' => true]);
    }
    return response()->json(['success' => false, 'message' => 'Lot not found.'], 404);
});

Route::post('/admin/api/billing/add-balance', function (\Illuminate\Http\Request $request) {
    $id = $request->input('id');
    $balance = (float) $request->input('balance');
    $bill = \App\Models\UtilityBill::whereKey($id)->first();
    if ($bill) {
        $bill->update(['previous_balance' => $bill->previous_balance + $balance]);
        return response()->json(['success' => true]);
    }
    return response()->json(['success' => false], 404);
});

Route::post('/admin/api/billing/pay', function (\Illuminate\Http\Request $request) {
    $id = $request->input('id');
    $amount = (float) $request->input('amount');

    $bill = \App\Models\UtilityBill::whereKey($id)->first();
    if ($bill) {
        $tz = config('app.timezone', 'Asia/Manila');
        $totalDueBeforePenalty = (float) $bill->amount + (float) $bill->previous_balance;
        $isOverdue = ($bill->is_at_risk || ($bill->due_date && \Carbon\Carbon::parse($bill->due_date, $tz)->endOfDay()->isPast())) && strtolower((string) $bill->status) !== 'paid';
        $penaltyRatePercent = (float) (\App\Models\Setting::where('key', $bill->type . '_penalty')->value('value') ?: 5);
        $penalty = $isOverdue ? round($totalDueBeforePenalty * ($penaltyRatePercent / 100), 2) : 0.0;
        $totalDue = round($totalDueBeforePenalty + $penalty, 2);

        try {
            app(\App\Services\PaymentRecorder::class)->recordUtilityPayment(
                $bill,
                $amount,
                'Office',
                null,
                'TRN-' . strtoupper(\Illuminate\Support\Str::random(8)),
                now(),
                (float) $totalDue
            );
        } catch (\App\Exceptions\PaymentRejectedException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }

        if ($bill->user) {
            updateResidentBehavior($bill->user);
        }

        $newTotalPaid = (float) \App\Models\Payment::where('utility_bill_id', $bill->id)->sum('amount_paid');
        $remaining = max(0.0, round($totalDue - $newTotalPaid, 2));

        return response()->json([
            'success' => true,
            'status' => $bill->status,
            'total_paid' => $newTotalPaid,
            'remaining_balance' => $remaining,
        ]);
    }
    return response()->json(['success' => false, 'message' => 'Bill not found.'], 404);
});

/* =========================================================================
   API Endpoints for Mail / Notifications (External Integrations)
   ========================================================================= */

Route::post('/api/send-appointment-email', function (\Illuminate\Http\Request $request) {
    $email = $request->input('email', 'eighty6pharmacy@gmail.com');
    $name = $request->input('name', 'Valued Client');
    $date = $request->input('date', date('Y-m-d'));
    $time = $request->input('time', '10:00 AM');
    $type = $request->input('type', 'Site Viewing & Consultation');
    $notes = $request->input('notes', 'No notes provided.');

    try {
        \Illuminate\Support\Facades\Mail::send([], [], function ($message) use ($email, $name, $date, $time, $type, $notes) {
            $message->to($email)
                ->subject('📅 Appointment Received — Althesa Subdivision')
                ->html("
                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 16px; background: #ffffff;'>
                        <div style='background: #0f172a; padding: 20px; border-radius: 12px; text-align: center;'>
                            <h2 style='color: #ffffff; margin: 0;'>Althesa Subdivision</h2>
                            <p style='color: #94a3b8; margin: 4px 0 0 0; font-size: 13px;'>Appointment Confirmation Request</p>
                        </div>
                        <div style='padding: 20px 0;'>
                            <p style='font-size: 16px; color: #0f172a;'>Dear <strong>{$name}</strong>,</p>
                            <p style='color: #475569;'>Thank you for scheduling an appointment with Althesa Subdivision! We have received your request and your booking details are below:</p>
                            <div style='background: #f8fafc; padding: 16px; border-radius: 12px; border-left: 4px solid #10b981; margin: 20px 0;'>
                                <p style='margin: 4px 0;'><strong>📅 Date:</strong> {$date}</p>
                                <p style='margin: 4px 0;'><strong>⏰ Time:</strong> {$time}</p>
                            </div>
                            <p style='color: #475569;'>Our administration team will review your booking shortly. If approved, you will receive a follow-up email with your Gate Viewing Access PIN.</p>
                        </div>
                        <div style='border-top: 1px solid #e2e8f0; padding-top: 16px; font-size: 12px; color: #94a3b8; text-align: center;'>
                            Althesa Subdivision Management Office &bull; Contact: +63 (02) 8912-3456
                        </div>
                    </div>
                ");
        });
        return response()->json(['success' => true, 'message' => 'Confirmation email sent successfully!']);
    } catch (\Exception $e) {
        return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
    }
});

Route::post('/api/send-approval-email', function (Request $request) {
    $email = $request->input('email', 'eighty6pharmacy@gmail.com');
    $name = $request->input('name', 'Valued Client');
    $pin = $request->input('pin', rand(100000, 999999));
    $date = $request->input('date', date('Y-m-d'));

    try {
        Mail::send([], [], function ($message) use ($email, $name, $pin, $date) {
            $message->to($email)
                ->subject('🎉 Appointment Approved & Gate Access PIN — Althesa Subdivision')
                ->html("
                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 16px; background: #ffffff;'>
                        <div style='background: #059669; padding: 20px; border-radius: 12px; text-align: center;'>
                            <h2 style='color: #ffffff; margin: 0;'>Althesa Subdivision</h2>
                            <p style='color: #ecfdf5; margin: 4px 0 0 0; font-size: 13px;'>Appointment Approved</p>
                        </div>
                        <div style='padding: 20px 0;'>
                            <p style='font-size: 16px; color: #0f172a;'>Hello <strong>{$name}</strong>,</p>
                            <p style='color: #475569;'>Great news! Your appointment request for <strong>{$date}</strong> has been approved by the subdivision management office.</p>
                            <div style='background: #ecfdf5; border: 2px dashed #059669; padding: 20px; border-radius: 12px; text-align: center; margin: 20px 0;'>
                                <span style='font-size: 13px; color: #047857; text-transform: uppercase; font-weight: 700;'>Your Gate Entry Viewing PIN</span>
                                <div style='font-size: 36px; font-weight: 800; color: #047857; letter-spacing: 6px; margin-top: 8px;'>{$pin}</div>
                            </div>
                            <p style='color: #475569;'>Please present this 6-digit PIN to the security guard at Gate 1 upon your arrival.</p>
                        </div>
                        <div style='border-top: 1px solid #e2e8f0; padding-top: 16px; font-size: 12px; color: #94a3b8; text-align: center;'>
                            Althesa Subdivision Security & Management
                        </div>
                    </div>
                ");
        });
        return response()->json(['success' => true, 'message' => 'Approval email with PIN sent successfully!']);
    } catch (\Exception $e) {
        return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
    }
});

Route::post('/api/send-cancellation-email', function (Request $request) {
    $email = $request->input('email', 'eighty6pharmacy@gmail.com');
    $name = $request->input('name', 'Valued Client');
    $reason = $request->input('reason', 'Schedule conflict / fully booked.');

    try {
        Mail::send([], [], function ($message) use ($email, $name, $reason) {
            $message->to($email)
                ->subject('⚠️ Appointment Cancellation Notice — Althesa Subdivision')
                ->html("
                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 16px; background: #ffffff;'>
                        <div style='background: #dc2626; padding: 20px; border-radius: 12px; text-align: center;'>
                            <h2 style='color: #ffffff; margin: 0;'>Althesa Subdivision</h2>
                            <p style='color: #fef2f2; margin: 4px 0 0 0; font-size: 13px;'>Appointment Status Update</p>
                        </div>
                        <div style='padding: 20px 0;'>
                            <p style='font-size: 16px; color: #0f172a;'>Dear <strong>{$name}</strong>,</p>
                            <p style='color: #475569;'>We regret to inform you that your appointment request has been cancelled by the administration.</p>
                            <div style='background: #fef2f2; padding: 16px; border-radius: 12px; border-left: 4px solid #dc2626; margin: 20px 0;'>
                                <p style='margin: 0; color: #991b1b;'><strong>Reason:</strong> {$reason}</p>
                            </div>
                            <p style='color: #475569;'>If you would like to reschedule, please visit our website and submit a new booking request.</p>
                        </div>
                        <div style='border-top: 1px solid #e2e8f0; padding-top: 16px; font-size: 12px; color: #94a3b8; text-align: center;'>
                            Althesa Subdivision Management Office
                        </div>
                    </div>
                ");
        });
        return response()->json(['success' => true, 'message' => 'Cancellation notice sent successfully!']);
    } catch (\Exception $e) {
        return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
    }
});

Route::post('/api/send-visitor-pin-email', function (Request $request) {
    $email = $request->input('email', 'eighty6pharmacy@gmail.com');
    $visitorName = $request->input('visitor_name', 'Guest Visitor');
    $residentName = $request->input('resident_name', 'Resident Host');
    $pin = $request->input('pin', rand(100000, 999999));
    $date = $request->input('date', date('Y-m-d'));

    try {
        Mail::send([], [], function ($message) use ($email, $visitorName, $residentName, $pin, $date) {
            $message->to($email)
                ->subject('🎟️ Visitor Gate Entry Pass PIN — Althesa Subdivision')
                ->html("
                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 16px; background: #ffffff;'>
                        <div style='background: #0284c7; padding: 20px; border-radius: 12px; text-align: center;'>
                            <h2 style='color: #ffffff; margin: 0;'>Althesa Gate Security</h2>
                            <p style='color: #e0f2fe; margin: 4px 0 0 0; font-size: 13px;'>Visitor Authorization Code</p>
                        </div>
                        <div style='padding: 20px 0;'>
                            <p style='font-size: 16px; color: #0f172a;'>Hello <strong>{$visitorName}</strong>,</p>
                            <p style='color: #475569;'>Your visitor pass requested by <strong>{$residentName}</strong> for visit date <strong>{$date}</strong> has been approved!</p>
                            <div style='background: #e0f2fe; border: 2px dashed #0284c7; padding: 20px; border-radius: 12px; text-align: center; margin: 20px 0;'>
                                <span style='font-size: 13px; color: #0369a1; text-transform: uppercase; font-weight: 700;'>6-Digit Gate Entry PIN</span>
                                <div style='font-size: 36px; font-weight: 800; color: #0369a1; letter-spacing: 6px; margin-top: 8px;'>{$pin}</div>
                            </div>
                            <p style='color: #475569;'>Show this PIN to the security guard at Gate Control upon arrival for instant validation.</p>
                        </div>
                        <div style='border-top: 1px solid #e2e8f0; padding-top: 16px; font-size: 12px; color: #94a3b8; text-align: center;'>
                            Althesa Subdivision Gate Security System
                        </div>
                    </div>
                ");
        });
        return response()->json(['success' => true, 'message' => 'Visitor pass PIN email sent successfully!']);
    } catch (\Exception $e) {
        return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
    }
});

Route::post('/api/send-billing-warning-sms', function (\Illuminate\Http\Request $request) {
    $email = $request->input('email');
    $residentName = $request->input('resident_name', 'Resident');
    $billId = $request->input('bill_id', 'Unknown');
    $amount = $request->input('amount', '0.00');

    $nameParts = preg_split('/\s+/', trim((string) $residentName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $user = \App\Models\User::where('email', $email)->first();
    if (! $user && $nameParts !== []) {
        $user = \App\Models\User::query()
            ->where('first_name', $nameParts[0])
            ->when(count($nameParts) > 1, fn ($q) => $q->where('last_name', $nameParts[count($nameParts) - 1]))
            ->first();
    }

    if (!$user || empty($user->contact_number)) {
        return response()->json(['success' => false, 'error' => 'Resident not found or has no contact number.'], 404);
    }

    try {
        $msg = "⚠️ Urgent: Past Due Warning! Althesa Subd bill {$billId} for P{$amount} is overdue. Pls settle immediately to avoid disconnection.";
        $sent = \App\Helpers\SmsHelper::sendSms($user->contact_number, $msg);

        if ($sent) {
            return response()->json(['success' => true, 'message' => 'Billing warning SMS sent successfully!']);
        } else {
            return response()->json(['success' => false, 'error' => 'Failed to send SMS.'], 500);
        }
    } catch (\Exception $e) {
        return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
    }
});

Route::get('/api/settings', function () {
    return response()->json(\App\Models\Setting::pluck('value', 'key'));
});

Route::post('/api/settings', function (\Illuminate\Http\Request $request) {
    foreach ($request->all() as $key => $value) {
        \App\Models\Setting::updateOrCreate(['key' => $key], ['value' => (is_array($value) ? json_encode($value) : $value)]);
    }
    return response()->json(['success' => true]);
});

Route::get('/api/appointments/availability', function () {
    expirePastAppointments();
    $decoded = json_decode(\App\Models\Setting::where('key', 'unavailable_dates')->value('value') ?? '[]', true);
    $unavailableDates = is_array($decoded) ? array_values($decoded) : [];

    $tz = config('app.timezone', 'Asia/Manila');
    $appointments = \App\Models\Appointment::where('status', '!=', 'Cancelled')
        ->whereDate('date', '>=', now($tz)->toDateString())
        ->get(['date', 'time'])
        ->map(fn ($apt) => [
            'date' => $apt->date instanceof \Carbon\CarbonInterface
                ? $apt->date->format('Y-m-d')
                : \Carbon\Carbon::parse($apt->date, $tz)->format('Y-m-d'),
            'time' => $apt->time,
        ])
        ->values();

    return response()->json([
        'unavailable_dates' => $unavailableDates,
        'taken_timeslots' => $appointments
    ]);
});
