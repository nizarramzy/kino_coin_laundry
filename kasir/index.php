<?php
/*
 * Halaman Dashboard Kasir (kasir/index.php).
 * Menampilkan status presensi shift, ringkasan pemasukan & koin shift berjalan, serta akses cepat ke transaksi dan scan QR.
 * Memuat includes/data.php lalu memanggil check_auth_guard('kasir') agar hanya user ber-role kasir yang bisa mengakses halaman ini.
 */
require_once __DIR__ . '/../includes/data.php';
check_auth_guard('kasir');

// Ambil nama kasir dari sesi serta cek jadwal shift dan penugasan roster hari ini.
// get_active_kasir_shift() & kasir_shift_assignment() di includes/data.php terhubung ke ShiftController.php & JadwalShiftController.php (tabel shift & jadwal_shift).
$current_kasir_name = $_SESSION['username'] ?? 'Daniel';
$kasir_shift = get_active_kasir_shift($current_kasir_name);

$shift_assignment = kasir_shift_assignment($current_kasir_name, $kasir_shift);

// Tangani pengiriman form POST presensi mulai shift dari modal #modalMulaiShift sebelum ada output HTML.
// Memvalidasi roster kasir, lalu memanggil db_start_shift() -> ShiftOperasionalController.php untuk mencatat presensi ke tabel shift_operasional & jadwal_shift, kemudian redirect ke index.php.
if (isset($_POST['action']) && $_POST['action'] === 'mulai_shift') {
    if (!$shift_assignment['allowed']) {
        $_SESSION['kasir_checked_in'] = false;
        header('Location: index.php?toast=not_assigned');
        exit;
    }
    $started = db_start_shift($current_kasir_name, $kasir_shift['id'] ?? 2);
    $_SESSION['kasir_checked_in'] = $started;

    if (!$started) {
        $_SESSION['checkin_error'] = $GLOBALS['shift_start_error'] ?? 'Presensi gagal.';
        header('Location: index.php?err=1');
        exit;
    }

    unset($_SESSION['checkin_error']);
    header('Location: index.php?shift_started=1');
    exit;
}

// Tetapkan metadata halaman lalu muat kerangka header dari includes/header.php.
// includes/header.php akan menjalankan sync_live_database() dari includes/data.php untuk menyegarkan $_SESSION['transactions'] dan data operasional lainnya.
$page_title = 'Dashboard Kasir - Kino Coin Laundry';
$app_role = 'kasir';
$active_tab = 'home';

require_once __DIR__ . '/../includes/header.php';

// Cek apakah kasir sudah presensi aktif atau sudah menutup shift hari ini lewat ShiftOperasionalController.php (tabel shift_operasional).
// Hasil db_active_shift() & db_kasir_closed_today() menentukan apakah modal wajib presensi (#modalMulaiShift) harus langsung terbuka.
$active_shift_row = db_active_shift($current_kasir_name);
$shift_closed_today = ($active_shift_row === null) && db_kasir_closed_today($current_kasir_name);
$need_checkin = ($active_shift_row === null && !$shift_closed_today);
$_SESSION['kasir_checked_in'] = !$need_checkin;

// Hitung apakah jam sekarang sudah melewati batas jam_selesai shift aktif (termasuk shift yang melintasi tengah malam).
// Jika $shift_overtime bernilai true, halaman akan menampilkan banner pengingat agar kasir menutup shift di kasir/rekap.php.
$shift_overtime = false;
if ($active_shift_row !== null && !empty($active_shift_row['jam_selesai'])) {
    $batas = strtotime(date('Y-m-d', strtotime($active_shift_row['mulai_pada'])) . ' ' . substr($active_shift_row['jam_selesai'], 0, 5));
    if ($batas !== false && $batas <= strtotime($active_shift_row['mulai_pada'])) {
        $batas += 86400;
    }
    $shift_overtime = $batas !== false && time() > $batas;
}

