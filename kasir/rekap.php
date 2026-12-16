<?php
/*
 * Halaman Rekapitulasi Operasional & Tutup Shift (kasir/rekap.php).
 * Menampilkan volume cucian shift berjalan, rincian perolehan token, rekonsiliasi kas, serta form penutupan shift kasir.
 * Memuat includes/data.php lalu menjalankan check_auth_guard('kasir') untuk membatasi akses khusus role kasir.
 */
require_once __DIR__ . '/../includes/data.php';
check_auth_guard('kasir');

$current_kasir = $_SESSION['username'] ?? '';

// Shift guard: pastikan kasir memiliki shift aktif di tabel shift_operasional lewat db_active_shift() (ShiftOperasionalController.php).
// Jika belum presensi atau sudah tutup shift hari ini (db_kasir_closed_today()), alihkan ke kasir/index.php dengan parameter ?toast=.
$active_shift_row = db_active_shift($current_kasir);
if ($active_shift_row === null) {
    $_SESSION['kasir_checked_in'] = false;
    $alasan = db_kasir_closed_today($current_kasir) ? 'shift_closed' : 'need_checkin';
    header('Location: index.php?toast=' . $alasan);
    exit;
}

// Hitung metrik rekap shift dari $_SESSION['transactions'] (hasil sinkronisasi TransaksiController.php -> tabel transaksi & detail_transaksi).
// Mengakumulasi uang masuk, jumlah transaksi, Coin Cuci, Coin Kering, dan estimasi total berat (qty_num * 7,5 kg).
$current_tx_list = $_SESSION['transactions'] ?? [];
$display_income = 0;
$display_tx = count($current_tx_list);
$display_wash = 0;
$display_dry = 0;
$display_kg = 0;

foreach ($current_tx_list as $t) {
    $display_income += ($t['total_bayar'] ?? $t['total_biaya'] ?? 0);
    $display_wash += ($t['koin_cuci'] ?? 0);
    $display_dry += ($t['koin_kering'] ?? 0);
    $display_kg += isset($t['berat_kg']) ? (float) $t['berat_kg'] : (floatval($t['qty_num'] ?? 1) * 7.5);
}
$display_kg = round($display_kg, 2);

// Ambil detail jadwal shift kasir lewat get_active_kasir_shift(), lalu tangani form POST penutupan shift sebelum output HTML.
// Memanggil db_close_shift() -> ShiftOperasionalController.php untuk mengakhiri shift di tabel shift_operasional & jadwal_shift dengan total kas fisik dan catatan.
$kasir_shift = get_active_kasir_shift($current_kasir);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tutup_shift') {
    $fisik = isset($_POST['total_fisik']) && $_POST['total_fisik'] !== ''
        ? max(0, (int) $_POST['total_fisik'])
        : $display_income;
    $catatan = trim((string) ($_POST['catatan'] ?? ''));
    $closed = db_close_shift($current_kasir, $fisik, 0, $catatan);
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

// Tetapkan metadata halaman dan muat kerangka layout atas dari includes/header.php.
// includes/header.php juga menyertakan navigasi dan memuat ulang sinkronisasi sesi.
$page_title = 'Rekapitulasi Operasional - Kino Coin Laundry';
$app_role = 'kasir';
$active_tab = 'rekap';

require_once __DIR__ . '/../includes/header.php';
?>

<!--
  Banner alert error jika proses penutupan shift melalui db_close_shift() gagal
  (misalnya saat tutup lebih awal tanpa mengisi catatan alasan).
-->
<?php if (!empty($_SESSION['close_error'])): ?>
<div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
    <?= htmlspecialchars($_SESSION['close_error']) ?>
</div>
<?php unset($_SESSION['close_error']); endif; ?>

