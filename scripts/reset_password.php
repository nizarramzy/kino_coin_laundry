<?php
declare(strict_types=1);

// CLI: php scripts/reset_password.php <username>
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../backend/config/database.php';

$username = trim((string) ($argv[1] ?? ''));
if ($username === '') {
    fwrite(STDERR, "Usage: php scripts/reset_password.php <username>\n");
    exit(2);
}

$pass = getenv('NEW_PASSWORD');
if ($pass === false || $pass === '') {
    fwrite(STDOUT, "Password baru untuk {$username}: ");
    $pass = trim((string) fgets(STDIN));
}

if (strlen($pass) < 8 || strlen($pass) > 72) {
    fwrite(STDERR, "Password harus 8 sampai 72 karakter.\n");
    exit(2);
}

$conn = getConnection();
$res = pg_query_params(
    $conn,
    'UPDATE public.pengguna SET password = $1 WHERE username = $2',
    [password_hash($pass, PASSWORD_DEFAULT), $username]
);

if ($res === false) {
    fwrite(STDERR, "Gagal memperbarui password: " . pg_last_error($conn) . "\n");
    exit(1);
}

if (pg_affected_rows($res) !== 1) {
    fwrite(STDERR, "Username tidak ditemukan.\n");
    exit(1);
}

fwrite(STDOUT, "Password berhasil diubah untuk {$username}.\n");
