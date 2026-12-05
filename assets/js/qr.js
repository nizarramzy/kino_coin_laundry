// ==========================================================================
// 6. DYNAMIC QR CODE GENERATOR (Real SVG / Canvas Generation)
// ==========================================================================
function generateQRCode(containerId, textToEncode) {
    const container = document.getElementById(containerId);
    if (!container) return;

    container.innerHTML = ''; // Clear previous

    if (typeof QRCode !== 'undefined') {
        new QRCode(container, {
            text: textToEncode,
            width: 130,
            height: 130,
            colorDark: "#1e3a8a",
            colorLight: "#ffffff",
            correctLevel: QRCode.CorrectLevel.H
        });
    } else {
        // Fallback display
        container.innerHTML = `<div style="font-family:monospace; font-weight:800; font-size:16px; padding:20px; color:#1e3a8a;">[QR: ${textToEncode}]</div>`;
    }
}

// In Kasir Pelanggan list: View member's dynamic QR card (M7)
function viewMemberCard(m) {
    const nameEl = document.getElementById('cardMemberName');
    const idEl = document.getElementById('cardMemberId');
    if (nameEl) nameEl.textContent = m.nama;
    if (idEl) idEl.textContent = m.kode_kartu;

    // Dynamically generate the real QR code for this specific member!
    generateQRCode('modalMemberQrContainer', m.kode_kartu);
    openModal('modalMemberCard');
}

// In Pelanggan Home: View user's own dynamic QR card (C2)
function handleOpenCustomerQR(customCode) {
    const code = customCode || window.__CURRENT_MEMBER_CODE || 'KC-P-0001';
    const name = window.__CURRENT_MEMBER_NAME || 'Budi Santoso';

    const nameEl = document.getElementById('custModalName');
    const idEl = document.getElementById('custModalId');
    if (nameEl) nameEl.textContent = name;
    if (idEl) idEl.textContent = code;

    generateQRCode('customerQrContainer', code);
    openModal('modalCustomerQrCard');
}

function initCustomerPageQR() {
    const container = document.getElementById('customerQrContainer');
    if (container) {
        const code = window.__CURRENT_MEMBER_CODE || 'KC-P-0001';
        const name = window.__CURRENT_MEMBER_NAME || 'Budi Santoso';

        const nameEl = document.getElementById('custModalName');
        const idEl = document.getElementById('custModalId');
        if (nameEl) nameEl.textContent = name;
        if (idEl) idEl.textContent = code;

        generateQRCode('customerQrContainer', code);
    }
}

// ==========================================================================
// 7. REAL QR CODE SCANNER (Webcam Camera + Fallback M1c + Simulation)
// ==========================================================================
let html5QrScannerInstance = null;

function startLiveCameraScanner() {
    const readerDiv = document.getElementById('cameraReader');
    const statusText = document.getElementById('qrStatusText');
    const manualInput = document.getElementById('qrManualInput');

    if (!readerDiv) return;

    // Reset status
    if (statusText) {
        statusText.style.color = '#ea580c';
        statusText.innerHTML = 'Arahkan QR ke kamera...';
    }

    if (typeof Html5Qrcode !== 'undefined') {
        if (!html5QrScannerInstance) {
            html5QrScannerInstance = new Html5Qrcode("cameraReader");
        }

        html5QrScannerInstance.start(
            { facingMode: "environment" },
            {
                fps: 10,
                qrbox: { width: 170, height: 170 }
            },
            (decodedText) => {
                // SUCCESS: Scanned a real QR Code!
                console.log("Scanned QR:", decodedText);
                onQrScanSuccess(decodedText);
            },
            (error) => {
                // scanning frame (silent)
            }
        ).catch(err => {
            console.log("Camera access notice:", err);
            // Fallback (Figma M1c: Kamera gagal / izin ditolak)
            if (statusText) {
                statusText.style.color = '#dc2626';
                statusText.innerHTML = 'Tidak bisa akses kamera (Permission denied / Tanpa webcam). Gunakan input manual atau tombol simulasi di bawah:';
            }
        });
    }
}

function stopLiveCameraScanner() {
    if (html5QrScannerInstance && html5QrScannerInstance.isScanning) {
        html5QrScannerInstance.stop().then(() => {
            console.log("Camera scanner stopped.");
        }).catch(err => console.log(err));
    }
}

function onQrScanSuccess(code) {
    stopLiveCameraScanner();

    const viewfinder = document.getElementById('qrViewfinder');
    const statusText = document.getElementById('qrStatusText');
    const manualInput = document.getElementById('qrManualInput');

    if (viewfinder) {
        viewfinder.style.borderColor = '#16a34a';
        viewfinder.style.background = 'rgba(22, 163, 74, 0.1)';
    }
    if (statusText) {
        statusText.style.color = '#16a34a';
        statusText.innerHTML = `Terbaca: <strong>${code}</strong>`;
    }
    if (manualInput) {
        manualInput.value = code;
    }

    // Auto apply if matched
    setTimeout(() => {
        applyScannedCode();
    }, 400);
}

// Quick simulation buttons for demo / testing
function simulateQrScanSuccess(sampleCode = 'KC-P-0001') {
    onQrScanSuccess(sampleCode);
}

async function applyScannedCode() {
    const manualInput = document.getElementById('qrManualInput');
    if (!manualInput || !manualInput.value.trim()) {
        showToast('Belum ada kode barcode/QR', 'error');
        return;
    }
    const code = manualInput.value.trim();
    
    // Find customer by code from live session or live Supabase API
    const members = window.__LIVE_MEMBERS || [];
    let matched = members.find(m => (m.kode_kartu && m.kode_kartu.toLowerCase() === code.toLowerCase()) || (m.wa && m.wa === code));

    if (!matched && window.KinoAPI) {
        try {
            const apiResults = await window.KinoAPI.searchMember(code);
            if (apiResults && apiResults.length > 0) {
                matched = apiResults[0];
            }
        } catch (e) {
            console.warn('API member search fallback', e);
        }
    }

    if (matched) {
        const inputNama = document.getElementById('inputPelangganNama');
        const inputWA = document.getElementById('inputPelangganWA');
        const selectedBadge = document.getElementById('memberSelectedBadge');
        const namaMember = matched.nama || matched.nama_pelanggan || '';
        const waMember = matched.wa || matched.no_hp || '';
        const kodeMember = matched.kode_kartu || code;

        if (inputNama && inputWA) {
            inputNama.value = namaMember;
            inputWA.value = waMember;
            if (selectedBadge) {
                selectedBadge.style.display = 'block';
                selectedBadge.innerHTML = `Member Terpilih: <strong>${namaMember}</strong> (${kodeMember})`;
            }
            closeModal('modalScanQr');
            showToast(`QR ${kodeMember} (${namaMember}) berhasil diverifikasi!`, 'success');
        } else {
            // Jika discan langsung dari Dashboard Kasir, langsung arahkan ke transaksi baru dengan data member terisi
            closeModal('modalScanQr');
            showToast(`Member terdeteksi: ${namaMember}. Membuka transaksi...`, 'success');
            setTimeout(() => {
                window.location.href = `transaksi-baru.php?scan_member=${encodeURIComponent(kodeMember)}`;
            }, 500);
        }
    } else {
        showToast(`Kode ${code} tidak terdaftar di sistem`, 'error');
    }
}

