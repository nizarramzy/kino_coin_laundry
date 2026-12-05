// ==========================================================================
// Kino Coin Laundry - Frontend Interactivity & Business Logic
// Aligned 100% with Figma Page 2 Design Overhaul + Dynamic QR Code Generation
// ==========================================================================

document.addEventListener('DOMContentLoaded', function () {
    initModals();
    initTransactionCalculator();
    initCustomerAutocomplete();
    initUrlToasts();
    initCustomerPageQR();
});

// 1. Toast Notification Manager
function showToast(message, type = 'success', duration = 3000) {
    let container = document.getElementById('toastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toastContainer';
        container.className = 'toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    
    let icon = '';
    if (type === 'error') icon = '';
    if (type === 'dark') icon = '';

    toast.innerHTML = `<span>${icon}</span><span>${message}</span>`;
    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(-10px)';
        toast.style.transition = 'all 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, duration);
}

function initUrlToasts() {
    const params = new URLSearchParams(window.location.search);
    let shown = false;
    if (params.get('toast') === 'saved') {
        showToast('Transaksi tersimpan', 'success');
        shown = true;
    }
    if (params.get('logout') === '1') {
        showToast('Anda telah logout', 'dark');
        shown = true;
    }
    if (params.get('shift_started') === '1') {
        showToast('Shift berhasil dimulai', 'success');
        shown = true;
    }
    if (params.get('shift_closed') === '1') {
        showToast('Shift berhasil ditutup', 'success');
        shown = true;
    }
    if (params.get('toast') === 'registered') {
        showToast('Akun pelanggan berhasil didaftarkan', 'success');
        shown = true;
    }
    if (params.get('toast') === 'need_checkin') {
        showToast('Wajib mulai shift & presensi terlebih dahulu. Rekap dan tutup shift terkunci.', 'error', 4500);
        shown = true;
    }
    if (params.get('toast') === 'close_failed') {
        showToast('Gagal menutup shift: tidak ada shift aktif atas nama Anda.', 'error', 4500);
        shown = true;
    }
    if (params.get('toast') === 'shift_failed') {
        showToast('Gagal memulai shift. Periksa koneksi database lalu coba lagi.', 'error', 4500);
        shown = true;
    }
    if (params.get('toast') === 'not_assigned') {
        showToast('Anda tidak dijadwalkan pada shift ini. Presensi ditolak.', 'error', 5000);
        shown = true;
    }
    if (params.get('toast') === 'shift_closed') {
        showToast('Shift kamu hari ini sudah ditutup. Presensi berikutnya menunggu jadwal baru dari pemilik.', 'error', 5000);
        shown = true;
    }

    if (shown && window.history && window.history.replaceState) {
        ['toast', 'logout', 'shift_started', 'shift_closed'].forEach(k => params.delete(k));
        const qs = params.toString();
        window.history.replaceState({}, '', window.location.pathname + (qs ? '?' + qs : '') + (window.location.hash || ''));
    }
}

// 2. Modal Management (Bottom Sheet Overlay / Centered on PC)
function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';

        // Auto trigger camera scan when opening scan modal
        if (modalId === 'modalScanQr') {
            startLiveCameraScanner();
        }
    }
}

function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.remove('active');
        document.body.style.overflow = '';

        // Stop camera if scanner modal closed
        if (modalId === 'modalScanQr') {
            stopLiveCameraScanner();
        }
    }
}

function initModals() {
    document.querySelectorAll('.sheet-overlay').forEach(overlay => {
        overlay.addEventListener('click', function (e) {
            if (e.target === this) {
                closeModal(this.id);
            }
        });
    });
}

// 3. Password Visibility Toggle (A2, A2b, A3, A4, A5)
function togglePassword(inputId, btnEl) {
    const input = document.getElementById(inputId);
    if (!input) return;

    if (input.type === 'password') {
        input.type = 'text';
        btnEl.textContent = 'Sembunyi';
    } else {
        input.type = 'password';
        btnEl.textContent = 'Lihat';
    }
}

