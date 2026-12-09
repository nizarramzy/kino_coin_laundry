// Modul pembuat dan pemindai QR code kartu pelanggan memakai library vendor qrcode.min.js dan html5-qrcode.min.js.
// File ini hanya dimuat secara bersyarat oleh includes/footer.php pada halaman yang membutuhkan fitur QR.

// Render kode teks menjadi gambar QR Code di dalam elemen #containerId memakai library qrcode.min.js.
// Jika library vendor belum termuat, tampilkan kotak teks cadangan agar kode kartu tetap terbaca;
// dipanggil oleh viewMemberCard(), handleOpenCustomerQR(), dan initCustomerPageQR().
function generateQRCode(containerId, textToEncode) {
    const container = document.getElementById(containerId);
    if (!container) return;

    container.innerHTML = '';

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
        // Fallback tampilan teks jika library qrcode.min.js belum termuat atau gagal diunduh.
        container.innerHTML = `<div style="font-family:monospace; font-weight:800; font-size:16px; padding:20px; color:#1e3a8a;">[QR: ${textToEncode}]</div>`;
    }
}

// Isi nama serta kode kartu pelanggan ke modal #modalMemberCard lalu tampilkan gambar QR-nya.
// Dipanggil saat kasir mengklik kartu member di kasir/pelanggan.php dan membuka modal lewat openModal() di app.js.
function viewMemberCard(m) {
    const nameEl = document.getElementById('cardMemberName');
    const idEl = document.getElementById('cardMemberId');
    if (nameEl) nameEl.textContent = m.nama;
    if (idEl) idEl.textContent = m.kode_kartu;

    generateQRCode('modalMemberQrContainer', m.kode_kartu);
    openModal('modalMemberCard');
}

// Buka modal kartu QR milik pelanggan yang sedang login menggunakan window.__CURRENT_MEMBER_CODE & __CURRENT_MEMBER_NAME.
// Dipicu oleh tab navigasi 'Kartu QR' di includes/footer.php saat berada di halaman pelanggan/index.php.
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

// Render otomatis kartu QR pelanggan di #customerQrContainer saat halaman pelanggan/index.php selesai dimuat.
// Dipanggil dari listener DOMContentLoaded di assets/js/app.js bila elemen kontainer QR tersedia.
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

// Menyimpan instance aktif pemindai Html5Qrcode agar kamera bisa dimulai dan dihentikan dengan rapi
// oleh fungsi startLiveCameraScanner() dan stopLiveCameraScanner().
let html5QrScannerInstance = null;

// Nyalakan kamera belakang perangkat lewat html5-qrcode.min.js untuk memindai QR kartu member di #cameraReader.
// Jika pemindaian berhasil, hasil dikirim ke onQrScanSuccess(); jika kamera ditolak/tidak ada, tampilkan panduan input manual.
// Dipanggil otomatis oleh openModal('modalScanQr') di assets/js/app.js pada kasir/index.php dan kasir/transaksi-baru.php.
function startLiveCameraScanner() {
    const readerDiv = document.getElementById('cameraReader');
    const statusText = document.getElementById('qrStatusText');
    const manualInput = document.getElementById('qrManualInput');

    if (!readerDiv) return;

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
                console.log("Scanned QR:", decodedText);
                onQrScanSuccess(decodedText);
            },
            (error) => {
            }
        ).catch(err => {
            console.log("Camera access notice:", err);
            // Tampilkan panduan input manual jika izin kamera ditolak atau perangkat tidak memiliki webcam.
            if (statusText) {
                statusText.style.color = '#dc2626';
                statusText.innerHTML = 'Tidak bisa akses kamera (Permission denied / Tanpa webcam). Gunakan input manual atau tombol simulasi di bawah:';
            }
        });
    }
}

// Hentikan stream kamera Html5Qrcode jika sedang aktif memindai agar kamera tidak tetap menyala di latar belakang.
// Dipanggil otomatis oleh onQrScanSuccess() setelah QR terbaca maupun oleh closeModal('modalScanQr') di assets/js/app.js.
function stopLiveCameraScanner() {
    if (html5QrScannerInstance && html5QrScannerInstance.isScanning) {
        html5QrScannerInstance.stop().then(() => {
            console.log("Camera scanner stopped.");
        }).catch(err => console.log(err));
    }
}

// Tangani hasil dekode QR dari kamera: hentikan kamera, ubah viewfinder menjadi hijau, isi #qrManualInput,
// lalu panggil applyScannedCode() setelah jeda 400 ms agar kasir sempat melihat kode yang terbaca.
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

    setTimeout(() => {
        applyScannedCode();
    }, 400);
}

// Simulasi hasil pemindaian QR tanpa kamera fisik dengan meneruskan kode contoh langsung ke onQrScanSuccess().
// Dipanggil dari tombol simulasi di modal #modalScanQr pada kasir/index.php dan kasir/transaksi-baru.php.
function simulateQrScanSuccess(sampleCode = 'KC-P-0001') {
    onQrScanSuccess(sampleCode);
}

// Cocokkan kode QR/WA dari #qrManualInput terhadap window.__LIVE_MEMBERS lalu fallback ke KinoAPI.searchMember() (api.js).
// Jika dipindai di kasir/transaksi-baru.php, input nama & WA langsung terisi; jika di kasir/index.php,
// modal ditutup via app.js lalu halaman diarahkan ke transaksi-baru.php?scan_member=...
async function applyScannedCode() {
    const manualInput = document.getElementById('qrManualInput');
    if (!manualInput || !manualInput.value.trim()) {
        showToast('Belum ada kode barcode/QR', 'error');
        return;
    }
    const code = manualInput.value.trim();
    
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
            // Jika dipindai dari kasir/index.php (input form transaksi tidak ada), arahkan kasir ke transaksi-baru.php dengan kode member.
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