// Akumulasi total uang masuk, jumlah transaksi, Coin Cuci (Rp7.000/pcs), dan Coin Kering (Rp10.000/pcs) pada shift aktif.
// Data bersumber dari $_SESSION['transactions'] yang disinkronkan oleh TransaksiController.php dari tabel transaksi & detail_transaksi.
$current_tx_list = $_SESSION['transactions'] ?? [];
$total_live_income = 0;
$total_live_tx = count($current_tx_list);
$total_live_wash = 0;
$total_live_dry = 0;

foreach ($current_tx_list as $t) {
    $total_live_income += ($t['total_bayar'] ?? $t['total_biaya'] ?? 0);
    $total_live_wash += ($t['koin_cuci'] ?? 0);
    $total_live_dry += ($t['koin_kering'] ?? 0);
}

$disp_income = format_rupiah($total_live_income);
$disp_tx = $total_live_tx . ' transaksi';
$disp_wash = $total_live_wash . ' pcs';
$disp_wash_val = format_rupiah($total_live_wash * 7000);
$disp_dry = $total_live_dry . ' pcs';
$disp_dry_val = format_rupiah($total_live_dry * 10000);
?>

<!--
  Blok banner status shift: menampilkan error presensi ($_SESSION['checkin_error']),
  pemberitahuan jika shift hari ini sudah ditutup ($shift_closed_today),
  serta pengingat lembur ($shift_overtime) agar kasir segera tutup shift di kasir/rekap.php.
-->
<?php if (!empty($_SESSION['checkin_error'])): ?>
<div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
    <?= htmlspecialchars($_SESSION['checkin_error']) ?>
</div>
<?php unset($_SESSION['checkin_error']); endif; ?>

<?php if ($shift_closed_today): ?>
<div style="background:#eff6ff; border:1px solid #bfdbfe; color:#1e40af; padding:14px; border-radius:12px; font-size:12.5px; line-height:1.6; margin-bottom:14px;">
    <strong style="display:block; margin-bottom:3px;">Shift hari ini sudah selesai</strong>
    Presensi berikutnya menunggu jadwal baru dari pemilik. Hubungi pemilik kalau masih ada pekerjaan yang belum tercatat.
</div>
<?php endif; ?>

<?php if ($shift_overtime): ?>
<div style="background:#fff7ed; border:1px solid #fdba74; color:#9a3412; padding:14px; border-radius:12px; font-size:12.5px; line-height:1.6; margin-bottom:14px;">
    <strong style="display:block; margin-bottom:3px;">Shift sudah lewat jam selesai (<?= htmlspecialchars(substr((string) $active_shift_row['jam_selesai'], 0, 5)) ?> WIB)</strong>
    Transaksi masih bisa disimpan. Setelah selesai melayani, tutup shift di menu Rekap.
</div>
<?php endif; ?>

<!--
  Tombol aksi cepat di bagian atas dashboard kasir:
  tombol "+ Transaksi Baru" mengarah ke kasir/transaksi-baru.php, sedangkan tombol "Scan QR"
  memanggil openModal('modalScanQr') di assets/js/app.js yang mengaktifkan pemindai di assets/js/qr.js.
-->
<div style="display: grid; grid-template-columns: 1.2fr 0.8fr; gap: 10px; margin-bottom: 16px;">
    <a href="transaksi-baru.php" class="btn btn-primary" style="padding: 12px; font-size: 13px;">
        <span>+ Transaksi Baru</span>
    </a>
    <button type="button" class="btn btn-outline" style="padding: 12px; font-size: 13px;" onclick="openModal('modalScanQr')">
        <span><?= get_icon('camera', 16) ?> Scan QR</span>
    </button>
</div>

<!--
  Kartu Ringkasan Shift: menampilkan total uang masuk, jumlah transaksi, serta jumlah dan nilai rupiah
  Coin Cuci dan Coin Kering yang dihitung dari $_SESSION['transactions'] shift berjalan.