// 4. Form Transaksi Baru: Live Calculator & Token Reconciliation (K2, K2b, K2c, K2d, K2e, K2f)
// ===== Layanan Tambahan (ADDITIONAL) =====
function getAddonTotal() {
    let total = 0;
    const services = window.__ADDON_SERVICES || [];
    services.forEach(function (s) {
        const el = document.getElementById('addonInput' + s.id);
        const qty = el ? Math.max(0, parseInt(el.value) || 0) : 0;
        const sub = qty * s.tarif;
        const subEl = document.getElementById('addonSubtotal' + s.id);
        if (subEl) {
            subEl.textContent = 'Rp ' + sub.toLocaleString('id-ID');
            subEl.style.color = qty > 0 ? 'var(--text-main)' : 'var(--text-muted)';
        }
        total += sub;
    });
    const totEl = document.getElementById('addonTotalDisplay');
    if (totEl) totEl.textContent = 'Rp ' + total.toLocaleString('id-ID');
    return total;
}

function changeAddon(id, delta) {
    const el = document.getElementById('addonInput' + id);
    if (!el) return;
    let v = (parseInt(el.value) || 0) + delta;
    if (v < 0) v = 0;
    el.value = v;
    el.dispatchEvent(new Event('input'));
}

function clampAddon(el) {
    let v = parseInt(el.value) || 0;
    if (v < 0) v = 0;
    if (!Number.isFinite(v)) v = 0;
    el.value = v;
}

