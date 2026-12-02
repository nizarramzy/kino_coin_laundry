// ==========================================================================
// Kino Coin Laundry - Frontend Interactivity & Business Logic
// ==========================================================================

function escapeHtml(value) {
    if (value === null || value === undefined) return '';
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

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

    const span = document.createElement('span');
    span.textContent = String(message ?? '');
    toast.appendChild(span);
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
    if (params.get('toast') === 'saved') {
        showToast('Data berhasil tersimpan', 'success');
    }
    if (params.get('toast') === 'deleted') {
        showToast('Data berhasil dihapus', 'success');
    }
    if (params.get('toast') === 'deactivated') {
        showToast('Akun staf berhasil dihapus', 'success');
    }
    if (params.get('toast') === 'status_updated') {
        showToast('Status pengerjaan diperbarui', 'success');
    }
    if (params.get('toast') === 'member_updated') {
        showToast('Data pelanggan diperbarui', 'success');
    }
    if (params.get('logout') === '1') {
        showToast('Anda telah logout', 'dark');
    }
    if (params.get('shift_started') === '1') {
        showToast('Shift berhasil dimulai', 'success');
    }
    if (params.get('shift_closed') === '1') {
        showToast('Shift berhasil ditutup', 'success');
    }
    if (params.get('toast') === 'registered') {
        showToast('Akun pelanggan berhasil didaftarkan', 'success');
    }
    if (params.get('toast') === 'need_checkin') {
        showToast('Wajib mulai shift & presensi terlebih dahulu. Rekap dan tutup shift terkunci.', 'error', 4500);
    }
    if (params.get('toast') === 'shift_closed') {
        showToast('Shift kamu hari ini sudah ditutup. Presensi berikutnya menunggu jadwal baru dari pemilik.', 'error', 5000);
    }
    if (params.get('toast') === 'close_failed') {
        showToast('Gagal menutup shift: tidak ada shift aktif atas nama Anda.', 'error', 4500);
    }
    if (params.get('toast') === 'shift_failed') {
        showToast('Gagal memulai shift. Periksa koneksi database lalu coba lagi.', 'error', 4500);
    }
    if (params.get('toast') === 'not_assigned') {
        showToast('Anda tidak dijadwalkan pada shift ini. Presensi ditolak.', 'error', 5000);
    }
    if (params.get('toast') === 'shift_closed') {
        showToast('Shift kamu hari ini sudah ditutup. Presensi berikutnya menunggu jadwal baru dari pemilik.', 'error', 5000);
    }
}

// 2. Modal Management
function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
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

// 3. Password Visibility Toggle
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

// 3b. Detail Transaksi & Cetak Struk (Shared, XSS-safe)
function workStatusLabel(status) {
    const map = {
        antri: 'Antri',
        proses: 'Diproses',
        siap_diambil: 'Siap Diambil',
        selesai: 'Selesai',
        diambil: 'Sudah Diambil'
    };
    return map[String(status || 'antri').toLowerCase()] || 'Antri';
}

function showInvoiceDetail(trx) {
    const invEl = document.getElementById('detailInvoiceId');
    const nameEl = document.getElementById('detailCustomerName');
    const bodyEl = document.getElementById('detailContentBody');
    if (!invEl || !nameEl || !bodyEl) return;

    invEl.textContent = String(trx.id || '-');
    nameEl.textContent = String(trx.pelanggan || 'Pelanggan');

    const rates = window.__COIN_RATES || { cuci: 7000, kering: 10000 };
    const washRate = Number(rates.cuci || 7000);
    const dryRate = Number(rates.kering || 10000);
    const koinCuci = Number(trx.koin_cuci || 0);
    const koinKering = Number(trx.koin_kering || 0);
    const hasCoins = koinCuci > 0 || koinKering > 0;
    const metode = String(trx.metode || (String(trx.jenis_pembayaran || '').toLowerCase() === 'qris' ? 'QRIS' : 'Cash'));
    const totalBayar = Number(trx.total_bayar ?? trx.total_biaya ?? 0);
    const dibayar = Number(trx.jumlah_dibayar ?? totalBayar);
    const kembalian = Number(trx.uang_kembalian ?? Math.max(0, dibayar - totalBayar));

    const totalCoins = koinCuci + koinKering;
    let coinBlock = '';
    if (hasCoins) {
        const coinHeading = metode.toUpperCase() === 'QRIS'
            ? `Rincian Koin Mesin (${escapeHtml(metode)} • Tetap Keluar ${totalCoins} Koin)`
            : 'Rincian Koin Mesin';
        coinBlock = `
            <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px; padding: 12px; margin-bottom: 12px;">
                <div style="font-size: 11px; font-weight: 800; color: #1e40af; text-transform: uppercase; margin-bottom: 6px;">
                    ${coinHeading}
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                    <span>Coin Cuci (${koinCuci} pcs):</span>
                    <strong>Rp ${(koinCuci * washRate).toLocaleString('id-ID')}</strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span>Coin Kering (${koinKering} pcs):</span>
                    <strong>Rp ${(koinKering * dryRate).toLocaleString('id-ID')}</strong>
                </div>
            </div>
        `;
    } else {
        coinBlock = `
            <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 10px 12px; margin-bottom: 12px; color: #15803d;">
                <strong>Layanan Non-Koin (Drop Off / Lipat / Retail)</strong>
                <p style="font-size: 11px; margin-top: 2px;">Tidak menggunakan koin mesin.</p>
            </div>
        `;
    }

    const detailItems = Array.isArray(trx.detail_items) ? trx.detail_items : [];
    let itemsBlock = '';
    if (detailItems.length > 0) {
        const itemRows = detailItems.map(function (it, idx) {
            let qtyInfo;
            if (it.berat !== null && it.berat !== undefined && Number(it.berat) > 0) {
                const fmtKg = String(Number(it.berat).toFixed(2)).replace(/\.?0+$/, '').replace('.', ',');
                qtyInfo = fmtKg + ' kg';
            } else if (/drop/i.test(String(it.nama_layanan || ''))) {
                qtyInfo = Number(it.jumlah || 1) + ' load';
            } else {
                qtyInfo = Number(it.jumlah || 1) + ' pcs';
            }
            const coinTag = Number(it.jumlah_koin || 0) > 0 ? ` • ${Number(it.jumlah_koin)} koin` : '';
            const sub = Number(it.subtotal || 0);
            return `
                <div class="receipt-item-row">
                    <div>
                        <div style="font-weight:700; color:var(--text-main);">${idx + 1}. ${escapeHtml(it.nama_layanan || '')}</div>
                        <div style="font-size:11px; color:var(--text-muted);">${escapeHtml(qtyInfo)}${coinTag}</div>
                    </div>
                    <strong style="white-space:nowrap;">Rp ${sub.toLocaleString('id-ID')}</strong>
                </div>
            `;
        }).join('');
        itemsBlock = `
            <div class="receipt-items">
                <div style="font-size: 11px; font-weight: 800; color: var(--primary-dark); text-transform: uppercase; margin-bottom: 4px;">
                    Rincian Item (${detailItems.length} Layanan • 1 Nota)
                </div>
                ${itemRows}
            </div>
        `;
    }

    const html = `
        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; margin-bottom: 12px;">
            <p><strong>Layanan:</strong> ${escapeHtml(trx.layanan)}</p>
            <p><strong>Ringkasan Beban:</strong> ${escapeHtml(trx.kuantitas)}</p>
            <p><strong>Status Cucian:</strong> ${escapeHtml(workStatusLabel(trx.status_pengerjaan))}</p>
            <p><strong>Metode Bayar:</strong> ${escapeHtml(metode)} (${escapeHtml(trx.status || 'Lunas')})</p>
            <p><strong>WhatsApp:</strong> ${escapeHtml(trx.wa || '-')}</p>
            <p><strong>Waktu:</strong> ${escapeHtml(trx.tanggal)} • ${escapeHtml(trx.waktu)}</p>
            <p><strong>Kasir:</strong> ${escapeHtml(trx.kasir)} (${escapeHtml(trx.shift)})</p>
        </div>
        ${itemsBlock}
        ${coinBlock}
        <div style="display: flex; justify-content: space-between; font-size: 14px; font-weight: 900; padding: 8px 0; border-top: 1px dashed #e2e8f0;">
            <span>Total Tagihan:</span>
            <span>Rp ${totalBayar.toLocaleString('id-ID')}</span>
        </div>
        <div style="display: flex; justify-content: space-between; font-size: 12.5px; color: var(--text-muted);">
            <span>Dibayar (${escapeHtml(metode)}):</span>
            <strong>Rp ${dibayar.toLocaleString('id-ID')}</strong>
        </div>
        ${kembalian > 0 ? `
        <div style="display: flex; justify-content: space-between; font-size: 12.5px; color: #15803d; margin-top: 4px;">
            <span>Kembalian:</span>
            <strong>Rp ${kembalian.toLocaleString('id-ID')}</strong>
        </div>` : ''}
    `;

    bodyEl.innerHTML = html;
    openModal('modalTrxDetail');
}

