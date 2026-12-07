<?php
declare(strict_types=1);

ini_set('display_errors', '0');

// Penangan sesi berbasis cookie terenkripsi AES-256-GCM agar login tetap awet di Vercel serverless
final class VercelCookieSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private const COOKIE_NAME = 'kino_sess';
    private const SKIP_KEYS = [
        'members'      => true,
        'presensi'     => true,
        'services'     => true,
        'shifts'       => true,
        'shifts_recap' => true,
        'transactions' => true,
        'users'        => true,
    ];

    private string $key;
    private bool $secure;
    private ?string $cachedData = null;
    private ?string $pendingCookie = null;
    private bool $shouldClear = false;

    // Siapkan kunci enkripsi dari variabel lingkungan dan deteksi apakah koneksi memakai HTTPS
    public function __construct()
    {
        $secret = (string) (getenv('DB_PASSWORD') ?: getenv('POSTGRES_PASSWORD') ?: 'kino-fallback-key');
        $this->key = hash('sha256', $secret . '|kino-coin-laundry-sess-v1', true);
        $this->secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    // Tulis header Set-Cookie kino_sess atau hapus cookie saat respons selesai dikirim
    public function emitCookieHeader(): void
    {
        if (headers_sent()) {
            return;
        }
        if ($this->pendingCookie !== null) {
            setcookie(self::COOKIE_NAME, $this->pendingCookie, [
                'expires'  => time() + 86400 * 7,
                'path'     => '/',
                'secure'   => $this->secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } elseif ($this->shouldClear) {
            $this->clearCookie();
        }
    }

    public function validateId(string $id): bool
    {
        return true;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    // Dekripsi cookie kino_sess menjadi data sesi PHP saat request masuk
    public function read(string $id): string|false
    {
        if ($this->cachedData !== null) {
            return $this->cachedData;
        }
        $raw = $_COOKIE[self::COOKIE_NAME] ?? '';
        if (!is_string($raw) || $raw === '') {
            return '';
        }
        $decoded = base64_decode(strtr($raw, '-_', '+/'), true);
        if ($decoded === false || strlen($decoded) < 28) {
            return '';
        }
        $iv  = substr($decoded, 0, 12);
        $tag = substr($decoded, 12, 16);
        $ct  = substr($decoded, 28);
        $plain = openssl_decrypt($ct, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            return '';
        }
        $payload = @unserialize($plain, ['allowed_classes' => false]);
        if (!is_array($payload) || !isset($payload['d'], $payload['e']) || $payload['e'] < time()) {
            return '';
        }
        $this->cachedData = is_string($payload['d']) ? $payload['d'] : '';
        return $this->cachedData;
    }

    // Enkripsi data sesi (kecuali cache besar di SKIP_KEYS) ke cookie kino_sess
    public function write(string $id, string $data): bool
    {
        $arr = @unserialize($data, ['allowed_classes' => false]);
        if (!is_array($arr)) {
            $arr = [];
        }
        $filtered = array_diff_key($arr, self::SKIP_KEYS);

        if ($filtered === []) {
            $this->pendingCookie = null;
            $this->shouldClear = true;
            return true;
        }

        $packed = serialize([
            'd' => serialize($filtered),
            'e' => time() + 86400 * 7,
        ]);

        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($packed, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ct === false) {
            return false;
        }
        $token = rtrim(strtr(base64_encode($iv . $tag . $ct), '+/', '-_'), '=');
        $this->cachedData = serialize($filtered);
        $this->pendingCookie = $token;
        $this->shouldClear = false;
        return true;
    }

    // Tandai sesi dan cookie kino_sess untuk dihapus saat pengguna logout
    public function destroy(string $id): bool
    {
        $this->cachedData = '';
        $this->pendingCookie = null;
        $this->shouldClear = true;
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return 0;
    }

    private function clearCookie(): bool
    {
        if (!headers_sent()) {
            setcookie(self::COOKIE_NAME, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => $this->secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        return true;
    }
}

// Daftarkan handler cookie sesi dan pastikan cookie dikirim sebelum output dikirim ke browser
ob_start();
ini_set('session.serialize_handler', 'php_serialize');
$sessionHandler = new VercelCookieSessionHandler();
session_set_save_handler($sessionHandler, false);
register_shutdown_function(static function () use ($sessionHandler): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $sessionHandler->emitCookieHeader();
    if (ob_get_level() > 0) {
        ob_end_flush();
    }
});

$projectRoot = dirname(__DIR__);
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$normalized = '/' . ltrim($uriPath, '/');

// Daftar rute URL yang dipetakan ke file halaman PHP atau api/index.php
$routes = [
    '/'                        => 'index.php',
    '/index.php'               => 'index.php',
    '/login-kasir.php'         => 'login-kasir.php',
    '/login-pemilik.php'       => 'login-pemilik.php',
    '/logout.php'              => 'logout.php',
    '/api'                     => 'api/index.php',
    '/api/'                    => 'api/index.php',
    '/api/index.php'           => 'api/index.php',
    '/admin/'                  => 'admin/index.php',
    '/admin/index.php'         => 'admin/index.php',
    '/admin/laporan.php'       => 'admin/laporan.php',
    '/admin/master.php'        => 'admin/master.php',
    '/admin/presensi.php'      => 'admin/presensi.php',
    '/admin/users.php'         => 'admin/users.php',
    '/kasir/'                  => 'kasir/index.php',
    '/kasir/index.php'         => 'kasir/index.php',
    '/kasir/pelanggan.php'     => 'kasir/pelanggan.php',
    '/kasir/rekap.php'         => 'kasir/rekap.php',
    '/kasir/transaksi-baru.php'=> 'kasir/transaksi-baru.php',
    '/kasir/transaksi.php'     => 'kasir/transaksi.php',
    '/pelanggan/'              => 'pelanggan/index.php',
    '/pelanggan/index.php'     => 'pelanggan/index.php',
    '/pelanggan/daftar.php'    => 'pelanggan/daftar.php',
    '/pelanggan/login.php'     => 'pelanggan/login.php',
];

// Kembalikan respons 404 jika URL atau file target tidak ada di peta rute
if (!isset($routes[$normalized])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 Not Found';
    exit;
}

$relativeFile = $routes[$normalized];
$targetFile = $projectRoot . '/' . $relativeFile;

if (!is_file($targetFile)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 Not Found';
    exit;
}

// Sesuaikan variabel server dan direktori kerja lalu jalankan file halaman target
$_SERVER['SCRIPT_FILENAME'] = $targetFile;
$_SERVER['SCRIPT_NAME'] = '/' . $relativeFile;
$_SERVER['PHP_SELF'] = '/' . $relativeFile;

chdir(dirname($targetFile));
require $targetFile;
