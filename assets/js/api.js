/**
 * Kino Coin Laundry - Client API Service Module
 * Router Backend: api/index.php?module={module}&action={action}
 */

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

const KinoAPI = {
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

window.API_CONFIG = API_CONFIG;
window.KinoAPI = KinoAPI;