function printReceiptModal() {
    window.print();
}

// 4. Form Transaksi Baru: Live Calculator, Multi-item & Cash/QRIS
function getAddonTotal() {
    let total = 0;
    const services = window.__ADDON_SERVICES || [];
    services.forEach(function (s) {
        const el = document.getElementById('addonInput' + s.id);
        const qty = el ? Math.max(0, parseInt(el.value, 10) || 0) : 0;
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
    let v = (parseInt(el.value, 10) || 0) + delta;
    if (v < 0) v = 0;
    el.value = v;
    el.dispatchEvent(new Event('input'));
}

function clampAddon(el) {
    let v = parseInt(el.value, 10) || 0;
    if (v < 0 || !Number.isFinite(v)) v = 0;
    el.value = v;
}

function addExtraServiceRow(presetId = null, presetQty = null, syncWeight = false) {
    const container = document.getElementById('extraServicesContainer');
    const services = window.__MAIN_SERVICES || [];
    if (!container || !services.length) return;

    const row = document.createElement('div');
    row.className = 'extra-service-row';
    row.dataset.syncWeight = syncWeight ? '1' : '0';
    row.style.cssText = 'display:flex; gap:8px; align-items:center; margin-bottom:8px;';

    const select = document.createElement('select');
    select.name = 'extra_service_id[]';
    select.className = 'form-control extra-svc-select';
    select.style.cssText = 'flex:1; font-size:12.5px; padding:8px;';
    services.forEach(function (s) {
        const opt = document.createElement('option');
        opt.value = String(s.id);
        opt.textContent = s.nama + ' — Rp ' + Number(s.tarif).toLocaleString('id-ID') + ' (' + s.satuan + ')';
        select.appendChild(opt);
    });
    if (presetId !== null && presetId !== undefined) {
        select.value = String(presetId);
    }

    const qty = document.createElement('input');
    qty.type = 'number';
    qty.name = 'extra_qty[]';
    qty.className = 'form-control extra-svc-qty';
    qty.min = '1';
    qty.step = '1';
    qty.value = presetQty !== null && presetQty !== undefined ? String(presetQty) : '1';
    const syncExtraQtyConstraint = () => {
        const svc = services.find(item => String(item.id) === String(select.value));
        const mode = svc ? svc.mode : 'unit';
        if (mode === 'unit') {
            qty.min = '1';
            qty.step = '1';
            if (qty.value !== '') {
                qty.value = String(Math.max(1, Math.round(parseFloat(qty.value) || 1)));
            }
        } else {
            qty.min = '0.5';
            qty.step = '0.5';
        }
    };
    syncExtraQtyConstraint();
    qty.style.cssText = 'width:76px; text-align:center; font-weight:800; padding:8px;';

    const removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'btn btn-outline';
    removeBtn.textContent = '×';
    removeBtn.style.cssText = 'width:36px; height:38px; padding:0; color:#dc2626;';
    removeBtn.addEventListener('click', function () {
        row.remove();
        document.querySelectorAll('#comboPackageChips .chip').forEach(c => c.classList.remove('active'));
        document.dispatchEvent(new CustomEvent('kino:recalc'));
    });

    select.addEventListener('change', function () {
        syncExtraQtyConstraint();
        document.querySelectorAll('#comboPackageChips .chip').forEach(c => c.classList.remove('active'));
        document.dispatchEvent(new CustomEvent('kino:recalc'));
    });
    qty.addEventListener('input', function () {
        row.dataset.syncWeight = '0';
        document.dispatchEvent(new CustomEvent('kino:recalc'));
    });

    row.appendChild(select);
    row.appendChild(qty);
    row.appendChild(removeBtn);
    container.appendChild(row);
    document.dispatchEvent(new CustomEvent('kino:recalc'));
}

function syncAllExtraWeights(onlyFlagged = false) {
    const qtyInput = document.getElementById('qtyInput');
    const baseVal = qtyInput ? qtyInput.value : '1';
    const services = window.__MAIN_SERVICES || [];
    document.querySelectorAll('.extra-service-row').forEach(function (row) {
        if (onlyFlagged && row.dataset.syncWeight !== '1') return;
        const sel = row.querySelector('.extra-svc-select');
        const qEl = row.querySelector('.extra-svc-qty');
        if (!sel || !qEl) return;
        const svc = services.find(item => String(item.id) === String(sel.value));
        if (svc && svc.mode !== 'unit') {
            qEl.value = baseVal;
            if (!onlyFlagged) row.dataset.syncWeight = '1';
        }
    });
    if (!onlyFlagged) {
        document.dispatchEvent(new CustomEvent('kino:recalc'));
        showToast('Berat seluruh layanan disamakan (' + baseVal + ' kg)', 'info', 2200);
    }
}

function applyComboPackage(packageType, btnEl) {
    const select = document.getElementById('serviceSelect');
    const qtyInput = document.getElementById('qtyInput');
    const container = document.getElementById('extraServicesContainer');
    const addFoldCheckbox = document.getElementById('dropOffAddFoldCheckbox');
    const foldWeightInput = document.getElementById('dropOffFoldWeightInput');
    const services = window.__MAIN_SERVICES || [];
    if (!select || !container || !services.length) return;

    const dropSvc = services.find(s => Boolean(s.is_dropoff) || /drop/i.test(s.nama));
    const keringSvc = services.find(s => /kering/i.test(s.nama) && !/cuci/i.test(s.nama) && !/drop/i.test(s.nama))
        || services.find(s => /extra\s*dry/i.test(s.nama));
    const lipatSvc = services.find(s => /lipat/i.test(s.nama));

    if (!dropSvc || !lipatSvc) {
        showToast('Pastikan layanan Drop Off dan Lipat aktif di Master Layanan.', 'error');
        return;
    }

    select.value = String(dropSvc.id);
    const currentQty = parseFloat(qtyInput ? qtyInput.value : '0') || 0;
    const baseLoad = String(Math.max(1, Math.round(currentQty || 1)));
    if (qtyInput) qtyInput.value = baseLoad;

    container.innerHTML = '';
    if (packageType === 'drop_kering_lipat' && keringSvc) {
        addExtraServiceRow(keringSvc.id, String(Math.max(1, currentQty || 5)), true);
    }

    if (addFoldCheckbox) {
        addFoldCheckbox.checked = true;
        if (foldWeightInput && (!foldWeightInput.value || parseFloat(foldWeightInput.value) <= 0)) {
            foldWeightInput.value = '5';
        }
    } else {
        addExtraServiceRow(lipatSvc.id, String(Math.max(1, currentQty || 5)), true);
    }

    document.querySelectorAll('#quickServiceChips .chip, #comboPackageChips .chip').forEach(c => c.classList.remove('active'));
    if (btnEl) btnEl.classList.add('active');

    document.dispatchEvent(new CustomEvent('kino:recalc'));
    if (foldWeightInput) {
        setTimeout(() => foldWeightInput.focus(), 50);
    }
    const labelPaket = (packageType === 'drop_kering_lipat' && keringSvc) ? 'Drop + Kering + Lipat' : 'Drop + Lipat';
    showToast('Paket ' + labelPaket + ' aktif dalam 1 nota (masukkan berat Lipat kg)', 'info', 2800);
}

let kinoManualCashEdited = false;
let kinoLatestTotalBill = 0;

function setExactCash() {
    const paidInput = document.getElementById('paidAmountInput');
    kinoManualCashEdited = false;
    if (paidInput) {
        paidInput.value = kinoLatestTotalBill;
        paidInput.dispatchEvent(new Event('input'));
    }
}

function setCashAmount(amount) {
    const paidInput = document.getElementById('paidAmountInput');
    kinoManualCashEdited = true;
    if (paidInput) {
        paidInput.value = amount;
        paidInput.dispatchEvent(new Event('input'));
    }
}

function initTransactionCalculator() {
    const form = document.getElementById('formTransaksiBaru');
    if (!form) return;

    const serviceSelect = document.getElementById('serviceSelect');
    const qtyInput = document.getElementById('qtyInput');
    const coinWashInput = document.getElementById('coinWashInput');
    const coinDryInput = document.getElementById('coinDryInput');
    const paidAmountInput = document.getElementById('paidAmountInput');
    const cashPaidGroup = document.getElementById('cashPaidGroup');
    const payChipCash = document.getElementById('payChipCash');
    const payChipQris = document.getElementById('payChipQris');

    const tokenSection = document.getElementById('tokenInputSection');
    const tunaiAlertBox = document.getElementById('tunaiAlertBox');

    const totalBillEl = document.getElementById('totalBillDisplay');
    const totalPaidEl = document.getElementById('totalPaidDisplay');
    const statusBadgeEl = document.getElementById('statusBadgeDisplay');
    const kuantitasErrorEl = document.getElementById('kuantitasErrorAlert');

    const rates = window.__COIN_RATES || { cuci: 7000, kering: 10000 };
    const WASH_COIN_RATE = Number(rates.cuci || 7000);
    const DRY_COIN_RATE = Number(rates.kering || 10000);

    function computeLine(svcMeta, rawQty) {
        const mode = svcMeta.mode || 'block';
        const tarif = Number(svcMeta.tarif || 0);
        const stdWeight = Number(svcMeta.std_weight || 7.5) || 7.5;
        const coinsPerProc = Number(svcMeta.coins || 0);
        const hasWash = Boolean(svcMeta.has_wash);
        const hasDry = Boolean(svcMeta.has_dry);

        let qtyVal = 0;
        let cycles = 0;
        let bill = 0;

        if (mode === 'block') {
            qtyVal = parseFloat(rawQty) || 0;
            cycles = qtyVal > 0 ? Math.ceil(qtyVal / stdWeight) : 0;
            bill = tarif * cycles;
        } else if (mode === 'per_kg') {
            qtyVal = parseFloat(rawQty) || 0;
            cycles = qtyVal;
            bill = Math.round(tarif * qtyVal);
        } else {
            qtyVal = Math.max(0, Math.round(parseFloat(rawQty) || 0));
            cycles = qtyVal;
            bill = tarif * cycles;
        }

        let washCoins = 0;
        let dryCoins = 0;
        if (coinsPerProc > 0 && cycles > 0) {
            const totalItemCoins = cycles * coinsPerProc;
            if (hasWash && hasDry) {
                washCoins = Math.ceil(totalItemCoins / 2);
                dryCoins = totalItemCoins - washCoins;
            } else if (hasDry) {
                dryCoins = totalItemCoins;
            } else {
                washCoins = totalItemCoins;
            }
        }

        return { qtyVal, cycles, bill, washCoins, dryCoins, mode, stdWeight, tarif };
    }

    function selectedPaymentMethod() {
        const checked = form.querySelector('input[name="jenis_pembayaran"]:checked');
        return checked ? checked.value : 'cash';
    }

    function updatePaymentChips() {
        const method = selectedPaymentMethod();
        if (payChipCash) payChipCash.classList.toggle('active', method === 'cash');
        if (payChipQris) payChipQris.classList.toggle('active', method === 'qris');
        if (cashPaidGroup) cashPaidGroup.style.display = method === 'cash' ? 'block' : 'none';
    }

    function calculate() {
        const option = serviceSelect.options[serviceSelect.selectedIndex];
        if (!option) return;

        const mainMeta = {
            tarif: parseInt(option.getAttribute('data-price') || '0', 10),
            category: option.getAttribute('data-category') || 'SELF_SERVICE',
            unit: option.getAttribute('data-unit') || 'putaran',
            mode: option.getAttribute('data-mode') || 'block',
            is_dropoff: option.getAttribute('data-is-dropoff') === '1',
            coins: parseInt(option.getAttribute('data-coins') || '0', 10),
            std_weight: parseFloat(option.getAttribute('data-standard-weight') || '7.0'),
            has_wash: parseInt(option.getAttribute('data-has-wash') || '0', 10) > 0,
            has_dry: parseInt(option.getAttribute('data-has-dry') || '0', 10) > 0,
            nama: option.text.split('—')[0].trim(),
        };

        const qtyFieldLabel = document.getElementById('qtyFieldLabel');
        const qtyUnitLabel = document.getElementById('qtyUnitLabel');
        const putaranHint = document.getElementById('putaranHint');
        const cyclesInput = document.getElementById('cyclesInput');
        const dropOffFoldSection = document.getElementById('dropOffFoldSection');
        const addFoldCheckbox = document.getElementById('dropOffAddFoldCheckbox');
        const foldWeightGroup = document.getElementById('dropOffFoldWeightGroup');
        const foldWeightInput = document.getElementById('dropOffFoldWeightInput');
        const foldFeePreview = document.getElementById('dropOffFoldFeePreview');
        const foldMeta = window.__FOLD_SERVICE || { nama: 'Lipat', tarif: 1500 };

        let mainCalc;
        let dropOffFoldBill = 0;
        let dropOffFoldKg = 0;

        if (mainMeta.is_dropoff) {
            const loadCount = Math.max(0, Math.round(parseFloat(qtyInput.value) || 0));
            const stdKg = Number(mainMeta.std_weight || 7) || 7;
            mainCalc = {
                qtyVal: loadCount,
                cycles: loadCount,
                bill: mainMeta.tarif * loadCount,
                washCoins: 0,
                dryCoins: 0,
                mode: 'dropoff_load',
                stdWeight: stdKg,
                tarif: mainMeta.tarif,
            };
            if (qtyFieldLabel) {
                qtyFieldLabel.innerHTML = 'Jumlah Load / Mesin (<span id="qtyUnitLabel">maks ' +
                    stdKg.toString().replace('.', ',') + ' kg/load</span>) *';
            }
            qtyInput.setAttribute('step', '1');
            qtyInput.setAttribute('min', '1');
            if (putaranHint) {
                if (loadCount > 0) {
                    const maxCap = Math.round(loadCount * stdKg * 100) / 100;
                    putaranHint.style.display = 'block';
                    putaranHint.innerHTML = 'Paket dasar <strong>Cuci + Kering Drop Off</strong>: <strong>' + loadCount +
                        ' load</strong> (kapasitas maks ' + maxCap.toString().replace('.', ',') + ' kg) = <strong>Rp ' +
                        mainCalc.bill.toLocaleString('id-ID') + '</strong>';
                } else {
                    putaranHint.style.display = 'none';
                }
            }
            if (dropOffFoldSection) dropOffFoldSection.style.display = 'block';
            const foldChecked = Boolean(addFoldCheckbox && addFoldCheckbox.checked);
            if (foldWeightGroup) foldWeightGroup.style.display = foldChecked ? 'block' : 'none';
            if (foldWeightInput) foldWeightInput.required = foldChecked;
            if (foldChecked && foldWeightInput) {
                dropOffFoldKg = Math.max(0, Math.round((parseFloat(foldWeightInput.value) || 0) * 100) / 100);
                dropOffFoldBill = dropOffFoldKg >= 0.1 ? Math.round(dropOffFoldKg * Number(foldMeta.tarif || 1500)) : 0;
                if (foldFeePreview) {
                    foldFeePreview.textContent = dropOffFoldKg > 0
                        ? ('+ Rp ' + dropOffFoldBill.toLocaleString('id-ID'))
                        : 'Rp 0';
                }
            } else if (foldFeePreview) {
                foldFeePreview.textContent = 'Rp 0';
            }
        } else {
            if (qtyFieldLabel) {
                qtyFieldLabel.innerHTML = 'Kuantitas (<span id="qtyUnitLabel">kg</span>) *';
            }
            const nextUnitLabel = document.getElementById('qtyUnitLabel');
            if (dropOffFoldSection) dropOffFoldSection.style.display = 'none';
            if (foldWeightInput) foldWeightInput.required = false;

            mainCalc = computeLine(mainMeta, qtyInput.value);

            if (mainMeta.mode === 'block') {
                if (nextUnitLabel) nextUnitLabel.textContent = 'kg';
                qtyInput.setAttribute('step', '0.5');
                qtyInput.setAttribute('min', '0.5');
                if (putaranHint) {
                    if (mainCalc.cycles > 0) {
                        const sisa = (mainCalc.cycles * mainCalc.stdWeight) - mainCalc.qtyVal;
                        putaranHint.style.display = 'block';
                        putaranHint.innerHTML = 'Butuh <strong>' + mainCalc.cycles + ' putaran</strong> (maks ' +
                            mainCalc.stdWeight.toString().replace('.', ',') + ' kg/putaran)' +
                            (sisa > 0 ? ' &middot; sisa kapasitas ' + sisa.toFixed(1).replace('.', ',') + ' kg' : '');
                    } else {
                        putaranHint.style.display = 'none';
                    }
                }
            } else if (mainMeta.mode === 'per_kg') {
                if (nextUnitLabel) nextUnitLabel.textContent = 'kg';
                qtyInput.setAttribute('step', '0.5');
                qtyInput.setAttribute('min', '0.5');
                if (putaranHint) {
                    if (mainCalc.qtyVal > 0) {
                        putaranHint.style.display = 'block';
                        putaranHint.innerHTML = 'Dihitung <strong>' + mainCalc.qtyVal.toString().replace('.', ',') + ' kg</strong> &times; Rp ' +
                            mainMeta.tarif.toLocaleString('id-ID') + '/kg';
                    } else {
                        putaranHint.style.display = 'none';
                    }
                }
            } else {
                if (nextUnitLabel) nextUnitLabel.textContent = mainMeta.unit;
                qtyInput.setAttribute('step', '1');
                qtyInput.setAttribute('min', '1');
                if (putaranHint) putaranHint.style.display = 'none';
            }
        }

        if (cyclesInput) cyclesInput.value = mainCalc.cycles;
        if (kuantitasErrorEl) kuantitasErrorEl.style.display = mainCalc.qtyVal <= 0 ? 'block' : 'none';

        let extraBill = 0;
        let extraWash = 0;
        let extraDry = 0;
        const invoiceLines = [];
        const formatLineDesc = (calcRes, unitLbl) => {
            if (calcRes.mode === 'dropoff_load') {
                const maxCap = Math.round(calcRes.cycles * calcRes.stdWeight * 100) / 100;
                return calcRes.cycles + ' load (maks ' + maxCap.toString().replace('.', ',') + ' kg)';
            }
            if (calcRes.mode === 'block') {
                return calcRes.qtyVal.toString().replace('.', ',') + ' kg (' + calcRes.cycles + ' putaran)';
            }
            if (calcRes.mode === 'per_kg') {
                return calcRes.qtyVal.toString().replace('.', ',') + ' kg';
            }
            return calcRes.cycles + ' ' + unitLbl;
        };
        const formatCoinTag = (w, d) => {
            const parts = [];
            if (w > 0) parts.push(w + ' Coin Cuci');
            if (d > 0) parts.push(d + ' Coin Kering');
            return parts.join(' + ');
        };
        if (mainCalc.qtyVal > 0) {
            invoiceLines.push({
                nama: mainMeta.nama,
                qtyDesc: formatLineDesc(mainCalc, mainMeta.unit),
                coinsDesc: formatCoinTag(mainCalc.washCoins, mainCalc.dryCoins),
                bill: mainCalc.bill
            });
        }
        if (mainMeta.is_dropoff && addFoldCheckbox && addFoldCheckbox.checked) {
            invoiceLines.push({
                nama: 'Tambah ' + (foldMeta.nama || 'Lipat'),
                qtyDesc: dropOffFoldKg >= 0.1
                    ? (dropOffFoldKg.toString().replace('.', ',') + ' kg × Rp ' + Number(foldMeta.tarif || 1500).toLocaleString('id-ID') + '/kg')
                    : 'Masukkan berat timbangan (kg)',
                coinsDesc: '',
                bill: dropOffFoldBill
            });
        }

        const serviceLookup = {};
        (window.__MAIN_SERVICES || []).forEach(s => { serviceLookup[String(s.id)] = s; });
        const extraRows = document.querySelectorAll('.extra-service-row');
        extraRows.forEach(function (row) {
            const sel = row.querySelector('.extra-svc-select');
            const qEl = row.querySelector('.extra-svc-qty');
            if (!sel || !qEl) return;
            const svc = serviceLookup[String(sel.value)];
            if (!svc) return;
            const c = computeLine(svc, qEl.value);
            extraBill += c.bill;
            extraWash += c.washCoins;
            extraDry += c.dryCoins;
            if (c.qtyVal > 0) {
                invoiceLines.push({
                    nama: svc.nama,
                    qtyDesc: formatLineDesc(c, svc.satuan || 'item'),
                    coinsDesc: formatCoinTag(c.washCoins, c.dryCoins),
                    bill: c.bill
                });
            }
        });

        let addonTotal = 0;
        (window.__ADDON_SERVICES || []).forEach(function (a) {
            const el = document.getElementById('addonInput' + a.id);
            const qty = el ? Math.max(0, parseInt(el.value, 10) || 0) : 0;
            const sub = qty * Number(a.tarif || 0);
            const subEl = document.getElementById('addonSubtotal' + a.id);
            if (subEl) {
                subEl.textContent = 'Rp ' + sub.toLocaleString('id-ID');
                subEl.style.color = qty > 0 ? 'var(--text-main)' : 'var(--text-muted)';
            }
            if (qty > 0) {
                addonTotal += sub;
                invoiceLines.push({
                    nama: a.nama,
                    qtyDesc: qty + ' ' + (a.satuan || 'pcs'),
                    coinsDesc: '',
                    bill: sub
                });
            }
        });
        const addonTotEl = document.getElementById('addonTotalDisplay');
        if (addonTotEl) addonTotEl.textContent = 'Rp ' + addonTotal.toLocaleString('id-ID');

        const btnSyncWeight = document.getElementById('btnSyncExtraWeight');
        const comboHint = document.getElementById('comboPackageHint');
        if (btnSyncWeight) btnSyncWeight.style.display = extraRows.length > 0 ? 'inline-flex' : 'none';
        if (comboHint) comboHint.style.display = extraRows.length > 0 ? 'block' : 'none';

        const totalBill = mainCalc.bill + dropOffFoldBill + extraBill + addonTotal;
        kinoLatestTotalBill = totalBill;

        const breakdownListEl = document.getElementById('invoiceBreakdownList');
        const countBadgeEl = document.getElementById('invoiceItemCountBadge');
        if (countBadgeEl) {
            countBadgeEl.textContent = invoiceLines.length + ' item';
        }
        if (breakdownListEl) {
            if (!invoiceLines.length) {
                breakdownListEl.innerHTML = '<div style="color:var(--text-muted);">Belum ada item layanan terpilih.</div>';
            } else {
                breakdownListEl.innerHTML = invoiceLines.map(function (ln, idx) {
                    const metaParts = [ln.qtyDesc];
                    if (ln.coinsDesc) metaParts.push(ln.coinsDesc);
                    return '<div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; padding:4px 0;' +
                        (idx > 0 ? ' border-top:1px dashed #e2e8f0;' : '') + '">' +
                        '<div><strong>' + (idx + 1) + '. ' + escapeHtml(ln.nama) + '</strong>' +
                        '<div style="font-size:11px; color:var(--text-muted);">' + escapeHtml(metaParts.join(' • ')) + '</div></div>' +
                        '<strong style="white-space:nowrap;">Rp ' + ln.bill.toLocaleString('id-ID') + '</strong>' +
                        '</div>';
                }).join('');
            }
        }

        if (totalBillEl) {
            totalBillEl.textContent = 'Rp ' + totalBill.toLocaleString('id-ID');
        }

        const totalWashCoins = mainCalc.washCoins + extraWash;
        const totalDryCoins = mainCalc.dryCoins + extraDry;

        if (totalWashCoins > 0 || totalDryCoins > 0) {
            if (tokenSection) tokenSection.style.display = 'block';
            if (tunaiAlertBox) tunaiAlertBox.style.display = 'none';
        } else {
            if (tokenSection) tokenSection.style.display = 'none';
            if (tunaiAlertBox) tunaiAlertBox.style.display = 'block';
        }

        if (coinWashInput) coinWashInput.value = totalWashCoins;
        if (coinDryInput) coinDryInput.value = totalDryCoins;

        const washRateEl = document.getElementById('coinWashRate');
        const dryRateEl = document.getElementById('coinDryRate');
        if (washRateEl) washRateEl.textContent = '@ Rp ' + WASH_COIN_RATE.toLocaleString('id-ID') + ' / pcs';
        if (dryRateEl) dryRateEl.textContent = '@ Rp ' + DRY_COIN_RATE.toLocaleString('id-ID') + ' / pcs';

        const subWashEl = document.getElementById('subtotalWashDisplay');
        const subDryEl = document.getElementById('subtotalDryDisplay');
        if (subWashEl) subWashEl.textContent = 'Rp ' + (totalWashCoins * WASH_COIN_RATE).toLocaleString('id-ID');
        if (subDryEl) subDryEl.textContent = 'Rp ' + (totalDryCoins * DRY_COIN_RATE).toLocaleString('id-ID');

        updatePaymentChips();
        const method = selectedPaymentMethod();
        const qrisCoinNotice = document.getElementById('qrisCoinNotice');
        const qrisCoinCountText = document.getElementById('qrisCoinCountText');
        const sumCoins = totalWashCoins + totalDryCoins;
        if (qrisCoinNotice) {
            qrisCoinNotice.style.display = (method === 'qris' && sumCoins > 0) ? 'block' : 'none';
        }
        if (qrisCoinCountText && sumCoins > 0) {
            const coinParts = [];
            if (totalWashCoins > 0) coinParts.push(totalWashCoins + ' Cuci');
            if (totalDryCoins > 0) coinParts.push(totalDryCoins + ' Kering');
            qrisCoinCountText.textContent = sumCoins + ' koin mesin (' + coinParts.join(' + ') + ')';
        }
        let totalPaid = totalBill;

        if (method === 'qris') {
            if (paidAmountInput) paidAmountInput.value = totalBill;
            totalPaid = totalBill;
        } else if (paidAmountInput) {
            if (!kinoManualCashEdited) {
                paidAmountInput.value = totalBill;
            }
            totalPaid = parseInt(paidAmountInput.value, 10) || 0;
        }

        if (totalPaidEl) totalPaidEl.textContent = 'Rp ' + totalPaid.toLocaleString('id-ID');

        const diff = totalPaid - totalBill;
        if (statusBadgeEl) {
            if (totalBill === 0) {
                statusBadgeEl.className = 'badge';
                statusBadgeEl.style.background = '#e2e8f0';
                statusBadgeEl.style.color = '#475569';
                statusBadgeEl.textContent = 'Menunggu input';
            } else if (method === 'qris') {
                statusBadgeEl.className = 'badge badge-token';
                statusBadgeEl.textContent = 'Lunas (QRIS Pas)';
            } else if (diff < 0) {
                statusBadgeEl.className = 'badge badge-kurang';
                statusBadgeEl.textContent = 'Kurang Rp ' + Math.abs(diff).toLocaleString('id-ID');
            } else if (diff === 0) {
                statusBadgeEl.className = 'badge badge-lunas';
                statusBadgeEl.textContent = 'Lunas (Uang Pas)';
            } else {
                statusBadgeEl.className = 'badge badge-lunas';
                statusBadgeEl.textContent = 'Lunas • Kembalian Rp ' + diff.toLocaleString('id-ID');
            }
        }
    }

    serviceSelect.addEventListener('change', () => {
        kinoManualCashEdited = false;
        const opt = serviceSelect.options[serviceSelect.selectedIndex];
        if (opt && opt.getAttribute('data-is-dropoff') === '1') {
            const cur = parseFloat(qtyInput.value) || 0;
            qtyInput.value = String(Math.max(1, Math.round(cur || 1)));
        }
        calculate();
        syncActiveServiceChipFromSelect();
    });
    const addFoldCheckboxEl = document.getElementById('dropOffAddFoldCheckbox');
    const foldWeightInputEl = document.getElementById('dropOffFoldWeightInput');
    if (addFoldCheckboxEl) {
        addFoldCheckboxEl.addEventListener('change', function () {
            calculate();
            if (this.checked && foldWeightInputEl) {
                setTimeout(() => foldWeightInputEl.focus(), 40);
            }
        });
    }
    if (foldWeightInputEl) {
        foldWeightInputEl.addEventListener('input', calculate);
    }
    qtyInput.addEventListener('input', function () {
        syncAllExtraWeights(true);
        calculate();
    });
    document.querySelectorAll('[id^="addonInput"]').forEach(el => {
        el.addEventListener('input', calculate);
    });
    if (paidAmountInput) {
        paidAmountInput.addEventListener('input', function () {
            kinoManualCashEdited = true;
            calculate();
        });
    }
    form.querySelectorAll('input[name="jenis_pembayaran"]').forEach(radio => {
        radio.addEventListener('change', function () {
            kinoManualCashEdited = false;
            calculate();
        });
    });
    document.addEventListener('kino:recalc', calculate);

    if (Array.isArray(window.__POSTED_EXTRAS) && window.__POSTED_EXTRAS.length) {
        window.__POSTED_EXTRAS.forEach(item => addExtraServiceRow(item.id, item.qty));
    }
    if (window.__POSTED_PAID !== null && window.__POSTED_PAID !== undefined && paidAmountInput) {
        kinoManualCashEdited = true;
        paidAmountInput.value = window.__POSTED_PAID;
    }

    calculate();
    syncActiveServiceChipFromSelect();

    form.addEventListener('submit', function (e) {
        const qty = parseFloat(qtyInput.value) || 0;
        const name = document.getElementById('inputPelangganNama').value.trim();
        const wa = document.getElementById('inputPelangganWA').value.trim();
        const method = selectedPaymentMethod();
        const paid = method === 'qris' ? kinoLatestTotalBill : (parseInt(paidAmountInput?.value || '0', 10) || 0);

        if (qty <= 0 || !name || !wa) {
            e.preventDefault();
            if (qty <= 0 && kuantitasErrorEl) kuantitasErrorEl.style.display = 'block';
            showToast('Lengkapi nama, WA, dan kuantitas', 'error');
            return;
        }
        const opt = serviceSelect.options[serviceSelect.selectedIndex];
        const isDropMain = Boolean(opt && opt.getAttribute('data-is-dropoff') === '1');
        if (isDropMain && addFoldCheckboxEl && addFoldCheckboxEl.checked) {
            const fw = parseFloat(foldWeightInputEl?.value || '0') || 0;
            if (fw < 0.1) {
                e.preventDefault();
                if (foldWeightInputEl) foldWeightInputEl.focus();
                showToast('Masukkan berat Lipat minimal 0,1 kg (contoh: 3.2)', 'error');
                return;
            }
        }
        if (paid < kinoLatestTotalBill) {
            e.preventDefault();
            showToast('Uang diterima kurang dari total tagihan', 'error');
        }
    });
}

// 5. Autocomplete Pelanggan & Member Selection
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
                const nama = m.nama || m.nama_pelanggan || '';
                const wa = m.wa || m.no_hp || '';
                const kode = m.kode_kartu || '';
                const item = document.createElement('div');
                item.style.padding = '10px 14px';
                item.style.cursor = 'pointer';
                item.style.borderBottom = '1px solid #f1f5f9';
                item.innerHTML = `
                    <div style="font-weight:700; font-size:13px; color:#0f172a;">${escapeHtml(nama)} <span style="font-size:11px; color:#2563eb;">(${escapeHtml(kode)})</span></div>
                    <div style="font-size:11px; color:#64748b;">${escapeHtml(wa)} • ${m.has_account ? 'Akun Aktif' : 'Member Kartu'}</div>
                `;
                item.addEventListener('click', function () {
                    input.value = nama;
                    if (waInput) waInput.value = wa;
                    suggestBox.style.display = 'none';
                    if (selectedBadge) {
                        selectedBadge.style.display = 'block';
                        selectedBadge.innerHTML = `Pelanggan Terpilih: <strong>${escapeHtml(nama)}</strong> (${escapeHtml(kode)})`;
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

    for (let i = 0; i < select.options.length; i++) {
        const optText = select.options[i].text.toLowerCase();
        const optName = optText.split('—')[0].trim();
        if (optName === cat || (cat === 'cuci kering' && (optName === 'cuci kering' || optName === 'cuci + kering'))) {
            targetIndex = i;
            break;
        }
    }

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

    updateActiveServiceChip(btnEl || cat);
    document.querySelectorAll('#comboPackageChips .chip').forEach(c => c.classList.remove('active'));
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
    const minAttr = parseFloat(input.getAttribute('min'));
    const minVal = Number.isFinite(minAttr) ? minAttr : 0;
    let val = (parseFloat(input.value) || 0) + (delta * step);
    if (val < minVal) val = minVal;
    val = Math.round(val * 100) / 100;
    input.value = val;
    input.dispatchEvent(new Event('input'));
}

// ==========================================================================
// 6. DYNAMIC QR CODE GENERATOR
// ==========================================================================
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
        container.innerHTML = `<div style="font-family:monospace; font-weight:800; font-size:16px; padding:20px; color:#1e3a8a;">[QR: ${escapeHtml(textToEncode)}]</div>`;
    }
}

function viewMemberCard(m) {
    const nameEl = document.getElementById('cardMemberName');
    const idEl = document.getElementById('cardMemberId');
    if (nameEl) nameEl.textContent = m.nama || '';
    if (idEl) idEl.textContent = m.kode_kartu || '';

    generateQRCode('modalMemberQrContainer', m.kode_kartu || '');
    openModal('modalMemberCard');
}

function handleOpenCustomerQR(customCode) {
    const code = customCode || window.__CURRENT_MEMBER_CODE || '';
    const name = window.__CURRENT_MEMBER_NAME || 'Pelanggan';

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
        const code = window.__CURRENT_MEMBER_CODE || '';
        const name = window.__CURRENT_MEMBER_NAME || 'Pelanggan';

        const nameEl = document.getElementById('custModalName');
        const idEl = document.getElementById('custModalId');
        if (nameEl) nameEl.textContent = name;
        if (idEl) idEl.textContent = code;

        generateQRCode('customerQrContainer', code);
    }
}

// ==========================================================================
// 7. REAL QR CODE SCANNER
// ==========================================================================
let html5QrScannerInstance = null;

function startLiveCameraScanner() {
    const readerDiv = document.getElementById('cameraReader');
    const statusText = document.getElementById('qrStatusText');

    if (!readerDiv) return;

    if (statusText) {
        statusText.style.color = '#ea580c';
        statusText.textContent = 'Arahkan QR ke kamera...';
    }

    if (typeof Html5Qrcode !== 'undefined') {
        if (!html5QrScannerInstance) {
            html5QrScannerInstance = new Html5Qrcode("cameraReader");
        }

        html5QrScannerInstance.start(
            { facingMode: "environment" },
            { fps: 10, qrbox: { width: 170, height: 170 } },
            (decodedText) => {
                onQrScanSuccess(decodedText);
            },
            () => {}
        ).catch(() => {
            if (statusText) {
                statusText.style.color = '#dc2626';
                statusText.textContent = 'Tidak bisa akses kamera. Gunakan input kode kartu atau nomor WA di bawah:';
            }
        });
    }
}

function stopLiveCameraScanner() {
    if (html5QrScannerInstance && html5QrScannerInstance.isScanning) {
        html5QrScannerInstance.stop().catch(() => {});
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
        statusText.innerHTML = `Terbaca: <strong>${escapeHtml(code)}</strong>`;
    }
    if (manualInput) {
        manualInput.value = code;
    }

    setTimeout(() => {
        applyScannedCode();
    }, 400);
}

async function applyScannedCode() {
    const manualInput = document.getElementById('qrManualInput');
    if (!manualInput || !manualInput.value.trim()) {
        showToast('Belum ada kode barcode/QR', 'error');
        return;
    }
    const code = manualInput.value.trim();

    const members = window.__LIVE_MEMBERS || window.__MOCK_MEMBERS || [];
    let matched = members.find(m =>
        (m.kode_kartu && m.kode_kartu.toLowerCase() === code.toLowerCase())
        || (m.wa && m.wa === code)
    );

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
                selectedBadge.innerHTML = `Member Terpilih: <strong>${escapeHtml(namaMember)}</strong> (${escapeHtml(kodeMember)})`;
            }
            closeModal('modalScanQr');
            showToast(`QR ${kodeMember} (${namaMember}) berhasil diverifikasi!`, 'success');
        } else {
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
// 8. REAL DATA CSV EXPORTER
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
        const safeText = /^[\s]*[=+\-@]/.test(text) ? "'" + text : text;
        return /[";\r\n]/.test(safeText)
            ? '"' + safeText.replace(/"/g, '""') + '"'
            : safeText;
    };

    const lines = rows.map(row => (row || []).map(escapeCell).join(DELIMITER) + '\r\n');
    const csvFile = '\uFEFFsep=;' + '\r\n' + lines.join('');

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
        setTimeout(() => URL.revokeObjectURL(url), 1000);
        showToast('File ' + filename + ' berhasil diunduh', 'success');
    }
}

