<?php
// Mulai sesi PHP dan muat helper api_call() dari ../includes/data.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../includes/data.php';

// Proses login POST pelanggan ke AuthController ('auth/login'), cek role pelanggan, lalu redirect ke pelanggan/index.php
$login_error = '';
$wa_val = trim($_POST['wa'] ?? '');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $wa = trim($_POST['wa'] ?? '');
    $pass = $_POST['password'] ?? '';

    if (empty($wa) || empty($pass)) {
        $login_error = 'Nomor WhatsApp dan password wajib diisi.';
    } elseif (!preg_match('/^[0-9]+$/', $wa)) {
        $login_error = 'Nomor WhatsApp hanya boleh berisi angka.';
    } else {
        $response = api_call('auth', 'login', 'POST', [], [
            'username' => $wa,
            'password' => $pass,
        ]);

        if (!api_ok($response)) {
            if ($response['status'] === 401) {
                $login_error = 'Nomor WhatsApp belum terdaftar atau password salah.';
            } else {
                $login_error = api_error_message($response);
            }
        } else {
            $account = $response['data']['user'] ?? [];

            if (strtolower((string) ($account['role'] ?? '')) !== 'pelanggan') {
                unset($_SESSION['user_id'], $_SESSION['customer_id'], $_SESSION['role'], $_SESSION['username']);
                $login_error = 'Akun ini bukan akun pelanggan. Gunakan portal staf.';
            } else {
                $_SESSION['customer_id'] = (int) ($account['id'] ?? 0);
                $_SESSION['user_id'] = $_SESSION['customer_id'];
                $_SESSION['username'] = (string) ($account['nama'] ?? '');
                $_SESSION['role'] = 'pelanggan';
                $_SESSION['csrf'] = (string) ($response['data']['csrf_token'] ?? bin2hex(random_bytes(32)));
                header('Location: index.php');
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
    <title>Login Pelanggan - Kino Coin Laundry</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/auth.css">
</head>
<body>

<div class="login-page-wrapper">
    <div class="login-card-box">
        <!-- Header portal login pelanggan -->
        <div class="login-header-top theme-pelanggan">
            <img src="../assets/img/logo-kino-white.png" alt="Kino Coin Laundry"
                 style="width: 150px; max-width: 62%; height: auto; display: block; margin: 0 auto 10px auto; filter: drop-shadow(0 8px 18px rgba(0,0,0,0.22));">
            <h2 style="font-size: 20px; font-weight: 900;">Kino Coin Laundry</h2>
            <p style="font-size: 13px; opacity: 0.9; margin-top: 2px;">Portal Pelanggan</p>
        </div>

        <div class="login-sheet-card">
            <h2 style="font-size: 20px; font-weight: 900; color: var(--text-main); margin-bottom: 4px;">Masuk Pelanggan</h2>
            <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 22px;">Cek riwayat dan detail cucian Anda</p>

            <!-- Tampilkan pesan error jika validasi atau login pelanggan gagal -->
            <?php if (!empty($login_error)): ?>
                <div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:16px; line-height: 1.5;">
                    <?= htmlspecialchars($login_error) ?>
                </div>
            <?php endif; ?>

            <!-- Form login pelanggan: kirim POST ke pelanggan/login.php dan toggle password via togglePassword() di assets/js/app.js -->
            <form action="login.php" method="POST" autocomplete="off">
                <div class="form-group">
                    <label class="form-label">Nomor WhatsApp</label>
                    <input type="text" id="custLoginWa" name="wa" class="form-control" value="<?= htmlspecialchars($_POST['wa'] ?? '') ?>" autocomplete="off" placeholder="08xxxxxxxxxx" inputmode="numeric" pattern="[0-9]+" title="Nomor WhatsApp hanya boleh berisi angka" aria-describedby="custLoginWaWarning" oninput="validateCustLoginWa(this)" required>
                    <small id="custLoginWaWarning" role="alert" aria-live="polite" style="display:none; color:#dc2626; font-size:12px; margin-top:5px;">
                        Nomor WhatsApp hanya boleh berisi angka.
                    </small>
                </div>

                <div class="form-group">
                    <label class="form-label">Password</label>
                    <div style="position: relative;">
                        <input type="password" id="inputPassCust" name="password" class="form-control" value="" autocomplete="new-password" style="padding-right: 80px;" required>
                        <button type="button" onclick="togglePassword('inputPassCust', this)" style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; font-size: 12px; font-weight: 700; color: #ea580c; cursor: pointer;">
                            Lihat
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-orange" style="margin-top: 14px; padding: 14px; font-size: 15px;">
                    Masuk
                </button>
            </form>

            <!-- Tautan pendaftaran ke pelanggan/daftar.php dan kembali ke ../index.php -->
            <div style="margin-top: 20px; text-align: center; font-size: 13px;">
                <a href="daftar.php" style="color: #ea580c; text-decoration: none; font-weight: 700;">
                    Belum punya akun? Daftar di sini
                </a>
            </div>

            <div style="margin-top: 14px; text-align: center;">
                <a href="../index.php" style="font-size: 12px; color: var(--text-muted); text-decoration: none;">
                    ← Kembali ke Beranda
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Muat ../assets/js/app.js dan validasi angka WhatsApp secara langsung -->
<script src="../assets/js/app.js"></script>
<script>
// Tampilkan peringatan jika input nomor WhatsApp mengandung karakter selain angka
function validateCustLoginWa(input) {
    const hasNonDigits = /[^0-9]/.test(input.value);
    document.getElementById('custLoginWaWarning').style.display = hasNonDigits ? 'block' : 'none';
}
</script>
</body>
</html>
