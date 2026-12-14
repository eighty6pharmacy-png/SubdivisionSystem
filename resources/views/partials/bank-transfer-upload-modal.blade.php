<style>
    .bt-modal-backdrop {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 10050;
        background: rgba(15, 23, 42, 0.68);
        backdrop-filter: blur(5px);
        align-items: center;
        justify-content: center;
        padding: 16px;
        box-sizing: border-box;
    }
    .bt-modal-card {
        background: #ffffff;
        width: 100%;
        max-width: 500px;
        max-height: 92vh;
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
        border-radius: 20px;
        box-shadow: 0 25px 60px rgba(15, 23, 42, 0.28);
        border: 1px solid #e2e8f0;
    }
    .bt-form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
        margin-bottom: 16px;
    }
    .bt-preview-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 10px;
        margin-top: 12px;
    }
    .bt-modal-actions {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
    }
    .bt-res-actions-col {
        display: flex;
        flex-direction: column;
        gap: 10px;
        align-items: flex-end;
    }
    @media (max-width: 640px) {
        .bt-modal-backdrop {
            padding: 10px;
            align-items: flex-end;
        }
        .bt-modal-card {
            max-width: 100%;
            max-height: 90vh;
            border-radius: 20px 20px 14px 14px;
        }
        .bt-form-grid {
            grid-template-columns: 1fr;
        }
        .bt-preview-grid {
            grid-template-columns: repeat(2, 1fr);
        }
        .bt-modal-actions {
            flex-direction: column-reverse;
        }
        .bt-modal-actions button {
            width: 100%;
        }
        .bt-res-actions-col {
            width: 100%;
            align-items: stretch !important;
        }
        .bt-res-actions-col > button,
        .bt-res-actions-col > div {
            width: 100% !important;
            max-width: 100% !important;
            justify-content: center;
            text-align: center !important;
            box-sizing: border-box;
        }
    }
</style>