function csvText(value) {
    return value === null || value === undefined || value === '' ? '' : "'" + String(value);
}

function exportLaporanTransactionsCSV() {
    const txs = window.__CURRENT_LAPORAN_TXS || window.__LIVE_TRANSACTIONS || window.__MOCK_TRANSACTIONS || [];
    const periode = window.__CURRENT_LAPORAN_PERIODE || 'Hari Ini';

    if (!txs.length) {
        showToast('Tidak ada transaksi pada periode ini untuk diekspor', 'error', 3500);
        return;
    }

    const rows = [
        ['ID Invoice', 'Pelanggan', 'WhatsApp', 'Layanan', 'Kuantitas', 'Total Biaya', 'Total Bayar', 'Metode', 'Status Bayar', 'Status Cucian', 'Kasir', 'Shift', 'Tanggal', 'Waktu']
    ];

    txs.forEach(t => {
        const totalBayar = t.total_bayar ?? t.total_biaya ?? 0;
        rows.push([
            csvText(t.id),
            t.pelanggan ?? '',
            csvText(t.wa),
            t.layanan ?? '',
            t.kuantitas ?? '',
            t.total_biaya ?? totalBayar,
            totalBayar,
            t.metode ?? '',
            t.status ?? 'Lunas',
            workStatusLabel(t.status_pengerjaan),
            t.kasir ?? '',
            t.shift ?? '',
            t.tanggal ?? '',
            t.waktu ?? ''
        ]);
    });

    const stamp = new Date().toISOString().slice(0, 10);
    const periodeSlug = String(periode).replace(/[^a-zA-Z0-9]+/g, '_').replace(/^_|_$/g, '');
    downloadCSV('Laporan_Transaksi_Kino_' + periodeSlug + '_' + stamp + '.csv', rows);
}

