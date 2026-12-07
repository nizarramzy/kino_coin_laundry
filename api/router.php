<?php
declare(strict_types=1);

ini_set('display_errors', '0');

// Router utama aplikasi untuk lingkungan serverless Vercel sekaligus handler sesi berbasis cookie.
// Karena fungsi serverless tidak punya penyimpanan file sesi permanen, class VercelCookieSessionHandler
// mengenkripsi isi $_SESSION dengan AES-256-GCM ke cookie 'kino_sess' agar status login tetap bertahan antar-request.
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

    // Konstruktor handler sesi: menurunkan kunci enkripsi SHA-256 32-byte dari DB_PASSWORD/POSTGRES_PASSWORD
    // agar cookie tidak bisa dipalsukan, serta mendeteksi koneksi HTTPS untuk menyetel flag cookie Secure.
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

    // Kirim header Set-Cookie 'kino_sess' berumur 7 hari jika ada data sesi baru, atau hapus cookie saat logout.
    // Dipanggil oleh register_shutdown_function() di bagian bawah setelah session_write_close() dan sebelum output HTML dikirim.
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

    // Dekripsi cookie 'kino_sess' dari browser menjadi string sesi PHP ter-serialize saat request masuk.
    // Memecah IV (12 byte), GCM tag (16 byte), dan ciphertext, lalu memeriksa masa kedaluwarsa sebelum dikembalikan ke session_start().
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

    // Saring cache array besar di SKIP_KEYS (seperti transactions, members, services) agar ukuran cookie tetap muat (<4 KB),
    // lalu enkripsi sisa data login/CSRF ke cookie 'kino_sess' memakai AES-256-GCM.
    // Data cache yang dilewati akan diisi ulang otomatis oleh sync_live_database() di includes/data.php.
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

    // Kosongkan cache internal dan tandai cookie 'kino_sess' agar dihapus saat respons selesai.
    // Berjalan otomatis ketika pengguna keluar melalui logout.php dan memanggil session_destroy().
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

// Aktifkan output buffering dan daftarkan VercelCookieSessionHandler sebagai penyimpan sesi PHP.
// Shutdown function memastikan sesi ditutup dan header Set-Cookie dikirim sebelum isi halaman di-flush ke browser,
// sehingga halaman yang diakses lewat router ini (kasir/, admin/, pelanggan/, api/) tetap mempertahankan sesi login.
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

// Whitelist rute URL yang diizinkan di aplikasi untuk memetakan path request ke file PHP tujuan
// sekaligus memblokir akses langsung ke folder sensitif (misalnya backend/ atau includes/).
// Semua rute halaman utama, kasir/, admin/, pelanggan/, dan endpoint api/index.php terdaftar di sini.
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

// Tolak request dengan status 404 jika path URL tidak ada dalam whitelist $routes
// atau jika file targetnya tidak ditemukan di disk server.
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

// Sesuaikan variabel $_SERVER (SCRIPT_FILENAME, SCRIPT_NAME, PHP_SELF) dan direktori kerja (chdir)
// agar path relatif di dalam file target (seperti '../includes/header.php') tetap berjalan benar, lalu jalankan filenya.
$_SERVER['SCRIPT_FILENAME'] = $targetFile;
$_SERVER['SCRIPT_NAME'] = '/' . $relativeFile;
$_SERVER['PHP_SELF'] = '/' . $relativeFile;

chdir(dirname($targetFile));
require $targetFile;