function initTransactionCalculator() {
    const form = document.getElementById('formTransaksiBaru');
    if (!form) return;

    const serviceSelect = document.getElementById('serviceSelect');
    const qtyInput = document.getElementById('qtyInput');
    const coinWashInput = document.getElementById('coinWashInput');
    const coinDryInput = document.getElementById('coinDryInput');

    const tokenSection = document.getElementById('tokenInputSection');
    const tunaiAlertBox = document.getElementById('tunaiAlertBox');
    
    const totalBillEl = document.getElementById('totalBillDisplay');
    const totalPaidEl = document.getElementById('totalPaidDisplay');
    const statusBadgeEl = document.getElementById('statusBadgeDisplay');
    const kuantitasErrorEl = document.getElementById('kuantitasErrorAlert');

    // Kapasitas maksimal satu putaran mesin (kg)
    const MAX_KG_PER_CYCLE = 7.5;
    const WASH_COIN_RATE = 7000;
    const DRY_COIN_RATE = 10000;

    // Layanan berbasis blok 7,5 kg: 1 putaran menampung maksimal 7,5 kg
    const BLOCK_SERVICES = ['cuci', 'kering', 'cuci kering', 'cuci + kering', 'cuci kering drop off'];
    // Layanan dihitung linear per kg (tanpa pembulatan putaran)
    const PER_KG_SERVICES = ['lipat'];

    function servicePricingMode(name, category) {
        const n = (name || '').toLowerCase().trim();
        if (PER_KG_SERVICES.includes(n)) return 'per_kg';
        if (BLOCK_SERVICES.includes(n)) return 'block';
        return 'unit';
    }

    function serviceHasWash(name) {
        const n = (name || '').toLowerCase();
        return n.includes('cuci');
    }

    function serviceHasDry(name) {
        const n = (name || '').toLowerCase();
        return n.includes('kering');
    }

    function calculate() {
        const option = serviceSelect.options[serviceSelect.selectedIndex];
        if (!option) return;

        const rate = parseInt(option.getAttribute('data-price') || 0);
        const category = option.getAttribute('data-category') || 'SELF_SERVICE';
        const unit = option.getAttribute('data-unit') || 'putaran';
        const serviceName = option.text.split('—')[0].trim();
        const pricingMode = servicePricingMode(serviceName, category);
        const weightBased = pricingMode === 'block';

        const qtyUnitLabel = document.getElementById('qtyUnitLabel');
        const putaranHint = document.getElementById('putaranHint');
        const cyclesInput = document.getElementById('cyclesInput');

        let kg = 0;
        let cycles = 0;

        if (pricingMode === 'block') {
            kg = parseFloat(qtyInput.value) || 0;
            // Setiap 7,5 kg butuh 1 putaran; kelebihan berat menambah putaran
            cycles = kg > 0 ? Math.ceil(kg / MAX_KG_PER_CYCLE) : 0;
            if (qtyUnitLabel) qtyUnitLabel.textContent = 'kg';
            qtyInput.setAttribute('step', '0.5');
            qtyInput.setAttribute('min', '0.5');
            if (putaranHint) {
                if (cycles > 0) {
                    const sisa = (cycles * MAX_KG_PER_CYCLE) - kg;
                    putaranHint.style.display = 'block';
                    putaranHint.innerHTML = 'Butuh <strong>' + cycles + ' putaran</strong> (maks ' +
                        MAX_KG_PER_CYCLE.toString().replace('.', ',') + ' kg/putaran)' +
                        (sisa > 0 ? ' &middot; sisa kapasitas ' + sisa.toFixed(1).replace('.', ',') + ' kg' : '');
                } else {
                    putaranHint.style.display = 'none';
                }
            }
        } else if (pricingMode === 'per_kg') {
            kg = parseFloat(qtyInput.value) || 0;
            cycles = kg;
            if (qtyUnitLabel) qtyUnitLabel.textContent = 'kg';
            qtyInput.setAttribute('step', '0.5');
            qtyInput.setAttribute('min', '0.5');
            if (putaranHint) {
                if (kg > 0) {
                    putaranHint.style.display = 'block';
                    putaranHint.innerHTML = 'Dihitung <strong>' + kg.toString().replace('.', ',') + ' kg</strong> &times; ' +
                        'Rp ' + rate.toLocaleString('id-ID') + '/kg';
                } else {
                    putaranHint.style.display = 'none';
                }
            }
        } else {
            kg = parseInt(qtyInput.value) || 0;
            cycles = kg;
            if (qtyUnitLabel) qtyUnitLabel.textContent = unit;
            qtyInput.setAttribute('step', '1');
            qtyInput.setAttribute('min', '1');
            if (putaranHint) putaranHint.style.display = 'none';
        }

        if (cyclesInput) cyclesInput.value = cycles;

        // Validation: Kuantitas > 0
        if (kg <= 0) {
            if (kuantitasErrorEl) kuantitasErrorEl.style.display = 'block';
        } else {
            if (kuantitasErrorEl) kuantitasErrorEl.style.display = 'none';
        }

        const addonTotal = getAddonTotal();
        const mainBill = pricingMode === 'per_kg' ? Math.round(rate * kg) : rate * cycles;
        const totalBill = mainBill + addonTotal;
        if (totalBillEl) {
            totalBillEl.textContent = 'Rp ' + totalBill.toLocaleString('id-ID');
            totalBillEl.classList.remove('num-pulse');
            void totalBillEl.offsetWidth;
            totalBillEl.classList.add('num-pulse');
        }

        // Check if Self Service (Token) or Drop Off/Additional (Tunai)
        if (category === 'SELF_SERVICE') {
            if (tokenSection) tokenSection.style.display = 'block';
            if (tunaiAlertBox) tunaiAlertBox.style.display = 'none';

            const hasWash = serviceHasWash(serviceName);
            const hasDry = serviceHasDry(serviceName);

            let qtyWash = 0;
            let qtyDry = 0;

            // Koin selalu ditentukan sistem: 1 putaran = 1 koin cuci + 1 koin kering
            qtyWash = hasWash ? cycles : 0;
            qtyDry = hasDry ? cycles : 0;

            if (coinWashInput) {
                coinWashInput.value = qtyWash;
                coinWashInput.readOnly = true;
                coinWashInput.style.background = '#f1f5f9';
                coinWashInput.style.cursor = 'not-allowed';
            }
            if (coinDryInput) {
                coinDryInput.value = qtyDry;
                coinDryInput.readOnly = true;
                coinDryInput.style.background = '#f1f5f9';
                coinDryInput.style.cursor = 'not-allowed';
            }

            let valWash = 0;
            let valDry = 0;
            let washRate = WASH_COIN_RATE;
            let dryRate = DRY_COIN_RATE;

            if (weightBased) {
                if (hasWash && hasDry) {
                    // Paket cuci + kering: sisa harga paket jadi porsi kering
                    washRate = WASH_COIN_RATE;
                    dryRate = Math.max(0, rate - WASH_COIN_RATE);
                    valWash = washRate * qtyWash;
                    valDry = dryRate * qtyDry;
                } else if (hasWash) {
                    washRate = rate;
                    valWash = rate * qtyWash;
                } else {
                    dryRate = rate;
                    valDry = rate * qtyDry;
                }
            } else {
                valWash = qtyWash * WASH_COIN_RATE;
                valDry = qtyDry * DRY_COIN_RATE;
            }

            const washRateEl = document.getElementById('coinWashRate');
            const dryRateEl = document.getElementById('coinDryRate');
            if (washRateEl) washRateEl.textContent = '@ Rp ' + washRate.toLocaleString('id-ID') + ' / pcs';
            if (dryRateEl) dryRateEl.textContent = '@ Rp ' + dryRate.toLocaleString('id-ID') + ' / pcs';

            document.getElementById('subtotalWashDisplay').textContent = 'Rp ' + valWash.toLocaleString('id-ID');
            document.getElementById('subtotalDryDisplay').textContent = 'Rp ' + valDry.toLocaleString('id-ID');

            const totalPaid = totalBill;
            if (totalPaidEl) totalPaidEl.textContent = 'Rp ' + totalPaid.toLocaleString('id-ID');

            const diff = totalPaid - totalBill;
            if (statusBadgeEl) {
                if (totalBill === 0 && totalPaid === 0) {
                    statusBadgeEl.className = 'badge';
                    statusBadgeEl.style.background = '#e2e8f0';
                    statusBadgeEl.style.color = '#475569';
                    statusBadgeEl.textContent = 'Menunggu input';
                } else if (diff < 0) {
                    statusBadgeEl.className = 'badge badge-kurang';
                    statusBadgeEl.textContent = 'Kurang Rp ' + Math.abs(diff).toLocaleString('id-ID');
                } else if (diff === 0) {
                    statusBadgeEl.className = 'badge badge-lunas';
                    statusBadgeEl.textContent = 'Lunas (pas)';
                } else {
                    statusBadgeEl.className = 'badge badge-lunas';
                    statusBadgeEl.textContent = 'Lunas (lebih Rp ' + diff.toLocaleString('id-ID') + ')';
                }
            }
        } else {
            // Drop Off or Additional -> Tunai (tidak memakai koin mesin)
            if (tokenSection) tokenSection.style.display = 'none';
            if (tunaiAlertBox) tunaiAlertBox.style.display = 'block';

            if (coinWashInput) coinWashInput.value = 0;
            if (coinDryInput) coinDryInput.value = 0;

            if (totalPaidEl) totalPaidEl.textContent = 'Rp ' + totalBill.toLocaleString('id-ID');

            if (statusBadgeEl) {
                statusBadgeEl.className = 'badge badge-lunas';
                statusBadgeEl.textContent = 'Lunas (Tunai)';
            }
        }
    }

    serviceSelect.addEventListener('change', () => {
        calculate();
        syncActiveServiceChipFromSelect();
    });
    qtyInput.addEventListener('input', calculate);
    document.querySelectorAll('[id^="addonInput"]').forEach(function (el) {
        el.addEventListener('input', calculate);
    });
    if (coinWashInput) coinWashInput.addEventListener('input', calculate);
    if (coinDryInput) coinDryInput.addEventListener('input', calculate);

    calculate();
    syncActiveServiceChipFromSelect();

    form.addEventListener('submit', function (e) {
        const qty = parseFloat(qtyInput.value) || 0;
        const name = document.getElementById('inputPelangganNama').value.trim();
        const wa = document.getElementById('inputPelangganWA').value.trim();

        if (qty <= 0 || !name || !wa) {
            e.preventDefault();
            if (qty <= 0 && kuantitasErrorEl) kuantitasErrorEl.style.display = 'block';
            showToast('Lengkapi nama, WA, dan kuantitas', 'error');
        }
    });
}