function exportPresensiCSV() {
    const logs = window.__CURRENT_PRESENSI_LOGS || window.__LIVE_PRESENSI || window.__MOCK_PRESENSI || [];
    const periode = window.__CURRENT_PRESENSI_PERIODE || 'Semua';

    if (!logs.length) {
        showToast('Belum ada log presensi pada periode ini untuk diekspor', 'error', 3500);
        return;
    }

    const rows = [
        ['ID Presensi', 'Nama Kasir', 'Shift', 'Tanggal', 'Jadwal Mulai', 'Jam Masuk', 'Jam Keluar', 'Status', 'Status Kehadiran', 'Terlambat (Menit)', 'Omzet Total', 'Omzet Cash', 'Omzet QRIS', 'Kas Sistem (Cash)', 'Kas Fisik', 'Selisih Kas', 'Catatan']
    ];
    logs.forEach(l => {
        const menitTerlambat = l.menit_terlambat !== null && l.menit_terlambat !== undefined ? l.menit_terlambat : '';
        const kasFisik = l.total_fisik !== null && l.total_fisik !== undefined ? l.total_fisik : '';
        const selisihKas = l.selisih !== null && l.selisih !== undefined ? l.selisih : '';
        rows.push([
            csvText(l.id),
            l.kasir ?? '',
            l.shift ?? '',
            l.tanggal ?? '',
            l.jadwal_mulai ?? '',
            l.jam_masuk ?? '',
            l.jam_keluar || '-',
            l.status ?? '',
            l.status_kehadiran ?? '',
            menitTerlambat,
            l.total_omzet ?? '',
            l.total_cash ?? '',
            l.total_qris ?? '',
            l.total_sistem ?? '',
            kasFisik,
            selisihKas,
            l.catatan ?? ''
        ]);
    });
    const periodeSlug = String(periode).replace(/[^a-zA-Z0-9]+/g, '_').replace(/^_|_$/g, '');
    downloadCSV('Presensi_Kasir_Kino_' + periodeSlug + '_' + new Date().toISOString().slice(0, 10) + '.csv', rows);
}

