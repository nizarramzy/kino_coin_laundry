<?php
// Halaman pendaftaran akun baru (registrasi) khusus pelanggan Kino Coin Laundry.
// Memulai sesi PHP jika belum aktif dan memuat helper API (api_call, api_ok, api_error_message) dari ../includes/data.php.
// Alur sukses akan membuat/memperbarui akun di tabel pelanggan lalu mengarahkan ke pelanggan/index.php?toast=registered.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../includes/data.php';

// Menangani form pendaftaran pelanggan (method POST) dengan validasi kolom wajib, format angka WA, panjang 10-15 digit, dan kecocokan password.
// Jika lolos validasi, mengirim payload ke api_call('auth', 'register', 'POST') -> AuthController.php -> tabel pelanggan.
// Jika registrasi sukses, sesi pelanggan (customer_id, user_id, username, role, csrf) disimpan lalu redirect ke index.php?toast=registered.
$reg_error = '';
$wa_invalid = false;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $nama = trim($_POST['nama'] ?? '');
    $wa = trim($_POST['wa'] ?? '');
    $pass = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (empty($nama) || empty($wa) || empty($pass)) {
        $reg_error = 'Seluruh kolom pendaftaran wajib diisi.';
    } elseif (!preg_match('/^[0-9]+$/', $wa)) {
        $wa_invalid = true;
        $reg_error = 'Nomor WhatsApp hanya boleh berisi angka.';
    } elseif (strlen($wa) < 10 || strlen($wa) > 15) {
        $wa_invalid = true;
        $reg_error = 'Nomor WhatsApp tidak valid (minimal 10 digit, maksimal 15 digit).';
    } elseif ($pass !== $confirm) {
        $reg_error = 'Konfirmasi password tidak cocok. Silakan ulangi.';
    } else {
        // Kirim permintaan registrasi ke AuthController.php ('auth/register') untuk membuat record baru di tabel pelanggan.
        // Sekaligus bisa menyetel password bagi pelanggan lama yang sebelumnya didaftarkan kasir tanpa password (nama & no_hp cocok).
        $response = api_call('auth', 'register', 'POST', [], [
            'nama_pelanggan' => $nama,
            'no_hp' => $wa,
            'password' => $pass,
        ]);

        if (!api_ok($response)) {
            $reg_error = api_error_message($response);
        } else {
            $created = $response['data']['user'] ?? [];
            $_SESSION['customer_id'] = (int) ($created['id'] ?? 0);
            $_SESSION['user_id'] = $_SESSION['customer_id'];
            $_SESSION['username'] = (string) ($created['nama'] ?? $nama);
            $_SESSION['role'] = 'pelanggan';
            $_SESSION['csrf'] = (string) ($response['data']['csrf_token'] ?? bin2hex(random_bytes(32)));
            header('Location: index.php?toast=registered');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Pelanggan - Kino Coin Laundry</title>
    <link rel="icon" type="image/png" href="../assets/img/favicon.png">
    <link rel="apple-touch-icon" href="../assets/img/favicon.png">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/auth.css">
</head>
<body>

<div class="login-page-wrapper">
    <div class="login-card-box">
        <!-- Header halaman pendaftaran pelanggan bertema gradien daftar (.theme-daftar di ../assets/css/auth.css).
             Menampilkan logo dan identitas Portal Pelanggan sebelum kartu formulir registrasi. -->
        <div class="login-header-top theme-daftar">
            <img src="../assets/img/logo-kino-white.png" alt="Kino Coin Laundry"
                 style="width: 150px; max-width: 62%; height: auto; display: block; margin: 0 auto 10px auto; filter: drop-shadow(0 8px 18px rgba(0,0,0,0.22));">
            <h2 style="font-size: 20px; font-weight: 900;">Kino Coin Laundry</h2>
            <p style="font-size: 13px; opacity: 0.9; margin-top: 2px;">Portal Pelanggan</p>
        </div>

        <div class="login-sheet-card compact">
            <h2 style="font-size: 19px; font-weight: 900; color: var(--text-main); margin-bottom: 4px;">Daftar Akun Baru</h2>
            <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 18px;">Isi data diri untuk membuat akun pelanggan</p>

            <!-- Kotak notifikasi error yang tampil jika validasi input gagal (WA tidak valid, password tidak cocok) atau ditolak AuthController.php.
                 Mengambil isi teks dari $reg_error yang disetel oleh handler POST di atas. -->
            <?php if (!empty($reg_error)): ?>
                <div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px; line-height: 1.5;">
                    <?= htmlspecialchars($reg_error) ?>
                </div>
            <?php endif; ?>

            <!-- Form pendaftaran pelanggan baru: mengirim nama, WA, password, dan konfirmasi password via POST ke pelanggan/daftar.php.
                 Kolom WA memanggil validateCustRegWa(this), sedangkan kedua tombol "Lihat" memanggil togglePassword() di ../assets/js/app.js. -->
            <form action="daftar.php" method="POST">
                <div class="form-group">
                    <label class="form-label">Nama Lengkap</label>
                    <input type="text" name="nama" class="form-control" placeholder="Nama lengkap Anda" value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Nomor WhatsApp</label>
                    <input type="text" id="custRegWa" name="wa" class="form-control" placeholder="08123456789" value="<?= htmlspecialchars($_POST['wa'] ?? '') ?>" inputmode="numeric" pattern="[0-9]+" title="Nomor WhatsApp hanya boleh berisi angka" aria-describedby="custRegWaWarning" oninput="validateCustRegWa(this)" required>
                    <small id="custRegWaWarning" role="alert" aria-live="polite" style="display:none; color:#dc2626; font-size:12px; margin-top:5px;">
                        Nomor WhatsApp hanya boleh berisi angka.
                    </small>
                </div>

                <div class="form-group">
                    <label class="form-label">Password</label>
                    <div style="position: relative;">
                        <input type="password" id="passDaftar" name="password" class="form-control" placeholder="Buat password" style="padding-right: 80px;" required>
                        <button type="button" onclick="togglePassword('passDaftar', this)" style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; font-size: 12px; font-weight: 700; color: #ea580c; cursor: pointer;">
                            Lihat
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Konfirmasi Password</label>
                    <div style="position: relative;">
                        <input type="password" id="passConfirm" name="confirm_password" class="form-control" placeholder="Ulangi password" style="padding-right: 80px;" required>
                        <button type="button" onclick="togglePassword('passConfirm', this)" style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; font-size: 12px; font-weight: 700; color: #ea580c; cursor: pointer;">
                            Lihat
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-orange" style="margin-top: 14px; padding: 14px; font-size: 15px;">
                    Daftar Akun
                </button>
            </form>

            <!-- Tautan bagi pelanggan yang sudah memiliki akun untuk pindah ke halaman login (pelanggan/login.php),
                 serta tautan kembali ke beranda utama (../index.php). -->
            <div style="margin-top: 18px; text-align: center; font-size: 13px;">
                <a href="login.php" style="color: #ea580c; text-decoration: none; font-weight: 700;">
                    Sudah punya akun? Masuk di sini
                </a>
            </div>

            <div style="margin-top: 12px; text-align: center;">
                <a href="../index.php" style="font-size: 12px; color: var(--text-muted); text-decoration: none;">
                    ← Kembali ke Beranda
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Memuat ../assets/js/app.js untuk fitur togglePassword() pada kolom password dan konfirmasi password.
     Skrip inline di bawahnya memeriksa karakter input nomor WhatsApp secara langsung saat pengguna mengetik. -->
<script src="../assets/js/app.js"></script>
<script>
// Memeriksa nilai input nomor WhatsApp (#custRegWa) setiap kali ada perubahan ketikan (event oninput).
// Menampilkan elemen peringatan #custRegWaWarning jika terdapat karakter non-angka (/[^0-9]/) agar pengguna segera memperbaikinya.
function validateCustRegWa(input) {
    const hasNonDigits = /[^0-9]/.test(input.value);
    document.getElementById('custRegWaWarning').style.display = hasNonDigits ? 'block' : 'none';
}
</script>
</body>
</html>
