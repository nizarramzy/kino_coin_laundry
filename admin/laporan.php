<?php
// Halaman Laporan Transaksi untuk pemilik memantau omset per periode, melihat grafik tren, dan ekspor CSV.
// Memuat includes/header.php untuk menjalankan check_auth_guard('pemilik') serta sync_live_database()
// agar $_SESSION['transactions'] selalu terisi data terbaru dari TransaksiController.php.
$page_title = 'Laporan Transaksi - Kino Coin Laundry';
$app_role = 'pemilik';
$active_tab = 'laporan';

require_once __DIR__ . '/../includes/header.php';

$periode = $_GET['periode'] ?? 'Hari Ini';
$all_session_txs = $_SESSION['transactions'] ?? [];
$today_key = date('Y-m-d');

// Menghitung angka awal omset dan jumlah transaksi khusus hari ini dari $_SESSION['transactions'].
// Nilai ini dipakai saat render awal PHP sebelum JavaScript mengambil alih pembaruan filter periode
// secara dinamis di sisi klien tanpa reload halaman.
$today_real_omset = 0;
$today_tx_count = 0;
foreach ($all_session_txs as $t) {
    if (($t['filter_date'] ?? '') === $today_key) {
        $today_real_omset += ($t['total_bayar'] ?? $t['total_biaya'] ?? 0);
        $today_tx_count++;
    }
}
?>

<!-- Gaya CSS lokal untuk halaman laporan: mengatur animasi naik batang grafik (@keyframes barRise),
     tampilan tombol chip filter periode (.filter-chip-btn), serta transisi buka-tutup panel tanggal
     custom (.custom-date-box) yang dikontrol oleh switchLaporanPeriode(). -->
<style>
    @keyframes barRise {
        from {
            transform: scaleY(0);
            opacity: 0.2;
        }
        to {
            transform: scaleY(1);
            opacity: 1;
        }
    }
    .chart-col {
        height: 100%;
        display: flex;
        flex-direction: column;
        justify-content: flex-end;
        align-items: center;
        flex: 1;
        padding: 0 3px;
        cursor: pointer;
        position: relative;
    }
    .chart-bar-el {
        width: 100%;
        max-width: 24px;
        transform-origin: bottom;
        border-radius: 6px 6px 0 0;
        transition: height 0.6s cubic-bezier(0.34, 1.56, 0.64, 1), background 0.3s ease, box-shadow 0.3s ease;
        animation: barRise 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
    }
    .chart-bar-el:hover {
        transform: scaleY(1.05);
        filter: brightness(1.12);
    }
    .filter-chip-btn {
        background: #ffffff;
        color: #1e3a8a;
        border: 1.5px solid var(--border);
        padding: 7px 15px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        white-space: nowrap;
        transition: all 0.2s ease;
        outline: none;
        flex-shrink: 0;
    }
    .filter-chip-btn:hover {
        border-color: #2563eb;
    }
    .filter-chip-btn.active {
        background: #1e3a8a;
        color: #ffffff;
        border-color: #1e3a8a;
        box-shadow: 0 2px 8px rgba(30, 58, 138, 0.32);
    }
    .custom-date-box {
        max-height: 0px;
        opacity: 0;
        overflow: hidden;
        transition: max-height 0.35s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.3s ease, margin 0.3s ease;
        margin-bottom: 0px;
    }
    .custom-date-box.open {
        max-height: 140px;
        opacity: 1;
        margin-bottom: 14px;
    }
</style>

<!-- Header halaman Laporan Transaksi beserta tombol Export di pojok kanan atas.
     Saat diklik, tombol memanggil exportLaporanTransactionsCSV() di assets/js/app.js yang mengolah
     window.__CURRENT_LAPORAN_TXS lalu mengunduhnya menjadi file CSV via downloadCSV(). -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
    <div>
        <h2 style="font-size: 16px; font-weight: 800;">Laporan Transaksi</h2>
        <span style="font-size: 11px; color: var(--text-muted);">Audit keuangan &amp; volume shift</span>
    </div>
    <button type="button" class="btn btn-outline" style="width: auto; padding: 6px 12px; font-size: 12px;" onclick="exportLaporanTransactionsCSV()">
        <?= get_icon('export', 14) ?> Export
    </button>
</div>

