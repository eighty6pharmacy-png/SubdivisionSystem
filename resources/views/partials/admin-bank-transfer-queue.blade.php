<!-- Admin Bank Transfer Verification Modal (In-page full-size viewer, no new tabs) -->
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
            <!-- Left: Receipt Preview Gallery (1 to 3 files) -->
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; padding: 16px; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 320px;">
                <div id="admBtMainViewer" style="width: 100%; text-align: center;">
                    <img id="admBtImg" src="" alt="Uploaded Receipt" onclick="openAdminBtLightbox()" style="display: none; max-width: 100%; max-height: 360px; border-radius: 10px; border: 1px solid #cbd5e1; object-fit: contain; cursor: zoom-in; margin: 0 auto;">
                    <iframe id="admBtPdf" src="" style="display: none; width: 100%; height: 360px; border: 1px solid #cbd5e1; border-radius: 10px;"></iframe>
                </div>

                <div id="admBtThumbs" style="display: none; gap: 8px; flex-wrap: wrap; justify-content: center; margin-top: 12px;"></div>

                <div id="admBtZoomWrap" style="margin-top: 12px; display: none;">
                    <button type="button" onclick="openAdminBtLightbox()" style="background: #ffffff; border: 1px solid #cbd5e1; color: #0f172a; font-size: 12px; font-weight: 700; padding: 7px 14px; border-radius: 8px; cursor: pointer;">
                        🔍 View Full Size
                    </button>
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
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <span style="font-size: 12px; color: #64748b; font-weight: 600;">Reference No.</span>
                            <strong id="admBtRef" style="font-size: 13.5px; color: #0f172a; font-family: monospace;"></strong>
                        </div>
                    </div>

                    <div style="margin-bottom: 14px;">
                        <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">Verified Payment Amount (₱)</label>
                        <input type="number" id="admBtAmount" step="0.01" min="0.01" style="width: 100%; padding: 11px 14px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 16px; font-weight: 800; color: #059669; box-sizing: border-box;">
                        <div style="font-size: 11px; color: #64748b; margin-top: 4px;">Confirm this matches the exact amount shown on the uploaded receipt.</div>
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

<!-- Full-Screen In-Page Receipt Lightbox (No new tabs) -->
<div id="adminBtLightbox" onclick="closeAdminBtLightbox()" style="display: none; position: fixed; inset: 0; z-index: 10120; background: rgba(2, 6, 23, 0.92); backdrop-filter: blur(6px); flex-direction: column; align-items: center; justify-content: center; padding: 20px; box-sizing: border-box;">
    <button type="button" onclick="closeAdminBtLightbox()" style="position: fixed; top: 18px; right: 18px; background: rgba(255,255,255,0.16); color: #ffffff; border: 1px solid rgba(255,255,255,0.28); width: 44px; height: 44px; border-radius: 9999px; font-size: 24px; line-height: 1; cursor: pointer; display: flex; align-items: center; justify-content: center;">&times;</button>
    <img id="adminBtLightboxImg" src="" alt="Full Receipt Image" onclick="event.stopPropagation()" style="max-width: 94vw; max-height: 86vh; object-fit: contain; border-radius: 10px; box-shadow: 0 25px 70px rgba(0,0,0,0.6);">
    <div id="adminBtLightboxNav" onclick="event.stopPropagation()" style="display: none; margin-top: 14px; gap: 12px; align-items: center;">
        <button type="button" onclick="stepAdminBtLightbox(-1)" style="background: rgba(255,255,255,0.18); color: #fff; border: 1px solid rgba(255,255,255,0.3); padding: 8px 16px; border-radius: 8px; font-weight: 700; cursor: pointer;">&larr; Prev</button>
        <span id="adminBtLightboxCounter" style="color: #e2e8f0; font-size: 13px; font-weight: 700;"></span>
        <button type="button" onclick="stepAdminBtLightbox(1)" style="background: rgba(255,255,255,0.18); color: #fff; border: 1px solid rgba(255,255,255,0.3); padding: 8px 16px; border-radius: 8px; font-weight: 700; cursor: pointer;">Next &rarr;</button>
    </div>
</div>

