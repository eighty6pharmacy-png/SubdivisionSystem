@extends('layouts.resident')

@section('title', 'My Profile Settings')

@section('content')
<link rel="stylesheet" href="{{ asset('css/admin-finance.css') }}?v={{ filemtime(public_path('css/admin-finance.css')) }}">

<style>
    .profile-page-wrap {
        max-width: 780px;
        margin: 0 auto;
        width: 100%;
    }

    .profile-header {
        margin-bottom: 24px;
    }

    .profile-header h1 {
        font-size: 26px;
        font-weight: 800;
        color: #0f172a;
        margin: 0 0 6px 0;
        line-height: 1.2;
    }

    .profile-header p {
        color: #64748b;
        font-size: 14px;
        margin: 0;
    }

    .profile-card {
        padding: 28px 32px;
        margin-bottom: 20px;
        width: 100%;
        box-sizing: border-box;
    }

    .profile-card-title {
        font-size: 16px;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 20px 0;
    }

    .profile-info-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px 20px;
    }

    .profile-col-full {
        grid-column: 1 / -1;
    }

    .profile-field {
        min-width: 0;
        display: flex;
        flex-direction: column;
    }

    .profile-label {
        font-size: 11.5px;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        margin-bottom: 8px;
    }

    .profile-input {
        width: 100%;
        box-sizing: border-box;
        min-width: 0;
        padding: 11px 14px;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        font-size: 14px;
        color: #0f172a;
        background: #ffffff;
        transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
    }

    .profile-input:focus {
        outline: none;
        border-color: var(--res-primary, #059669);
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.12);
    }

    .profile-input[readonly] {
        background-color: #f1f5f9;
        color: #334155;
        cursor: not-allowed;
    }

    .profile-input.is-invalid {
        border-color: #dc2626 !important;
        background-color: #fef2f2 !important;
        box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.1) !important;
    }

    .pw-input-wrap {
        position: relative;
        width: 100%;
    }

    .pw-input-wrap .profile-input {
        padding-right: 44px;
    }

    .pw-toggle-btn {
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        padding: 6px;
        cursor: pointer;
        color: #64748b;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 6px;
    }

    .pw-toggle-btn:hover {
        color: #0f172a;
        background: #f1f5f9;
    }

    .field-error {
        display: none;
        align-items: center;
        gap: 6px;
        margin-top: 6px;
        font-size: 12.5px;
        font-weight: 600;
        color: #dc2626;
        line-height: 1.4;
    }

    .field-error.visible {
        display: flex;
    }

    .pw-form-stack {
        display: flex;
        flex-direction: column;
        gap: 18px;
    }

    .pw-general-error {
        display: none;
        padding: 10px 14px;
        border-radius: 10px;
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #991b1b;
        font-size: 13px;
        font-weight: 600;
    }

    .pw-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        padding-top: 4px;
    }

    .pw-submit-btn {
        padding: 11px 24px;
        font-weight: 700;
        background: var(--res-primary);
        border-color: var(--res-primary);
        border-radius: 10px;
    }

    .buyer-records-card {
        padding: 24px 32px;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        box-sizing: border-box;
    }

    @media (max-width: 640px) {
        .profile-header {
            margin-bottom: 18px;
        }

        .profile-header h1 {
            font-size: 22px;
        }

        .profile-card {
            padding: 20px 18px;
            margin-bottom: 16px;
        }

        .profile-info-grid {
            grid-template-columns: 1fr;
            gap: 16px;
        }

        .profile-col-full {
            grid-column: auto;
        }

        .pw-actions {
            justify-content: stretch;
        }

        .pw-submit-btn {
            width: 100%;
            justify-content: center;
            padding: 12px 20px;
        }

        .buyer-records-card {
            padding: 20px 18px;
        }

        .buyer-records-card a {
            width: 100%;
            text-align: center;
            justify-content: center;
        }
    }
</style>

