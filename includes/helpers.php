<?php

declare(strict_types=1);
/**
 * Exception khusus kegagalan query PostgreSQL yang menyimpan kode SQLSTATE.
 */
class DatabaseException extends \RuntimeException
{
    public string $sqlstate;

    public function __construct(string $message, string $sqlstate = '', int $code = 0, ?\Throwable $previous = null)
    {
        $this->sqlstate = $sqlstate;
        parent::__construct($message, $code, $previous);
    }
}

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


function pg_exec_checked(\PgSql\Connection $conn, string $sql, array $params = []): \PgSql\Result
{
    $normalized = [];
    foreach ($params as $value) {
        if (is_bool($value)) {
            $normalized[] = $value ? 't' : 'f';
        } else {
            $normalized[] = $value;
        }
    }

    $sent = $normalized === []
        ? pg_send_query($conn, $sql)
        : pg_send_query_params($conn, $sql, $normalized);

    if (!$sent) {
        throw new DatabaseException('Query gagal dikirim: ' . pg_last_error($conn));
    }

    $result = pg_get_result($conn);
    while ($result !== false && pg_connection_busy($conn)) {
        // Tunggu hasil selesai sebelum drain.
        usleep(100);
    }
    while (pg_get_result($conn) !== false) {
        // Kosongkan buffer hasil tambahan agar koneksi siap untuk transaksi berikutnya.
    }

    if ($result === false) {
        throw new DatabaseException('Query gagal: ' . pg_last_error($conn));
    }

    $status = pg_result_status($result);
    if (!in_array($status, [PGSQL_COMMAND_OK, PGSQL_TUPLES_OK, PGSQL_COPY_OUT, PGSQL_COPY_IN], true)) {
        $sqlstate = (string) pg_result_error_field($result, PGSQL_DIAG_SQLSTATE);
        $errorMsg = (string) pg_result_error($result);
        throw new DatabaseException('Query gagal: ' . ($errorMsg !== '' ? $errorMsg : pg_last_error($conn)), $sqlstate);
    }

    return $result;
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

    return pg_exec_checked(getConnection(), $sql, $params);
}

/**
 * Memetakan exception database/server ke HTTP status dan pesan aman tanpa membocorkan detail SQL.
 *
 * @return array{0:int, 1:array{error:string}}
 */