<div style="margin-bottom: 14px;">
    <h2 style="font-size: 17px; font-weight: 800;">Rekapitulasi Operasional</h2>
    <span style="font-size: 12px; color: var(--text-muted);"><?= htmlspecialchars($kasir_shift['nama']) ?> • <?= htmlspecialchars($kasir_shift['jam_tampil']) ?> • <?= date('d M Y') ?></span>
</div>

<!--
  Kartu ringkasan volume cucian dan rincian perolehan token shift berjalan:
  menampilkan total transaksi, berat cucian (kg), serta konversi rupiah Coin Cuci (Rp7.000) dan Coin Kering (Rp10.000).
-->
<div class="card">
    <div class="card-title">Volume Cucian Shift</div>
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 14px;">
        <div style="background: #f8fafc; border: 1px solid var(--border); padding: 12px; border-radius: var(--radius-md); text-align: center;">
            <div style="font-size: 11px; color: var(--text-muted);">Total Transaksi</div>
            <div style="font-size: 22px; font-weight: 900; color: var(--text-main); margin-top: 2px;"><?= $display_tx ?></div>
        </div>
        <div style="background: #f8fafc; border: 1px solid var(--border); padding: 12px; border-radius: var(--radius-md); text-align: center;">
            <div style="font-size: 11px; color: var(--text-muted);">Total Berat Cuci</div>
            <div style="font-size: 22px; font-weight: 900; color: var(--text-main); margin-top: 2px;"><?= $display_kg ?> kg</div>
        </div>
    </div>

    <div class="card-title">Rincian Perolehan Token</div>
    <div style="background: #f8fafc; border: 1px solid var(--border); border-radius: var(--radius-md); padding: 12px; font-size: 13px; line-height: 1.8; margin-bottom: 14px;">
        <div style="display: flex; justify-content: space-between;">
            <span>Coin Cuci (7k):</span>
            <strong><?= $display_wash ?> pcs = <?= format_rupiah($display_wash * 7000) ?></strong>
        </div>
        <div style="display: flex; justify-content: space-between;">
            <span>Coin Kering (10k):</span>
            <strong><?= $display_dry ?> pcs = <?= format_rupiah($display_dry * 10000) ?></strong>
        </div>
    </div>

    <!--
      Blok rekonsiliasi kas operasional sebelum tutup shift: membandingkan total pemasukan tercatat di sistem ($display_income)
      dengan target kas fisik serta menyediakan tombol "Tutup Shift" untuk membuka #modalTutupShift via openModal() di assets/js/app.js.
    -->
    <div class="card-title">Rekonsiliasi Kas Operasional</div>
    <div style="background: #f8fafc; border: 1.5px dashed var(--border); border-radius: var(--radius-md); padding: 14px; margin-bottom: 16px;">
        <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 6px;">
            <span>Total Sistem (Shift Ini):</span>
            <strong style="font-size: 15px; color: var(--primary-dark);"><?= format_rupiah($display_income) ?></strong>
        </div>
        <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 6px;">
            <span>Total Fisik Kas:</span>
            <strong id="rekapFisikDisplay" style="font-size: 14px; color: var(--text-muted);">Diisi saat tutup shift</strong>
        </div>
        <div style="display: flex; justify-content: space-between; font-size: 13px; border-top: 1px solid var(--border); padding-top: 6px;">
            <span>Selisih:</span>
            <strong id="rekapSelisihDisplay" style="color: var(--text-muted);">Menunggu hitung fisik</strong>
        </div>
    </div>

    <button type="button" class="btn btn-primary" style="background: #1e3a8a;" onclick="openModal('modalTutupShift')">
        Tutup Shift
    </button>
</div>

<!--
  Modal #modalTutupShift: form konfirmasi akhir shift kasir dengan input uang fisik di laci kasir (total_fisik)
  dan catatan opsional/wajib saat tutup lebih awal; mengirim POST action=tutup_shift ke rekap.php -> db_close_shift().