-->
<div class="card" style="padding: 16px; margin-bottom: 14px;">
    <div class="card-title" style="margin-bottom: 10px;">
        <span>Ringkasan Shift</span>
        <span style="font-size: 11px; color: var(--text-muted);"><?= htmlspecialchars($kasir_shift['nama']) ?></span>
    </div>
    <div class="metrics-row" style="margin-bottom: 0;">
        <div class="metric-box blue">
            <div class="label">Uang Masuk</div>
            <div class="value"><?= $disp_income ?></div>
            <div class="sub"><?= $disp_tx ?></div>
        </div>
        <div class="metric-box orange">
            <div class="label">Coin Cuci</div>
            <div class="value"><?= $disp_wash ?></div>
            <div class="sub">= <?= $disp_wash_val ?></div>
        </div>
        <div class="metric-box amber">
            <div class="label">Coin Kering</div>
            <div class="value"><?= $disp_dry ?></div>
            <div class="sub">= <?= $disp_dry_val ?></div>
        </div>
    </div>
</div>

<!--
  Banner informasi aturan operasional kasir: membedakan transaksi koin (Self Service)
  dengan pembayaran tunai di meja kasir untuk layanan Drop Off maupun retail/tambahan.
-->
<div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: var(--radius-md); padding: 10px 14px; font-size: 12px; color: #1e40af; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
    <?= get_icon('info', 18, '#1e40af') ?>
    <span>Pembayaran koin khusus Self Service. Drop off / retail dibayar tunai.</span>
</div>

<!--
  Daftar 4 transaksi terakhir pada shift aktif dari $_SESSION['transactions'] (diurutkan terbaru di atas).
  Tautan "Lihat Semua" mengarah ke kasir/transaksi.php, dan klik tiap baris mengirim objek JSON transaksi ke showInvoiceDetail().
-->
<div class="card">
    <div class="card-title">
        <span>Transaksi Terakhir</span>
        <a href="transaksi.php" style="font-size: 12px; color: var(--primary-light); text-decoration: none; font-weight: 700;">Lihat Semua →</a>
    </div>

    <?php 
    $recent_txs = array_slice(array_reverse($_SESSION['transactions']), 0, 4);
    foreach ($recent_txs as $trx):
        $is_token = ($trx['metode'] === 'Token');
        $meta_coin = [];
        if (!empty($trx['koin_cuci'])) $meta_coin[] = $trx['koin_cuci'] . ' Coin Cuci';
        if (!empty($trx['koin_kering'])) $meta_coin[] = $trx['koin_kering'] . ' Coin Kering';
        $coin_desc = !empty($meta_coin) ? implode(' + ', $meta_coin) : ($trx['metode'] ?? 'Tunai');
    ?>
    <div class="trx-item" onclick="showInvoiceDetail(<?= htmlspecialchars(json_encode($trx)) ?>)">
        <div class="trx-top">
            <div>
                <span class="trx-id"><?= htmlspecialchars($trx['id']) ?></span>
                <div class="trx-name"><?= htmlspecialchars($trx['pelanggan']) ?></div>
            </div>
            <span class="badge badge-lunas"><?= htmlspecialchars($trx['status']) ?></span>
        </div>
        <div class="trx-meta-line">
            <?= htmlspecialchars($trx['layanan']) ?> • <?= htmlspecialchars($trx['kuantitas']) ?>
        </div>
        <div class="trx-bottom">
            <div>
                <div class="trx-price"><?= format_rupiah($trx['total_bayar']) ?></div>
                <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">
                    <?= htmlspecialchars($trx['waktu']) ?> | Kasir <?= htmlspecialchars($trx['kasir']) ?> | <?= $coin_desc ?>
                </div>
            </div>
            <button type="button" class="trx-details-btn">Detail</button>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Tombol aksi melayang (FAB) untuk membuka form pencatatan transaksi baru di kasir/transaksi-baru.php -->
<a href="transaksi-baru.php" class="fab-btn" title="Transaksi Baru">+</a>

<!--
  Modal #modalMulaiShift: terbuka otomatis saat $need_checkin bernilai true (kasir belum presensi aktif).
  Jika kasir diizinkan oleh roster ($shift_assignment['allowed']), form mengirim POST action=mulai_shift ke index.php -> db_start_shift();
  jika tidak terjadwal, presensi dikunci dan kasir hanya bisa keluar lewat ../logout.php.
