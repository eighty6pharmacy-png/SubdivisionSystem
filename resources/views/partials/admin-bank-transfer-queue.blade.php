@php
    $pendingList = $pendingBankTransfers ?? [];
@endphp

@if(count($pendingList) > 0)
<div class="analytic-card" style="margin-bottom: 24px; border-left: 4px solid #f59e0b; background: #fffbeb;">
    <div class="card-title" style="margin-bottom: 14px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <span style="width: 32px; height: 32px; border-radius: 10px; background: #fef3c7; color: #b45309; display: inline-flex; align-items: center; justify-content: center;">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </span>
            <div>
                <div style="font-size: 15px; font-weight: 800; color: #0f172a;">Pending Bank Transfer Receipts</div>
                <div style="font-size: 12px; color: #64748b; font-weight: 500;">Review uploaded receipts and verify to mark as paid (Bank Transfer) and send SMS confirmation.</div>
            </div>
        </div>
        <span class="card-badge" style="background: #fef3c7; color: #b45309; border: 1px solid #fde68a; font-weight: 800;">
            {{ count($pendingList) }} Awaiting Verification
        </span>
    </div>

    <div class="bill-table-container" style="background: #ffffff; border-radius: 12px; border: 1px solid #fde68a;">
        <table class="bill-table" style="margin: 0;">
            <thead>
                <tr>
                    <th>Payer / Lot</th>
                    <th>Bank &amp; Reference No.</th>
                    <th>Amount</th>
                    <th>Submitted</th>
                    <th style="text-align: right;">Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach($pendingList as $bt)
                <tr>
                    <td>
                        <div style="font-weight: 700; color: #0f172a;">{{ $bt['payer_name'] }}</div>
                        <div style="font-size: 11.5px; color: #64748b;">{{ $bt['lot_label'] }} &bull; {{ $bt['bill_info'] }}</div>
                    </td>
                    <td>
                        <div style="font-weight: 700; color: #0f172a;">{{ $bt['bank_name'] }}</div>
                        <div style="font-size: 11.5px; color: #475569; font-family: monospace;">Ref: {{ $bt['reference_number'] }}</div>
                    </td>
                    <td>
                        <div style="font-weight: 800; color: #059669; font-size: 14px;">₱{{ number_format($bt['amount'], 2) }}</div>
                    </td>
                    <td>
                        <div style="font-size: 12px; color: #475569;">{{ $bt['submitted_at'] }}</div>
                    </td>
                    <td style="text-align: right;">
                        <button type="button"
                            class="btn btn-primary"
                            style="padding: 8px 14px; font-size: 12.5px; font-weight: 700; background: #0f172a; border: none; color: #fff; border-radius: 9px; cursor: pointer;"
                            onclick='openAdminBankTransferModal(@json($bt))'>
                            Review Receipt
                        </button>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<!-- Admin Bank Transfer Verification Modal -->