-->
<div class="sheet-overlay" id="modalTutupShift">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Tutup Shift</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalTutupShift')">&times;</button>
        </div>
        <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 20px;">
            Akses input transaksi kasir akan dikunci hingga shift berikutnya dimulai. Konfirmasi penutupan <?= htmlspecialchars($kasir_shift['nama']) ?>?
        </p>
        <form action="rekap.php" method="POST">
            <input type="hidden" name="action" value="tutup_shift">
            <div class="form-group">
                <label class="form-label">Uang Fisik di Kasir (Rp)</label>
                <input type="number" id="inputTotalFisik" name="total_fisik" class="form-control" min="0" step="1" value="<?= (int) $display_income ?>" oninput="updateSelisihPreview()" required>
                <!-- Preview selisih real-time antara uang fisik yang dihitung kasir dan total cash tercatat di sistem -->
                <div id="selisihPreviewBox" style="margin-top: 8px; padding: 9px 12px; border-radius: 8px; font-size: 12px; font-weight: 700; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0;">
                    Selisih: Rp 0 (Sesuai dengan sistem)
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Catatan (wajib jika tutup lebih awal / disarankan jika ada selisih)</label>
                <input type="text" name="catatan" class="form-control" maxlength="200" placeholder="Contoh: tutup lebih awal, kurang kembalian, mesin rusak">
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalTutupShift')">Batal</button>
                <button type="submit" class="btn btn-primary" style="background: #1e3a8a;">Ya, Tutup Shift</button>
            </div>
        </form>
    </div>
</div>

<script>
// Menghitung dan menampilkan selisih kas secara real-time saat kasir memasukkan nominal uang fisik di modal #modalTutupShift.
// Membandingkan nilai #inputTotalFisik terhadap total sistem shift berjalan agar kasir langsung tahu jika kurang atau lebih.
function updateSelisihPreview() {
    var sistem = <?= (int) $display_income ?>;
    var input = document.getElementById('inputTotalFisik');
    var box = document.getElementById('selisihPreviewBox');
    var fisikDisp = document.getElementById('rekapFisikDisplay');
    var selisihDisp = document.getElementById('rekapSelisihDisplay');
    if (!input || !box) return;

    var fisik = parseInt(input.value, 10);
    if (isNaN(fisik) || fisik < 0) fisik = 0;
    var diff = fisik - sistem;
    var absText = 'Rp ' + Math.abs(diff).toLocaleString('id-ID');

    if (fisikDisp) {
        fisikDisp.textContent = 'Rp ' + fisik.toLocaleString('id-ID');
        fisikDisp.style.color = diff === 0 ? 'var(--success)' : (diff < 0 ? 'var(--danger)' : 'var(--warning)');
    }

    if (diff === 0) {
        box.style.background = '#dcfce7';
        box.style.color = '#166534';
        box.style.borderColor = '#bbf7d0';
        box.textContent = 'Selisih: Rp 0 (Sesuai dengan sistem)';
        if (selisihDisp) {
            selisihDisp.textContent = 'Rp 0 (Sesuai)';
            selisihDisp.style.color = 'var(--success)';
        }
    } else if (diff < 0) {
        box.style.background = '#fee2e2';
        box.style.color = '#b91c1c';
        box.style.borderColor = '#fecaca';
        box.textContent = 'Selisih: -' + absText + ' (Kurang dari sistem — harap isi alasan di catatan)';
        if (selisihDisp) {
            selisihDisp.textContent = '-' + absText + ' (Kurang)';
            selisihDisp.style.color = 'var(--danger)';
        }
    } else {
        box.style.background = '#fef3c7';
        box.style.color = '#92400e';
        box.style.borderColor = '#fde68a';
        box.textContent = 'Selisih: +' + absText + ' (Lebih dari sistem — harap isi alasan di catatan)';
        if (selisihDisp) {
            selisihDisp.textContent = '+' + absText + ' (Lebih)';
            selisihDisp.style.color = 'var(--warning)';
        }
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
