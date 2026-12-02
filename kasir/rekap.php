<?php
require_once __DIR__ . '/../includes/data.php';
check_auth_guard('kasir');

$current_kasir = (string) ($_SESSION['username'] ?? '');

// GUARD: Rekap & Tutup Shift hanya boleh diakses setelah kasir menekan "Mulai Shift & Presensi".
$active_shift_row = db_active_shift($current_kasir);
if ($active_shift_row === null) {
    $_SESSION['kasir_checked_in'] = false;
    $currentShiftMeta = get_active_kasir_shift($current_kasir);
    $alasan = db_kasir_closed_today($current_kasir, (int) ($currentShiftMeta['id'] ?? 0)) ? 'shift_closed' : 'need_checkin';
    header('Location: index.php?toast=' . $alasan);
    exit;
}

$system_cash = (int) ($active_shift_row['total_cash'] ?? 0);
$system_qris = (int) ($active_shift_row['total_qris'] ?? 0);
$display_income = (int) ($active_shift_row['total_pendapatan'] ?? 0);
$display_tx = (int) ($active_shift_row['total_transaksi'] ?? 0);
$display_kg = (float) ($active_shift_row['total_berat'] ?? 0);
$display_wash = (int) ($active_shift_row['total_koin_cuci'] ?? 0);
$display_dry = (int) ($active_shift_row['total_koin_kering'] ?? 0);

// Cek apakah penutupan saat ini termasuk tutup dini
$is_early_close = false;
if (!empty($active_shift_row['mulai_pada']) && !empty($active_shift_row['jam_selesai'])) {
    $mulaiTs = strtotime((string) $active_shift_row['mulai_pada']);
    $batas = strtotime(date('Y-m-d', $mulaiTs) . ' ' . substr((string) $active_shift_row['jam_selesai'], 0, 5));
    if ($batas !== false && $batas <= $mulaiTs) {
        $batas += 86400;
    }
    $is_early_close = $batas !== false && time() < $batas;
}

$kasir_shift = get_active_kasir_shift($current_kasir);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'tutup_shift') {
    if (!verify_form_csrf()) {
        $_SESSION['close_error'] = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
        header('Location: rekap.php?err=1');
        exit;
    }

    $fisik = isset($_POST['total_fisik']) && $_POST['total_fisik'] !== ''
        ? max(0, (int) $_POST['total_fisik'])
        : $system_cash;
    $catatan = trim((string) ($_POST['catatan'] ?? ''));
    $closed = db_close_shift($current_kasir, $fisik, $fisik - $system_cash, $catatan);
    $_SESSION['kasir_checked_in'] = false;

    if ($closed) {
        unset($_SESSION['close_error']);
        header('Location: index.php?shift_closed=1');
    } else {
        $_SESSION['close_error'] = $GLOBALS['shift_close_error'] ?? 'Gagal menutup shift.';
        header('Location: rekap.php?err=1');
    }
    exit;
}

$page_title = 'Rekapitulasi Operasional - Kino Coin Laundry';
$app_role = 'kasir';
$active_tab = 'rekap';

require_once __DIR__ . '/../includes/header.php';
$rates = koin_unit_rates();
?>

<?php if (!empty($_SESSION['close_error'])): ?>
<div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
    <?= htmlspecialchars((string) $_SESSION['close_error'], ENT_QUOTES, 'UTF-8') ?>
</div>
<?php unset($_SESSION['close_error']); endif; ?>