-->
<div class="sheet-overlay <?= $need_checkin ? 'active' : '' ?>" id="modalMulaiShift">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Mulai Shift</h3>
            <?php if (!$need_checkin): ?>
                <button type="button" class="sheet-close" onclick="closeModal('modalMulaiShift')">&times;</button>
            <?php endif; ?>
        </div>
        <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 16px;">
            Selamat bekerja, <strong><?= htmlspecialchars($user_name) ?></strong>. Konfirmasi kehadiran untuk membuka akses transaksi kasir.
        </p>

        <div style="background: #f8fafc; border: 1px solid var(--border); border-radius: var(--radius-md); padding: 14px; margin-bottom: 20px; font-size: 13px; line-height: 1.8;">
            <div style="display: flex; justify-content: space-between;">
                <span style="color: var(--text-muted);">Shift:</span>
                <strong><?= htmlspecialchars($kasir_shift['nama']) ?></strong>
            </div>
            <div style="display: flex; justify-content: space-between;">
                <span style="color: var(--text-muted);">Jadwal Shift:</span>
                <strong><?= htmlspecialchars($kasir_shift['jam_tampil']) ?> WIB</strong>
            </div>
            <div style="display: flex; justify-content: space-between;">
                <span style="color: var(--text-muted);">Jam Sekarang:</span>
                <strong style="color: var(--primary);"><?= date('H:i') ?> WIB</strong>
            </div>
        </div>

        <?php if ($shift_assignment['allowed']): ?>
        <form action="index.php" method="POST">
            <input type="hidden" name="action" value="mulai_shift">
            <button type="submit" class="btn btn-primary" style="padding: 14px;">
                Mulai Shift &amp; Presensi
            </button>
        </form>
        <?php else: ?>
        <div style="background:#fee2e2; border:1px solid #fca5a5; color:#b91c1c; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; line-height:1.6; margin-bottom:12px;">
            <?= htmlspecialchars($shift_assignment['reason']) ?>
        </div>
        <button type="button" class="btn btn-outline" style="padding:14px;" disabled>
            Presensi Terkunci
        </button>
        <form action="../logout.php" method="POST" style="margin-top:10px;">
            <button type="submit" class="btn btn-outline" style="padding:12px; font-size:13px;">Keluar</button>
        </form>
        <?php endif; ?>
    </div>
</div>

<!--
  Modal #modalTrxDetail: kerangka bottom-sheet untuk menampilkan rincian invoice yang diklik dari daftar transaksi.
  Isinya dirender secara dinamis oleh fungsi JS showInvoiceDetail() dan ditutup lewat closeModal() di assets/js/app.js.
-->
<div class="sheet-overlay" id="modalTrxDetail">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <div>
                <span style="font-size: 11px; font-weight: 800; color: var(--primary);" id="detailInvoiceId">INV-2026-001</span>
                <h3 class="sheet-title" id="detailCustomerName">Pelanggan</h3>
            </div>
            <button type="button" class="sheet-close" onclick="closeModal('modalTrxDetail')">&times;</button>
        </div>
        
        <div id="detailContentBody" style="font-size: 13px; line-height: 1.6;"></div>

        <button type="button" class="btn btn-outline" style="margin-top: 18px;" onclick="closeModal('modalTrxDetail')">
            Tutup
        </button>
    </div>
</div>

<!--
  Modal #modalScanQr: pemindai kartu member via kamera (#cameraReader), tombol simulasi cepat, atau input kode manual.
  Logika kamera (html5-qrcode), simulateQrScanSuccess(), dan applyScannedCode() dikelola oleh assets/js/qr.js lalu mengarahkan ke transaksi-baru.php?scan_member=.
