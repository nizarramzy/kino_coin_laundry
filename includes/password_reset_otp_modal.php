<div class="sheet-overlay" id="modalPasswordResetOtp">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Kirim Kode OTP</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalPasswordResetOtp')">&times;</button>
        </div>
        <p id="passwordResetOtpStatus" role="status" style="font-size:13px; color:var(--text-muted); margin-bottom:14px;">
            Membuat kode OTP...
        </p>
        <div id="passwordResetOtpContent" hidden>
            <p style="font-size:12px; color:var(--text-muted); margin-bottom:8px;">
                Tujuan: <strong id="passwordResetOtpRecipient"></strong>
            </p>
            <textarea id="passwordResetOtpMessage" class="form-control" rows="4" readonly
                      aria-label="Pesan OTP untuk dikirim melalui WhatsApp" style="resize:vertical; margin-bottom:12px;"></textarea>
            <a id="passwordResetOtpWhatsapp" class="btn btn-primary" target="_blank" rel="noopener noreferrer"
               style="display:block; text-align:center; background:#15803d; margin-bottom:10px;">
                Buka WhatsApp &amp; Kirim OTP
            </a>
            <button type="button" id="passwordResetOtpCopy" class="btn btn-outline">
                Salin Pesan
            </button>
        </div>
        <button type="button" class="btn btn-outline" style="margin-top:12px;" onclick="closeModal('modalPasswordResetOtp')">
            Tutup
        </button>
    </div>
</div>

<script>
async function requestCustomerPasswordResetOtp(customerId, button) {
    const status = document.getElementById('passwordResetOtpStatus');
    const content = document.getElementById('passwordResetOtpContent');
    const message = document.getElementById('passwordResetOtpMessage');
    const whatsapp = document.getElementById('passwordResetOtpWhatsapp');
    const recipient = document.getElementById('passwordResetOtpRecipient');
    const originalText = button.textContent;

    content.hidden = true;
    status.textContent = 'Membuat kode OTP...';
    status.style.color = 'var(--text-muted)';
    button.disabled = true;
    openModal('modalPasswordResetOtp');

    try {
        const response = await fetch('../api/index.php?module=auth&action=admin-password-reset-generate', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': window.__CSRF_TOKEN || ''
            },
            body: JSON.stringify({ id_pelanggan: customerId })
        });
        const data = await response.json();

        if (!response.ok) {
            throw new Error(data.error || 'Kode OTP tidak dapat dibuat.');
        }
        if (!/^\d{8,15}$/.test(data.recipient_number || '') ||
            typeof data.message !== 'string' ||
            typeof data.wa_url !== 'string' ||
            !data.wa_url.startsWith('https://wa.me/')) {
            throw new Error('Respons OTP dari server tidak valid.');
        }

        recipient.textContent = '+' + data.recipient_number;
        message.value = data.message;
        whatsapp.href = data.wa_url;
        status.textContent = 'Kode dibuat. Periksa pesannya, lalu kirim melalui WhatsApp.';
        content.hidden = false;
    } catch (error) {
        status.textContent = error instanceof Error ? error.message : 'Kode OTP tidak dapat dibuat.';
        status.style.color = '#dc2626';
    } finally {
        button.disabled = false;
        button.textContent = originalText;
    }
}

document.getElementById('passwordResetOtpCopy').addEventListener('click', async function () {
    const message = document.getElementById('passwordResetOtpMessage');
    const status = document.getElementById('passwordResetOtpStatus');

    try {
        await navigator.clipboard.writeText(message.value);
        status.textContent = 'Pesan OTP berhasil disalin.';
        status.style.color = '#15803d';
    } catch (error) {
        message.focus();
        message.select();
        const copied = document.execCommand('copy');
        status.textContent = copied
            ? 'Pesan OTP berhasil disalin.'
            : 'Gagal menyalin otomatis. Pilih dan salin pesan secara manual.';
        status.style.color = copied ? '#15803d' : '#dc2626';
    }
});
</script>
