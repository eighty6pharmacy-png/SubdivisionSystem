<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Set Your New Password - Althesa Subdivision Management System">
    <title>Set Your New Password — Althesa</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/views/login.css') }}">
    <style>
        .setup-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            border-radius: 999px;
            background: rgba(59, 130, 246, 0.22);
            border: 1px solid rgba(147, 197, 253, 0.35);
            color: #bfdbfe;
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            margin-bottom: 18px;
        }

        .tutorial-progress-wrap {
            margin-top: 26px;
            margin-bottom: 14px;
        }

        .tutorial-progress-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 12px;
            font-weight: 600;
            color: #cbd5e1;
            margin-bottom: 8px;
        }

        .tutorial-progress-track {
            width: 100%;
            height: 6px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.12);
            overflow: hidden;
        }

        .tutorial-progress-fill {
            height: 100%;
            width: 0%;
            border-radius: 999px;
            background: linear-gradient(90deg, #38bdf8, #34d399);
            transition: width 0.25s ease;
        }

        .tutorial-steps {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-top: 16px;
        }

        .tutorial-step {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            padding: 15px 16px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: all 0.2s ease;
        }

        .tutorial-step.is-active {
            background: rgba(59, 130, 246, 0.16);
            border-color: rgba(147, 197, 253, 0.5);
        }

        .tutorial-step.is-done {
            background: rgba(16, 185, 129, 0.15);
            border-color: rgba(110, 231, 183, 0.45);
        }

        .tutorial-step-num {
            flex-shrink: 0;
            width: 28px;
            height: 28px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 800;
            background: rgba(255, 255, 255, 0.14);
            color: #ffffff;
            margin-top: 1px;
            transition: all 0.2s ease;
        }

        .tutorial-step.is-active .tutorial-step-num {
            background: #3b82f6;
            color: #ffffff;
        }

        .tutorial-step.is-done .tutorial-step-num {
            background: #10b981;
            color: #ffffff;
        }

        .tutorial-step-body strong {
            display: block;
            color: #ffffff;
            font-size: 14px;
            font-weight: 700;
            margin-bottom: 3px;
        }

        .tutorial-step-body span {
            display: block;
            color: rgba(255, 255, 255, 0.72);
            font-size: 12.5px;
            line-height: 1.5;
        }

        .account-pill {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 15px;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            margin-bottom: 20px;
        }

        .account-pill-name {
            font-size: 13.5px;
            font-weight: 700;
            color: #0f172a;
        }

        .account-pill-email {
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
        }

        .account-pill-role {
            flex-shrink: 0;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 4px 10px;
            border-radius: 999px;
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        .step-label-row {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 7px;
        }

        .step-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 2px 8px;
            border-radius: 999px;
            background: #eff6ff;
            color: #1d4ed8;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.25px;
            transition: all 0.2s ease;
        }

        .step-pill.done {
            background: #dcfce7;
            color: #15803d;
        }

        .setup-input {
            padding-right: 44px !important;
        }

        /* Refined vertical password requirements card */
        .pw-card {
            margin-top: 10px;
            padding: 14px 16px;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
        }

        .pw-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .pw-card-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #64748b;
        }

        .pw-strength-label {
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.01em;
            opacity: 0;
            transition: opacity 0.2s ease, color 0.2s ease;
        }

        .pw-strength-label.visible { opacity: 1; }
        .pw-strength-label.weak { color: #dc2626; }
        .pw-strength-label.fair { color: #d97706; }
        .pw-strength-label.good { color: #2563eb; }
        .pw-strength-label.strong { color: #059669; }

        .pw-meter-track {
            width: 100%;
            height: 3px;
            border-radius: 999px;
            background: #e2e8f0;
            overflow: hidden;
            margin-bottom: 12px;
        }

        .pw-meter-fill {
            height: 100%;
            width: 0%;
            border-radius: 999px;
            background: #94a3b8;
            transition: width 0.25s cubic-bezier(0.4, 0, 0.2, 1), background-color 0.25s ease;
        }

        .pw-meter-fill.weak { width: 25%; background: #ef4444; }
        .pw-meter-fill.fair { width: 50%; background: #f59e0b; }
        .pw-meter-fill.good { width: 75%; background: #2563eb; }
        .pw-meter-fill.strong { width: 100%; background: #10b981; }

        .pw-req-list {
            display: flex;
            flex-direction: column;
            gap: 9px;
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .pw-req-item {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            font-weight: 500;
            letter-spacing: -0.01em;
            color: #475569;
            line-height: 1.35;
            transition: color 0.2s ease;
        }

        .pw-req-item svg {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
        }

        .pw-req-item .icon-unmet {
            color: #cbd5e1;
        }

        .pw-req-item .icon-met {
            display: none;
            color: #10b981;
        }

        .pw-req-item.met {
            color: #065f46;
            font-weight: 600;
        }

        .pw-req-item.met .icon-unmet {
            display: none;
        }

        .pw-req-item.met .icon-met {
            display: inline-block;
        }

        .match-status {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            font-weight: 600;
            margin-top: 7px;
            min-height: 18px;
        }

        .match-status.ok {
            color: #047857;
        }

        .match-status.warn {
            color: #dc2626;
        }

        .setup-alert {
            display: none;
            padding: 11px 14px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 16px;
            line-height: 1.45;
        }

        .setup-alert.error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .setup-alert.success {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .signout-wrap {
            margin-top: 18px;
            text-align: center;
            font-size: 13px;
            color: #64748b;
        }

        .signout-btn {
            background: none;
            border: none;
            padding: 0;
            color: #2563eb;
            font-weight: 700;
            cursor: pointer;
            text-decoration: underline;
            font-size: 13px;
        }

        .signout-btn:hover {
            color: #1d4ed8;
        }

        @media (max-width: 900px) {
            .login-page {
                grid-template-columns: 1fr;
            }
            .login-visual {
                padding: 28px 24px;
            }
        }
    </style>
</head>
<body class="login-body">
@php
    $firstName = trim((string) ($user->first_name ?: explode(' ', (string) $user->name)[0] ?: 'there'));
    $roleLabel = $user->role ?: 'Member';
@endphp

<div class="login-page">
    <!-- Left Guided Tutorial Panel -->
    <div class="login-visual">
        <div class="login-visual-bg"></div>
        <div class="login-visual-grid"></div>

        <div class="login-logo">
            <img src="{{ asset('images/logo.png') }}" alt="Althesa Logo" class="login-logo-img">
            <span class="login-logo-text">Althesa</span>
        </div>

        <div class="login-visual-body">
            <div class="setup-badge">First-Time Account Setup</div>
            <h2>Welcome, <em>{{ $firstName }}!</em></h2>
            <p>
                You're signed in with a temporary password. Take a quick moment to set your own private password before entering your portal.
            </p>

            <div class="tutorial-progress-wrap">
                <div class="tutorial-progress-meta">
                    <span id="tutorial-progress-label">Step 1 of 2 — Create your new password</span>
                    <span id="tutorial-progress-pct">0%</span>
                </div>
                <div class="tutorial-progress-track">
                    <div class="tutorial-progress-fill" id="tutorial-progress-fill"></div>
                </div>
            </div>

            <div class="tutorial-steps">
                <div class="tutorial-step is-active" id="guide-step-1">
                    <div class="tutorial-step-num" id="guide-num-1">1</div>
                    <div class="tutorial-step-body">
                        <strong>Create your own new password</strong>
                        <span>Choose something easy for you to remember — at least 8 characters with a letter and a number.</span>
                    </div>
                </div>

                <div class="tutorial-step" id="guide-step-2">
                    <div class="tutorial-step-num" id="guide-num-2">2</div>
                    <div class="tutorial-step-body">
                        <strong>Confirm &amp; enter your portal</strong>
                        <span>Re-type your new password so there are no typos, then click Save to open your dashboard.</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="login-visual-footer">Required for your account security · Althesa © {{ date('Y') }}</div>
    </div>

    <!-- Right Guided Form Panel -->
    <div class="login-form-panel">
        <div class="login-form-container fade-up">
            <div class="login-form-header">
                <h1>Set Your New Password</h1>
                <p>Complete these 2 quick steps to activate your account.</p>
            </div>

            <div class="account-pill">
                <div>
                    <div class="account-pill-name">{{ $user->name ?: $firstName }}</div>
                    <div class="account-pill-email">{{ $user->email }}</div>
                </div>
                <span class="account-pill-role">{{ $roleLabel }}</span>
            </div>

            <div id="setup-alert" class="setup-alert" role="alert"></div>

            <form id="first-login-password-form" style="display:flex; flex-direction:column; gap:18px;" novalidate>
                <!-- Step 1 -->
                <div class="form-group" style="margin-bottom: 0;">
                    <div class="step-label-row">
                        <span class="step-pill" id="pill-step-1">Step 1</span>
                        <label class="form-label" for="new-password" style="margin-bottom: 0;">New Password</label>
                    </div>
                    <div class="input-icon-wrap">
                        <span class="input-icon">
                            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        </span>
                        <input type="password" id="new-password" name="password" class="form-input setup-input" placeholder="Create a private password" autocomplete="new-password" required>
                        <button type="button" class="input-show-pw" data-toggle-target="new-password" aria-label="Show or hide new password">
                            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>

                    <div class="pw-card" aria-live="polite">
                        <div class="pw-card-header">
                            <span class="pw-card-title">Password Requirements</span>
                            <span class="pw-strength-label" id="pw-strength-label"></span>
                        </div>
                        <div class="pw-meter-track">
                            <div class="pw-meter-fill" id="pw-meter-fill"></div>
                        </div>
                        <ul class="pw-req-list">
                            <li class="pw-req-item" id="rule-length">
                                <svg class="icon-unmet" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/></svg>
                                <svg class="icon-met" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                <span>At least 8 characters</span>
                            </li>
                            <li class="pw-req-item" id="rule-letter">
                                <svg class="icon-unmet" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/></svg>
                                <svg class="icon-met" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                <span>At least 1 letter (A–Z)</span>
                            </li>
                            <li class="pw-req-item" id="rule-number">
                                <svg class="icon-unmet" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/></svg>
                                <svg class="icon-met" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                <span>At least 1 number (0–9)</span>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Step 2 -->
                <div class="form-group" style="margin-bottom: 0;">
                    <div class="step-label-row">
                        <span class="step-pill" id="pill-step-2">Step 2</span>
                        <label class="form-label" for="confirm-password" style="margin-bottom: 0;">Confirm New Password</label>
                    </div>
                    <div class="input-icon-wrap">
                        <span class="input-icon">
                            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <input type="password" id="confirm-password" name="password_confirmation" class="form-input setup-input" placeholder="Re-type your new password" autocomplete="new-password" required>
                        <button type="button" class="input-show-pw" data-toggle-target="confirm-password" aria-label="Show or hide confirm password">
                            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                    <div class="match-status" id="match-status" aria-live="polite"></div>
                </div>

                <button type="submit" class="login-submit" id="save-password-btn">
                    <span id="save-password-text">Save New Password &amp; Enter Portal →</span>
                </button>
            </form>

            <div class="signout-wrap">
                Wrong account?
                <form method="POST" action="/logout" style="display:inline;">
                    @csrf
                    <button type="submit" class="signout-btn">Sign out</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        const form = document.getElementById('first-login-password-form');
        const newInput = document.getElementById('new-password');
        const confirmInput = document.getElementById('confirm-password');
        const alertBox = document.getElementById('setup-alert');
        const submitBtn = document.getElementById('save-password-btn');
        const submitText = document.getElementById('save-password-text');
        const matchStatus = document.getElementById('match-status');

        const progressLabel = document.getElementById('tutorial-progress-label');
        const progressPct = document.getElementById('tutorial-progress-pct');
        const progressFill = document.getElementById('tutorial-progress-fill');

        const strengthLabel = document.getElementById('pw-strength-label');
        const meterFill = document.getElementById('pw-meter-fill');

        const ruleLength = document.getElementById('rule-length');
        const ruleLetter = document.getElementById('rule-letter');
        const ruleNumber = document.getElementById('rule-number');

        document.querySelectorAll('[data-toggle-target]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const target = document.getElementById(btn.getAttribute('data-toggle-target'));
                if (!target) return;
                target.type = target.type === 'password' ? 'text' : 'password';
            });
        });

        function setStepState(stepNumber, isDone, isActive) {
            const card = document.getElementById('guide-step-' + stepNumber);
            const num = document.getElementById('guide-num-' + stepNumber);
            const pill = document.getElementById('pill-step-' + stepNumber);

            if (card) {
                card.classList.toggle('is-done', isDone);
                card.classList.toggle('is-active', !isDone && isActive);
            }
            if (num) {
                num.textContent = isDone ? '✓' : String(stepNumber);
            }
            if (pill) {
                pill.classList.toggle('done', isDone);
                pill.textContent = isDone ? 'Step ' + stepNumber + ' ✓' : 'Step ' + stepNumber;
            }
        }

        function showAlert(type, message) {
            alertBox.className = 'setup-alert ' + type;
            alertBox.textContent = message;
            alertBox.style.display = 'block';
        }

        function hideAlert() {
            alertBox.style.display = 'none';
            alertBox.textContent = '';
        }

        function updateStrengthMeter(val, hasLength, hasLetter, hasNumber) {
            if (!val) {
                meterFill.className = 'pw-meter-fill';
                strengthLabel.textContent = '';
                strengthLabel.className = 'pw-strength-label';
                return;
            }

            let score = 0;
            if (hasLength) score++;
            if (hasLetter) score++;
            if (hasNumber) score++;
            if (val.length >= 12 || /[^A-Za-z0-9]/.test(val)) score++;

            const levels = [
                { cls: 'weak', text: 'Weak' },
                { cls: 'fair', text: 'Fair' },
                { cls: 'good', text: 'Good' },
                { cls: 'strong', text: 'Strong' }
            ];
            const level = levels[Math.max(0, Math.min(score - 1, 3))];

            meterFill.className = 'pw-meter-fill ' + level.cls;
            strengthLabel.textContent = level.text;
            strengthLabel.className = 'pw-strength-label visible ' + level.cls;
        }

        function updateTutorialState() {
            const newVal = newInput.value;
            const confirmVal = confirmInput.value;

            const hasLength = newVal.length >= 8;
            const hasLetter = /[A-Za-z]/.test(newVal);
            const hasNumber = /[0-9]/.test(newVal);

            ruleLength.classList.toggle('met', hasLength);
            ruleLetter.classList.toggle('met', hasLetter);
            ruleNumber.classList.toggle('met', hasNumber);

            updateStrengthMeter(newVal, hasLength, hasLetter, hasNumber);

            const step1Done = hasLength && hasLetter && hasNumber;
            const step2Done = step1Done && confirmVal.length > 0 && confirmVal === newVal;

            if (confirmVal.length === 0) {
                matchStatus.textContent = '';
                matchStatus.className = 'match-status';
            } else if (confirmVal === newVal) {
                matchStatus.textContent = '✓ Passwords match — you are ready to continue';
                matchStatus.className = 'match-status ok';
            } else {
                matchStatus.textContent = 'Passwords do not match yet';
                matchStatus.className = 'match-status warn';
            }

            setStepState(1, step1Done, !step1Done);
            setStepState(2, step2Done, step1Done && !step2Done);

            const completedCount = (step1Done ? 1 : 0) + (step2Done ? 1 : 0);
            const pct = Math.round((completedCount / 2) * 100);
            progressFill.style.width = pct + '%';
            progressPct.textContent = pct + '%';

            if (!step1Done) {
                progressLabel.textContent = 'Step 1 of 2 — Create your new password';
            } else if (!step2Done) {
                progressLabel.textContent = 'Step 2 of 2 — Confirm your new password';
            } else {
                progressLabel.textContent = 'All set — Click Save to enter your portal!';
            }

            return { step1Done, step2Done };
        }

        newInput.addEventListener('input', updateTutorialState);
        confirmInput.addEventListener('input', updateTutorialState);

        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            hideAlert();

            const state = updateTutorialState();

            if (!state.step1Done) {
                showAlert('error', 'Step 1: Please create a password with at least 8 characters, a letter, and a number.');
                newInput.focus();
                return;
            }
            if (!state.step2Done) {
                showAlert('error', 'Step 2: Please re-type the exact same password to confirm.');
                confirmInput.focus();
                return;
            }

            submitBtn.disabled = true;
            submitBtn.style.opacity = '0.75';
            submitText.textContent = 'Saving your new password...';

            try {
                const response = await fetch('{{ route('password.first-login.update') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify({
                        password: newInput.value,
                        password_confirmation: confirmInput.value
                    })
                });

                const data = await response.json().catch(function () { return {}; });

                if (!response.ok || !data.success) {
                    showAlert('error', data.message || 'Unable to update your password. Please try again.');
                    submitBtn.disabled = false;
                    submitBtn.style.opacity = '1';
                    submitText.textContent = 'Save New Password & Enter Portal →';
                    return;
                }

                showAlert('success', data.message || 'Your new password is saved! Redirecting you to your portal...');
                submitText.textContent = 'All set! Opening your portal...';

                setTimeout(function () {
                    window.location.href = data.redirect || '/home';
                }, 650);
            } catch (err) {
                showAlert('error', 'Connection error. Please check your internet and try again.');
                submitBtn.disabled = false;
                submitBtn.style.opacity = '1';
                submitText.textContent = 'Save New Password & Enter Portal →';
            }
        });

        updateTutorialState();
        newInput.focus();
    })();
</script>
</body>
</html>
