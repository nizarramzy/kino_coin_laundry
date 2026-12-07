<?php
// Muat helper ikon dari includes/icons.php dan baca konfigurasi tab aktif dari halaman pemanggil
require_once __DIR__ . '/icons.php';

$app_role = $app_role ?? 'kasir';
$active_tab = $active_tab ?? 'home';
$show_bottom_nav = $show_bottom_nav ?? true;
?>
    </main>

    <?php if ($show_bottom_nav): ?>
        <!-- Navigasi bawah dinamis sesuai role (kasir/, admin/, atau pelanggan/) -->
        <nav class="bottom-nav">
            <?php if ($app_role === 'kasir'): ?>
                <!-- Menu navigasi kasir mengarah ke halaman di folder kasir/ dan modal keluar -->
                <a href="index.php" class="nav-tab <?= $active_tab === 'home' ? 'active' : '' ?>">
                    <span class="tab-icon"><?= get_icon('home', 20) ?></span>
                    <span>Home</span>
                </a>
                <a href="transaksi.php" class="nav-tab <?= $active_tab === 'transaksi' ? 'active' : '' ?>">
                    <span class="tab-icon"><?= get_icon('transaksi', 20) ?></span>
                    <span>Transaksi</span>
                </a>
                <a href="pelanggan.php" class="nav-tab <?= $active_tab === 'pelanggan' ? 'active' : '' ?>">
                    <span class="tab-icon"><?= get_icon('pelanggan', 20) ?></span>
                    <span>Pelanggan</span>
                </a>
                <a href="rekap.php" class="nav-tab <?= $active_tab === 'rekap' ? 'active' : '' ?>">
                    <span class="tab-icon"><?= get_icon('rekap', 20) ?></span>
                    <span>Rekap</span>
                </a>
                <a href="javascript:void(0)" onclick="openModal('modalLogoutConfirm')" class="nav-tab">
                    <span class="tab-icon"><?= get_icon('keluar', 20) ?></span>
                    <span>Keluar</span>
                </a>

            <?php elseif ($app_role === 'pemilik'): ?>
                <!-- Menu navigasi pemilik mengarah ke halaman manajemen di folder admin/ -->
                <a href="index.php" class="nav-tab <?= $active_tab === 'home' ? 'active' : '' ?>">
                    <span class="tab-icon"><?= get_icon('home', 20) ?></span>
                    <span>Home</span>
                </a>
                <a href="laporan.php" class="nav-tab <?= $active_tab === 'laporan' ? 'active' : '' ?>">
                    <span class="tab-icon"><?= get_icon('laporan', 20) ?></span>
                    <span>Laporan</span>
                </a>
                <a href="master.php" class="nav-tab <?= $active_tab === 'master' ? 'active' : '' ?>">
                    <span class="tab-icon"><?= get_icon('master', 20) ?></span>
                    <span>Master</span>
                </a>
                <a href="users.php" class="nav-tab <?= $active_tab === 'user' ? 'active' : '' ?>">
                    <span class="tab-icon"><?= get_icon('user', 20) ?></span>
                    <span>User</span>
                </a>
                <a href="presensi.php" class="nav-tab <?= $active_tab === 'presensi' ? 'active' : '' ?>">
                    <span class="tab-icon"><?= get_icon('presensi', 20) ?></span>
                    <span>Presensi</span>
                </a>

            <?php elseif ($app_role === 'pelanggan'): ?>
                <!-- Menu navigasi pelanggan: riwayat di pelanggan/, modal QR di qr.js, dan modal keluar -->
                <a href="index.php" class="nav-tab <?= $active_tab === 'riwayat' ? 'active' : '' ?>">
                    <span class="tab-icon"><?= get_icon('home', 20) ?></span>
                    <span>Riwayat</span>
                </a>
                <a href="javascript:void(0)" onclick="handleOpenCustomerQR()" class="nav-tab <?= $active_tab === 'kartu' ? 'active' : '' ?>">
                    <span class="tab-icon"><?= get_icon('qr', 20) ?></span>
                    <span>Kartu QR</span>
                </a>
                <a href="javascript:void(0)" onclick="openModal('modalLogoutConfirm')" class="nav-tab">
                    <span class="tab-icon"><?= get_icon('keluar', 20) ?></span>
                    <span>Keluar</span>
                </a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>

    <!-- Modal konfirmasi keluar: dikontrol assets/js/app.js dan mengarah ke logout.php -->
    <div class="sheet-overlay" id="modalLogoutConfirm">
        <div class="sheet-card">
            <div class="sheet-handle"></div>
            <div class="sheet-header">
                <h3 class="sheet-title">Keluar dari akun?</h3>
                <button type="button" class="sheet-close" onclick="closeModal('modalLogoutConfirm')">&times;</button>
            </div>
            <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 20px;">
                Anda akan kembali ke halaman beranda.
            </p>
            <div style="display: flex; gap: 10px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalLogoutConfirm')">Batal</button>
                <a href="../logout.php" class="btn btn-primary" style="background: #1e3a8a;">Ya, Keluar</a>
            </div>
        </div>
    </div>

</div><!-- Penutup kontainer utama .app-screen -->

<?php
// Muat library QR hanya di halaman yang butuh agar halaman lain lebih ringan
$_current_script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$_load_qr_gen = !empty($need_qr_gen)
    || str_ends_with($_current_script, '/pelanggan/index.php')
    || str_ends_with($_current_script, '/kasir/pelanggan.php');
$_load_qr_scan = !empty($need_qr_scanner)
    || str_ends_with($_current_script, '/kasir/index.php')
    || str_ends_with($_current_script, '/kasir/transaksi-baru.php');
?>
<?php if ($_load_qr_gen): ?>
<script src="../assets/js/vendor/qrcode.min.js"></script>
<?php endif; ?>
<?php if ($_load_qr_scan): ?>
<script src="../assets/js/vendor/html5-qrcode.min.js"></script>
<?php endif; ?>
<!-- Muat skrip klien API, generator/scanner QR bila dibutuhkan, dan logika utama app.js -->
<script src="../assets/js/api.js"></script>
<?php if ($_load_qr_gen || $_load_qr_scan): ?>
<script src="../assets/js/qr.js"></script>
<?php endif; ?>
<script src="../assets/js/app.js"></script>
</body>
</html>