<div id="adminBankTransferModal" style="display: none; position: fixed; inset: 0; z-index: 10070; background: rgba(15, 23, 42, 0.72); backdrop-filter: blur(5px); align-items: center; justify-content: center; padding: 16px; box-sizing: border-box;">
    <div style="background: #ffffff; width: 100%; max-width: 880px; max-height: 92vh; overflow-y: auto; border-radius: 20px; box-shadow: 0 25px 60px rgba(15, 23, 42, 0.35); border: 1px solid #e2e8f0;">
        <div style="padding: 18px 24px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc; border-radius: 20px 20px 0 0;">
            <div>
                <div style="font-size: 11px; font-weight: 800; color: #b45309; text-transform: uppercase; letter-spacing: 0.06em;">Bank Transfer Verification</div>
                <h3 id="admBtTitle" style="margin: 2px 0 0; font-size: 18px; font-weight: 800; color: #0f172a;">Review Payment Receipt</h3>
            </div>
            <button type="button" onclick="closeAdminBankTransferModal()" style="background: #e2e8f0; color: #475569; border: none; width: 34px; height: 34px; border-radius: 9999px; font-size: 18px; cursor: pointer;">&times;</button>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 24px; padding: 24px;">
            <!-- Left: Receipt Preview -->
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; padding: 16px; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 320px;">
                <a id="admBtImgLink" href="#" target="_blank" style="display: none; width: 100%; text-align: center;">
                    <img id="admBtImg" src="" alt="Uploaded Receipt" style="max-width: 100%; max-height: 400px; border-radius: 10px; border: 1px solid #cbd5e1; object-fit: contain;">
                </a>
                <iframe id="admBtPdf" src="" style="display: none; width: 100%; height: 380px; border: 1px solid #cbd5e1; border-radius: 10px;"></iframe>
                <div style="margin-top: 12px;">
                    <a id="admBtFullLink" href="#" target="_blank" style="font-size: 12.5px; font-weight: 700; color: #2563eb; text-decoration: none;">Open Receipt in New Tab &nearr;</a>
                </div>
            </div>

            <!-- Right: Details & Actions -->
            <div style="display: flex; flex-direction: column; justify-content: space-between; gap: 16px;">
                <div>
                    <input type="hidden" id="admBtId" value="">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                        <div style="background: #f8fafc; padding: 10px 12px; border-radius: 10px; border: 1px solid #e2e8f0;">
                            <div style="font-size: 10.5px; font-weight: 700; color: #64748b; text-transform: uppercase;">Payer</div>
                            <div id="admBtPayer" style="font-size: 13.5px; font-weight: 800; color: #0f172a; margin-top: 2px;"></div>
                            <div id="admBtLot" style="font-size: 11.5px; color: #64748b; margin-top: 1px;"></div>
                        </div>
                        <div style="background: #f8fafc; padding: 10px 12px; border-radius: 10px; border: 1px solid #e2e8f0;">
                            <div style="font-size: 10.5px; font-weight: 700; color: #64748b; text-transform: uppercase;">Billing</div>
                            <div id="admBtBillInfo" style="font-size: 13px; font-weight: 800; color: #0f172a; margin-top: 2px;"></div>
                            <div id="admBtDate" style="font-size: 11px; color: #64748b; margin-top: 2px;"></div>
                        </div>
                    </div>

                    <div style="background: #f8fafc; padding: 12px 14px; border-radius: 10px; border: 1px solid #e2e8f0; margin-bottom: 14px;">
                        <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                            <span style="font-size: 12px; color: #64748b; font-weight: 600;">Bank Name</span>
                            <strong id="admBtBank" style="font-size: 13px; color: #0f172a;"></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between;">
                            <span style="font-size: 12px; color: #64748b; font-weight: 600;">Reference No.</span>
                            <strong id="admBtRef" style="font-size: 13px; color: #0f172a; font-family: monospace;"></strong>
                        </div>
                    </div>

                    <div id="admBtNotesWrap" style="display: none; background: #fffbeb; padding: 10px 12px; border-radius: 10px; border: 1px solid #fde68a; margin-bottom: 14px;">
                        <div style="font-size: 10.5px; font-weight: 700; color: #b45309; text-transform: uppercase;">Payer Notes</div>
                        <div id="admBtNotes" style="font-size: 12.5px; color: #334155; margin-top: 3px;"></div>
                    </div>

                    <div style="margin-bottom: 14px;">
                        <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">Verified Payment Amount (₱)</label>
                        <input type="number" id="admBtAmount" step="0.01" min="0.01" style="width: 100%; padding: 11px 14px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 16px; font-weight: 800; color: #059669; box-sizing: border-box;">
                        <div style="font-size: 11px; color: #64748b; margin-top: 4px;">Confirm this matches the exact amount shown on the uploaded bank receipt.</div>
                    </div>
                </div>

                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <button type="button" id="admBtApproveBtn" onclick="approveBankTransferReceipt()" style="width: 100%; padding: 13px 18px; border-radius: 12px; border: none; background: #059669; color: #ffffff; font-size: 14px; font-weight: 800; cursor: pointer; box-shadow: 0 4px 12px rgba(5, 150, 105, 0.25);">
                        ✓ Verify &amp; Mark as Paid (Bank Transfer)
                    </button>
                    <button type="button" id="admBtRejectBtn" onclick="rejectBankTransferReceipt()" style="width: 100%; padding: 11px 18px; border-radius: 12px; border: 1.5px solid #ef4444; background: #ffffff; color: #dc2626; font-size: 13.5px; font-weight: 700; cursor: pointer;">
                        ✕ Reject Receipt
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function openAdminBankTransferModal(bt) {
        document.getElementById('admBtId').value = bt.id;
        document.getElementById('admBtTitle').textContent = 'Review Receipt — ' + bt.payer_name;
        document.getElementById('admBtPayer').textContent = bt.payer_name;
        document.getElementById('admBtLot').textContent = bt.lot_label;
        document.getElementById('admBtBillInfo').textContent = bt.bill_info;
        document.getElementById('admBtDate').textContent = bt.submitted_at;
        document.getElementById('admBtBank').textContent = bt.bank_name;
        document.getElementById('admBtRef').textContent = bt.reference_number;
        document.getElementById('admBtAmount').value = Number(bt.amount).toFixed(2);
        document.getElementById('admBtFullLink').href = bt.receipt_url;

        const notesWrap = document.getElementById('admBtNotesWrap');
        if (bt.notes && bt.notes.trim() !== '') {
            document.getElementById('admBtNotes').textContent = bt.notes;
            notesWrap.style.display = 'block';
        } else {
            notesWrap.style.display = 'none';
        }

        const imgLink = document.getElementById('admBtImgLink');
        const img = document.getElementById('admBtImg');
        const pdf = document.getElementById('admBtPdf');

        if (bt.is_pdf) {
            imgLink.style.display = 'none';
            pdf.src = bt.receipt_url;
            pdf.style.display = 'block';
        } else {
            pdf.style.display = 'none';
            imgLink.href = bt.receipt_url;
            img.src = bt.receipt_url;
            imgLink.style.display = 'block';
        }

        document.getElementById('adminBankTransferModal').style.display = 'flex';
    }

    function closeAdminBankTransferModal() {
        document.getElementById('adminBankTransferModal').style.display = 'none';
    }

    async function approveBankTransferReceipt() {
        const id = document.getElementById('admBtId').value;
        const amount = parseFloat(document.getElementById('admBtAmount').value || '0');
        const payer = document.getElementById('admBtPayer').textContent;

        if (isNaN(amount) || amount <= 0) {
            Swal.fire('Invalid Amount', 'Please enter a valid verified payment amount.', 'warning');
            return;
        }

        const confirm = await Swal.fire({
            icon: 'question',
            title: 'Verify & Mark as Paid?',
            html: `Mark <strong>${payer}</strong>'s bank transfer of <strong>₱${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</strong> as <strong>Paid (Bank Transfer)</strong>?<br><span style="font-size:12px; color:#64748b;">This will update their portal immediately and send an SMS confirmation via TextBee.</span>`,
            showCancelButton: true,
            confirmButtonColor: '#059669',
            confirmButtonText: 'Yes, Verify & Mark Paid',
            cancelButtonText: 'Cancel'
        });

        if (!confirm.isConfirmed) return;

        const btn = document.getElementById('admBtApproveBtn');
        const origText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Verifying...';

        try {
            const res = await fetch(`/admin/api/bank-transfers/${id}/approve`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ amount: amount })
            });

            const data = await res.json();
            if (res.ok && data.success) {
                closeAdminBankTransferModal();
                Swal.fire({
                    icon: 'success',
                    title: 'Payment Verified!',
                    text: data.message || 'Marked as paid via Bank Transfer and SMS sent.',
                    confirmButtonColor: '#059669'
                }).then(() => window.location.reload());
            } else {
                Swal.fire('Verification Failed', data.message || 'Could not approve this receipt.', 'error');
            }
        } catch (err) {
            Swal.fire('Error', 'A network error occurred while verifying the receipt.', 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = origText;
        }
    }

    async function rejectBankTransferReceipt() {
        const id = document.getElementById('admBtId').value;
        const payer = document.getElementById('admBtPayer').textContent;

        const result = await Swal.fire({
            icon: 'warning',
            title: 'Reject Bank Transfer Receipt',
            text: `Provide a reason for rejecting ${payer}'s uploaded receipt so they can re-upload a valid copy:`,
            input: 'textarea',
            inputPlaceholder: 'e.g. Blurry receipt image, amount does not match bank statement, invalid reference number...',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            confirmButtonText: 'Reject Receipt',
            inputValidator: (value) => {
                if (!value || !value.trim()) {
                    return 'Please enter a rejection reason.';
                }
            }
        });

        if (!result.isConfirmed) return;

        const btn = document.getElementById('admBtRejectBtn');
        const origText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Rejecting...';

        try {
            const res = await fetch(`/admin/api/bank-transfers/${id}/reject`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ rejection_reason: result.value.trim() })
            });

            const data = await res.json();
            if (res.ok && data.success) {
                closeAdminBankTransferModal();
                Swal.fire({
                    icon: 'info',
                    title: 'Receipt Rejected',
                    text: data.message || 'The payer has been notified.',
                    confirmButtonColor: '#0f172a'
                }).then(() => window.location.reload());
            } else {
                Swal.fire('Error', data.message || 'Could not reject receipt.', 'error');
            }
        } catch (err) {
            Swal.fire('Error', 'A network error occurred while rejecting the receipt.', 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = origText;
        }
    }
</script>
@endif