// ==========================================================================
// 9. REKAP DROP OFF HARIAN: SALIN FORMAT WA & EXPORT CSV
// ==========================================================================
function buildDropOffWaText(dateDdMm, groups) {
    const lines = ['data drop off ' + String(dateDdMm || '')];
    (groups || []).forEach(function (g, idx) {
        if (idx > 0) lines.push('');
        lines.push(String(g.nama_kasir || 'Kasir'));
        (g.items || []).forEach(function (item, i) {
            lines.push((i + 1) + '. ' + String(item.nama_pelanggan || '-') + ' ' + Number(item.jumlah_load || 0));
        });
    });
    return lines.join('\n');
}

async function copyTextToClipboard(text, successMsg) {
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
        } else {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
        }
        showToast(successMsg || 'Berhasil disalin ke clipboard', 'success');
    } catch (err) {
        showToast('Gagal menyalin teks. Silakan salin manual.', 'error');
    }
}

function copyDropOffWa(dateDdMm, groupOrList) {
    const groups = Array.isArray(groupOrList) ? groupOrList : [groupOrList];
    const filtered = groups.filter(g => g && Array.isArray(g.items) && g.items.length > 0);
    if (!filtered.length) {
        showToast('Belum ada data Drop Off untuk disalin.', 'error');
        return;
    }
    const text = buildDropOffWaText(dateDdMm, filtered);
    copyTextToClipboard(text, 'Teks laporan WA Drop Off berhasil disalin!');
}

