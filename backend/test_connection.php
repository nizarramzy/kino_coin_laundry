<?php
declare(strict_types=1);

// Hanya boleh dijalankan lewat CLI agar detail koneksi/status database tidak bisa diakses lewat HTTP.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/config/database.php';

try {
    $conn = getConnection();
    $res = pg_query($conn, "SELECT current_database() AS db, current_user AS usr, NOW()::text AS server_time");
    if ($res === false) {
        fwrite(STDERR, "Koneksi tersambung tetapi query gagal: " . pg_last_error($conn) . "\n");
        exit(1);
    }
    $row = pg_fetch_assoc($res) ?: [];
    fwrite(
        STDOUT,
        sprintf(
            "Koneksi PostgreSQL berhasil: database=%s, user=%s, waktu=%s\n",
            $row['db'] ?? '-',
            $row['usr'] ?? '-',
            $row['server_time'] ?? '-'
        )
    );
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "Koneksi PostgreSQL gagal: " . $e->getMessage() . "\n");
    exit(1);
}
