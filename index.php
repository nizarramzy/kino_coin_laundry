<?php
// Halaman beranda utama (landing page) aplikasi Kino Coin Laundry untuk pelanggan dan staf.
// Memulai sesi PHP jika belum aktif lalu memuat includes/data.php (helper API & data) serta includes/icons.php (ikon SVG).
// Menyediakan pintu masuk ke login-kasir.php, login-pemilik.php, pelanggan/login.php, dan pelanggan/daftar.php.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/data.php';
require_once __DIR__ . '/includes/icons.php';

// Menyiapkan deskripsi singkat dan daftar 3 kartu fitur utama yang dipakai ulang pada tampilan mobile maupun desktop.
// Ikon masing-masing fitur dirender di HTML menggunakan helper get_icon() dari includes/icons.php.
$landing_desc = 'Sistem manajemen operasional laundry modern berbasis koin. Kelola transaksi, pantau bisnis, dan cek riwayat cucian dalam satu aplikasi.';
$landing_features = [
    [
        'icon'  => 'coin',
        'title' => 'Token Cuci & Kering',
        'desc'  => 'Pembayaran khusus layanan Self Service',
    ],
    [
        'icon'  => 'rekap',
        'title' => 'Rekap Otomatis',
        'desc'  => 'Laporan shift, kasir, dan berat tercatat rapi',
    ],
    [
        'icon'  => 'qr',
        'title' => 'Scan Kartu Member',
        'desc'  => 'Input kilat dengan QR code pelanggan',
    ],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kino Coin Laundry - Landing Page</title>
    <link rel="icon" type="image/png" href="assets/img/favicon.png">
    <link rel="apple-touch-icon" href="assets/img/favicon.png">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/landing.css">
</head>
<body>

<div class="app-screen landing-screen" id="lpRoot">

    <!-- Wadah notifikasi toast (#toastContainer) yang dikelola oleh fungsi showToast() di assets/js/app.js.
         Akan menampilkan pesan status secara otomatis, misalnya saat pengguna diarahkan dari logout.php (?logout=1). -->
    <div class="toast-container" id="toastContainer"></div>

    <!-- Bagian tampilan khusus layar mobile (.lp-mobile): menampilkan tombol portal staf, identitas brand, daftar fitur, dan tombol pelanggan.
         Tata letak responsifnya diatur oleh assets/css/landing.css agar tersembunyi otomatis pada layar desktop. -->
    <div class="lp-mobile">
        <div>
            <!-- Navigasi staf di pojok kanan atas untuk masuk ke portal internal toko.
                 Mengarah ke login-kasir.php (role kasir) dan login-pemilik.php (role pemilik). -->
            <div class="landing-top-nav">
                <a href="login-kasir.php" class="btn-role-tag">Kasir</a>
                <a href="login-pemilik.php" class="btn-role-tag">Pemilik</a>
            </div>

            <!-- Menampilkan logo, judul aplikasi, serta teks pengantar dari variabel PHP $landing_desc.
                 Fungsi htmlspecialchars() dipakai untuk mencegah karakter khusus HTML merusak tampilan halaman. -->
            <img src="assets/img/logo-kino-white.png" alt="Kino Coin Laundry"
                 style="width: 160px; max-width: 55%; height: auto; display: block; margin-bottom: 14px; filter: drop-shadow(0 8px 18px rgba(0,0,0,0.22));">
            <h1 style="font-size: 28px; font-weight: 900; line-height: 1.2; margin-bottom: 8px;">Kino Coin Laundry</h1>
            <p style="font-size: 14px; opacity: 0.9; line-height: 1.6; margin-bottom: 24px;">
                <?= htmlspecialchars($landing_desc) ?>
            </p>

            <!-- Perulangan daftar 3 fitur unggulan dari array $landing_features yang disiapkan di blok PHP atas.
                 Setiap ikon dirender sebagai SVG inline lewat get_icon() di includes/icons.php. -->
            <?php foreach ($landing_features as $feat): ?>
            <div class="feature-card-landing">
                <div class="icon-circle-landing">
                    <?= get_icon($feat['icon'], 22, '#ffffff') ?>
                </div>
                <div>
                    <strong style="font-size: 14px; display: block; margin-bottom: 2px;"><?= htmlspecialchars($feat['title']) ?></strong>
                    <span style="font-size: 12px; opacity: 0.82;"><?= htmlspecialchars($feat['desc']) ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Tombol aksi utama (CTA) bagi pelanggan untuk masuk ke akun atau mendaftar member baru.
             Mengarahkan ke pelanggan/login.php untuk login atau pelanggan/daftar.php untuk registrasi baru. -->
        <div style="margin-top: 24px;">
            <a href="pelanggan/login.php" class="btn btn-orange" style="margin-bottom: 10px; font-size: 15px; padding: 14px;">
                Masuk Pelanggan
            </a>
            <a href="pelanggan/daftar.php" class="btn" style="background: rgba(255,255,255,0.15); border: 1.5px solid rgba(255,255,255,0.4); color: white; margin-bottom: 18px; padding: 14px;">
                Daftar Pelanggan Baru
            </a>

            <div style="font-size: 11px; opacity: 0.75; line-height: 1.6; text-align: center;">
                Staff? Masuk lewat <strong>Kasir</strong> / <strong>Pemilik</strong> di pojok kanan atas.<br>
                &copy; 2026 Kino Coin Laundry
            </div>
        </div>
    </div>

    <!-- Bagian tampilan khusus layar desktop (.lp-desktop): terdiri dari navbar atas, hero dua kolom, kartu jam live, dan grid fitur.
         Interaksi jam real-time, info shift berjalan, dan efek sorot kursor ditangani oleh assets/js/landing.js. -->
    <div class="lp-desktop">
        <div class="lp-shell">
            <!-- Bilah navigasi atas desktop (.lp-nav) berisi logo beranda serta tautan portal staf.
                 Menghubungkan pengguna kembali ke index.php atau menuju halaman login-kasir.php dan login-pemilik.php. -->
            <header class="lp-nav">
                <a href="index.php" class="lp-brand">
                    <span class="lp-brand-mark"><img src="assets/img/logo-kino-white.png" alt="Kino Coin Laundry"></span>
                    <span class="lp-brand-name">Kino Coin Laundry</span>
                </a>
                <nav class="lp-nav-actions">
                    <a href="login-kasir.php" class="lp-nav-link">Kasir</a>
                    <a href="login-pemilik.php" class="lp-nav-link">Pemilik</a>
                </nav>
            </header>

            <!-- Area hero desktop: kolom kiri berisi ajakan masuk/daftar pelanggan menuju pelanggan/login.php dan pelanggan/daftar.php.
                 Kolom kanan menampilkan kartu status operasional (#lpCard, #lpClock, #lpDate, #lpShift) yang diperbarui oleh assets/js/landing.js. -->
            <main class="lp-hero">
                <div>
                    <img src="assets/img/logo-kino-white.png" alt="Kino Coin Laundry" class="lp-logo-hero">
                    <h1 class="lp-title">Kino Coin Laundry</h1>
                    <p class="lp-lead"><?= htmlspecialchars($landing_desc) ?></p>
                    <div class="lp-cta-row">
                        <a href="pelanggan/login.php" class="lp-btn-primary">Masuk Pelanggan</a>
                        <a href="pelanggan/daftar.php" class="lp-btn-secondary">Daftar Pelanggan Baru</a>
                    </div>
                    <div class="lp-meta">
                        <div class="lp-meta-item">
                            <strong>24 Jam</strong>
                            <span>Operasional 4 shift</span>
                        </div>
                        <div class="lp-meta-item">
                            <strong>Self &amp; Drop Off</strong>
                            <span>Koin atau per kg</span>
                        </div>
                        <div class="lp-meta-item">
                            <strong>Kartu QR</strong>
                            <span>Scan otomatis di kasir</span>
                        </div>
                    </div>
                </div>

                <div class="lp-visual">
                    <div class="lp-card" id="lpCard">
                        <div class="lp-card-head">
                            <span class="lp-card-label">Status operasional</span>
                            <span class="lp-live"><span class="lp-live-dot"></span>Live</span>
                        </div>
                        <div class="lp-clock" id="lpClock">--:--</div>
                        <div class="lp-clock-sub" id="lpDate">Memuat waktu lokal</div>
                        <div class="lp-shift-pill" id="lpShift">
                            <?= get_icon('clock', 14, '#ffffff') ?>
                            <span>Menentukan shift</span>
                        </div>
                        <div class="lp-rows">
                            <div class="lp-row"><span>Layanan self service</span><strong>Cuci &middot; Kering &middot; Extra</strong></div>
                            <div class="lp-row"><span>Drop off &amp; lipat</span><strong>Dihitung per kg</strong></div>
                            <div class="lp-row"><span>Rekap shift</span><strong>Otomatis per kasir</strong></div>
                        </div>
                    </div>
                </div>
            </main>

            <!-- Grid fitur layanan (.lp-features) yang me-render ulang $landing_features dalam format 3 kolom desktop.
                 Ikon SVG diambil dari includes/icons.php dan gayanya mengikuti assets/css/landing.css. -->
            <section class="lp-features">
                <div class="lp-feature-grid">
                    <?php foreach ($landing_features as $feat): ?>
                    <article class="lp-feature">
                        <div class="lp-feature-icon"><?= get_icon($feat['icon'], 22, '#ffffff') ?></div>
                        <div>
                            <h3><?= htmlspecialchars($feat['title']) ?></h3>
                            <p><?= htmlspecialchars($feat['desc']) ?></p>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <footer class="lp-footer">
                <span>Staff? Masuk lewat <strong>Kasir</strong> / <strong>Pemilik</strong> di pojok kanan atas.</span>
                <span>&copy; 2026 Kino Coin Laundry</span>
            </footer>
        </div>
    </div>

</div>

<!-- Memuat assets/js/app.js untuk menampilkan toast notifikasi (?logout=1) dan fungsi utilitas global.
     Memuat assets/js/landing.js dengan atribut defer untuk menjalankan jam real-time, status shift, serta efek kartu di #lpRoot. -->
<script src="assets/js/app.js"></script>
<script defer src="assets/js/landing.js"></script>
</body>
</html>
