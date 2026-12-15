<?php
// Halaman portal masuk khusus staf kasir Kino Coin Laundry.
// Memulai sesi PHP jika belum aktif dan memuat helper komunikasi API (api_call, api_ok, api_error_message) dari includes/data.php.
// Alur sukses akan menyimpan sesi kasir lalu mengarahkan pengguna ke kasir/index.php.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/data.php';

// Menangani pengiriman form login kasir (method POST), memvalidasi input, dan memverifikasi akun ke backend.
// Mengirim username dan password via api_call('auth', 'login', 'POST') -> AuthController.php -> tabel pengguna.
// Memastikan role akun adalah 'kasir', menyimpan sesi & token CSRF, cek shift aktif ke ShiftOperasionalController.php, lalu redirect ke kasir/index.php.
$login_error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $login_error = 'Username dan password wajib diisi.';
    } else {
        $response = api_call('auth', 'login', 'POST', [], [
            'username' => $username,
            'password' => $password,
        ]);

        if (!api_ok($response)) {
            $login_error = $response['status'] === 401
                ? 'Username atau password salah.'
                : api_error_message($response);
        } else {
            $account = $response['data']['user'] ?? [];
            $role = strtolower((string) ($account['role'] ?? ''));

            if ($role !== 'kasir') {
                unset($_SESSION['user_id'], $_SESSION['customer_id'], $_SESSION['role'], $_SESSION['username']);
                $login_error = 'Akun ini bukan kasir. Gunakan portal yang sesuai.';
            } else {
                $_SESSION['user_id'] = (int) ($account['id'] ?? 0);
                $_SESSION['username'] = (string) ($account['nama'] ?? '');
                $_SESSION['role'] = 'kasir';
                $_SESSION['csrf'] = (string) ($response['data']['csrf_token'] ?? bin2hex(random_bytes(32)));

                if ('kasir' === 'kasir') {
                    $active = api_call('shift-operasional', 'current', 'GET');
                    $_SESSION['kasir_checked_in'] = api_ok($active) && !empty($active['data']['data']);
                }

                header('Location: kasir/index.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Kasir - Kino Coin Laundry</title>
    <link rel="icon" type="image/png" href="assets/img/favicon.png">
    <link rel="apple-touch-icon" href="assets/img/favicon.png">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>

<div class="login-page-wrapper">
    <div class="login-card-box">
        <!-- Header visual portal kasir bertema warna kasir (diatur di assets/css/auth.css) dengan logo toko.
             Membantu membedakan halaman login kasir dari portal pemilik dan portal pelanggan. -->
        <div class="login-header-top theme-kasir">
            <img src="assets/img/logo-kino-white.png" alt="Kino Coin Laundry"
                 style="width: 150px; max-width: 62%; height: auto; display: block; margin: 0 auto 10px auto; filter: drop-shadow(0 8px 18px rgba(0,0,0,0.22));">
            <h2 style="font-size: 20px; font-weight: 900;">Kino Coin Laundry</h2>
            <p style="font-size: 13px; opacity: 0.88; margin-top: 2px;">Portal Kasir</p>
        </div>

        <div class="login-sheet-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                <h2 style="font-size: 19px; font-weight: 900; color: var(--text-main);">Selamat Datang</h2>
                <span class="badge badge-token" style="font-size: 12px; padding: 4px 10px;">Kasir</span>
            </div>
            <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 22px;">Masuk dengan akun staff Anda</p>

            <!-- Kotak peringatan error yang muncul jika validasi form kosong, kredensial salah (401), atau role akun bukan kasir.
                 Teks diambil dari variabel $login_error yang disetel oleh blok pemrosesan POST di atas. -->
            <?php if (!empty($login_error)): ?>
                <div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:16px; line-height: 1.5;">
                    <?= htmlspecialchars($login_error) ?>
                </div>
            <?php endif; ?>

            <!-- Form login kasir: mengirim username dan password via method POST kembali ke login-kasir.php.
                 Tombol "Lihat" memanggil togglePassword('inputPassKasir', this) dari assets/js/app.js untuk menampilkan/menyembunyikan password. -->
            <form action="login-kasir.php" method="POST" autocomplete="off">
                <div class="form-group">
                    <label class="form-label">Username / Email</label>
                    <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" autocomplete="off" placeholder="Contoh: sarah atau ramzy" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Password</label>
                    <div style="position: relative;">
                        <input type="password" id="inputPassKasir" name="password" class="form-control" value="" autocomplete="new-password" style="padding-right: 80px;" required>
                        <button type="button" class="btn-toggle-pass" onclick="togglePassword('inputPassKasir', this)" style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; font-size: 12px; font-weight: 700; color: #2563eb; cursor: pointer;">
                            Lihat
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="margin-top: 14px; padding: 14px; font-size: 15px;">
                    Masuk sebagai Kasir
                </button>
            </form>

            <!-- Tautan navigasi kembali ke halaman utama (index.php) jika pengguna salah memilih portal login. -->
            <div style="margin-top: 22px; text-align: center;">
                <a href="index.php" style="font-size: 13px; color: var(--text-muted); text-decoration: none; font-weight: 700;">
                    ← Kembali ke Beranda
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Memuat skrip utama assets/js/app.js agar fungsi togglePassword() pada tombol "Lihat" di form dapat berjalan. -->
<script src="assets/js/app.js"></script>
</body>
</html>
