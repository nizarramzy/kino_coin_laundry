<?php
// Klien API internal in-process untuk halaman PHP di folder includes/, kasir/, dan admin/.
// Memungkinkan PHP memanggil controller di backend/controllers/ secara langsung dalam
// satu proses tanpa request HTTP tambahan, sambil memuat helper dan model dasar yang dibutuhkan.

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../backend/config/database.php';
require_once __DIR__ . '/../backend/models/BaseModel.php';
require_once __DIR__ . '/../backend/models/Layanan.php';
require_once __DIR__ . '/../backend/models/Pengguna.php';
require_once __DIR__ . '/../backend/models/Pelanggan.php';
require_once __DIR__ . '/../backend/models/Shift.php';

// Pastikan sesi PHP aktif sebelum controller berjalan agar data login, role,
// dan token $_SESSION['csrf'] selalu tersedia saat dipanggil lewat api_call().
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Pemetaan whitelist dari nama modul URL ke file controller di folder backend/controllers/.
// Modul yang tidak terdaftar di $map akan ditolak dengan null agar tidak ada file sembarang yang di-include;
// modul 'dashboard' dan 'rekap' sama-sama diarahkan ke DashboardRekapController.php.
function api_controller_file(string $module): ?string
{
    $map = [
        'auth'              => 'AuthController.php',
        'transaksi'         => 'TransaksiController.php',
        'detail-transaksi'  => 'DetailTransaksiController.php',
        'pelanggan'         => 'PelangganController.php',
        'pengguna'          => 'PenggunaController.php',
        'layanan'           => 'LayananController.php',
        'shift'             => 'ShiftController.php',
        'shift-operasional' => 'ShiftOperasionalController.php',
        'dashboard'         => 'DashboardRekapController.php',
        'rekap'             => 'DashboardRekapController.php',
        'riwayat'           => 'RiwayatController.php',
        'jadwal-shift'      => 'JadwalShiftController.php',
    ];
    $file = $map[$module] ?? null;

    return $file ? __DIR__ . '/../backend/controllers/' . $file : null;
}

// Jalankan controller backend secara in-process tanpa membuka koneksi HTTP baru.
// Menyimpan sementara $_GET, REQUEST_METHOD, header CSRF, dan $GLOBALS['kino_api_body'],
// mengeksekusi controller di scope terisolasi, menangkap respons lewat ApiResponse, lalu memulihkannya di blok finally.
// Dipanggil oleh sync_live_database() dan seluruh fungsi db_* di includes/data.php.
function api_call(string $module, string $action, string $method = 'GET', array $query = [], ?array $body = null): array
{
    $file = api_controller_file($module);
    if (!$file || !is_file($file)) {
        return ['status' => 404, 'data' => ['error' => 'Endpoint tidak ditemukan']];
    }

    $prevGet    = $_GET;
    $prevMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $prevToken  = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    $prevInproc = $GLOBALS['kino_api_inproc'] ?? null;
    $prevBody   = $GLOBALS['kino_api_body'] ?? null;

    $_GET = array_merge($query, ['module' => $module, 'action' => $action]);
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['HTTP_X_CSRF_TOKEN'] = (string) ($_SESSION['csrf'] ?? '');

    $GLOBALS['kino_api_inproc'] = true;
    $GLOBALS['kino_api_body']   = $body ?? [];

    $status = 200;
    $payload = [];

    try {
        (static function (string $controllerFile, string $module, string $action): void {
            include $controllerFile;
        })($file, $module, $action);
    } catch (ApiResponse $e) {
        $status  = $e->status;
        $payload = $e->payload;
    } catch (Throwable $e) {
        $status  = 500;
        $payload = ['error' => $e->getMessage()];
    } finally {
        $GLOBALS['kino_api_inproc'] = $prevInproc;
        $GLOBALS['kino_api_body']   = $prevBody;
        $_GET = $prevGet;
        $_SERVER['REQUEST_METHOD'] = $prevMethod;
        if ($prevToken === null) {
            unset($_SERVER['HTTP_X_CSRF_TOKEN']);
        } else {
            $_SERVER['HTTP_X_CSRF_TOKEN'] = $prevToken;
        }
    }

    return ['status' => $status, 'data' => $payload];
}

// Periksa apakah kode status HTTP hasil api_call() berada di rentang sukses (200-299).
// Dipakai oleh fungsi-fungsi di includes/data.php sebelum membaca $response['data'].
function api_ok(array $response): bool
{
    return $response['status'] >= 200 && $response['status'] < 300;
}

// Ambil pesan error yang ramah pengguna dari respons gagal api_call(), atau teks bawaan jika kosong.
// Hasilnya disimpan ke variabel global (seperti $GLOBALS['kino_last_db_error']) untuk ditampilkan di form kasir/admin.
function api_error_message(array $response): string
{
    return (string) ($response['data']['error'] ?? 'Terjadi kesalahan pada backend');
}
