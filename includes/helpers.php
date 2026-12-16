<?php

declare(strict_types=1);
/**
 * Dilempar saat controller backend dipanggil in-process (bukan lewat HTTP),
 * supaya respond() tidak menghentikan halaman yang sedang dirender.
 */
class ApiResponse extends \Exception
{
    public array $payload;
    public int $status;

    public function __construct(array $payload, int $status = 200)
    {
        $this->payload = $payload;
        $this->status = $status;
        parent::__construct('api_response', $status);
    }
}

function respond(array $data, int $status = 200): never
{
    if (!empty($GLOBALS['kino_api_inproc'])) {
        throw new ApiResponse($data, $status);
    }
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function body(): array
{
    if (isset($GLOBALS['kino_api_body'])) {
        return $GLOBALS['kino_api_body'];
    }
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    if (!is_array($data)) respond(['error' => 'JSON tidak valid'], 400);
    return $data;
}
function need(array $data, array $keys): void
{
    foreach ($keys as $k) if (!array_key_exists($k, $data) || $data[$k] === '' || $data[$k] === null) respond(['error' => "Field $k wajib diisi"], 422);
}
function integer(mixed $v, int $min = 1): int
{
    if (filter_var($v, FILTER_VALIDATE_INT) === false || (int)$v < $min) respond(['error' => 'Angka integer tidak valid'], 422);
    return (int)$v;
}
function strval_required(mixed $v, int $max = 100): string
{
    if (!is_string($v) || trim($v) === '' || mb_strlen(trim($v)) > $max) respond(['error' => 'Teks tidak valid'], 422);
    return trim($v);
}


function query_db(string $sql, array $params = []): \PgSql\Result
{
    $index = 0;

    // Mengubah placeholder PostgreSQL dari ? menjadi $1, $2, dst.
    $sql = preg_replace_callback(
        '/\?/',
        function () use (&$index) {
            return '$' . (++$index);
        },
        $sql
    );

    $conn = getConnection();

    $result = $params === []
        ? pg_query($conn, $sql)
        : pg_query_params($conn, $sql, $params);

    if ($result === false) {
        throw new RuntimeException(
            'Query gagal: ' . pg_last_error($conn)
        );
    }

    return $result;
}

function rows(string $sql, array $params = []): array
{
    return pg_fetch_all(query_db($sql, $params)) ?: [];
}

function one(string $sql, array $params = []): ?array
{
    $result = query_db($sql, $params);
    $row = pg_fetch_assoc($result);

    return $row === false ? null : $row;
}

function execute_sql(string $sql, array $params = []): int
{
    return pg_affected_rows(query_db($sql, $params));
}

function actor(): array
{
    $sessionRole = strtolower((string) ($_SESSION['role'] ?? ''));

    // Pelanggan tersimpan di tabel pelanggan, bukan pengguna.
    // Wajib dicek lebih dulu agar id_pelanggan tidak bertabrakan dengan id_pengguna staf.
    if ($sessionRole === 'pelanggan' || (!empty($_SESSION['customer_id']) && empty($_SESSION['user_id']))) {
        $custId = (int) ($_SESSION['customer_id'] ?? $_SESSION['user_id'] ?? 0);
        if ($custId <= 0) {
            respond(['error' => 'Harus login'], 401);
        }
        $u = one(
            "SELECT id_pelanggan AS id_pengguna, nama_pelanggan AS nama, no_hp AS username, 'pelanggan' AS role
             FROM pelanggan WHERE id_pelanggan = ?",
            [$custId]
        );
        if (!$u) {
            session_destroy();
            respond(['error' => 'Akun tidak ditemukan'], 401);
        }
        return $u;
    }

    if (empty($_SESSION['user_id'])) respond(['error' => 'Harus login'], 401);
    $u = one('SELECT id_pengguna,nama,username,role FROM pengguna WHERE id_pengguna=?', [(int)$_SESSION['user_id']]);

    if (!$u) {
        session_destroy();
        respond(['error' => 'Akun tidak ditemukan'], 401);
    }
    return $u;
}
function owner(): array
{
    $u = actor();
    if ($u['role'] !== 'pemilik') respond(['error' => 'Akses hanya untuk pemilik'], 403);
    return $u;
}
function method(string $expected): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $expected) respond(['error' => 'HTTP method tidak sesuai'], 405);
}
function csrf(): void
{
    if (empty($_SESSION['csrf']) || empty($_SERVER['HTTP_X_CSRF_TOKEN']) || !hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'])) respond(['error' => 'CSRF token tidak valid'], 403);
}
function allowed_keys(array $data, array $allowed): array
{
    return array_intersect_key($data, array_flip($allowed));
}
function positive_weight(mixed $v): string
{
    if (!is_numeric($v) || !is_finite((float)$v) || (float)$v <= 0 || (float)$v > 999.99) respond(['error' => 'Berat harus lebih dari 0 dan maksimal 999,99 kg'], 422);
    return number_format((float)$v, 2, '.', '');
}
function idparam(): int
{
    return integer($_GET['id'] ?? null);
}

function customer_actor(): int
{
    if (empty($_SESSION['customer_id'])) respond(['error' => 'Login pelanggan diperlukan'], 401);
    return (int)$_SESSION['customer_id'];
}

/**
 * Menjaga agar roster jadwal_shift tidak kosong setiap pergantian hari.
 * Jika tanggal target belum punya baris jadwal sama sekali, otomatis salin
 * roster aktif dari tanggal terakhir yang pernah dikonfigurasi pemilik.
 */
function ensure_daily_shift_roster(string $tanggal): void
{
    $existing = one(
        'SELECT COUNT(*)::int AS cnt FROM jadwal_shift WHERE tanggal = ?',
        [$tanggal]
    );
    if (((int) ($existing['cnt'] ?? 0)) > 0) {
        return;
    }

    $latest = one(
        "SELECT MAX(tanggal)::text AS prev_date
         FROM jadwal_shift
         WHERE tanggal < ? AND status <> 'dibatalkan'",
        [$tanggal]
    );
    $prevDate = (string) ($latest['prev_date'] ?? '');
    if ($prevDate === '') {
        return;
    }

    execute_sql(
        "INSERT INTO jadwal_shift (id_shift, id_kasir, tanggal, status, dibuat_oleh)
         SELECT j.id_shift, j.id_kasir, ?::date, 'dijadwalkan', j.dibuat_oleh
         FROM jadwal_shift j
         JOIN pengguna p ON p.id_pengguna = j.id_kasir
         WHERE j.tanggal = ?::date
           AND j.status <> 'dibatalkan'
         ON CONFLICT DO NOTHING",
        [$tanggal, $prevDate]
    );
}