<!-- Deretan chip filter periode cepat (Hari Ini, Kemarin, 7 Hari, Custom).
     Setiap tombol memanggil switchLaporanPeriode() secara client-side untuk menyaring data transaksi,
     memperbarui grafik batang, dan menyinkronkan parameter ?periode= di URL tanpa reload halaman. -->
<div class="filter-scroll" style="margin-bottom: 10px; display: flex; gap: 8px; overflow-x: auto; padding-bottom: 4px;">
    <button type="button" id="btnFilterHariIni" class="filter-chip-btn <?= $periode === 'Hari Ini' ? 'active' : '' ?>" onclick="switchLaporanPeriode('Hari Ini')">Hari Ini</button>
    <button type="button" id="btnFilterKemarin" class="filter-chip-btn <?= $periode === 'Kemarin' ? 'active' : '' ?>" onclick="switchLaporanPeriode('Kemarin')">Kemarin</button>
    <button type="button" id="btnFilter7Hari" class="filter-chip-btn <?= $periode === '7 Hari' ? 'active' : '' ?>" onclick="switchLaporanPeriode('7 Hari')">7 Hari</button>
    <button type="button" id="btnFilterCustom" class="filter-chip-btn <?= $periode === 'Custom' ? 'active' : '' ?>" onclick="switchLaporanPeriode('Custom')">Custom</button>
</div>

<!-- Panel input rentang tanggal Custom yang dibuka otomatis oleh switchLaporanPeriode('Custom').
     Perubahan pada tanggal awal/akhir atau klik tombol Terapkan akan memanggil applyCustomDateFilter()
     untuk memvalidasi rentang tanggal dan merender ulang grafik serta daftar transaksi. -->
<div id="customDateBox" class="custom-date-box <?= $periode === 'Custom' ? 'open' : '' ?>">
    <div class="card" style="padding: 12px; background: #eff6ff; border-color: #bfdbfe; margin-bottom: 0;">
        <span style="font-size: 11px; font-weight: 800; color: #1e3a8a; display: block; margin-bottom: 8px;">Pilih Rentang Tanggal:</span>
        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <input type="date" id="customStartDate" class="form-control" value="<?= date('Y-m-d', strtotime('-6 days')) ?>" style="font-size: 12px; padding: 8px; flex: 1; min-width: 120px;" onchange="applyCustomDateFilter()">
            <span style="font-size: 12px; font-weight: 700; color: #64748b;">s/d</span>
            <input type="date" id="customEndDate" class="form-control" value="<?= date('Y-m-d') ?>" style="font-size: 12px; padding: 8px; flex: 1; min-width: 120px;" onchange="applyCustomDateFilter()">
            <button type="button" class="btn btn-primary" style="width: auto; padding: 8px 14px; font-size: 12px;" onclick="applyCustomDateFilter()">Terapkan</button>
        </div>
    </div>
</div>

<!-- Kotak pesan kosong (empty state) yang ditampilkan oleh renderLaporanView() ketika periode terpilih
     belum memiliki transaksi. Grafik di bawahnya tetap dipertahankan agar pemilik tetap melihat tren harian,
     sementara petunjuk tanggal transaksi terakhir diisi otomatis oleh lastTransactionDate(). -->
<div id="laporanDetailEmpty" style="display: none; text-align: center; padding: 22px 14px; color: var(--text-muted); border: 1px dashed var(--border); border-radius: var(--radius-md); margin-bottom: 8px;">
    <strong id="laporanEmptyTitle" style="font-size: 13px; color: var(--text-main); display: block;">Belum ada transaksi</strong>
    <p id="laporanEmptyHint" style="font-size: 11px; margin-top: 4px; line-height: 1.6;">Grafik tetap ditampilkan. Pilih periode lain untuk melihat data.</p>
</div>

<!-- Kartu utama laporan berisi ringkasan total omset, wadah grafik batang tren, dan detail transaksi.
     Seluruh isi teks, batang grafik, dan daftar kartu transaksi diperbarui secara dinamis oleh fungsi JS
     renderLaporanView() setiap kali pemilik mengganti filter periode atau rentang tanggal custom. -->