function exportDropOffCSV(tanggal, groups) {
    const list = Array.isArray(groups) ? groups : [];
    if (!list.length) {
        showToast('Belum ada data Drop Off pada tanggal ini untuk diekspor.', 'error', 3500);
        return;
    }
    const rows = [
        ['Tanggal', 'Shift', 'Nama Kasir', 'No Urut', 'Nama Pelanggan', 'Jumlah Load', 'Tambah Lipat', 'Berat Lipat (kg)', 'Additional', 'Metode', 'Total Tagihan', 'Waktu', 'Invoice']
    ];
    list.forEach(function (g) {
        (g.items || []).forEach(function (item, idx) {
            rows.push([
                String(tanggal || ''),
                g.nama_shift || '',
                g.nama_kasir || '',
                idx + 1,
                item.nama_pelanggan || '',
                Number(item.jumlah_load || 0),
                item.ada_lipat ? 'Ya' : 'Tidak',
                item.ada_lipat ? Number(item.berat_lipat || 0) : '',
                item.additional_items || '',
                String(item.jenis_pembayaran || 'cash').toUpperCase(),
                item.total_bayar !== null && item.total_bayar !== undefined ? Number(item.total_bayar) : '',
                item.waktu || '',
                csvText(item.no_invoice || '')
            ]);
        });
    });
    downloadCSV('Rekap_DropOff_Kino_' + String(tanggal || new Date().toISOString().slice(0, 10)) + '.csv', rows);
}
