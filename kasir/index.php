<?php
require_once __DIR__ . '/../includes/data.php';
check_auth_guard('kasir');

$current_kasir_name = (string) ($_SESSION['username'] ?? '');
$kasir_shift = get_active_kasir_shift($current_kasir_name);
$shift_assignment = kasir_shift_assignment($current_kasir_name, $kasir_shift);
$checkinLateInfo = calculate_shift_lateness(
    date('Y-m-d H:i:s'),
    (string) ($kasir_shift['mulai'] ?? ''),
    (string) ($kasir_shift['selesai'] ?? ''),
    date('Y-m-d')
);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'mulai_shift') {
    if (!verify_form_csrf()) {
        $_SESSION['checkin_error'] = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
        header('Location: index.php?err=1');
        exit;
    }
    if (!$shift_assignment['allowed']) {
        $_SESSION['kasir_checked_in'] = false;
        header('Location: index.php?toast=not_assigned');
        exit;
    }
    $lateReason = trim((string) ($_POST['catatan_terlambat'] ?? ''));
    if (!empty($checkinLateInfo['terlambat']) && $lateReason === '') {
        $_SESSION['checkin_error'] = 'Alasan keterlambatan wajib diisi karena sudah melewati toleransi ' . SHIFT_LATE_TOLERANCE_MINUTES . ' menit.';
        header('Location: index.php?err=1');
        exit;
    }

    $started = db_start_shift($current_kasir_name, (int) ($kasir_shift['id'] ?? 2), $lateReason);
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

$page_title = 'Dashboard Kasir - Kino Coin Laundry';
$app_role = 'kasir';
$active_tab = 'home';

require_once __DIR__ . '/../includes/header.php';

$active_shift_row = db_active_shift($current_kasir_name);
$shift_closed_today = ($active_shift_row === null) && db_kasir_closed_today($current_kasir_name, (int) ($kasir_shift['id'] ?? 0));
$need_checkin = ($active_shift_row === null && !$shift_closed_today);
$_SESSION['kasir_checked_in'] = !$need_checkin;

// Peringatan kalau shift masih terbuka tapi sudah lewat jam selesai
$shift_overtime = false;
if ($active_shift_row !== null && !empty($active_shift_row['jam_selesai'])) {
    $batas = strtotime(date('Y-m-d', strtotime((string) $active_shift_row['mulai_pada'])) . ' ' . substr((string) $active_shift_row['jam_selesai'], 0, 5));
    if ($batas !== false && $batas <= strtotime((string) $active_shift_row['mulai_pada'])) {
        $batas += 86400;
    }
    $shift_overtime = $batas !== false && time() > $batas;
}

// Hitung metrik shift kasir langsung dari transaksi riil database Supabase
$rates = koin_unit_rates();
$current_tx_list = $_SESSION['transactions'] ?? [];
$total_live_income = 0;
$total_live_tx = count($current_tx_list);
$total_live_wash = 0;
$total_live_dry = 0;

foreach ($current_tx_list as $t) {
    $total_live_income += (int) ($t['total_bayar'] ?? $t['total_biaya'] ?? 0);
    $total_live_wash += (int) ($t['koin_cuci'] ?? 0);
    $total_live_dry += (int) ($t['koin_kering'] ?? 0);
}

$disp_income = format_rupiah($total_live_income);
$disp_tx = $total_live_tx . ' transaksi';
$disp_wash = $total_live_wash . ' pcs';
$disp_wash_val = format_rupiah($total_live_wash * $rates['cuci']);
$disp_dry = $total_live_dry . ' pcs';
$disp_dry_val = format_rupiah($total_live_dry * $rates['kering']);
?>

<?php if (!empty($_SESSION['checkin_error'])): ?>
<div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
    <?= htmlspecialchars((string) $_SESSION['checkin_error'], ENT_QUOTES, 'UTF-8') ?>
</div>
<?php unset($_SESSION['checkin_error']); endif; ?>

<?php if (!empty($_SESSION['last_tx_flash'])): ?>
<div style="background:#f0fdf4; border:1px solid #bbf7d0; color:#15803d; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
    <?= htmlspecialchars((string) $_SESSION['last_tx_flash'], ENT_QUOTES, 'UTF-8') ?>
</div>
<?php unset($_SESSION['last_tx_flash']); endif; ?>

<?php if ($shift_closed_today): ?>
<div style="background:#eff6ff; border:1px solid #bfdbfe; color:#1e40af; padding:14px; border-radius:12px; font-size:12.5px; line-height:1.6; margin-bottom:14px;">
    <strong style="display:block; margin-bottom:3px;">Shift hari ini sudah selesai</strong>
    Presensi berikutnya menunggu jadwal baru dari pemilik. Hubungi pemilik kalau masih ada pekerjaan yang belum tercatat.
</div>
<?php endif; ?>

<?php if ($shift_overtime): ?>
<div style="background:#fff7ed; border:1px solid #fdba74; color:#9a3412; padding:14px; border-radius:12px; font-size:12.5px; line-height:1.6; margin-bottom:14px;">
    <strong style="display:block; margin-bottom:3px;">Shift sudah lewat jam selesai (<?= htmlspecialchars(substr((string) $active_shift_row['jam_selesai'], 0, 5), ENT_QUOTES, 'UTF-8') ?> WIB)</strong>
    Transaksi masih bisa disimpan. Setelah selesai melayani, tutup shift di menu Rekap.
</div>
<?php endif; ?>

<!-- Tombol Aksi Cepat -->
<div style="display: grid; grid-template-columns: 1.2fr 0.8fr; gap: 10px; margin-bottom: 16px;">
    <a href="transaksi-baru.php" class="btn btn-primary" style="padding: 12px; font-size: 13px;">
        <span>+ Transaksi Baru</span>
    </a>
    <button type="button" class="btn btn-outline" style="padding: 12px; font-size: 13px;" onclick="openModal('modalScanQr')">
        <span><?= get_icon('camera', 16) ?> Scan QR</span>
    </button>
</div>

<!-- Ringkasan Shift (Metrik 3 Box) -->
<div class="card" style="padding: 16px; margin-bottom: 14px;">
    <div class="card-title" style="margin-bottom: 10px;">
        <span>Ringkasan Shift</span>
        <span style="font-size: 11px; color: var(--text-muted);"><?= htmlspecialchars((string) $kasir_shift['nama'], ENT_QUOTES, 'UTF-8') ?></span>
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

<!-- Banner Info Operasional -->
<div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: var(--radius-md); padding: 10px 14px; font-size: 12px; color: #1e40af; margin-bottom: 14px; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
    <div style="display: flex; align-items: center; gap: 8px; flex: 1; min-width: 220px;">
        <?= get_icon('info', 18, '#1e40af') ?>
        <span>Semua layanan (Koin, Drop Off, Lipat &amp; Retail) bisa dibayar <strong>Cash atau QRIS</strong> &mdash; pembayaran QRIS untuk layanan koin tetap mengeluarkan koin mesin.</span>
    </div>
    <a href="dropoff-harian.php" style="font-size: 11.5px; font-weight: 800; color: #1e3a8a; background: #ffffff; border: 1px solid #93c5fd; padding: 5px 10px; border-radius: 8px; text-decoration: none; white-space: nowrap;">
        Rekap Drop Off WA →
    </a>
</div>

<!-- Daftar Transaksi Terakhir -->
<div class="card">
    <div class="card-title">
        <span>Transaksi Terakhir</span>
        <a href="transaksi.php" style="font-size: 12px; color: var(--primary-light); text-decoration: none; font-weight: 700;">Lihat Semua →</a>
    </div>

    <?php
    $recent_txs = array_slice($current_tx_list, 0, 4);
    if ($recent_txs === []):
    ?>
        <div style="text-align: center; padding: 24px 10px; color: var(--text-muted); font-size: 13px;">
            Belum ada transaksi pada shift aktif ini.
        </div>
    <?php
    else:
        foreach ($recent_txs as $trx):
            $meta_coin = [];
            if (!empty($trx['koin_cuci'])) $meta_coin[] = $trx['koin_cuci'] . ' Coin Cuci';
            if (!empty($trx['koin_kering'])) $meta_coin[] = $trx['koin_kering'] . ' Coin Kering';
            $coin_desc = !empty($meta_coin) ? implode(' + ', $meta_coin) : ($trx['metode'] ?? 'Cash');
            $ws = work_status_meta((string) ($trx['status_pengerjaan'] ?? 'antri'));
    ?>
    <div class="trx-item" onclick='showInvoiceDetail(<?= json_encode($trx, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
        <div class="trx-top">
            <div>
                <span class="trx-id"><?= htmlspecialchars((string) $trx['id'], ENT_QUOTES, 'UTF-8') ?></span>
                <div class="trx-name"><?= htmlspecialchars((string) $trx['pelanggan'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div style="display:flex; gap:6px; align-items:center;">
                <span class="badge <?= $ws['class'] ?>"><?= htmlspecialchars($ws['label'], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="badge badge-lunas"><?= htmlspecialchars((string) $trx['status'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>
        <div class="trx-meta-line">
            <?= htmlspecialchars((string) $trx['layanan'], ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars((string) $trx['kuantitas'], ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars((string) ($trx['metode'] ?? 'Cash'), ENT_QUOTES, 'UTF-8') ?>
        </div>
        <div class="trx-bottom">
            <div>
                <div class="trx-price"><?= format_rupiah((int) $trx['total_bayar']) ?></div>
                <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">
                    <?= htmlspecialchars((string) $trx['waktu'], ENT_QUOTES, 'UTF-8') ?> | Kasir <?= htmlspecialchars((string) $trx['kasir'], ENT_QUOTES, 'UTF-8') ?> | <?= htmlspecialchars($coin_desc, ENT_QUOTES, 'UTF-8') ?>
                </div>
            </div>
            <button type="button" class="trx-details-btn">Detail</button>
        </div>
    </div>
    <?php
        endforeach;
    endif;
    ?>
</div>

<a href="transaksi-baru.php" class="fab-btn" title="Transaksi Baru">+</a>

<!-- Modal M1: Mulai Shift -->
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
            Selamat bekerja, <strong><?= htmlspecialchars((string) $user_name, ENT_QUOTES, 'UTF-8') ?></strong>. Konfirmasi kehadiran untuk membuka akses transaksi kasir.
        </p>

        <div style="background: #f8fafc; border: 1px solid var(--border); border-radius: var(--radius-md); padding: 14px; margin-bottom: 20px; font-size: 13px; line-height: 1.8;">
            <div style="display: flex; justify-content: space-between;">
                <span style="color: var(--text-muted);">Shift:</span>
                <strong><?= htmlspecialchars((string) $kasir_shift['nama'], ENT_QUOTES, 'UTF-8') ?></strong>
            </div>
            <div style="display: flex; justify-content: space-between;">
                <span style="color: var(--text-muted);">Jadwal Shift:</span>
                <strong><?= htmlspecialchars((string) $kasir_shift['jam_tampil'], ENT_QUOTES, 'UTF-8') ?> WIB</strong>
            </div>
            <div style="display: flex; justify-content: space-between;">
                <span style="color: var(--text-muted);">Jam Sekarang:</span>
                <strong style="color: var(--primary);"><?= date('H:i') ?> WIB</strong>
            </div>
        </div>

        <?php if ($shift_assignment['allowed']): ?>
        <form action="index.php" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mulai_shift">
            <?php if (!empty($checkinLateInfo['terlambat'])): ?>
                <div style="background:#fff7ed; border:1px solid #fdba74; color:#9a3412; padding:10px 12px; border-radius:10px; font-size:12px; line-height:1.5; margin-bottom:12px;">
                    <strong>Check-in Terlambat (<?= htmlspecialchars(format_durasi_menit((int) $checkinLateInfo['menit_terlambat']), ENT_QUOTES, 'UTF-8') ?>)</strong><br>
                    Jadwal mulai pukul <?= htmlspecialchars((string) $checkinLateInfo['jadwal_mulai'], ENT_QUOTES, 'UTF-8') ?> WIB (toleransi <?= SHIFT_LATE_TOLERANCE_MINUTES ?> menit). Catatan keterlambatan akan terlihat oleh Pemilik.
                </div>
                <div class="form-group">
                    <label class="form-label" for="lateReasonInput">Alasan Terlambat *</label>
                    <input type="text" id="lateReasonInput" name="catatan_terlambat" class="form-control" maxlength="200" placeholder="Contoh: macet di jalan / kendala transportasi" required>
                </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary" style="padding: 14px;">
                Mulai Shift &amp; Presensi
            </button>
        </form>
        <?php else: ?>
        <div style="background:#fee2e2; border:1px solid #fca5a5; color:#b91c1c; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; line-height:1.6; margin-bottom:12px;">
            <?= htmlspecialchars((string) $shift_assignment['reason'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <button type="button" class="btn btn-outline" style="padding:14px;" disabled>
            Presensi Terkunci
        </button>
        <form action="../logout.php" method="POST" style="margin-top:10px;">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline" style="padding:12px; font-size:13px;">Keluar</button>
        </form>
        <?php endif; ?>
    </div>
</div>

<!-- Modal M2 / M3: Detail Transaksi & Cetak Struk -->
<div class="sheet-overlay" id="modalTrxDetail">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <div>
                <span style="font-size: 11px; font-weight: 800; color: var(--primary);" id="detailInvoiceId">INV</span>
                <h3 class="sheet-title" id="detailCustomerName">Pelanggan</h3>
            </div>
            <button type="button" class="sheet-close" onclick="closeModal('modalTrxDetail')">&times;</button>
        </div>

        <div id="detailContentBody" style="font-size: 13px; line-height: 1.6;"></div>

        <div style="display: flex; gap: 10px; margin-top: 18px;" class="no-print">
            <button type="button" class="btn btn-outline" onclick="closeModal('modalTrxDetail')">Tutup</button>
            <button type="button" class="btn btn-primary" onclick="printReceiptModal()">Cetak Struk</button>
        </div>
    </div>
</div>

<!-- Modal Scan QR Kartu Pelanggan -->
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

        <div class="form-group">
            <label class="form-label">Atau ketik kode kartu / nomor WA manual:</label>
            <input type="text" id="qrManualInput" class="form-control" placeholder="Contoh: KC-P-0001 atau 0812..." value="">
        </div>

        <div style="display: flex; gap: 10px; margin-top: 14px;">
            <button type="button" class="btn btn-outline" onclick="closeModal('modalScanQr')">Tutup</button>
            <button type="button" class="btn btn-primary" onclick="applyScannedCode()">Gunakan Kode</button>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