<div id="laporanMainCard" class="card">
    <div id="laporanPeriodeTitle" style="font-size: 11px; color: var(--text-muted); font-weight: 700; letter-spacing: 0.5px;">TOTAL OMSET (HARI INI)</div>
    <div style="font-size: 24px; font-weight: 900; color: var(--primary-dark); margin: 4px 0 14px 0; display: flex; align-items: baseline; gap: 8px;">
        <span id="laporanTotalOmset" style="transition: color 0.3s;"><?= format_rupiah($today_real_omset) ?></span>
        <span id="laporanTxCount" style="font-size: 12px; font-weight: normal; color: var(--text-muted);">(<?= $today_tx_count ?> transaksi)</span>
    </div>

    <!-- Wadah grafik batang tren omset harian. Bagian #chartBarsContainer dan #chartLabelsContainer
         diisi ulang secara dinamis oleh renderLaporanView() menggunakan array hari dari buildDays(). -->
    <div style="background: #f8fafc; border: 1px solid var(--border); border-radius: var(--radius-md); padding: 14px 12px 10px 12px; margin-bottom: 16px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
            <span id="chartSubTitle" style="font-size: 11px; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px;">Grafik Tren Omset 7 Hari</span>
            <span id="chartLiveBadge" style="font-size: 10px; font-weight: 700; color: #2563eb; background: #dbeafe; padding: 2px 8px; border-radius: 12px;">Dinamis Real-Time</span>
        </div>

        <!-- Area batang grafik yang dirender ke #chartBarsContainer oleh renderLaporanView() -->
        <div id="chartBarsContainer" style="display: flex; align-items: flex-end; justify-content: space-between; height: 115px; border-bottom: 2px solid #cbd5e1; padding-bottom: 4px;">
            <!-- Elemen batang diisi dinamis oleh JS -->
        </div>

        <!-- Label tanggal sumbu-X yang dirender ke #chartLabelsContainer oleh renderLaporanView() -->
        <div id="chartLabelsContainer" style="display: flex; justify-content: space-between; padding-top: 6px;">
            <!-- Label tanggal diisi dinamis oleh JS -->
        </div>
    </div>

    <!-- Daftar kartu rincian transaksi sesuai periode yang dipilih; isinya disusun oleh renderLaporanView()
         berdasarkan data window.__LIVE_TX dan juga menjadi sumber ekspor CSV di assets/js/app.js. -->
    <div class="card-title">Detail Transaksi</div>
    <div id="laporanDetailList">
        <!-- Kartu transaksi diisi dinamis oleh JS -->
    </div>
</div>

<script>
// Menyuntikkan seluruh transaksi dari $_SESSION['transactions'] (hasil TransaksiController.php di
// sync_live_database()) ke window.__LIVE_TX dan tanggal server ke window.__TODAY_KEY agar JavaScript
// dapat menghitung filter periode serta menggambar grafik langsung di browser tanpa request ulang.
window.__LIVE_TX = <?= json_encode(array_values($all_session_txs)) ?>;
window.__TODAY_KEY = "<?= $today_key ?>";

const HARI = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
let currentActiveFilter = '<?= htmlspecialchars($periode) ?>';

// Kumpulan fungsi utilitas tanggal dan mata uang untuk kebutuhan grafik dan kartu transaksi:
// ymd() memformat Date ke YYYY-MM-DD, shiftDays() menggeser hari, sedangkan formatRupiahJS()
// dan shortRupiah() memformat angka omset lengkap maupun ringkas (rb/jt) di atas batang grafik.
function ymd(d) {
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}
function shiftDays(base, delta) {
    const d = new Date(base.getTime());
    d.setDate(d.getDate() + delta);
    return d;
}
function formatRupiahJS(num) {
    return 'Rp ' + Number(num || 0).toLocaleString('id-ID');
}
function shortRupiah(num) {
    if (!num || num <= 0) return '0';
    if (num >= 1000000) return (num / 1000000).toFixed(1).replace('.0', '') + 'jt';
    return Math.round(num / 1000) + 'k';
}

// Mengelompokkan daftar transaksi dari window.__LIVE_TX berdasarkan key tanggal (filter_date).
// Setiap tanggal menghasilkan total omset, jumlah transaksi, dan array transaksinya agar mudah
// digabungkan oleh buildDays() saat membentuk data grafik per periode.
function groupTxByDate(txs) {
    const map = {};
    txs.forEach(t => {
        const key = t.filter_date || '';
        if (!key) return;
        if (!map[key]) map[key] = { omset: 0, count: 0, txs: [] };
        map[key].omset += Number(t.total_bayar ?? t.total_biaya ?? 0);
        map[key].count += 1;
        map[key].txs.push(t);
    });
    return map;
}

