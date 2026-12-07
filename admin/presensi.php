<?php
// Set konfigurasi tab presensi lalu muat header.php (auth guard + sync_live_database())
$page_title = 'Presensi Kasir - Kino Coin Laundry';
$app_role = 'pemilik';
$active_tab = 'presensi';

require_once __DIR__ . '/../includes/header.php';

// Ambil dan saring log presensi kasir dari $_SESSION['presensi'] berdasarkan parameter GET ?filter=
$filter = $_GET['filter'] ?? 'Hari Ini';
$raw_logs = array_reverse($_SESSION['presensi'] ?? []);

if ($filter === 'Bulan Lalu') {
    $logs = []; // Kosongkan daftar untuk tampilan data kosong Bulan Lalu
} elseif ($filter === 'Hari Ini') {
    $today = date('Y-m-d');
    $today_str = date('d M Y');
    $logs = array_filter($raw_logs, function($p) use ($today, $today_str) {
        return ($p['status'] ?? '') === 'Berjalan' || ($p['filter_date'] ?? '') === $today || ($p['tanggal'] ?? '') === $today_str;
    });
    if (empty($logs) && !empty($raw_logs)) {
        $logs = array_slice($raw_logs, 0, 5);
    }
} else {
    $logs = $raw_logs;
}
?>

<!-- Header halaman presensi dan tombol Export yang memanggil exportPresensiCSV() di app.js -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
    <div>
        <h2 style="font-size: 16px; font-weight: 800;">Presensi Kasir</h2>
        <span style="font-size: 11px; color: var(--text-muted);">Riwayat log jam kerja staf</span>
    </div>
    <button type="button" class="btn btn-outline" style="width: auto; padding: 6px 12px; font-size: 12px;" onclick="exportPresensiCSV()">
        <?= get_icon('export', 14) ?> Export
    </button>
</div>

<!-- Chip filter periode yang mengarahkan ke presensi.php dengan parameter ?filter= -->
<div class="filter-scroll">
    <a href="presensi.php?filter=Hari+Ini" class="chip <?= $filter === 'Hari Ini' ? 'active' : '' ?>">Hari Ini</a>
    <a href="presensi.php?filter=7+Hari" class="chip <?= $filter === '7 Hari' ? 'active' : '' ?>">7 Hari</a>
    <a href="presensi.php?filter=Bulan+Ini" class="chip <?= $filter === 'Bulan Ini' ? 'active' : '' ?>">Bulan Ini</a>
    <a href="presensi.php?filter=Bulan+Lalu" class="chip <?= $filter === 'Bulan Lalu' ? 'active' : '' ?>">Bulan Lalu</a>
</div>

<?php if (empty($logs)): ?>
    <!-- Tampilan kosong jika tidak ada log presensi pada periode terpilih -->
    <div class="card" style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
        <div style="margin-bottom: 8px;"><?= get_icon("clock", 36, "#94a3b8") ?></div>
        <strong style="font-size: 14px; color: var(--text-main);">Tidak ada data presensi di periode ini</strong>
        <p style="font-size: 12px; margin-top: 4px;">Pilih filter lain untuk melihat log absensi kasir.</p>
    </div>
<?php else: ?>
    <!-- Daftar kartu riwayat presensi kasir hasil filter $_SESSION['presensi'] -->
    <?php foreach ($logs as $p): ?>
    <div class="card" style="margin-bottom: 10px; padding: 14px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
            <div>
                <strong style="font-size: 14px; color: var(--text-main);"><?= htmlspecialchars($p['kasir']) ?></strong>
                <span style="font-size: 11px; color: var(--text-muted); margin-left: 6px;">— <?= htmlspecialchars($p['shift']) ?></span>
            </div>
            <span class="badge <?= $p['status'] === 'Berjalan' ? 'badge-proses' : 'badge-lunas' ?>">
                <?= $p['status'] ?>
            </span>
        </div>
        <div style="font-size: 12px; color: var(--text-muted); display: flex; justify-content: space-between; border-top: 1px dashed var(--border); padding-top: 8px; margin-top: 4px;">
            <span>Tanggal: <strong><?= $p['tanggal'] ?></strong></span>
            <span>Masuk: <strong><?= $p['jam_masuk'] ?></strong> | Keluar: <strong><?= $p['jam_keluar'] ?? '—' ?></strong></span>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
