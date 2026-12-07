<?php
// Mulai sesi PHP serta muat helper data dan ikon dari includes/data.php dan includes/icons.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/data.php';
require_once __DIR__ . '/includes/icons.php';

// Siapkan teks deskripsi dan daftar kartu fitur utama untuk tampilan HP & desktop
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
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/landing.css">
</head>
<body>

<div class="app-screen landing-screen" id="lpRoot">

    <!-- Toast Notification Container (dikelola otomatis oleh app.js & hilang dalam 3 detik) -->
    <div class="toast-container" id="toastContainer"></div>

    <!-- Tampilan versi mobile: tombol staf, logo, fitur layanan, dan CTA pelanggan -->
    <div class="lp-mobile">
        <div>
            <!-- Tautan login staf di pojok kanan atas menuju login-kasir.php dan login-pemilik.php -->
            <div class="landing-top-nav">
                <a href="login-kasir.php" class="btn-role-tag">Kasir</a>
                <a href="login-pemilik.php" class="btn-role-tag">Pemilik</a>
            </div>

            <!-- Logo, judul utama, dan deskripsi singkat Kino Coin Laundry -->
            <img src="assets/img/logo-kino-white.png" alt="Kino Coin Laundry"
                 style="width: 160px; max-width: 55%; height: auto; display: block; margin-bottom: 14px; filter: drop-shadow(0 8px 18px rgba(0,0,0,0.22));">
            <h1 style="font-size: 28px; font-weight: 900; line-height: 1.2; margin-bottom: 8px;">Kino Coin Laundry</h1>
            <p style="font-size: 14px; opacity: 0.9; line-height: 1.6; margin-bottom: 24px;">
                <?= htmlspecialchars($landing_desc) ?>
            </p>

            <!-- Daftar 3 kartu fitur utama memakai ikon SVG dari includes/icons.php -->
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

        <!-- Tombol aksi pelanggan menuju pelanggan/login.php dan pelanggan/daftar.php -->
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

    <!-- Tampilan versi desktop: navbar, hero, jam operasional live, dan grid fitur -->
    <div class="lp-desktop">
        <div class="lp-shell">
            <!-- Navbar desktop menuju index.php, login-kasir.php, dan login-pemilik.php -->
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

            <!-- Hero desktop dengan tombol ke pelanggan/login.php, pelanggan/daftar.php, dan panel status jam dari landing.js -->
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

            <!-- Grid kartu fitur utama untuk layar desktop -->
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

<!-- Muat assets/js/app.js untuk toast dan assets/js/landing.js untuk jam serta info shift live -->
<script src="assets/js/app.js"></script>
<script defer src="assets/js/landing.js"></script>
</body>
</html>
