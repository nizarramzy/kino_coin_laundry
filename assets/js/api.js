// Modul API klien frontend yang terhubung ke endpoint api/index.php

// Konfigurasi URL dasar API (menyesuaikan folder kasir/, admin/, pelanggan/) dan header CSRF dari header.php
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

// Kumpulan layanan API frontend untuk berkomunikasi dengan backend
const KinoAPI = {
    // Cari pelanggan ke api/index.php (pelanggan.list) atau pakai __LIVE_MEMBERS bila gagal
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

// Ekspos API_CONFIG dan KinoAPI ke window agar bisa dipakai assets/js/app.js dan qr.js
window.API_CONFIG = API_CONFIG;
window.KinoAPI = KinoAPI;