<div class="fade-in profile-page-wrap">
    <div class="profile-header">
        <h1>Account Settings</h1>
        <p>Manage your personal information and portal security.</p>
    </div>

    <!-- Personal Info -->
    <div class="analytic-card profile-card">
        <h3 class="profile-card-title">Personal Information</h3>
        <div class="profile-info-grid">
            <div class="profile-field profile-col-full">
                <label class="profile-label" for="profName">Full Name</label>
                <input type="text" id="profName" class="profile-input" value="{{ \Illuminate\Support\Facades\Auth::user()->name }}" readonly>
            </div>
            <div class="profile-field">
                <label class="profile-label" for="profEmail">Primary Email</label>
                <input type="email" id="profEmail" class="profile-input" value="{{ \Illuminate\Support\Facades\Auth::user()->email }}" readonly>
            </div>
            <div class="profile-field">
                <label class="profile-label" for="profContact">Contact Number</label>
                <input type="text" id="profContact" class="profile-input" value="{{ \Illuminate\Support\Facades\Auth::user()->contact_number }}" readonly>
            </div>
        </div>
    </div>

    <!-- Security -->
    <div class="analytic-card profile-card">
        <h3 class="profile-card-title">Security &amp; Password</h3>
        <form id="passwordUpdateForm" onsubmit="updateResidentPassword(event)" class="pw-form-stack" novalidate>
            <div id="pwGeneralError" class="pw-general-error" role="alert"></div>

            <div class="profile-field">
                <label class="profile-label" for="pwCurrent">Current Password</label>
                <div class="pw-input-wrap">
                    <input type="password" id="pwCurrent" class="profile-input" placeholder="Enter your current password" autocomplete="current-password" required>
                    <button type="button" class="pw-toggle-btn" onclick="toggleProfilePw('pwCurrent')" aria-label="Show or hide current password">
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
                <div id="errCurrent" class="field-error" role="alert"></div>
            </div>

            <div class="profile-field">
                <label class="profile-label" for="pwNew">New Password (min. 8 characters)</label>
                <div class="pw-input-wrap">
                    <input type="password" id="pwNew" class="profile-input" placeholder="Enter your new password" autocomplete="new-password" minlength="8" required>
                    <button type="button" class="pw-toggle-btn" onclick="toggleProfilePw('pwNew')" aria-label="Show or hide new password">
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
                <div id="errNew" class="field-error" role="alert"></div>
            </div>

            <div class="profile-field">
                <label class="profile-label" for="pwConfirm">Confirm New Password</label>
                <div class="pw-input-wrap">
                    <input type="password" id="pwConfirm" class="profile-input" placeholder="Re-type your new password" autocomplete="new-password" minlength="8" required>
                    <button type="button" class="pw-toggle-btn" onclick="toggleProfilePw('pwConfirm')" aria-label="Show or hide confirm password">
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
                <div id="errConfirm" class="field-error" role="alert"></div>
            </div>

            <div class="pw-actions">
                <button type="submit" id="btnUpdatePw" class="btn btn-primary pw-submit-btn">
                    Update Password
                </button>
            </div>
        </form>
    </div>

    @if(\Illuminate\Support\Facades\Auth::user()->buyerMasterList()->exists())
    <div class="analytic-card buyer-records-card">
        <div>
            <h3 style="font-size: 16px; font-weight: 700; color: #0f172a; margin: 0 0 4px 0;">Buyer &amp; Financing Records</h3>
            <p style="font-size: 13px; color: #64748b; margin: 0;">Access your reservation, payment history, and receipts.</p>
        </div>
        <a href="/buyer/dashboard" class="btn btn-outline" style="padding: 10px 20px; font-weight: 700; text-decoration: none;">
            View Buyer Records
        </a>
    </div>
    @endif
</div>