<div style="margin-bottom: 14px;">
    <h2 style="font-size: 17px; font-weight: 800;">Rekapitulasi Operasional</h2>
    <span style="font-size: 12px; color: var(--text-muted);"><?= htmlspecialchars((string) $kasir_shift['nama'], ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars((string) $kasir_shift['jam_tampil'], ENT_QUOTES, 'UTF-8') ?> • <?= date('d M Y') ?></span>
</div>

<div class="card">
    <div class="card-title">Volume Cucian Shift</div>
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 14px;">
        <div style="background: #f8fafc; border: 1px solid var(--border); padding: 12px; border-radius: var(--radius-md); text-align: center;">
            <div style="font-size: 11px; color: var(--text-muted);">Total Transaksi</div>
            <div style="font-size: 22px; font-weight: 900; color: var(--text-main); margin-top: 2px;"><?= $display_tx ?></div>
        </div>
        <div style="background: #f8fafc; border: 1px solid var(--border); padding: 12px; border-radius: var(--radius-md); text-align: center;">
            <div style="font-size: 11px; color: var(--text-muted);">Total Berat Cucian</div>
            <div style="font-size: 22px; font-weight: 900; color: var(--text-main); margin-top: 2px;"><?= rtrim(rtrim(number_format($display_kg, 2, ',', '.'), '0'), ',') ?: '0' ?> kg</div>
        </div>
    </div>

    <div class="card-title">Rincian Perolehan Token</div>
    <div style="background: #f8fafc; border: 1px solid var(--border); border-radius: var(--radius-md); padding: 12px; font-size: 13px; line-height: 1.8; margin-bottom: 14px;">
        <div style="display: flex; justify-content: space-between;">
            <span>Coin Cuci (@ <?= format_rupiah($rates['cuci']) ?>):</span>
            <strong><?= $display_wash ?> pcs = <?= format_rupiah($display_wash * $rates['cuci']) ?></strong>
        </div>
        <div style="display: flex; justify-content: space-between;">
            <span>Coin Kering (@ <?= format_rupiah($rates['kering']) ?>):</span>
            <strong><?= $display_dry ?> pcs = <?= format_rupiah($display_dry * $rates['kering']) ?></strong>
        </div>
        <div style="font-size: 11px; color: var(--text-muted); border-top: 1px dashed var(--border); margin-top: 6px; padding-top: 6px;">
            Token di atas sudah mencakup transaksi <strong>Cash maupun QRIS</strong> yang memakai layanan koin.
        </div>
    </div>

    <!-- Rekonsiliasi Kas -->
    <div class="card-title">Rekonsiliasi Kas Operasional</div>
    <div style="background: #f8fafc; border: 1.5px dashed var(--border); border-radius: var(--radius-md); padding: 14px; margin-bottom: 16px;">
        <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 6px;">
            <span>Total Omzet Shift (Cash + QRIS):</span>
            <strong><?= format_rupiah($display_income) ?></strong>
        </div>
        <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 6px;">
            <span>Pendapatan QRIS (Non-Tunai):</span>
            <span><?= format_rupiah($system_qris) ?></span>
        </div>
        <div style="display: flex; justify-content: space-between; font-size: 13px; border-top: 1px solid var(--border); padding-top: 6px;">
            <span>Kas Cash Menurut Sistem:</span>
            <strong style="font-size: 15px; color: var(--primary-dark);"><?= format_rupiah($system_cash) ?></strong>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
        <a href="dropoff-harian.php" class="btn btn-outline">
            Rekap Drop Off (WA)
        </a>
        <button type="button" class="btn btn-primary" style="background: #1e3a8a;" onclick="openModal('modalTutupShift')">
            Tutup Shift
        </button>
    </div>
</div>

<!-- Modal M4: Konfirmasi Tutup Shift -->
<div class="sheet-overlay" id="modalTutupShift">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Tutup Shift</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalTutupShift')">&times;</button>
        </div>
        <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 16px;">
            Akses input transaksi kasir akan dikunci hingga shift berikutnya dimulai. Masukkan jumlah uang cash fisik di laci kasir.
        </p>
        <form action="rekap.php" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="tutup_shift">
            <div class="form-group">
                <label class="form-label">Uang Cash Fisik di Kasir (Rp)</label>
                <input type="number" id="rekapFisikInput" name="total_fisik" class="form-control" min="0" step="100" value="<?= $system_cash ?>" oninput="updateRekapDiff()" required>
                <div style="display:flex; justify-content:space-between; font-size:12px; margin-top:6px;">
                    <span style="color:var(--text-muted);">Target Kas Cash Sistem: <strong><?= format_rupiah($system_cash) ?></strong></span>
                    <strong id="rekapSelisihPreview" style="color:var(--success);">Selisih: Rp 0 (Sesuai)</strong>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Catatan <?= $is_early_close ? '<span style="color:#dc2626;">* (wajib karena tutup sebelum jam selesai)</span>' : '(opsional)' ?></label>
                <input type="text" name="catatan" class="form-control" maxlength="200" placeholder="Contoh: tutup lebih awal, serah terima shift" <?= $is_early_close ? 'required' : '' ?>>
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalTutupShift')">Batal</button>
                <button type="submit" class="btn btn-primary" style="background: #1e3a8a;">Ya, Tutup Shift</button>
            </div>
        </form>
    </div>
</div>

<script>
function updateRekapDiff() {
    const sysCash = <?= (int) $system_cash ?>;
    const fisik = parseInt(document.getElementById('rekapFisikInput').value, 10) || 0;
    const diff = fisik - sysCash;
    const el = document.getElementById('rekapSelisihPreview');
    if (!el) return;
    if (diff === 0) {
        el.style.color = 'var(--success)';
        el.textContent = 'Selisih: Rp 0 (Sesuai)';
    } else if (diff > 0) {
        el.style.color = '#2563eb';
        el.textContent = 'Selisih: +Rp ' + diff.toLocaleString('id-ID') + ' (Lebih)';
    } else {
        el.style.color = '#dc2626';
        el.textContent = 'Selisih: -Rp ' + Math.abs(diff).toLocaleString('id-ID') + ' (Kurang)';
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