// Membentuk deret objek hari dari startDate hingga endDate (dibatasi maksimal 62 hari sebagai pengaman).
// Fungsi ini memanggil groupTxByDate() untuk menempelkan data omset dan transaksi ke setiap tanggal,
// sehingga hari yang kosong transaksi tetap tampil sebagai batang nol di grafik.
function buildDays(startDate, endDate) {
    const map = groupTxByDate(window.__LIVE_TX || []);
    const days = [];
    let cur = new Date(startDate.getTime());
    let guard = 0;
    while (cur <= endDate && guard < 62) {
        const key = ymd(cur);
        const bucket = map[key] || { omset: 0, count: 0, txs: [] };
        days.push({
            dateKey: key,
            d: String(cur.getDate()).padStart(2, '0'),
            name: HARI[cur.getDay()],
            omset: bucket.omset,
            count: bucket.count,
            txs: bucket.txs,
            is_active: true
        });
        cur = shiftDays(cur, 1);
        guard++;
    }
    return days;
}

// Mengatur status tombol chip filter aktif dan menjalankan perpindahan periode laporan di sisi klien.
// switchLaporanPeriode() memperbarui query ?periode= di URL via history.replaceState, membangun rentang
// hari lewat buildDays(), lalu meneruskannya ke renderLaporanView() (atau membuka panel Custom).
function setActiveChip(mode) {
    const map = {
        'Hari Ini': 'btnFilterHariIni',
        'Kemarin': 'btnFilterKemarin',
        '7 Hari': 'btnFilter7Hari',
        'Custom': 'btnFilterCustom'
    };
    Object.keys(map).forEach(k => {
        const el = document.getElementById(map[k]);
        if (!el) return;
        el.classList.toggle('active', k === mode);
    });
}

function switchLaporanPeriode(mode) {
    currentActiveFilter = mode;
    setActiveChip(mode);

    const url = window.location.pathname + '?periode=' + encodeURIComponent(mode);
    window.history.replaceState({ periode: mode }, '', url);

    const box = document.getElementById('customDateBox');
    if (mode === 'Custom') {
        if (box) box.classList.add('open');
        applyCustomDateFilter();
        return;
    }
    if (box) box.classList.remove('open');

    const today = new Date(window.__TODAY_KEY + 'T00:00:00');

    if (mode === 'Kemarin') {
        const y = shiftDays(today, -1);
        const yKey = ymd(y);
        const periodDays = buildDays(y, y);          // Data transaksi khusus tanggal kemarin yang dihitung totalnya
        const chartDays = buildDays(shiftDays(y, -6), y).map(d => ({ ...d, is_active: d.dateKey === yKey }));
        renderLaporanView(chartDays, collectTx(periodDays), 'TOTAL OMSET (KEMARIN)', sumOmset(periodDays), 'Grafik Tren Omset 7 Hari', 'Kemarin');
        return;
    }
    if (mode === '7 Hari') {
        const days = buildDays(shiftDays(today, -6), today).map(d => ({ ...d, is_active: true }));
        renderLaporanView(days, collectTx(days), 'TOTAL OMSET (7 HARI)', sumOmset(days), 'Grafik Tren Omset 7 Hari', '7 Hari');
        return;
    }
    // Mode Hari Ini: total omset dan daftar hanya mengambil hari ini, sedangkan grafik tetap menampilkan tren 7 hari (batang hari ini disorot biru)
    const todayKey = ymd(today);
    const periodDays = buildDays(today, today);
    const chartDays = buildDays(shiftDays(today, -6), today).map(d => ({ ...d, is_active: d.dateKey === todayKey }));
    renderLaporanView(chartDays, collectTx(periodDays), 'TOTAL OMSET (HARI INI)', sumOmset(periodDays), 'Grafik Tren Omset 7 Hari', 'Hari Ini');
}

// Menerapkan filter rentang tanggal custom dari input #customStartDate dan #customEndDate.
// Jika tanggal awal melebihi tanggal akhir, fungsi menampilkan peringatan memakai showToast() dari
// assets/js/app.js; jika valid, rentang hari dibangun lewat buildDays() dan dirender ke halaman.
function applyCustomDateFilter() {
    const s = document.getElementById('customStartDate');
    const e = document.getElementById('customEndDate');
    if (!s || !e || !s.value || !e.value) return;

    if (s.value > e.value) {
        showToast('Tanggal awal tidak boleh melebihi tanggal akhir', 'error');
        return;
    }
    const start = new Date(s.value + 'T00:00:00');
    const end = new Date(e.value + 'T00:00:00');

    const days = buildDays(start, end);
    const label = 'CUSTOM ' + s.value.slice(5) + ' s/d ' + e.value.slice(5);
    renderLaporanView(
        days,
        collectTx(days),
        'TOTAL OMSET (' + label + ')',
        sumOmset(days),
        'Grafik Tren Omset Custom (' + days.length + ' hari)',
        'Custom ' + s.value + ' s/d ' + e.value
    );
}

