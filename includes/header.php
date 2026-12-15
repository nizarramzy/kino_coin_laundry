<?php
// File pembuka layout bersama untuk halaman kasir, pemilik, dan pelanggan.
// Memulai sesi PHP jika belum aktif lalu memuat helper data di includes/data.php
// dan helper ikon SVG di includes/icons.php sebelum merender elemen HTML.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/data.php';
require_once __DIR__ . '/icons.php';

// Tetapkan nilai bawaan konfigurasi tampilan halaman agar tidak error bila
// halaman pemanggil (folder kasir/, admin/, atau pelanggan/) tidak mengisinya.
// Nilai $app_role dan $active_tab dipakai di header ini serta diteruskan ke footer.php.
$page_title = $page_title ?? 'Kino Coin Laundry';
$app_role = $app_role ?? 'kasir';
$active_tab = $active_tab ?? 'home';
$show_app_header = $show_app_header ?? true;
$show_bottom_nav = $show_bottom_nav ?? true;
$page_class = $page_class ?? '';

// Verifikasi login dan hak akses role lewat check_auth_guard() di includes/data.php,
// lalu tarik data terbaru dari controller backend ke $_SESSION lewat sync_live_database().
// Khusus kasir, ambil juga jadwal shift aktif saat ini untuk badge di header atas.
check_auth_guard($app_role);

sync_live_database();

$user_name = $_SESSION['username'] ?? '';
$user_avatar = strtoupper(substr($user_name, 0, 1));

// Ambil shift aktif kasir dari get_active_kasir_shift() di includes/data.php
// untuk menampilkan label dan jam shift yang sedang berjalan di header kasir.
$active_shift = ($app_role === 'kasir') ? get_active_kasir_shift($user_name) : null;
$shift_name_badge = $active_shift['nama'] ?? 'Shift Siang';
$shift_time_label = $active_shift['jam_tampil'] ?? '14:00 — 20:00';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?></title>
    <link rel="icon" type="image/png" href="../assets/img/favicon.png">
    <link rel="apple-touch-icon" href="../assets/img/favicon.png">
    <!-- Muat stylesheet utama dari assets/css/style.css untuk seluruh komponen UI -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <!-- Suntikkan snapshot data sesi (__LIVE_*) dan token __CSRF_TOKEN ke window browser.
         Data members & presensi dikosongkan untuk pelanggan demi privasi, lalu hasilnya
         dibaca oleh assets/js/api.js, app.js, dan qr.js di halaman tujuan. -->
    <script>
        window.__LIVE_SERVICES = <?= json_encode($_SESSION['services'] ?? []) ?>;
        window.__LIVE_MEMBERS = <?= json_encode($app_role === 'pelanggan' ? [] : ($_SESSION['members'] ?? [])) ?>;
        window.__LIVE_TRANSACTIONS = <?= json_encode($_SESSION['transactions'] ?? []) ?>;
        window.__LIVE_PRESENSI = <?= json_encode($app_role === 'pelanggan' ? [] : ($_SESSION['presensi'] ?? [])) ?>;
        window.__CSRF_TOKEN = "<?= htmlspecialchars($_SESSION['csrf'] ?? '') ?>";
    </script>
</head>
<body>

<div class="app-screen <?= htmlspecialchars($page_class) ?>">

    <!-- Wadah kosong notifikasi toast melayang di bagian atas layar.
         Elemen #toastContainer ini diisi dan dianimasikan secara dinamis oleh
         fungsi showToast() dan initUrlToasts() di assets/js/app.js. -->
    <div class="toast-container" id="toastContainer"></div>

    <?php if ($show_app_header): ?>
        <?php if ($app_role === 'kasir'): ?>
            <!-- Header khusus kasir untuk seluruh halaman di folder kasir/:
                 menampilkan sapaan waktu lokal (salam_waktu() di includes/data.php),
                 nama kasir, serta badge shift aktif dan tanggal hari ini. -->
            <header class="header-staff">
                <div class="header-top">
                    <div class="header-title-box">
                        <h1><?= salam_waktu() ?>,<br><?= htmlspecialchars($user_name) ?></h1>
                        <p>
                            <span class="badge badge-token" style="background: rgba(255,255,255,0.2); color: white; border: none;"><?= htmlspecialchars($shift_name_badge) ?></span>
                            <span>• <?= htmlspecialchars($shift_time_label) ?> • <?= date('d M Y') ?></span>
                        </p>
                    </div>
                    <div class="header-avatar"><?= $user_avatar ?></div>
                </div>
            </header>

        <?php elseif ($app_role === 'pemilik'): ?>
            <!-- Header khusus pemilik untuk seluruh halaman di folder admin/:
                 menampilkan sapaan dan tombol ikon keluar yang memicu openModal('modalLogoutConfirm')
                 di assets/js/app.js untuk membuka modal konfirmasi di includes/footer.php. -->
            <header class="header-owner">
                <div class="header-top">
                    <div class="header-title-box">
                        <h1><?= salam_waktu() ?>, Pemilik</h1>
                        <p style="color: #94a3b8;">Dashboard Monitoring Bisnis</p>
                    </div>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <a href="javascript:void(0)" onclick="openModal('modalLogoutConfirm')" title="Keluar" style="color: rgba(255,255,255,0.7); display: flex; align-items: center;">
                            <?= get_icon('keluar', 20, '#ffffff') ?>
                        </a>
                        <div class="header-avatar blue-avatar">A</div>
                    </div>
                </div>
            </header>

        <?php elseif ($app_role === 'pelanggan'): ?>
            <!-- Header khusus pelanggan untuk halaman di folder pelanggan/:
                 menampilkan sapaan waktu lokal (salam_waktu() di includes/data.php),
                 nama pelanggan yang login, dan info jam operasional 24 jam. -->
            <header class="header-customer">
                <div class="header-top">
                    <div class="header-title-box">
                        <h1><?= salam_waktu() ?>,<br><?= htmlspecialchars($user_name) ?></h1>
                        <p>
                            <span style="background: rgba(255,255,255,0.25); padding: 2px 8px; border-radius: 12px; font-weight: 700;">Kino Coin Laundry</span>
                            <span>• Buka 24 Jam</span>
                        </p>
                    </div>
                    <div class="header-avatar" style="background: #1e3a8a;"><?= $user_avatar ?></div>
                </div>
            </header>
        <?php endif; ?>
    <?php endif; ?>

    <main class="content-area">