<script>
    let admBtFiles = [];
    let admBtActiveIdx = 0;

    function openAdminBankTransferModal(bt) {
        document.getElementById('admBtId').value = bt.id;
        document.getElementById('admBtTitle').textContent = 'Review Receipt — ' + bt.payer_name;
        document.getElementById('admBtPayer').textContent = bt.payer_name;
        document.getElementById('admBtLot').textContent = bt.lot_label;
        document.getElementById('admBtBillInfo').textContent = bt.bill_info;
        document.getElementById('admBtDate').textContent = bt.submitted_at;
        document.getElementById('admBtRef').textContent = bt.reference_number;
        document.getElementById('admBtAmount').value = Number(bt.amount).toFixed(2);

        admBtFiles = Array.isArray(bt.receipt_files) && bt.receipt_files.length > 0
            ? bt.receipt_files
            : (bt.receipt_url ? [{ url: bt.receipt_url, is_pdf: !!bt.is_pdf }] : []);
        admBtActiveIdx = 0;

        renderAdminBtViewer();
        document.getElementById('adminBankTransferModal').style.display = 'flex';
    }

    function renderAdminBtViewer() {
        const img = document.getElementById('admBtImg');
        const pdf = document.getElementById('admBtPdf');
        const zoomWrap = document.getElementById('admBtZoomWrap');
        const thumbs = document.getElementById('admBtThumbs');

        const current = admBtFiles[admBtActiveIdx];
        if (!current) {
            img.style.display = 'none';
            pdf.style.display = 'none';
            zoomWrap.style.display = 'none';
            thumbs.style.display = 'none';
            return;
        }

        if (current.is_pdf) {
            img.style.display = 'none';
            zoomWrap.style.display = 'none';
            pdf.src = current.url;
            pdf.style.display = 'block';
        } else {
            pdf.style.display = 'none';
            img.src = current.url;
            img.style.display = 'block';
            zoomWrap.style.display = 'block';
        }

        if (admBtFiles.length > 1) {
            thumbs.style.display = 'flex';
            thumbs.innerHTML = '';
            admBtFiles.forEach((f, idx) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.style.cssText = 'padding: 3px; border-radius: 8px; cursor: pointer; background: #fff; border: 2px solid ' + (idx === admBtActiveIdx ? '#0f172a' : '#cbd5e1') + ';';
                btn.onclick = () => { admBtActiveIdx = idx; renderAdminBtViewer(); };

                if (f.is_pdf) {
                    const span = document.createElement('span');
                    span.style.cssText = 'display: inline-flex; align-items: center; justify-content: center; width: 48px; height: 48px; background: #fef2f2; color: #b91c1c; font-size: 11px; font-weight: 800; border-radius: 5px;';
                    span.textContent = 'PDF ' + (idx + 1);
                    btn.appendChild(span);
                } else {
                    const tImg = document.createElement('img');
                    tImg.src = f.url;
                    tImg.alt = 'Receipt ' + (idx + 1);
                    tImg.style.cssText = 'width: 48px; height: 48px; object-fit: cover; border-radius: 5px; display: block;';
                    btn.appendChild(tImg);
                }
                thumbs.appendChild(btn);
            });
        } else {
            thumbs.style.display = 'none';
            thumbs.innerHTML = '';
        }
    }

    function openAdminBtLightbox() {
        const imageFiles = admBtFiles.filter(f => !f.is_pdf);
        if (!imageFiles.length) return;
        const current = admBtFiles[admBtActiveIdx];
        if (!current || current.is_pdf) return;

        document.getElementById('adminBtLightboxImg').src = current.url;
        const nav = document.getElementById('adminBtLightboxNav');
        if (imageFiles.length > 1) {
            const imgIdx = imageFiles.findIndex(f => f.url === current.url);
            document.getElementById('adminBtLightboxCounter').textContent = (imgIdx + 1) + ' / ' + imageFiles.length;
            nav.style.display = 'flex';
        } else {
            nav.style.display = 'none';
        }
        document.getElementById('adminBtLightbox').style.display = 'flex';
    }

    function stepAdminBtLightbox(delta) {
        const imageFiles = admBtFiles.filter(f => !f.is_pdf);
        if (imageFiles.length <= 1) return;
        const current = admBtFiles[admBtActiveIdx];
        let imgIdx = imageFiles.findIndex(f => f.url === (current ? current.url : ''));
        imgIdx = (imgIdx + delta + imageFiles.length) % imageFiles.length;
        const targetUrl = imageFiles[imgIdx].url;
        admBtActiveIdx = admBtFiles.findIndex(f => f.url === targetUrl);
        renderAdminBtViewer();
        openAdminBtLightbox();
    }

    function closeAdminBtLightbox() {
        document.getElementById('adminBtLightbox').style.display = 'none';
        document.getElementById('adminBtLightboxImg').src = '';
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