// 5. Autocomplete Pelanggan & Member Selection (K2b, K2c)
function initCustomerAutocomplete() {
    const input = document.getElementById('inputPelangganNama');
    const waInput = document.getElementById('inputPelangganWA');
    const suggestBox = document.getElementById('customerSuggestBox');
    const selectedBadge = document.getElementById('memberSelectedBadge');

    if (!input || !suggestBox) return;

    input.addEventListener('input', async function () {
        const val = this.value.trim();
        if (selectedBadge) selectedBadge.style.display = 'none';

        if (val.length === 0) {
            suggestBox.style.display = 'none';
            return;
        }

        const matches = await window.KinoAPI.searchMember(val);
        if (matches.length > 0) {
            suggestBox.innerHTML = '';
            matches.forEach(m => {
                const item = document.createElement('div');
                item.style.padding = '10px 14px';
                item.style.cursor = 'pointer';
                item.style.borderBottom = '1px solid #f1f5f9';
                item.innerHTML = `
                    <div style="font-weight:700; font-size:13px; color:#0f172a;">${m.nama} <span style="font-size:11px; color:#2563eb;">(${m.kode_kartu})</span></div>
                    <div style="font-size:11px; color:#64748b;">${m.wa} • ${m.is_member ? 'Member' : 'Non-Member'}</div>
                `;
                item.addEventListener('click', function () {
                    input.value = m.nama;
                    if (waInput) waInput.value = m.wa;
                    suggestBox.style.display = 'none';
                    if (selectedBadge) {
                        selectedBadge.style.display = 'block';
                        selectedBadge.innerHTML = `Pelanggan Terpilih: <strong>${m.nama}</strong> (${m.kode_kartu})`;
                    }
                });
                suggestBox.appendChild(item);
            });
            suggestBox.style.display = 'block';
        } else {
            suggestBox.style.display = 'none';
        }
    });

    document.addEventListener('click', function (e) {
        if (!suggestBox.contains(e.target) && e.target !== input) {
            suggestBox.style.display = 'none';
        }
    });
}