// Menggabungkan seluruh array transaksi dari deret hari (diurutkan terbaru dulu) serta menjumlahkan
// total omsetnya. Kedua helper ini dipanggil switchLaporanPeriode() dan applyCustomDateFilter()
// sebelum data diserahkan ke renderLaporanView().
function collectTx(days) {
    let out = [];
    days.forEach(d => { out = out.concat(d.txs || []); });
    // Balik urutan array agar transaksi paling baru tampil di urutan teratas daftar
    return out.slice().reverse();
}
function sumOmset(days) {
    return days.reduce((a, d) => a + d.omset, 0);
}

const BULAN = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
function bulanID(m) { return BULAN[m]; }

// Mencari tanggal transaksi terakhir di window.__LIVE_TX untuk ditampilkan sebagai petunjuk saat kosong
// atau dipakai jumpToLastTransaction() agar pemilik bisa langsung melompat ke filter Custom tanggal
// tersebut dengan notifikasi status melalui showToast() di assets/js/app.js.
function lastTransactionDate() {
    const keys = (window.__LIVE_TX || []).map(t => t.filter_date).filter(Boolean).sort();
    return keys.length ? keys[keys.length - 1] : null;
}

function jumpToLastTransaction() {
    const key = lastTransactionDate();
    if (!key) { showToast('Belum ada transaksi di database', 'error'); return; }
    const d = new Date(key + 'T00:00:00');
    const s = document.getElementById('customStartDate');
    const e = document.getElementById('customEndDate');
    if (s) s.value = key;
    if (e) e.value = key;
    switchLaporanPeriode('Custom');
    showToast('Menampilkan transaksi ' + String(d.getDate()).padStart(2, '0') + ' ' + bulanID(d.getMonth()) + ' ' + d.getFullYear(), 'success');
}