<!-- Bank Transfer Receipt Upload Modal -->
<div id="bankTransferUploadModal" class="bt-modal-backdrop">
    <div class="bt-modal-card">
        <!-- Header -->
        <div style="padding: 18px 22px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc; border-radius: 20px 20px 0 0;">
            <div style="min-width: 0; padding-right: 10px;">
                <div style="font-size: 11px; font-weight: 800; color: #047857; text-transform: uppercase; letter-spacing: 0.06em;">Bank Transfer Payment</div>
                <h3 id="btModalTitle" style="margin: 2px 0 0; font-size: 17px; font-weight: 800; color: #0f172a; line-height: 1.25;">Upload Payment Receipt</h3>
            </div>
            <button type="button" onclick="closeBankTransferModal()" style="background: #e2e8f0; color: #475569; border: none; width: 34px; height: 34px; border-radius: 9999px; font-size: 18px; line-height: 1; cursor: pointer; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">&times;</button>
        </div>

        <!-- Form Body -->
        <form id="bankTransferUploadForm" onsubmit="submitBankTransferForm(event)" style="padding: 20px 22px 22px;">
            <input type="hidden" id="btEndpoint" value="">
            <input type="hidden" id="btTargetField" value="">
            <input type="hidden" id="btTargetId" value="">
            <input type="hidden" id="btMaxAmount" value="0">

            <div style="background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 12px; padding: 12px 14px; margin-bottom: 16px; display: flex; gap: 10px; align-items: flex-start;">
                <svg width="18" height="18" fill="none" stroke="#047857" stroke-width="2" viewBox="0 0 24 24" style="flex-shrink: 0; margin-top: 1px;"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div style="font-size: 12.5px; color: #065f46; line-height: 1.5;">
                    Upload up to <strong>3</strong> clear bank transfer receipts or screenshots. Once verified by Admin, your portal updates to <strong>Paid</strong> and you will receive an <strong>SMS confirmation</strong>.
                </div>
            </div>

            <div class="bt-form-grid">
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">Amount Transferred (₱) <span style="color: #dc2626;">*</span></label>
                    <input type="number" id="btAmountInput" step="0.01" min="0.01" required placeholder="0.00" style="width: 100%; padding: 11px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 14px; font-weight: 700; color: #0f172a; box-sizing: border-box;">
                    <div id="btMaxAmountHint" style="font-size: 11px; color: #64748b; margin-top: 4px;"></div>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">Reference / Transaction No. <span style="color: #dc2626;">*</span></label>
                    <input type="text" id="btReferenceInput" maxlength="120" required placeholder="e.g. 20261214987654" style="width: 100%; padding: 11px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 14px; color: #0f172a; box-sizing: border-box;">
                </div>
            </div>

            <div style="margin-bottom: 18px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <label style="font-size: 12px; font-weight: 700; color: #334155;">Upload Receipts <span style="color: #dc2626;">*</span></label>
                    <span id="btFileCountBadge" style="font-size: 11px; font-weight: 700; color: #047857; background: #ecfdf5; padding: 2px 8px; border-radius: 9999px; border: 1px solid #a7f3d0;">0 / 3 files</span>
                </div>
                <label for="btReceiptFile" id="btDropZone" style="display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; padding: 20px 14px; border: 2px dashed #cbd5e1; border-radius: 12px; background: #f8fafc; cursor: pointer; text-align: center; transition: border-color 0.2s, background 0.2s;">
                    <svg width="26" height="26" fill="none" stroke="#047857" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    <div id="btFileLabel" style="font-size: 13px; font-weight: 700; color: #0f172a;">Tap to choose receipt files (max 3)</div>
                    <div style="font-size: 11px; color: #64748b;">JPG, PNG, WEBP, or PDF &bull; Max 5MB per file</div>
                    <input type="file" id="btReceiptFile" accept=".jpg,.jpeg,.png,.webp,.pdf" multiple onchange="handleBankTransferFiles(this)" style="display: none;">
                </label>
                <div id="btFilePreviewGrid" class="bt-preview-grid" style="display: none;"></div>
            </div>

            <div id="btFormError" style="display: none; background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; border-radius: 10px; padding: 10px 12px; font-size: 12.5px; font-weight: 600; margin-bottom: 14px;"></div>

            <div class="bt-modal-actions">
                <button type="button" onclick="closeBankTransferModal()" class="btn btn-outline" style="padding: 12px 18px; border-radius: 10px; font-weight: 700; cursor: pointer;">Cancel</button>
                <button type="submit" id="btSubmitBtn" class="btn btn-primary" style="padding: 12px 22px; border-radius: 10px; font-weight: 700; background: #047857; border: none; color: #fff; cursor: pointer;">
                    Submit Receipt for Verification
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Submitted Receipt Preview Modal (In-page, no new tabs) -->
<div id="btSubmittedPreviewModal" class="bt-modal-backdrop" style="z-index: 10060;">
    <div class="bt-modal-card" style="max-width: 620px;">
        <div style="padding: 16px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc; border-radius: 20px 20px 0 0;">
            <div style="min-width: 0; padding-right: 10px;">
                <div style="font-size: 11px; font-weight: 800; color: #b45309; text-transform: uppercase;">Pending Admin Verification</div>
                <div id="btPrevMeta" style="font-size: 13.5px; font-weight: 800; color: #0f172a; margin-top: 2px;"></div>
            </div>
            <button type="button" onclick="document.getElementById('btSubmittedPreviewModal').style.display='none'" style="background: #e2e8f0; color: #475569; border: none; width: 32px; height: 32px; border-radius: 9999px; font-size: 18px; cursor: pointer; flex-shrink: 0;">&times;</button>
        </div>
        <div id="btPrevFilesContainer" style="padding: 18px; display: flex; flex-direction: column; gap: 14px; align-items: center;"></div>
    </div>
</div>

