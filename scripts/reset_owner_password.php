<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$username = trim($argv[1] ?? '');
$password = getenv('OWNER_NEW_PASSWORD');

if ($username === '' || $password === false || strlen($password) < 8 || strlen($password) > 72) {
    fwrite(STDERR, "Usage: set OWNER_NEW_PASSWORD securely, then run: php scripts/reset_owner_password.php <owner-username>\n");
    exit(2);
}

require_once __DIR__ . '/../backend/config/database.php';

$conn = getConnection();
$result = pg_query_params(
    $conn,
    "UPDATE public.pengguna
     SET password = $1
     WHERE username = $2 AND role = 'pemilik'",
    [password_hash($password, PASSWORD_DEFAULT), $username]
);

if ($result === false) {
    error_log('Owner password reset failed: ' . pg_last_error($conn));
    fwrite(STDERR, "Password Pemilik gagal diperbarui.\n");
    exit(1);
}

if (pg_affected_rows($result) !== 1) {
    fwrite(STDERR, "Tidak ada satu akun Pemilik yang cocok dengan username tersebut.\n");
    exit(1);
}

fwrite(STDOUT, "Password Pemilik berhasil diperbarui. Hapus OWNER_NEW_PASSWORD dari environment.\n");
