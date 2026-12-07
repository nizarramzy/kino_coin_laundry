<?php
// Halaman Presensi Kasir untuk pemilik memantau riwayat jam masuk dan jam keluar setiap shift kasir.
// Mengatur konfigurasi tab aktif 'presensi' lalu memuat includes/header.php yang menjalankan
// check_auth_guard('pemilik') serta sync_live_database() untuk mengisi log absensi terbaru.
$page_title = 'Presensi Kasir - Kino Coin Laundry';
$app_role = 'pemilik';
$active_tab = 'presensi';

require_once __DIR__ . '/../includes/header.php';

// Mengambil log presensi dari $_SESSION['presensi'] (diisi sync_live_database() lewat DashboardRekapController.php
// endpoint rekap/shift) dan membalik urutannya agar terbaru di atas. Data lalu disaring sesuai ?filter=;
// khusus 'Hari Ini', jika belum ada absensi hari ini maka ditampilkan 5 riwayat terakhir sebagai acuan.
$filter = $_GET['filter'] ?? 'Hari Ini';
$raw_logs = array_reverse($_SESSION['presensi'] ?? []);

if ($filter === 'Bulan Lalu') {
    $logs = []; // Sengaja dikosongkan untuk menampilkan kondisi empty state periode Bulan Lalu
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

<!-- Header halaman Presensi Kasir dan tombol Export CSV di kanan atas.
     Saat diklik, tombol memanggil exportPresensiCSV() di assets/js/app.js yang mengambil data dari
     window.__LIVE_PRESENSI (disuntikkan oleh includes/header.php) lalu mengunduhnya via downloadCSV(). -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
    <div>
        <h2 style="font-size: 16px; font-weight: 800;">Presensi Kasir</h2>
        <span style="font-size: 11px; color: var(--text-muted);">Riwayat log jam kerja staf</span>
    </div>
    <button type="button" class="btn btn-outline" style="width: auto; padding: 6px 12px; font-size: 12px;" onclick="exportPresensiCSV()">
        <?= get_icon('export', 14) ?> Export
    </button>
</div>

<!-- Baris chip filter periode untuk menyaring log presensi berdasarkan rentang waktu.
     Setiap tautan memuat ulang presensi.php dengan parameter ?filter= dan menandai chip yang cocok
     dengan class 'active' agar pemilik tahu filter mana yang sedang aktif. -->
<div class="filter-scroll">
    <a href="presensi.php?filter=Hari+Ini" class="chip <?= $filter === 'Hari Ini' ? 'active' : '' ?>">Hari Ini</a>
    <a href="presensi.php?filter=7+Hari" class="chip <?= $filter === '7 Hari' ? 'active' : '' ?>">7 Hari</a>
    <a href="presensi.php?filter=Bulan+Ini" class="chip <?= $filter === 'Bulan Ini' ? 'active' : '' ?>">Bulan Ini</a>
    <a href="presensi.php?filter=Bulan+Lalu" class="chip <?= $filter === 'Bulan Lalu' ? 'active' : '' ?>">Bulan Lalu</a>
</div>

<?php if (empty($logs)): ?>
    <!-- Tampilan kosong (empty state) bila $logs tidak memiliki catatan presensi pada periode terpilih -->
    <div class="card" style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
        <div style="margin-bottom: 8px;"><?= get_icon("clock", 36, "#94a3b8") ?></div>
        <strong style="font-size: 14px; color: var(--text-main);">Tidak ada data presensi di periode ini</strong>
        <p style="font-size: 12px; margin-top: 4px;">Pilih filter lain untuk melihat log absensi kasir.</p>
    </div>
<?php else: ?>
    <!-- Daftar kartu riwayat presensi hasil penyaringan $_SESSION['presensi']: menampilkan nama kasir,
         shift, badge status ('Berjalan' atau 'Selesai'), tanggal, jam masuk, dan jam keluar. -->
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

<!-- Memuat includes/footer.php untuk menutup halaman, menampilkan navigasi bawah pemilik,
     menyertakan modal konfirmasi keluar, dan memuat skrip global assets/js/app.js -->
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