function map_api_exception(\Throwable $e): array
{
    error_log($e->getMessage());

    if ($e instanceof DatabaseException) {
        return match ($e->sqlstate) {
            '23505' => [409, ['error' => 'Data unik sudah digunakan']],
            '23503' => [409, ['error' => 'Referensi tidak ditemukan atau masih digunakan']],
            '23514' => [422, ['error' => 'Data melanggar aturan constraint database']],
            default => [500, ['error' => 'Terjadi kesalahan database']],
        };
    }

    if ($e instanceof \PDOException) {
        $code = (string) $e->getCode();
        return match ($code) {
            '23505' => [409, ['error' => 'Data unik sudah digunakan']],
            '23503' => [409, ['error' => 'Referensi tidak ditemukan atau masih digunakan']],
            '23514' => [422, ['error' => 'Data melanggar aturan constraint database']],
            default => [500, ['error' => 'Terjadi kesalahan database']],
        };
    }

    if ($e instanceof \InvalidArgumentException) {
        return [422, ['error' => $e->getMessage()]];
    }

    return [500, ['error' => 'Terjadi kesalahan server']];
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
    $sessRole = strtolower((string) ($_SESSION['role'] ?? ''));

    // Sesi pelanggan harus selalu diselesaikan ke tabel pelanggan agar tidak
    // pernah bertabrakan dengan id_pengguna staf (privilege escalation).
    if (!empty($_SESSION['customer_id']) && ($sessRole === 'pelanggan' || empty($_SESSION['user_id']))) {
        $u = one(
            "SELECT id_pelanggan AS id_pengguna, nama_pelanggan AS nama, no_hp AS username, 'pelanggan' AS role
             FROM pelanggan WHERE id_pelanggan = ?",
            [(int) $_SESSION['customer_id']]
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
function ensure_csrf_token(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(ensure_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_form_csrf(): bool
{
    $sessionToken = $_SESSION['csrf'] ?? '';
    $postedToken = $_POST['csrf_token'] ?? '';

    return is_string($sessionToken) && $sessionToken !== ''
        && is_string($postedToken) && $postedToken !== ''
        && hash_equals($sessionToken, $postedToken);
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

const SHIFT_LATE_TOLERANCE_MINUTES = 15;

function format_durasi_menit(int $minutes): string
{
    $minutes = max(0, $minutes);
    if ($minutes < 60) {
        return $minutes . ' menit';
    }
    $hours = intdiv($minutes, 60);
    $rem = $minutes % 60;
    return $rem > 0 ? "{$hours} jam {$rem} menit" : "{$hours} jam";
}

/**
 * Menghitung keterlambatan check-in kasir dibanding jam mulai shift.
 *
 * @return array{jadwal_mulai:string, jadwal_selesai:string, menit_terlambat:int, terlambat:bool, status_kehadiran:string}
 */
function calculate_shift_lateness(
    string $mulaiPada,
    string $jamMulai,
    string $jamSelesai,
    ?string $jadwalTanggal = null,
    int $toleranceMinutes = SHIFT_LATE_TOLERANCE_MINUTES
): array {
    $mulaiTs = strtotime($mulaiPada);
    $startShort = substr($jamMulai, 0, 5);
    $endShort = substr($jamSelesai, 0, 5);

    if ($mulaiTs === false || $startShort === '' || $endShort === '') {
        return [
            'jadwal_mulai' => $startShort,
            'jadwal_selesai' => $endShort,
            'menit_terlambat' => 0,
            'terlambat' => false,
            'status_kehadiran' => 'Tepat Waktu',
        ];
    }

    $shiftDate = ($jadwalTanggal !== null && $jadwalTanggal !== '')
        ? $jadwalTanggal
        : date('Y-m-d', $mulaiTs);

    if (($jadwalTanggal === null || $jadwalTanggal === '') && $endShort <= $startShort && $endShort !== '00:00') {
        $clock = date('H:i', $mulaiTs);
        if ($clock < $endShort) {
            $shiftDate = date('Y-m-d', $mulaiTs - 86400);
        }
    }

    $jadwalMulaiTs = strtotime($shiftDate . ' ' . $startShort . ':00');
    $diffSec = $jadwalMulaiTs !== false ? ($mulaiTs - $jadwalMulaiTs) : 0;
    $lateMinutes = $diffSec > 0 ? (int) floor($diffSec / 60) : 0;
    $isLate = $lateMinutes > $toleranceMinutes;

    return [
        'jadwal_mulai' => $startShort,
        'jadwal_selesai' => $endShort,
        'menit_terlambat' => $lateMinutes,
        'terlambat' => $isLate,
        'status_kehadiran' => $isLate ? 'Terlambat' : 'Tepat Waktu',
    ];
}

function is_dropoff_service_name(string $nama): bool
{
    return stripos($nama, 'drop off') !== false || preg_match('/\bdrop\b/i', $nama) === 1;
}

/**
 * Normalisasi array rincian item transaksi dari kolom JSON PostgreSQL atau array PHP.
 *
 * @return array<int, array{id_layanan:int, nama_layanan:string, berat:?float, jumlah:int, jumlah_koin:int, harga_satuan:int, subtotal:int}>
 */
function decode_detail_items_json(mixed $raw): array
{
    $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);
    if (!is_array($decoded)) {
        return [];
    }

    $items = [];
    foreach ($decoded as $item) {
        if (!is_array($item) || empty($item['nama_layanan'])) {
            continue;
        }
        $items[] = [
            'id_layanan' => (int) ($item['id_layanan'] ?? 0),
            'nama_layanan' => (string) $item['nama_layanan'],
            'berat' => isset($item['berat']) && $item['berat'] !== null ? (float) $item['berat'] : null,
            'jumlah' => max(1, (int) ($item['jumlah'] ?? 1)),
            'jumlah_koin' => max(0, (int) ($item['jumlah_koin'] ?? 0)),
            'harga_satuan' => max(0, (int) ($item['harga_satuan'] ?? 0)),
            'subtotal' => max(0, (int) ($item['subtotal'] ?? 0)),
        ];
    }

    return $items;
}

function format_berat_id(float $berat): string
{
    return (rtrim(rtrim(number_format($berat, 2, ',', ''), '0'), ',') ?: '0') . ' kg';
}

function format_order_qty_label(array $detailItems, float $totalBerat = 0.0): string
{
    $count = count($detailItems);
    if ($count > 1) {
        $weights = [];
        $dropLoadWithoutWeight = 0;
        foreach ($detailItems as $item) {
            if (!empty($item['berat']) && (float) $item['berat'] > 0) {
                $weights[] = number_format((float) $item['berat'], 2, '.', '');
            } elseif (is_dropoff_service_name((string) ($item['nama_layanan'] ?? ''))) {
                $dropLoadWithoutWeight += max(1, (int) ($item['jumlah'] ?? 1));
            }
        }
        $uniqueWeights = array_values(array_unique($weights));
        if ($dropLoadWithoutWeight > 0) {
            return $dropLoadWithoutWeight . ' load' . (count($uniqueWeights) === 1 ? ' • ' . format_berat_id((float) $uniqueWeights[0]) : '');
        }
        if (count($uniqueWeights) === 1) {
            return $count . ' item • ' . format_berat_id((float) $uniqueWeights[0]);
        }
        return $count . ' item gabungan';
    }

    if ($count === 1) {
        $only = $detailItems[0];
        if (!empty($only['berat']) && (float) $only['berat'] > 0) {
            return format_berat_id((float) $only['berat']);
        }
        $qty = max(1, (int) ($only['jumlah'] ?? 1));
        if (is_dropoff_service_name((string) ($only['nama_layanan'] ?? ''))) {
            return $qty . ' load';
        }
        return $qty . ' pcs';
    }

    return $totalBerat > 0 ? format_berat_id($totalBerat) : 'item';
}