<script>
    function toggleProfilePw(inputId) {
        const el = document.getElementById(inputId);
        if (!el) return;
        el.type = el.type === 'password' ? 'text' : 'password';
    }

    function setFieldError(inputId, errorId, message) {
        const input = document.getElementById(inputId);
        const err = document.getElementById(errorId);
        if (input) input.classList.add('is-invalid');
        if (err) {
            err.textContent = message;
            err.classList.add('visible');
        }
    }

    function clearFieldError(inputId, errorId) {
        const input = document.getElementById(inputId);
        const err = document.getElementById(errorId);
        if (input) input.classList.remove('is-invalid');
        if (err) {
            err.textContent = '';
            err.classList.remove('visible');
        }
    }

    function clearAllPasswordErrors() {
        clearFieldError('pwCurrent', 'errCurrent');
        clearFieldError('pwNew', 'errNew');
        clearFieldError('pwConfirm', 'errConfirm');
        const general = document.getElementById('pwGeneralError');
        if (general) {
            general.style.display = 'none';
            general.textContent = '';
        }
    }

    document.getElementById('pwCurrent').addEventListener('input', () => clearFieldError('pwCurrent', 'errCurrent'));
    document.getElementById('pwNew').addEventListener('input', () => clearFieldError('pwNew', 'errNew'));
    document.getElementById('pwConfirm').addEventListener('input', () => clearFieldError('pwConfirm', 'errConfirm'));

    async function updateResidentPassword(e) {
        e.preventDefault();
        clearAllPasswordErrors();

        const currentPw = document.getElementById('pwCurrent').value;
        const newPw = document.getElementById('pwNew').value;
        const confirmPw = document.getElementById('pwConfirm').value;
        const generalErr = document.getElementById('pwGeneralError');
        const btn = document.getElementById('btnUpdatePw');

        let firstInvalid = null;

        if (!currentPw) {
            setFieldError('pwCurrent', 'errCurrent', 'Please enter your current password.');
            firstInvalid = firstInvalid || 'pwCurrent';
        }
        if (!newPw) {
            setFieldError('pwNew', 'errNew', 'Please enter a new password.');
            firstInvalid = firstInvalid || 'pwNew';
        } else if (newPw.length < 8) {
            setFieldError('pwNew', 'errNew', 'New password must be at least 8 characters long.');
            firstInvalid = firstInvalid || 'pwNew';
        } else if (currentPw && newPw === currentPw) {
            setFieldError('pwNew', 'errNew', 'New password must be different from your current password.');
            firstInvalid = firstInvalid || 'pwNew';
        }
        if (!confirmPw) {
            setFieldError('pwConfirm', 'errConfirm', 'Please re-type your new password to confirm.');
            firstInvalid = firstInvalid || 'pwConfirm';
        } else if (newPw !== confirmPw) {
            setFieldError('pwConfirm', 'errConfirm', 'Confirm New Password does not match your new password.');
            firstInvalid = firstInvalid || 'pwConfirm';
        }

        if (firstInvalid) {
            document.getElementById(firstInvalid).focus();
            return;
        }

        btn.disabled = true;
        btn.textContent = 'Updating...';

        try {
            const res = await fetch('/resident/profile/password', {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    current_password: currentPw,
                    password: newPw,
                    password_confirmation: confirmPw
                })
            });

            const data = await res.json().catch(() => ({}));

            if (res.ok && data.success) {
                document.getElementById('passwordUpdateForm').reset();
                clearAllPasswordErrors();
                Swal.fire({
                    icon: 'success',
                    title: 'Password Updated',
                    text: 'Your account password has been updated securely.',
                    confirmButtonColor: '#059669'
                });
            } else {
                const errors = data.errors || {};
                let handled = false;
                let focusTarget = null;

                if (errors.current_password && errors.current_password.length) {
                    setFieldError('pwCurrent', 'errCurrent', errors.current_password[0]);
                    focusTarget = focusTarget || 'pwCurrent';
                    handled = true;
                }

                if (errors.password && errors.password.length) {
                    const pwMsg = errors.password[0];
                    if (pwMsg.toLowerCase().includes('match') || pwMsg.toLowerCase().includes('confirm')) {
                        setFieldError('pwConfirm', 'errConfirm', pwMsg);
                        focusTarget = focusTarget || 'pwConfirm';
                    } else {
                        setFieldError('pwNew', 'errNew', pwMsg);
                        focusTarget = focusTarget || 'pwNew';
                    }
                    handled = true;
                }

                if (!handled) {
                    generalErr.textContent = data.message || 'Unable to update password. Please check your entries and try again.';
                    generalErr.style.display = 'block';
                }

                if (focusTarget) {
                    document.getElementById(focusTarget).focus();
                }
            }
        } catch (errObj) {
            console.error(errObj);
            generalErr.textContent = 'A network error occurred. Please try again.';
            generalErr.style.display = 'block';
        } finally {
            btn.disabled = false;
            btn.textContent = 'Update Password';
        }
    }
</script>

@endsection
