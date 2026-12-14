<!-- Bank Transfer Receipt Upload Modal -->
<div id="bankTransferUploadModal" style="display: none; position: fixed; inset: 0; z-index: 10050; background: rgba(15, 23, 42, 0.65); backdrop-filter: blur(5px); align-items: center; justify-content: center; padding: 16px; box-sizing: border-box;">
    <div style="background: #ffffff; width: 100%; max-width: 520px; max-height: 92vh; overflow-y: auto; border-radius: 20px; box-shadow: 0 25px 60px rgba(15, 23, 42, 0.28); border: 1px solid #e2e8f0;">
        <!-- Header -->
        <div style="padding: 20px 24px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc; border-radius: 20px 20px 0 0;">
            <div>
                <div style="font-size: 11px; font-weight: 800; color: #047857; text-transform: uppercase; letter-spacing: 0.06em;">Bank Transfer Payment</div>
                <h3 id="btModalTitle" style="margin: 2px 0 0; font-size: 18px; font-weight: 800; color: #0f172a;">Upload Payment Receipt</h3>
            </div>
            <button type="button" onclick="closeBankTransferModal()" style="background: #e2e8f0; color: #475569; border: none; width: 32px; height: 32px; border-radius: 9999px; font-size: 18px; line-height: 1; cursor: pointer; display: flex; align-items: center; justify-content: center;">&times;</button>
        </div>

        <!-- Form Body -->
        <form id="bankTransferUploadForm" onsubmit="submitBankTransferForm(event)" style="padding: 22px 24px 24px;">
            <input type="hidden" id="btEndpoint" value="">
            <input type="hidden" id="btTargetField" value="">
            <input type="hidden" id="btTargetId" value="">
            <input type="hidden" id="btMaxAmount" value="0">

            <div style="background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 12px; padding: 12px 14px; margin-bottom: 18px; display: flex; gap: 10px; align-items: flex-start;">
                <svg width="18" height="18" fill="none" stroke="#047857" stroke-width="2" viewBox="0 0 24 24" style="flex-shrink: 0; margin-top: 1px;"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div style="font-size: 12.5px; color: #065f46; line-height: 1.5;">
                    Upload your clear bank transfer receipt or screenshot. Once verified by the Admin, your bill will be marked <strong>Paid (Bank Transfer)</strong> and you will receive an <strong>SMS confirmation</strong>.
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">Bank Name <span style="color: #dc2626;">*</span></label>
                    <select id="btBankSelect" onchange="toggleOtherBankInput()" required style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 13.5px; color: #0f172a; background: #fff; box-sizing: border-box;">
                        <option value="">Select bank...</option>
                        <option value="BDO">BDO</option>
                        <option value="BPI">BPI</option>
                        <option value="Metrobank">Metrobank</option>
                        <option value="Landbank">Landbank</option>
                        <option value="UnionBank">UnionBank</option>
                        <option value="Security Bank">Security Bank</option>
                        <option value="PNB">PNB</option>
                        <option value="Chinabank">Chinabank</option>
                        <option value="RCBC">RCBC</option>
                        <option value="EastWest Bank">EastWest Bank</option>
                        <option value="Other">Other Bank</option>
                    </select>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">Amount Transferred (₱) <span style="color: #dc2626;">*</span></label>
                    <input type="number" id="btAmountInput" step="0.01" min="0.01" required placeholder="0.00" style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 13.5px; font-weight: 700; color: #0f172a; box-sizing: border-box;">
                    <div id="btMaxAmountHint" style="font-size: 11px; color: #64748b; margin-top: 4px;"></div>
                </div>
            </div>

            <div id="btOtherBankWrap" style="display: none; margin-bottom: 14px;">
                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">Specify Bank Name <span style="color: #dc2626;">*</span></label>
                <input type="text" id="btOtherBankInput" maxlength="100" placeholder="Enter bank name" style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 13.5px; color: #0f172a; box-sizing: border-box;">
            </div>

            <div style="margin-bottom: 14px;">
                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">Bank Reference / Transaction No. <span style="color: #dc2626;">*</span></label>
                <input type="text" id="btReferenceInput" maxlength="120" required placeholder="e.g. 20261214987654" style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 13.5px; color: #0f172a; box-sizing: border-box;">
            </div>

            <div style="margin-bottom: 14px;">
                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">Upload Receipt (JPG, PNG, WEBP, or PDF — max 5MB) <span style="color: #dc2626;">*</span></label>
                <label for="btReceiptFile" id="btDropZone" style="display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; padding: 20px 16px; border: 2px dashed #cbd5e1; border-radius: 12px; background: #f8fafc; cursor: pointer; text-align: center; transition: border-color 0.2s, background 0.2s;">
                    <svg width="28" height="28" fill="none" stroke="#047857" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    <div id="btFileLabel" style="font-size: 13px; font-weight: 700; color: #0f172a;">Click to choose receipt file</div>
                    <div style="font-size: 11px; color: #64748b;">Make sure the amount, date, and reference number are clearly visible</div>
                    <input type="file" id="btReceiptFile" accept=".jpg,.jpeg,.png,.webp,.pdf" required onchange="previewBankTransferFile(this)" style="display: none;">
                </label>
                <div id="btFilePreviewWrap" style="display: none; margin-top: 10px; text-align: center; background: #f8fafc; padding: 10px; border-radius: 10px; border: 1px solid #e2e8f0;">
                    <img id="btFilePreviewImg" src="" alt="Receipt Preview" style="display: none; max-width: 100%; max-height: 200px; border-radius: 8px; margin: 0 auto; object-fit: contain;">
                    <div id="btFilePreviewPdf" style="display: none; font-size: 12.5px; font-weight: 700; color: #0f172a;"></div>
                </div>
            </div>

            <div style="margin-bottom: 18px;">
                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">Notes <span style="font-weight: 500; color: #94a3b8;">(Optional)</span></label>
                <textarea id="btNotesInput" rows="2" maxlength="500" placeholder="Sender name or additional details..." style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 13px; color: #0f172a; box-sizing: border-box; resize: vertical;"></textarea>
            </div>

            <div id="btFormError" style="display: none; background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; border-radius: 10px; padding: 10px 12px; font-size: 12.5px; font-weight: 600; margin-bottom: 14px;"></div>

            <div style="display: flex; gap: 10px; justify-content: flex-end;">
                <button type="button" onclick="closeBankTransferModal()" class="btn btn-outline" style="padding: 11px 18px; border-radius: 10px; font-weight: 700; cursor: pointer;">Cancel</button>
                <button type="submit" id="btSubmitBtn" class="btn btn-primary" style="padding: 11px 22px; border-radius: 10px; font-weight: 700; background: #047857; border: none; color: #fff; cursor: pointer;">
                    Submit Receipt for Verification
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Submitted Receipt Preview Modal -->
<div id="btSubmittedPreviewModal" style="display: none; position: fixed; inset: 0; z-index: 10060; background: rgba(15, 23, 42, 0.72); backdrop-filter: blur(5px); align-items: center; justify-content: center; padding: 16px; box-sizing: border-box;">
    <div style="background: #ffffff; width: 100%; max-width: 600px; max-height: 90vh; overflow-y: auto; border-radius: 18px; box-shadow: 0 25px 60px rgba(15, 23, 42, 0.35);">
        <div style="padding: 16px 22px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc; border-radius: 18px 18px 0 0;">
            <div>
                <div style="font-size: 11px; font-weight: 800; color: #b45309; text-transform: uppercase;">Pending Admin Verification</div>
                <div id="btPrevMeta" style="font-size: 14px; font-weight: 800; color: #0f172a; margin-top: 2px;"></div>
            </div>
            <button type="button" onclick="document.getElementById('btSubmittedPreviewModal').style.display='none'" style="background: #e2e8f0; color: #475569; border: none; width: 32px; height: 32px; border-radius: 9999px; font-size: 18px; cursor: pointer;">&times;</button>
        </div>
        <div style="padding: 20px; text-align: center;">
            <img id="btPrevImg" src="" alt="Submitted Receipt" style="display: none; max-width: 100%; max-height: 60vh; border-radius: 10px; border: 1px solid #e2e8f0; margin: 0 auto;">
            <iframe id="btPrevPdf" src="" style="display: none; width: 100%; height: 60vh; border: 1px solid #e2e8f0; border-radius: 10px;"></iframe>
            <div style="margin-top: 14px;">
                <a id="btPrevDownload" href="#" target="_blank" class="btn btn-outline" style="padding: 9px 18px; border-radius: 10px; font-weight: 700; text-decoration: none; display: inline-block;">Open Full Receipt</a>
            </div>
        </div>
    </div>