// Fungsi render utama halaman laporan: memperbarui teks total omset, menggambar batang grafik dan
// label sumbu-X, serta menyusun daftar transaksi di #laporanDetailList (atau menampilkan empty state).
// Juga menyimpan data aktif ke window.__CURRENT_LAPORAN_TXS untuk exportLaporanTransactionsCSV() di app.js.
function renderLaporanView(days, txList, titleText, totalOmset, subtitleText, periodeLabel) {
    // Grafik selalu tetap ditampilkan meskipun periode yang dipilih tidak memiliki transaksi
    const mainCard = document.getElementById('laporanMainCard');
    if (mainCard) mainCard.style.display = 'block';

    // Simpan daftar transaksi dan label periode aktif agar exportLaporanTransactionsCSV() di app.js selalu sinkron
    window.__CURRENT_LAPORAN_TXS = txList;
    window.__CURRENT_LAPORAN_PERIODE = periodeLabel || currentActiveFilter;

    document.getElementById('laporanPeriodeTitle').textContent = titleText;
    document.getElementById('laporanTotalOmset').textContent = formatRupiahJS(totalOmset);
    document.getElementById('laporanTxCount').textContent = '(' + txList.length + ' transaksi)';
    document.getElementById('chartSubTitle').textContent = subtitleText;

    // Merender setiap batang grafik ke #chartBarsContainer (tinggi proporsional terhadap maxOmset)
    // dan label tanggal/hari ke #chartLabelsContainer, dengan warna biru untuk hari yang aktif.
    const bars = document.getElementById('chartBarsContainer');
    const labels = document.getElementById('chartLabelsContainer');
    bars.innerHTML = '';
    labels.innerHTML = '';

    const maxOmset = Math.max(...days.map(d => d.omset), 1);

    days.forEach(d => {
        const hasValue = d.omset > 0;
        const isActive = d.is_active !== false;
        const highlight = hasValue && isActive;
        const heightPx = hasValue ? Math.max(12, Math.round((d.omset / maxOmset) * 80)) : 6;
        const bg = highlight ? 'linear-gradient(180deg, #3b82f6 0%, #1d4ed8 100%)' : '#cbd5e1';

        const col = document.createElement('div');
        col.className = 'chart-col';
        col.title = d.d + ' ' + d.name + ': ' + formatRupiahJS(d.omset) + ' (' + d.count + ' trx)';
        col.innerHTML =
            '<span style="font-size:9px;font-weight:800;color:' + (highlight ? '#1d4ed8' : '#94a3b8') + ';margin-bottom:4px;white-space:nowrap;">'
            + shortRupiah(d.omset) + '</span>' +
            '<div class="chart-bar-el" style="height:' + heightPx + 'px;background:' + bg + ';box-shadow:' +
            (highlight ? '0 3px 8px rgba(37,99,235,0.35)' : 'none') + ';"></div>';
        bars.appendChild(col);

        const lbl = document.createElement('div');
        lbl.style.flex = '1';
        lbl.style.textAlign = 'center';
        lbl.innerHTML =
            '<span style="font-size:10px;font-weight:' + (isActive ? '900' : '700') + ';color:' + (isActive ? '#1e3a8a' : '#94a3b8') + ';display:block;">'
            + d.d + '</span>' +
            '<span style="font-size:9px;color:' + (isActive ? '#64748b' : '#94a3b8') + ';display:block;margin-top:-2px;">' + d.name + '</span>';
        labels.appendChild(lbl);
    });

    // Merender kartu rincian transaksi ke #laporanDetailList menggunakan helper esc() agar aman dari HTML
    // injection; jika txList kosong, tampilkan #laporanDetailEmpty beserta info transaksi terakhir.
    const list = document.getElementById('laporanDetailList');
    const note = document.getElementById('laporanDetailEmpty');
    list.innerHTML = '';

    if (!txList.length) {
        if (note) {
            note.style.display = 'block';
            const titleEl = document.getElementById('laporanEmptyTitle');
            const hintEl = document.getElementById('laporanEmptyHint');
            const lastKey = lastTransactionDate();

            if (titleEl) titleEl.textContent = 'Belum ada transaksi pada periode ' + (periodeLabel || currentActiveFilter);
            if (hintEl) {
                if (lastKey) {
                    const lk = new Date(lastKey + 'T00:00:00');
                    hintEl.innerHTML = 'Transaksi terakhir tercatat <strong>' +
                        String(lk.getDate()).padStart(2, '0') + ' ' + bulanID(lk.getMonth()) + ' ' + lk.getFullYear() +
                        '</strong>. Grafik tetap ditampilkan sesuai periode.';
                } else {
                    hintEl.textContent = 'Belum ada transaksi sama sekali di database.';
                }
            }
        }
        return;
    }

    if (note) note.style.display = 'none';
    txList.forEach(t => {
        const item = document.createElement('div');
        item.style.cssText = 'background:#f8fafc;border:1px solid var(--border);border-radius:var(--radius-md);padding:10px 12px;margin-bottom:8px;';
        item.innerHTML =
            '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:2px;">' +
                '<strong style="font-size:13px;color:var(--text-main);">' + esc(t.id) + ' • ' + esc(t.pelanggan) + '</strong>' +
                '<span class="badge badge-lunas">' + esc(t.status || 'Lunas') + '</span>' +
            '</div>' +
            '<div style="font-size:11px;color:var(--text-muted);display:flex;justify-content:space-between;">' +
                '<span>' + esc(t.layanan) + ' (Kasir ' + esc(t.kasir) + ') • ' + esc(t.tanggal) + ' ' + esc(t.waktu) + '</span>' +
                '<strong style="color:var(--primary);">' + formatRupiahJS(t.total_bayar ?? t.total_biaya ?? 0) + '</strong>' +
            '</div>';
        list.appendChild(item);
    });
}

// Mengamankan teks dinamis (nama pelanggan, kasir, layanan) dengan mengubah karakter khusus HTML
// menjadi entity sebelum disisipkan ke innerHTML pada renderLaporanView() guna mencegah XSS.
function esc(s) {
    if (s === null || s === undefined) return '';
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

// Menjalankan switchLaporanPeriode() pertama kali setelah DOM siap agar grafik, total omset,
// daftar transaksi, dan variabel ekspor CSV langsung terisi sesuai parameter ?periode= awal.
document.addEventListener('DOMContentLoaded', () => {
    switchLaporanPeriode(currentActiveFilter);
});
</script>

<!-- Memuat includes/footer.php untuk navigasi bawah pemilik, modal logout, dan skrip assets/js/app.js -->
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