function selectServiceByCategory(categoryKeyword, btnEl) {
    const select = document.getElementById('serviceSelect');
    if (!select) return;

    const cat = categoryKeyword.toLowerCase().trim();
    let targetIndex = -1;

    // Prioritas 1: Pencocokan nama layanan persis (sebelum tanda '—')
    for (let i = 0; i < select.options.length; i++) {
        const optText = select.options[i].text.toLowerCase();
        const optName = optText.split('—')[0].trim();
        if (optName === cat || (cat === 'cuci kering' && (optName === 'cuci kering' || optName === 'cuci + kering'))) {
            targetIndex = i;
            break;
        }
    }

    // Prioritas 2: Substring matching dengan proteksi agar 'cuci' tidak salah pilih 'cuci kering'
    if (targetIndex === -1) {
        for (let i = 0; i < select.options.length; i++) {
            const optText = select.options[i].text.toLowerCase();
            if (cat === 'cuci' && (optText.includes('cuci kering') || optText.includes('cuci + kering'))) continue;
            if (cat === 'kering' && (optText.includes('cuci kering') || optText.includes('cuci + kering'))) continue;
            if (optText.includes(cat)) {
                targetIndex = i;
                break;
            }
        }
    }

    if (targetIndex !== -1) {
        select.selectedIndex = targetIndex;
    }

    // Pindahkan style aktif (warna biru) ke tombol yang ditekan
    updateActiveServiceChip(btnEl || cat);

    // Memicu event change agar kalkulator dan tampilan total sinkron seketika
    select.dispatchEvent(new Event('change'));
}

function updateActiveServiceChip(target) {
    const chipContainer = document.getElementById('quickServiceChips');
    const chips = chipContainer ? chipContainer.querySelectorAll('.chip') : document.querySelectorAll('.filter-scroll .chip');
    chips.forEach(c => c.classList.remove('active'));

    if (target instanceof HTMLElement) {
        target.classList.add('active');
        return;
    }

    const keyword = typeof target === 'string' ? target.toLowerCase().trim() : '';
    if (!keyword) return;

    for (let c of chips) {
        const cCat = (c.getAttribute('data-category') || c.textContent).toLowerCase().trim();
        if (cCat === keyword || (keyword === 'cuci kering' && (cCat === 'cuci kering' || cCat === 'cuci + kering'))) {
            c.classList.add('active');
            break;
        }
    }
}

function syncActiveServiceChipFromSelect() {
    const select = document.getElementById('serviceSelect');
    const chipContainer = document.getElementById('quickServiceChips');
    if (!select || !chipContainer || select.selectedIndex < 0) return;

    const opt = select.options[select.selectedIndex];
    if (!opt) return;

    const optText = opt.text.toLowerCase();
    const optName = optText.split('—')[0].trim();
    const chips = chipContainer.querySelectorAll('.chip');
    chips.forEach(c => c.classList.remove('active'));

    let matched = null;
    chips.forEach(c => {
        const cCat = (c.getAttribute('data-category') || c.textContent).toLowerCase().trim();
        if (cCat === 'cuci kering' || cCat === 'cuci + kering') {
            if (optName.includes('cuci kering') || optName.includes('cuci + kering')) {
                matched = c;
            }
        } else if (cCat === 'cuci') {
            if (optName.includes('cuci') && !optName.includes('cuci kering') && !optName.includes('cuci + kering')) {
                matched = c;
            }
        } else if (cCat === 'kering') {
            if (optName.includes('kering') && !optName.includes('cuci kering') && !optName.includes('cuci + kering')) {
                matched = c;
            }
        } else if (cCat === 'drop off') {
            if (optName.includes('drop off')) {
                matched = c;
            }
        } else if (cCat === 'lipat') {
            if (optName.includes('lipat')) {
                matched = c;
            }
        }
    });

    if (matched) {
        matched.classList.add('active');
    }
}