-->
<div class="sheet-overlay" id="modalScanQr">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Scan QR Kartu Pelanggan</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalScanQr')">&times;</button>
        </div>

        <div id="qrViewfinder" style="width: 100%; border: 2.5px dashed #ea580c; border-radius: 16px;
            background: rgba(234, 88, 12, 0.05); display: flex; flex-direction: column;
            align-items: center; justify-content: center; margin-bottom: 12px;
            padding: 12px; position: relative; overflow: hidden; min-height: 180px;">
            <div id="cameraReader" style="width: 100%; max-width: 240px; margin: 0 auto;"></div>
            <div id="qrStatusText" style="font-size: 12px; font-weight: 700; color: #ea580c; text-align: center; margin-top: 8px;">
                Arahkan QR ke kamera...
            </div>
        </div>

        <div style="margin-bottom: 12px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--text-muted); margin-bottom: 6px;">Pindai Cepat (Simulasi Kode Member):</div>
            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                <button type="button" class="chip" style="font-size: 11px; padding: 4px 10px;" onclick="simulateQrScanSuccess('KC-P-0001')">KC-P-0001 (Budi)</button>
                <button type="button" class="chip" style="font-size: 11px; padding: 4px 10px;" onclick="simulateQrScanSuccess('KC-P-0002')">KC-P-0002 (Sari)</button>
                <button type="button" class="chip" style="font-size: 11px; padding: 4px 10px;" onclick="simulateQrScanSuccess('KC-P-0003')">KC-P-0003 (Andi)</button>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Atau ketik kode kartu manual (mis. KC-P-0001):</label>
            <input type="text" id="qrManualInput" class="form-control" placeholder="Contoh: KC-P-0001" value="">
        </div>

        <div style="display: flex; gap: 10px; margin-top: 14px;">
            <button type="button" class="btn btn-outline" onclick="closeModal('modalScanQr')">Tutup</button>
            <button type="button" class="btn btn-primary" onclick="applyScannedCode()">Gunakan Kode</button>
        </div>
    </div>
</div>

<script>
/*
 * Fungsi showInvoiceDetail(trx): memformat rincian satu transaksi dan menampilkannya di modal #modalTrxDetail.
 * Membedakan tampilan metode Token (Coin Cuci Rp7.000 & Coin Kering Rp10.000) vs Tunai/Transfer,
 * lalu menyuntikkan HTML ke #detailContentBody dan memanggil openModal('modalTrxDetail') di assets/js/app.js.
 */
function showInvoiceDetail(trx) {
    document.getElementById('detailInvoiceId').textContent = trx.id;
    document.getElementById('detailCustomerName').textContent = trx.pelanggan;

    const isToken = (trx.metode === 'Token');
    let paymentDetail = '';

    if (isToken) {
        paymentDetail = `
            <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px; padding: 12px; margin-bottom: 12px;">
                <div style="font-size: 11px; font-weight: 800; color: #1e40af; text-transform: uppercase; margin-bottom: 6px;">
                    Rincian Token Dibayar
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                    <span>Coin Cuci (${trx.koin_cuci || 0} pcs):</span>
                    <strong>Rp ${((trx.koin_cuci || 0) * 7000).toLocaleString('id-ID')}</strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span>Coin Kering (${trx.koin_kering || 0} pcs):</span>
                    <strong>Rp ${((trx.koin_kering || 0) * 10000).toLocaleString('id-ID')}</strong>
                </div>
            </div>
        `;
    } else {
        paymentDetail = `
            <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 12px; margin-bottom: 12px; color: #15803d;">
                <strong>Metode Bayar: Tunai / Transfer (Non-Token)</strong>
                <p style="font-size: 11px; margin-top: 2px;">Diterima lunas di meja kasir tanpa penggunaan koin mesin.</p>
            </div>
        `;
    }

    const html = `
        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; margin-bottom: 12px;">
            <p><strong>Layanan:</strong> ${trx.layanan}</p>
            <p><strong>Kuantitas:</strong> ${trx.kuantitas}</p>
            <p><strong>WhatsApp:</strong> ${trx.wa || '-'}</p>
            <p><strong>Waktu:</strong> ${trx.tanggal} • ${trx.waktu}</p>
            <p><strong>Kasir:</strong> ${trx.kasir} (${trx.shift})</p>
        </div>
        ${paymentDetail}
        <div style="display: flex; justify-content: space-between; font-size: 15px; font-weight: 900; padding: 10px 0; border-top: 1px dashed #e2e8f0;">
            <span>Total Tagihan:</span>
            <span>Rp ${(trx.total_biaya || 0).toLocaleString('id-ID')}</span>
        </div>
    `;

    document.getElementById('detailContentBody').innerHTML = html;
    openModal('modalTrxDetail');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