<!-- Full-Screen In-Page Image Lightbox (No new tabs) -->
<div id="btImageLightbox" onclick="closeBtLightbox()" style="display: none; position: fixed; inset: 0; z-index: 10100; background: rgba(2, 6, 23, 0.92); backdrop-filter: blur(6px); align-items: center; justify-content: center; padding: 20px; box-sizing: border-box;">
    <button type="button" onclick="closeBtLightbox()" style="position: fixed; top: 18px; right: 18px; background: rgba(255,255,255,0.16); color: #ffffff; border: 1px solid rgba(255,255,255,0.28); width: 42px; height: 42px; border-radius: 9999px; font-size: 24px; line-height: 1; cursor: pointer; display: flex; align-items: center; justify-content: center;">&times;</button>
    <img id="btLightboxImg" src="" alt="Full Receipt Preview" onclick="event.stopPropagation()" style="max-width: 96vw; max-height: 90vh; object-fit: contain; border-radius: 10px; box-shadow: 0 25px 70px rgba(0,0,0,0.6);">
</div>

<script>
    let btSelectedFiles = [];

    function openBankTransferModal(config) {
        btSelectedFiles = [];
        document.getElementById('btEndpoint').value = config.endpoint;
        document.getElementById('btTargetField').value = config.targetField;
        document.getElementById('btTargetId').value = config.targetId;
        document.getElementById('btMaxAmount').value = config.maxAmount;
        document.getElementById('btModalTitle').textContent = 'Upload Receipt — ' + (config.title || 'Billing');

        const amountInput = document.getElementById('btAmountInput');
        const defaultAmt = Number(config.defaultAmount || config.maxAmount || 0);
        const maxAmt = Number(config.maxAmount || 0);
        amountInput.value = defaultAmt > 0 ? defaultAmt.toFixed(2) : '';
        amountInput.max = maxAmt > 0 ? maxAmt.toFixed(2) : '';
        document.getElementById('btMaxAmountHint').textContent = maxAmt > 0
            ? 'Max payable: ₱' + maxAmt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
            : '';

        document.getElementById('btReferenceInput').value = '';
        document.getElementById('btReceiptFile').value = '';
        document.getElementById('btFormError').style.display = 'none';
        renderBtSelectedFiles();

        document.getElementById('bankTransferUploadModal').style.display = 'flex';
    }

    function closeBankTransferModal() {
        document.getElementById('bankTransferUploadModal').style.display = 'none';
    }

    function openBtLightbox(src) {
        document.getElementById('btLightboxImg').src = src;
        document.getElementById('btImageLightbox').style.display = 'flex';
    }

    function closeBtLightbox() {
        document.getElementById('btImageLightbox').style.display = 'none';
        document.getElementById('btLightboxImg').src = '';
    }

    function handleBankTransferFiles(input) {
        const errBox = document.getElementById('btFormError');
        errBox.style.display = 'none';
        const incoming = Array.from(input.files || []);
        if (!incoming.length) return;

        for (const file of incoming) {
            if (btSelectedFiles.length >= 3) {
                errBox.textContent = 'Maximum of 3 receipt files allowed.';
                errBox.style.display = 'block';
                break;
            }
            if (file.size > 5 * 1024 * 1024) {
                errBox.textContent = `"${file.name}" exceeds the 5MB file size limit.`;
                errBox.style.display = 'block';
                continue;
            }
            btSelectedFiles.push(file);
        }

        input.value = '';
        renderBtSelectedFiles();
    }

    function removeBtSelectedFile(index) {
        btSelectedFiles.splice(index, 1);
        renderBtSelectedFiles();
    }

    function renderBtSelectedFiles() {
        const grid = document.getElementById('btFilePreviewGrid');
        const badge = document.getElementById('btFileCountBadge');
        const dropZone = document.getElementById('btDropZone');
        const label = document.getElementById('btFileLabel');

        badge.textContent = `${btSelectedFiles.length} / 3 files`;
        dropZone.style.display = btSelectedFiles.length >= 3 ? 'none' : 'flex';
        label.textContent = btSelectedFiles.length > 0
            ? `Add another receipt (${3 - btSelectedFiles.length} remaining)`
            : 'Tap to choose receipt files (max 3)';

        if (btSelectedFiles.length === 0) {
            grid.style.display = 'none';
            grid.innerHTML = '';
            return;
        }

        grid.style.display = 'grid';
        grid.innerHTML = '';

        btSelectedFiles.forEach((file, idx) => {
            const card = document.createElement('div');
            card.style.cssText = 'position: relative; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 6px; text-align: center;';

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.innerHTML = '&times;';
            removeBtn.title = 'Remove file';
            removeBtn.style.cssText = 'position: absolute; top: 4px; right: 4px; width: 22px; height: 22px; border-radius: 9999px; border: none; background: rgba(15,23,42,0.75); color: #fff; font-size: 14px; line-height: 1; cursor: pointer; display: flex; align-items: center; justify-content: center;';
            removeBtn.onclick = () => removeBtSelectedFile(idx);
            card.appendChild(removeBtn);

            if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
                const pdfBox = document.createElement('div');
                pdfBox.style.cssText = 'height: 78px; display: flex; flex-direction: column; align-items: center; justify-content: center; background: #fef2f2; color: #b91c1c; border-radius: 8px; font-size: 11px; font-weight: 800; padding: 4px;';
                pdfBox.textContent = 'PDF';
                card.appendChild(pdfBox);
            } else {
                const img = document.createElement('img');
                img.style.cssText = 'width: 100%; height: 78px; object-fit: cover; border-radius: 8px; display: block; cursor: zoom-in;';
                const reader = new FileReader();
                reader.onload = (e) => {
                    img.src = e.target.result;
                    img.onclick = () => openBtLightbox(e.target.result);
                };
                reader.readAsDataURL(file);
                card.appendChild(img);
            }

            const nameEl = document.createElement('div');
            nameEl.style.cssText = 'font-size: 10.5px; color: #475569; margin-top: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;';
            nameEl.textContent = file.name;
            card.appendChild(nameEl);

            grid.appendChild(card);
        });
    }

    function openSubmittedReceiptModal(files, ref, amount, date) {
        const list = Array.isArray(files) ? files : [];
        document.getElementById('btPrevMeta').textContent = 'Ref: ' + ref + ' • ₱' + Number(amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' (' + date + ')';

        const container = document.getElementById('btPrevFilesContainer');
        container.innerHTML = '';

        list.forEach((f, idx) => {
            const wrap = document.createElement('div');
            wrap.style.cssText = 'width: 100%; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 10px; text-align: center; box-sizing: border-box;';

            if (f.is_pdf) {
                const iframe = document.createElement('iframe');
                iframe.src = f.url;
                iframe.style.cssText = 'width: 100%; height: 360px; border: 1px solid #cbd5e1; border-radius: 8px;';
                wrap.appendChild(iframe);
            } else {
                const img = document.createElement('img');
                img.src = f.url;
                img.alt = 'Submitted Receipt ' + (idx + 1);
                img.style.cssText = 'max-width: 100%; max-height: 360px; border-radius: 8px; cursor: zoom-in; object-fit: contain; display: block; margin: 0 auto;';
                img.onclick = () => openBtLightbox(f.url);
                wrap.appendChild(img);

                const hint = document.createElement('div');
                hint.style.cssText = 'font-size: 11px; color: #64748b; margin-top: 6px; font-weight: 600;';
                hint.textContent = 'Tap image to view full size';
                wrap.appendChild(hint);
            }

            container.appendChild(wrap);
        });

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
        const referenceNumber = document.getElementById('btReferenceInput').value.trim();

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
        if (!referenceNumber) {
            errBox.textContent = 'Please enter your bank reference / transaction number.';
            errBox.style.display = 'block';
            return;
        }
        if (btSelectedFiles.length === 0) {
            errBox.textContent = 'Please upload at least 1 receipt file (up to 3 files).';
            errBox.style.display = 'block';
            return;
        }

        const formData = new FormData();
        formData.append(targetField, targetId);
        formData.append('amount', amount.toFixed(2));
        formData.append('reference_number', referenceNumber);
        btSelectedFiles.slice(0, 3).forEach((file) => {
            formData.append('receipts[]', file);
        });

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