</div>

<script>
    function openBankTransferModal(config) {
        document.getElementById('btEndpoint').value = config.endpoint;
        document.getElementById('btTargetField').value = config.targetField;
        document.getElementById('btTargetId').value = config.targetId;
        document.getElementById('btMaxAmount').value = config.maxAmount;
        document.getElementById('btModalTitle').textContent = 'Upload Bank Transfer Receipt — ' + (config.title || 'Billing');

        const amountInput = document.getElementById('btAmountInput');
        const defaultAmt = Number(config.defaultAmount || config.maxAmount || 0);
        const maxAmt = Number(config.maxAmount || 0);
        amountInput.value = defaultAmt > 0 ? defaultAmt.toFixed(2) : '';
        amountInput.max = maxAmt > 0 ? maxAmt.toFixed(2) : '';
        document.getElementById('btMaxAmountHint').textContent = maxAmt > 0
            ? 'Max payable: ₱' + maxAmt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
            : '';

        document.getElementById('btBankSelect').value = '';
        document.getElementById('btOtherBankWrap').style.display = 'none';
        document.getElementById('btOtherBankInput').value = '';
        document.getElementById('btOtherBankInput').required = false;
        document.getElementById('btReferenceInput').value = '';
        document.getElementById('btNotesInput').value = '';
        document.getElementById('btReceiptFile').value = '';
        document.getElementById('btFileLabel').textContent = 'Click to choose receipt file';
        document.getElementById('btFilePreviewWrap').style.display = 'none';
        document.getElementById('btFilePreviewImg').style.display = 'none';
        document.getElementById('btFilePreviewPdf').style.display = 'none';
        document.getElementById('btFormError').style.display = 'none';

        document.getElementById('bankTransferUploadModal').style.display = 'flex';
    }

    function closeBankTransferModal() {
        document.getElementById('bankTransferUploadModal').style.display = 'none';
    }

    function toggleOtherBankInput() {
        const isOther = document.getElementById('btBankSelect').value === 'Other';
        document.getElementById('btOtherBankWrap').style.display = isOther ? 'block' : 'none';
        document.getElementById('btOtherBankInput').required = isOther;
    }

    function previewBankTransferFile(input) {
        const file = input.files && input.files[0];
        const previewWrap = document.getElementById('btFilePreviewWrap');
        const previewImg = document.getElementById('btFilePreviewImg');
        const previewPdf = document.getElementById('btFilePreviewPdf');
        const label = document.getElementById('btFileLabel');

        if (!file) {
            previewWrap.style.display = 'none';
            label.textContent = 'Click to choose receipt file';
            return;
        }

        label.textContent = file.name + ' (' + (file.size / 1024 / 1024).toFixed(2) + ' MB)';
        previewWrap.style.display = 'block';

        if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
            previewImg.style.display = 'none';
            previewPdf.style.display = 'block';
            previewPdf.textContent = 'PDF Receipt Selected: ' + file.name;
        } else {
            previewPdf.style.display = 'none';
            const reader = new FileReader();
            reader.onload = function(e) {
                previewImg.src = e.target.result;
                previewImg.style.display = 'block';
            };
            reader.readAsDataURL(file);
        }
    }

    function openSubmittedReceiptModal(url, isPdf, ref, bank, amount, date) {
        document.getElementById('btPrevMeta').textContent = bank + ' • Ref: ' + ref + ' • ₱' + Number(amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' (' + date + ')';
        document.getElementById('btPrevDownload').href = url;
        const img = document.getElementById('btPrevImg');
        const pdf = document.getElementById('btPrevPdf');
        if (isPdf) {
            img.style.display = 'none';
            pdf.src = url;
            pdf.style.display = 'block';
        } else {
            pdf.style.display = 'none';
            img.src = url;
            img.style.display = 'block';
        }
        document.getElementById('btSubmittedPreviewModal').style.display = 'flex';
    }

    async function submitBankTransferForm(event) {
        event.preventDefault();
        const errBox = document.getElementById('btFormError');
        errBox.style.display = 'none';

        const endpoint = document.getElementById('btEndpoint').value;
        const targetField = document.getElementById('btTargetField').value;
        const targetId = document.getElementById('btTargetId').value;
        const maxAmount = parseFloat(document.getElementById('btMaxAmount').value || '0');
        const amount = parseFloat(document.getElementById('btAmountInput').value || '0');
        const bankSel = document.getElementById('btBankSelect').value;
        const bankName = bankSel === 'Other' ? document.getElementById('btOtherBankInput').value.trim() : bankSel;
        const referenceNumber = document.getElementById('btReferenceInput').value.trim();
        const notes = document.getElementById('btNotesInput').value.trim();
        const fileInput = document.getElementById('btReceiptFile');

        if (!bankName) {
            errBox.textContent = 'Please select or enter your bank name.';
            errBox.style.display = 'block';
            return;
        }
        if (isNaN(amount) || amount <= 0) {
            errBox.textContent = 'Please enter a valid payment amount.';
            errBox.style.display = 'block';
            return;
        }
        if (maxAmount > 0 && amount > maxAmount + 0.001) {
            errBox.textContent = 'Amount cannot exceed ₱' + maxAmount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '.';
            errBox.style.display = 'block';
            return;
        }
        if (!fileInput.files || !fileInput.files[0]) {
            errBox.textContent = 'Please upload your receipt image or PDF.';
            errBox.style.display = 'block';
            return;
        }

        const formData = new FormData();
        formData.append(targetField, targetId);
        formData.append('amount', amount.toFixed(2));
        formData.append('bank_name', bankName);
        formData.append('reference_number', referenceNumber);
        formData.append('notes', notes);
        formData.append('receipt', fileInput.files[0]);

        const btn = document.getElementById('btSubmitBtn');
        const origText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Uploading...';

        try {
            const res = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: formData
            });

            const data = await res.json();
            if (res.ok && data.success) {
                closeBankTransferModal();
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'success',
                        title: 'Receipt Submitted!',
                        text: data.message || 'Your bank transfer receipt has been sent to the admin for verification.',
                        confirmButtonColor: '#047857'
                    }).then(() => window.location.reload());
                } else {
                    alert(data.message || 'Receipt submitted!');
                    window.location.reload();
                }
            } else {
                const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                errBox.textContent = firstErr || data.message || 'Failed to upload receipt. Please try again.';
                errBox.style.display = 'block';
            }
        } catch (err) {
            errBox.textContent = 'A network error occurred while uploading. Please try again.';
            errBox.style.display = 'block';
        } finally {
            btn.disabled = false;
            btn.textContent = origText;
        }
    }
</script>
