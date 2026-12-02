<?php
require_once __DIR__ . '/../includes/data.php';
require_once __DIR__ . '/../backend/helpers/PhoneHelper.php';

$rawWa = $_POST['no_hp'] ?? '';
$wa = is_string($rawWa) ? trim($rawWa) : '';
$rawOtp = $_POST['otp'] ?? '';
$otp = is_string($rawOtp) ? trim($rawOtp) : '';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verify_form_csrf()) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $rawAction = $_POST['action'] ?? '';
        $action = is_string($rawAction) ? $rawAction : '';

        if ($action === 'complete_reset') {
            $rawPassword = $_POST['new_password'] ?? '';
            $password = is_string($rawPassword) ? $rawPassword : '';
            $rawConfirmation = $_POST['confirm_password'] ?? '';
            $password_confirmation = is_string($rawConfirmation) ? $rawConfirmation : '';

            if ($password !== $password_confirmation) {
                $error = 'Konfirmasi password tidak sama.';
            } else {
                $response = api_call('auth', 'password-reset-complete', 'POST', [], [
                    'no_hp' => $wa,
                    'otp' => trim((string) ($_POST['otp'] ?? '')),
                    'new_password' => $password,
                ]);

                if (api_ok($response)) {
                    header('Location: login.php?reset=1');
                    exit;
                }

                $error = $response['status'] === 422
                    ? api_error_message($response)
                    : 'Password belum dapat diperbarui. Coba lagi nanti.';
            }
        }
    }
}

$adminWaValue = $_ENV['ADMIN_WA_NUMBER'] ?? $_SERVER['ADMIN_WA_NUMBER'] ?? getenv('ADMIN_WA_NUMBER');
$adminWaNumber = $adminWaValue === false || $adminWaValue === null
    ? ''
    : trim((string) $adminWaValue);
$adminWaUrl = null;
$adminWaHint = '';
if ($adminWaNumber === '') {
    $adminWaHint = 'Nomor WhatsApp Pemilik belum dikonfigurasi. Silakan hubungi Pemilik secara langsung.';
} else {
    try {
        $adminWaNumber = normalize_phone_to_62($adminWaNumber);
        $requestMessage = 'Halo Kasir/Pemilik Kino Coin Laundry, saya ingin meminta kode OTP reset password.';
        if ($wa !== '') {
            $requestMessage .= ' Nomor WhatsApp akun saya: ' . $wa . '.';
        }
        $adminWaUrl = 'https://wa.me/' . $adminWaNumber . '?text=' . rawurlencode($requestMessage);
    } catch (InvalidArgumentException $exception) {
        $adminWaHint = 'Nomor WhatsApp Pemilik belum valid. Silakan hubungi Pemilik secara langsung.';
    }
}

$page_title = 'Lupa Password - Kino Coin Laundry';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .login-page-wrapper {
            width: 100%;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background-color: var(--bg-main);
        }
        .login-card-box {
            width: 100%;
            max-width: 440px;
            background: #ffffff;
            border: 1px solid var(--border);
            border-radius: 24px;
            box-shadow: var(--shadow-lg);
            overflow: hidden;
        }
        .login-header-top {
            padding: 32px 24px 26px;
            color: #ffffff;
            text-align: center;
        }
        .login-sheet-card {
            padding: 28px 24px 34px;
            background: #ffffff;
        }
    </style>
</head>
<body>
<div class="login-page-wrapper">
    <div class="login-card-box">
        <div class="login-header-top" style="background: linear-gradient(135deg, #d97706 0%, #ea580c 100%);">
            <h2 style="font-size: 20px; font-weight: 900;">Pemulihan Password</h2>
            <p style="font-size: 13px; opacity: 0.9; margin-top: 4px;">Portal Pelanggan</p>
        </div>

        <div class="login-sheet-card">
            <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 16px;">
                Minta kode OTP 8 digit kepada Kasir atau Pemilik Kino Coin Laundry melalui WhatsApp.
                Kode berlaku selama 10 menit. Jika belum pernah membuat password, silakan
                <a href="daftar.php">daftar akun pelanggan</a>.
            </p>

            <?php if ($adminWaUrl !== null): ?>
                <a href="<?= htmlspecialchars($adminWaUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer"
                   class="btn btn-orange" style="display:block; text-align:center; margin-bottom:16px; padding:13px;">
                    Hubungi Kasir/Pemilik via WhatsApp
                </a>
            <?php else: ?>
                <div role="status" style="background:#fffbeb; border:1px solid #fcd34d; color:#92400e; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:16px;">
                    <?= htmlspecialchars($adminWaHint, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div role="alert" style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:16px;">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form action="lupa-password.php" method="POST" style="margin-top: 22px; border-top: 1px solid var(--border); padding-top: 18px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="complete_reset">
                <div class="form-group">
                    <label class="form-label" for="resetWa">Nomor WhatsApp akun</label>
                    <input type="tel" id="resetWa" name="no_hp" class="form-control"
                           value="<?= htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') ?>" inputmode="tel"
                           autocomplete="tel" placeholder="08123456789" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="resetOtp">Kode OTP 8 digit</label>
                    <input type="text" id="resetOtp" name="otp" class="form-control"
                           value="<?= htmlspecialchars($otp, ENT_QUOTES, 'UTF-8') ?>"
                           inputmode="numeric" pattern="[0-9]{8}" maxlength="8"
                           autocomplete="one-time-code" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="newPassword">Password baru</label>
                    <input type="password" id="newPassword" name="new_password" class="form-control"
                           minlength="8" maxlength="72" autocomplete="new-password" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="confirmPassword">Konfirmasi password baru</label>
                    <input type="password" id="confirmPassword" name="confirm_password" class="form-control"
                           minlength="8" maxlength="72" autocomplete="new-password" required>
                </div>
                <button type="submit" class="btn btn-orange" style="padding: 13px;">
                    Simpan Password Baru
                </button>
            </form>

            <div style="margin-top: 20px; text-align: center;">
                <a href="login.php" style="font-size: 13px; color: var(--text-muted); text-decoration: none; font-weight: 700;">
                    ← Kembali ke Login
                </a>
            </div>
        </div>
    </div>
</div>
</body>
</html>
