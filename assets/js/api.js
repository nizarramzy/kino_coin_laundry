// Modul klien API sisi browser yang menghubungkan frontend JS ke endpoint backend api/index.php.
// Menyediakan konfigurasi URL relatif (BASE_URL), header JSON + CSRF, dan metode pencarian pelanggan.

// Konfigurasi endpoint API dan pembuat header request HTTP standar:
// BASE_URL otomatis menyesuaikan path menjadi '../api/index.php' bila halaman berada di subfolder
// kasir/, admin/, atau pelanggan/, serta menyertakan window.__CSRF_TOKEN yang disuntikkan includes/header.php.
const API_CONFIG = {
    USE_BACKEND_API: true,

    BASE_URL: (window.location.pathname.includes('/kasir/') ||
               window.location.pathname.includes('/admin/') ||
               window.location.pathname.includes('/pelanggan/'))
               ? '../api/index.php'
               : 'api/index.php',

    getHeaders() {
        const headers = {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        };
        const csrf = window.__CSRF_TOKEN || '';
        if (csrf) {
            headers['X-CSRF-Token'] = csrf;
        }
        return headers;
    }
};

// Kumpulan method API frontend yang diekspos ke window untuk dipakai skrip halaman lain.
const KinoAPI = {
    // Cari data pelanggan ke endpoint api/index.php?module=pelanggan&action=list berdasarkan kata kunci.
    // Jika koneksi API gagal atau dinonaktifkan, fungsi otomatis melakukan fallback menyaring window.__LIVE_MEMBERS
    // dari includes/header.php; dipakai oleh initCustomerAutocomplete() di app.js dan applyScannedCode() di qr.js.
    async searchMember(query = '') {
        if (API_CONFIG.USE_BACKEND_API) {
            try {
                const res = await fetch(`${API_CONFIG.BASE_URL}?module=pelanggan&action=list&q=${encodeURIComponent(query)}`, {
                    headers: API_CONFIG.getHeaders()
                });
                const json = await res.json();
                if (json.data) return json.data;
            } catch (e) {
                console.warn('API searchMember fallback to live session', e);
            }
        }
        const members = window.__LIVE_MEMBERS || [];
        const q = query.toLowerCase().trim();
        return members.filter(m =>
            (m.nama && m.nama.toLowerCase().includes(q)) ||
            (m.wa && m.wa.includes(q)) ||
            (m.kode_kartu && m.kode_kartu.toLowerCase().includes(q))
        );
    }
};

// Ekspos API_CONFIG dan KinoAPI ke objek global window agar dapat dipanggil langsung
// oleh assets/js/app.js (autocomplete pelanggan) dan assets/js/qr.js (pencocokan hasil scan QR).
window.API_CONFIG = API_CONFIG;
window.KinoAPI = KinoAPI;