function changeQty(delta) {
    const input = document.getElementById('qtyInput');
    if (!input) return;
    const step = parseFloat(input.getAttribute('step')) || 1;
    let val = (parseFloat(input.value) || 0) + (delta * step);
    if (val < 0) val = 0;
    val = Math.round(val * 100) / 100;
    input.value = val;
    input.dispatchEvent(new Event('input'));
}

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

// ==========================================================================
// 8. REAL DATA CSV EXPORTER (Audit Feature for Owner Laporan & Presensi)
// ==========================================================================
function downloadCSV(filename, rows) {
    // Excel locale Indonesia memakai titik koma sebagai pemisah kolom.
    // BOM UTF-8 ditambahkan supaya karakter non-ASCII tidak rusak.
    const DELIMITER = ';';

    const escapeCell = function (value) {
        let text = (value === null || value === undefined) ? '' : String(value);
        if (value instanceof Date) {
            text = value.toLocaleString('id-ID');
        }
        if (/[";\r\n]/.test(text)) {
            text = '"' + text.replace(/"/g, '""') + '"';
        }
        return text;
    };

    let csvFile = '\uFEFF';
    for (let i = 0; i < rows.length; i++) {
        const row = rows[i] || [];
        csvFile += row.map(escapeCell).join(DELIMITER) + '\r\n';
    }

    const blob = new Blob([csvFile], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement("a");
    if (link.download !== undefined) {
        const url = URL.createObjectURL(blob);
        link.setAttribute("href", url);
        link.setAttribute("download", filename);
        link.style.visibility = 'hidden';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
    }
}

function exportLaporanTransactionsCSV() {
    const txs = window.__CURRENT_LAPORAN_TXS || window.__LIVE_TRANSACTIONS || [];
    const periode = window.__CURRENT_LAPORAN_PERIODE || 'Hari Ini';

    if (!txs.length) {
        showToast('Tidak ada transaksi pada periode ini untuk diekspor', 'error', 3500);
        return;
    }

    const rows = [
        ['ID Invoice', 'Pelanggan', 'WhatsApp', 'Layanan', 'Kuantitas', 'Total Biaya', 'Total Bayar', 'Metode', 'Status', 'Kasir', 'Shift', 'Tanggal', 'Waktu']
    ];

    txs.forEach(t => {
        const totalBayar = t.total_bayar ?? t.total_biaya ?? 0;
        rows.push([
            t.id ?? '',
            t.pelanggan ?? '',
            t.wa ?? '',
            t.layanan ?? '',
            t.kuantitas ?? '',
            t.total_biaya ?? totalBayar,
            totalBayar,
            t.metode ?? '',
            t.status ?? 'Lunas',
            t.kasir ?? '',
            t.shift ?? '',
            t.tanggal ?? '',
            t.waktu ?? ''
        ]);
    });

    const stamp = new Date().toISOString().slice(0, 10);
    const periodeSlug = String(periode).replace(/[^a-zA-Z0-9]+/g, '_').replace(/^_|_$/g, '');
    downloadCSV('Laporan_Transaksi_Kino_' + periodeSlug + '_' + stamp + '.csv', rows);
    showToast('Laporan ' + periode + ' berhasil diunduh (' + txs.length + ' transaksi)', 'success');
}


function exportPresensiCSV() {
    const logs = window.__LIVE_PRESENSI || [];

    if (!logs.length) {
        showToast('Belum ada log presensi untuk diekspor', 'error', 3500);
        return;
    }

    const rows = [
        ['ID Presensi', 'Nama Kasir', 'Shift', 'Tanggal', 'Jam Masuk', 'Jam Keluar', 'Status']
    ];
    logs.forEach(l => {
        rows.push([
            l.id ?? '',
            l.kasir ?? '',
            l.shift ?? '',
            l.tanggal ?? '',
            l.jam_masuk ?? '',
            l.jam_keluar || '-',
            l.status ?? ''
        ]);
    });
    downloadCSV('Presensi_Kasir_Kino_' + new Date().toISOString().slice(0,10) + '.csv', rows);
    showToast('Log presensi berhasil diexport ke CSV (' + logs.length + ' baris)', 'success');
}
