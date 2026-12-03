<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$passed = 0;
$failed = 0;

function assert_true(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "[PASS] {$label}\n");
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

function assert_same(mixed $expected, mixed $actual, string $label): void
{
    assert_true($expected === $actual, $label . ($expected === $actual ? '' : ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')'));
}

// 1. Lint semua file PHP
$phpFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
$phpCount = 0;
$lintErrors = [];
foreach ($phpFiles as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
        $phpCount++;
        $cmd = PHP_BINARY . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1';
        $output = [];
        $code = 0;
        exec($cmd, $output, $code);
        if ($code !== 0) {
            $lintErrors[] = $file->getPathname() . ': ' . implode(' ', $output);
        }
    }
}
assert_true($phpCount > 0 && $lintErrors === [], "PHP syntax lint ({$phpCount} files)");
if ($lintErrors !== []) {
    foreach ($lintErrors as $err) {
        fwrite(STDERR, "  -> {$err}\n");
    }
}

// 2. Uji helper & validasi
require_once $root . '/includes/helpers.php';
require_once $root . '/includes/validation.php';
require_once $root . '/backend/helpers/PhoneHelper.php';

$variants = password_reset_phone_variants('08123456789');
assert_true(in_array('08123456789', $variants, true) && in_array('628123456789', $variants, true), 'PhoneHelper generates 08 & 62 variants');
assert_same('628123456789', normalize_phone_to_62('0812-3456-789'), 'PhoneHelper normalizes local phone to 62');

// 3. Uji DatabaseException & map_api_exception (SQLSTATE mapping & tanpa kebocoran detail SQL)
[$stUnique, $pUnique] = map_api_exception(new DatabaseException('Query gagal: duplicate key value violates unique constraint', '23505'));
assert_same(409, $stUnique, 'SQLSTATE 23505 maps to HTTP 409');
assert_same('Data unik sudah digunakan', $pUnique['error'], 'SQLSTATE 23505 hides raw SQL error');

[$stFk, $pFk] = map_api_exception(new DatabaseException('Query gagal: fk violation', '23503'));
assert_same(409, $stFk, 'SQLSTATE 23503 maps to HTTP 409');

[$stCk, $pCk] = map_api_exception(new DatabaseException('Query gagal: check constraint', '23514'));
assert_same(422, $stCk, 'SQLSTATE 23514 maps to HTTP 422');

[$stGen, $pGen] = map_api_exception(new DatabaseException('Query gagal: syntax error at or near SECRET_TABLE', '42601'));
assert_same(500, $stGen, 'Unknown SQLSTATE maps to HTTP 500');
assert_true(!str_contains($pGen['error'], 'SECRET_TABLE'), 'Generic DB error does not leak SQL details');

// 4. Uji CSRF helper
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$_SESSION = [];
$tok = ensure_csrf_token();
assert_true(strlen($tok) === 64, 'ensure_csrf_token generates 64-char hex token');
assert_true(str_contains(csrf_field(), $tok), 'csrf_field embeds session CSRF token');
$_POST['csrf_token'] = $tok;
assert_true(verify_form_csrf(), 'verify_form_csrf accepts valid token');
$_POST['csrf_token'] = 'wrong-token';
assert_true(!verify_form_csrf(), 'verify_form_csrf rejects mismatched token');
unset($_POST['csrf_token']);

// 5. Uji helper data layer
require_once $root . '/includes/data.php';

assert_same('Selamat pagi', salam_waktu(strtotime('2026-12-02 07:00:00')), 'salam_waktu morning');
assert_same('Selamat siang', salam_waktu(strtotime('2026-12-02 12:30:00')), 'salam_waktu noon');
assert_same('Selamat sore', salam_waktu(strtotime('2026-12-02 16:00:00')), 'salam_waktu afternoon');
assert_same('Selamat malam', salam_waktu(strtotime('2026-12-02 21:00:00')), 'salam_waktu night');
assert_same('Rp 16.000', format_rupiah(16000), 'format_rupiah formatting');
assert_same('Siap Diambil', work_status_meta('siap_diambil')['label'], 'work_status_meta mapping');

$_SESSION['services'] = [
    ['nama' => 'Cuci', 'tarif' => 8000],
    ['nama' => 'Kering', 'tarif' => 11000],
];
$rates = koin_unit_rates();
assert_same(['cuci' => 8000, 'kering' => 11000], $rates, 'koin_unit_rates reads dynamic rates from services');

// 6. Uji konsistensi schema REBUILD vs JadwalShiftController
$rebuildSql = file_get_contents($root . '/database/REBUILD_kino_coin_laundry2_FINAL.sql') ?: '';
$jadwalCtrl = file_get_contents($root . '/backend/controllers/JadwalShiftController.php') ?: '';
assert_true(
    str_contains($rebuildSql, 'UNIQUE (id_kasir, id_shift, tanggal)')
    && str_contains($jadwalCtrl, 'ON CONFLICT (id_kasir, id_shift, tanggal)'),
    'REBUILD SQL unique key matches JadwalShiftController ON CONFLICT'
);

// 7. Uji proteksi otorisasi PelangganController & logout.php tidak memakai session partial clear
$pelangganCtrl = file_get_contents($root . '/backend/controllers/PelangganController.php') ?: '';
assert_true(
    str_contains($pelangganCtrl, "in_array((\$u['role'] ?? ''), ['pemilik', 'kasir'], true)"),
    'PelangganController enforces pemilik/kasir role'
);

$logoutSrc = file_get_contents($root . '/logout.php') ?: '';
assert_true(
    str_contains($logoutSrc, '$_SESSION = []') && str_contains($logoutSrc, 'session_destroy()'),
    'logout.php clears $_SESSION and calls session_destroy()'
);

// 8. Uji str_contains tidak ada fallback password hardcoded '12345678' di database.php
$dbCfgSrc = file_get_contents($root . '/backend/config/database.php') ?: '';
assert_true(
    !str_contains($dbCfgSrc, "'12345678'"),
    'backend/config/database.php has no hardcoded default password'
);

// 9. Uji perbaikan regresi UI/keamanan utama
$kasirTrxNew = file_get_contents($root . '/kasir/transaksi-baru.php') ?: '';
assert_true(
    str_contains($kasirTrxNew, 'name="jenis_pembayaran"') && str_contains($kasirTrxNew, 'csrf_field()'),
    'kasir/transaksi-baru.php supports Cash/QRIS and form CSRF'
);

$adminPresensi = file_get_contents($root . '/admin/presensi.php') ?: '';
assert_true(
    str_contains($adminPresensi, '$lastMonth') && !str_contains($adminPresensi, '$logs = []; // Empty state'),
    'admin/presensi.php filters periods using real dates'
);

$landingSrc = file_get_contents($root . '/index.php') ?: '';
assert_true(
    str_contains($landingSrc, 'module=riwayat&action=tracking'),
    'index.php integrates public order tracking'
);

$footerSrc = file_get_contents($root . '/includes/footer.php') ?: '';
assert_true(
    str_contains($footerSrc, 'action="../logout.php"') && str_contains($footerSrc, 'csrf_field()'),
    'includes/footer.php uses POST + CSRF for logout modal'
);

// 10. Uji deteksi keterlambatan kasir & format durasi
assert_same('12 menit', format_durasi_menit(12), 'format_durasi_menit formats minutes');
assert_same('1 jam', format_durasi_menit(60), 'format_durasi_menit formats exact hour');
assert_same('1 jam 15 menit', format_durasi_menit(75), 'format_durasi_menit formats hours and minutes');

$onTime = calculate_shift_lateness('2026-12-02 06:15:00', '06:00:00', '12:00:00', '2026-12-02');
assert_same(15, $onTime['menit_terlambat'], 'calculate_shift_lateness computes exact 15m boundary delay');
assert_same(false, $onTime['terlambat'], 'calculate_shift_lateness treats <= 15m as on-time');
assert_same('Tepat Waktu', $onTime['status_kehadiran'], 'calculate_shift_lateness labels <= 15m Tepat Waktu');

$late = calculate_shift_lateness('2026-12-02 06:16:00', '06:00:00', '12:00:00', '2026-12-02');
assert_same(16, $late['menit_terlambat'], 'calculate_shift_lateness computes > 15m delay');
assert_same(true, $late['terlambat'], 'calculate_shift_lateness marks 16m as terlambat');
assert_same('Terlambat', $late['status_kehadiran'], 'calculate_shift_lateness labels > 15m Terlambat');

$overnight = calculate_shift_lateness('2026-12-03 00:20:00', '18:00:00', '06:00:00', null);
assert_same(380, $overnight['menit_terlambat'], 'calculate_shift_lateness resolves overnight shift start on previous day');
assert_same(true, $overnight['terlambat'], 'calculate_shift_lateness marks overnight late check-in');

// 11. Uji db_kasir_closed_today per id_shift (kasir boleh tugas 2 shift berbeda pada hari sama)
$GLOBALS['kino_shift_roster_snapshot'] = [
    'rows' => [
        ['nama_kasir' => 'Ani', 'id_shift' => 1, 'status' => 'selesai'],
        ['nama_kasir' => 'Ani', 'id_shift' => 3, 'status' => 'belum_mulai'],
    ],
    'configured' => true,
];
$_SESSION['presensi'] = [
    [
        'kasir' => 'Ani',
        'id_shift' => 1,
        'filter_date' => date('Y-m-d'),
        'status' => 'Selesai',
    ],
];
assert_true(db_kasir_closed_today('Ani', 1) === true, 'db_kasir_closed_today returns true for already-closed shift');
assert_true(db_kasir_closed_today('Ani', 3) === false, 'db_kasir_closed_today does not lock a different shift on same day');
unset($GLOBALS['kino_shift_roster_snapshot'], $_SESSION['presensi']);

// 12. Uji regresi XSS laporan, username case-insensitive, dan endpoint pantauan kehadiran
$adminLaporan = file_get_contents($root . '/admin/laporan.php') ?: '';
assert_true(
    str_contains($adminLaporan, 'json_encode($periode')
    && !str_contains($adminLaporan, "'<?= htmlspecialchars(\$periode) ?>'"),
    'admin/laporan.php safely encodes filter period into JS'
);

$penggunaCtrl = file_get_contents($root . '/backend/controllers/PenggunaController.php') ?: '';
assert_true(
    str_contains($penggunaCtrl, 'LOWER(username) = LOWER(?)'),
    'PenggunaController enforces case-insensitive username uniqueness'
);

$shiftOpCtrl = file_get_contents($root . '/backend/controllers/ShiftOperasionalController.php') ?: '';
assert_true(
    str_contains($shiftOpCtrl, 'pantauan-hari-ini'),
    'ShiftOperasionalController exposes pantauan-hari-ini attendance endpoint'
);

// 13. Uji audit selisih kas, Cash/QRIS per shift, filter Selisih, dan preservasi form POS
$rekapCtrl = file_get_contents($root . '/backend/controllers/DashboardRekapController.php') ?: '';
assert_true(
    str_contains($rekapCtrl, "'total_cash'") && str_contains($rekapCtrl, "'total_qris'"),
    'DashboardRekapController returns per-shift total_cash and total_qris'
);

$dataLayerSrc = file_get_contents($root . '/includes/data.php') ?: '';
assert_true(
    str_contains($dataLayerSrc, "'Selisih'") && str_contains($dataLayerSrc, "'total_fisik'"),
    'includes/data.php marks non-zero cash discrepancies with Selisih status'
);

$adminIndexSrc = file_get_contents($root . '/admin/index.php') ?: '';
assert_true(
    str_contains($adminIndexSrc, 'Kas Sistem:') && str_contains($adminIndexSrc, 'Kas Fisik:'),
    'admin/index.php displays Kas Sistem, Kas Fisik, and discrepancy status'
);

assert_true(
    str_contains($adminPresensi, 'filter=Selisih') && str_contains($adminPresensi, 'Kas Sesuai'),
    'admin/presensi.php supports Selisih filter and displays cash reconciliation'
);

assert_true(
    str_contains($kasirTrxNew, '__POSTED_EXTRAS') && str_contains($kasirTrxNew, '__POSTED_PAID'),
    'kasir/transaksi-baru.php preserves posted extra services and paid amount'
);

// 14. Uji aturan QRIS tetap memakai koin & gabungan Drop + Kering + Lipat dalam 1 nota
assert_true(is_dropoff_service_name('Cuci Kering Drop Off') === true, 'is_dropoff_service_name detects Drop Off');
assert_true(is_dropoff_service_name('Kering') === false, 'is_dropoff_service_name preserves regular coin Kering');

$comboDetailItems = decode_detail_items_json(json_encode([
    ['id_layanan' => 6, 'nama_layanan' => 'Cuci Kering Drop Off', 'berat' => 5, 'jumlah' => 1, 'jumlah_koin' => 0, 'harga_satuan' => 20000, 'subtotal' => 20000],
    ['id_layanan' => 2, 'nama_layanan' => 'Kering', 'berat' => 5, 'jumlah' => 1, 'jumlah_koin' => 1, 'harga_satuan' => 10000, 'subtotal' => 10000],
    ['id_layanan' => 7, 'nama_layanan' => 'Lipat', 'berat' => 5, 'jumlah' => 1, 'jumlah_koin' => 0, 'harga_satuan' => 1500, 'subtotal' => 7500],
]));
assert_same(3, count($comboDetailItems), 'decode_detail_items_json decodes 3 combined line items');
assert_same('3 item • 5 kg', format_order_qty_label($comboDetailItems, 15.0), 'format_order_qty_label summarizes identical bag weights cleanly');

$mappedComboQris = map_api_transaction_row([
    'id_transaksi' => 999,
    'no_invoice' => 'INV-TEST-COMBO',
    'tanggal_transaksi' => '2026-12-02 17:00:00',
    'nama_pelanggan' => 'Budi',
    'no_hp' => '081234567890',
    'nama_kasir' => 'Sarah Kasir',
    'nama_shift' => 'Siang',
    'total_bayar' => 37500,
    'jumlah_dibayar' => 37500,
    'uang_kembalian' => 0,
    'jenis_pembayaran' => 'qris',
    'status_pembayaran' => 'lunas',
    'status_pengerjaan' => 'antri',
    'total_berat' => 15.0,
    'total_koin' => 1,
    'koin_cuci' => 0,
    'koin_kering' => 1,
    'layanan' => 'Cuci Kering Drop Off + Kering + Lipat',
    'detail_items' => $comboDetailItems,
]);
assert_same('QRIS', $mappedComboQris['metode'], 'map_api_transaction_row preserves QRIS payment method');
assert_same(1, $mappedComboQris['koin_kering'], 'map_api_transaction_row keeps machine coins when paid via QRIS');
assert_same('GABUNGAN', $mappedComboQris['kategori'], 'map_api_transaction_row classifies Drop Off + Kering + Lipat as GABUNGAN');
assert_same(3, count($mappedComboQris['detail_items']), 'map_api_transaction_row keeps all 3 line items in 1 invoice');

$trxCtrlSrc = file_get_contents($root . '/backend/controllers/TransaksiController.php') ?: '';
$selfCtrlSrc = file_get_contents($root . '/backend/controllers/PelangganSelfController.php') ?: '';
$riwayatCtrlSrc = file_get_contents($root . '/backend/controllers/RiwayatController.php') ?: '';
$styleCssSrc = file_get_contents($root . '/assets/css/style.css') ?: '';
assert_true(
    str_contains($trxCtrlSrc, 'detail_items')
    && str_contains($selfCtrlSrc, 'detail_items')
    && str_contains($riwayatCtrlSrc, 'detail_items'),
    'Transaction endpoints return structured detail_items for single-invoice breakdown'
);
assert_true(
    str_contains($kasirTrxNew, 'drop_kering_lipat')
    && str_contains($kasirTrxNew, 'qrisCoinNotice')
    && str_contains($kasirTrxNew, 'invoiceBreakdownBox'),
    'kasir/transaksi-baru.php includes Drop+Kering+Lipat combo, QRIS coin notice, and 1-nota breakdown'
);
assert_true(
    str_contains($styleCssSrc, '.toast-info') && str_contains($styleCssSrc, '.receipt-items'),
    'assets/css/style.css defines .toast-info and receipt line item styling'
);

// 15. Uji fitur Drop Off 7 kg/load, Tambah Lipat step 0.1, & Rekap Drop Off Harian (Pemilik & Kasir)
assert_same('2 load', format_order_qty_label([
    ['nama_layanan' => 'Cuci Kering Drop Off', 'berat' => null, 'jumlah' => 2],
], 0.0), 'format_order_qty_label shows load count for Drop Off without Lipat weight');
assert_same('1 load • 3,2 kg', format_order_qty_label([
    ['nama_layanan' => 'Cuci Kering Drop Off', 'berat' => null, 'jumlah' => 1],
    ['nama_layanan' => 'Lipat', 'berat' => 3.2, 'jumlah' => 1],
], 3.2), 'format_order_qty_label formats Drop Off load combined with decimal Lipat kg');

$dropMigrationSql = file_get_contents($root . '/database/migrations/20261202_dropoff_7kg.sql') ?: '';
assert_true(
    str_contains($dropMigrationSql, 'berat_standar = 7.00')
    && str_contains($rebuildSql, "('Cuci Kering Drop Off', 20000, 7.00, 0, '1 hari', TRUE)"),
    'SQL migration and REBUILD schema set Cuci Kering Drop Off standard weight to 7.00 kg'
);
assert_true(
    str_contains($trxCtrlSrc, "isset(\$item['jumlah'])") && str_contains($trxCtrlSrc, '!isset($item[\'berat\'])'),
    'TransaksiController supports direct jumlah load input for Drop Off'
);
assert_true(
    str_contains($rekapCtrl, 'dropoff-harian') && str_contains($rekapCtrl, '$showOmzet = ($role === \'pemilik\')'),
    'DashboardRekapController exposes dropoff-harian endpoint and omits omzet for kasir'
);
assert_true(
    str_contains($kasirTrxNew, 'dropoff_tambah_lipat')
    && str_contains($kasirTrxNew, 'step="0.1"')
    && str_contains($kasirTrxNew, 'min="0.1"'),
    'kasir/transaksi-baru.php provides optional Tambah Lipat checkbox with step 0.1 kg decimal input'
);

$adminDropOffPage = file_get_contents($root . '/admin/dropoff-harian.php') ?: '';
$kasirDropOffPage = file_get_contents($root . '/kasir/dropoff-harian.php') ?: '';
$appJsSrc = file_get_contents($root . '/assets/js/app.js') ?: '';
assert_true(
    str_contains($adminDropOffPage, 'db_rekap_dropoff_harian')
    && str_contains($adminDropOffPage, 'copyDropOffWa')
    && str_contains($adminDropOffPage, 'exportDropOffCSV'),
    'admin/dropoff-harian.php renders grouped Drop Off report, WA copy, and CSV export'
);
assert_true(
    str_contains($kasirDropOffPage, 'db_rekap_dropoff_harian')
    && str_contains($kasirDropOffPage, 'copyDropOffWa')
    && !str_contains($kasirDropOffPage, 'total_omzet')
    && !str_contains($kasirDropOffPage, 'total_bayar'),
    'kasir/dropoff-harian.php renders kasir Drop Off report with WA copy and without omzet totals'
);
assert_true(
    str_contains($appJsSrc, "const lines = ['data drop off ' + String(dateDdMm || '')];"),
    'assets/js/app.js buildDropOffWaText uses compact data drop off DD/MM WhatsApp format'
);

// 14. Uji regresi audit keamanan & logika (actor, api_client, sweep, roster, pelanggan)
$pelangganLoginSrc = file_get_contents($root . '/pelanggan/login.php') ?: '';
$pelangganDaftarSrc = file_get_contents($root . '/pelanggan/daftar.php') ?: '';
$apiClientSrc = file_get_contents($root . '/includes/api_client.php') ?: '';
$shiftOpCtrlSrc = file_get_contents($root . '/backend/controllers/ShiftOperasionalController.php') ?: '';
$adminLaporanSrc = file_get_contents($root . '/admin/laporan.php') ?: '';

assert_true(
    !str_contains($pelangganLoginSrc, "\$_SESSION['user_id'] = \$_SESSION['customer_id']")
    && !str_contains($pelangganDaftarSrc, "\$_SESSION['user_id'] = \$_SESSION['customer_id']"),
    'pelanggan/login.php and daftar.php do not alias customer_id onto staff user_id'
);
assert_true(
    str_contains($apiClientSrc, "'pelanggan-self'    => 'PelangganSelfController.php'"),
    'includes/api_client.php registers pelanggan-self controller'
);
assert_same(
    1,
    substr_count($shiftOpCtrlSrc, "if (\$action === 'sweep')"),
    'ShiftOperasionalController has exactly one sweep handler'
);
assert_true(
    str_contains($jadwalCtrl, "WHEN jadwal_shift.status IN ('dimulai', 'selesai') THEN jadwal_shift.status"),
    'JadwalShiftController preserves dimulai/selesai statuses when saving roster'
);
assert_true(
    str_contains($trxCtrlSrc, "trim((string) (\$customer['nama_pelanggan'] ?? '')) === ''"),
    'TransaksiController does not overwrite existing customer name on checkout'
);
assert_true(
    !str_contains($adminLaporanSrc, 'Kosong (Test)'),
    'admin/laporan.php does not render Kosong (Test) chip'
);

// 15. Uji hardening kesiapan deploy (.htaccess root, session middleware, proxy HTTPS)
$rootHtaccess = file_get_contents($root . '/.htaccess') ?: '';
$sessionMwSrc = file_get_contents($root . '/backend/middleware/session.php') ?: '';
$loginKasirSrc = file_get_contents($root . '/login-kasir.php') ?: '';
$loginPemilikSrc = file_get_contents($root . '/login-pemilik.php') ?: '';
$headerSrc = file_get_contents($root . '/includes/header.php') ?: '';

assert_true(
    str_contains($rootHtaccess, 'Options -Indexes')
    && str_contains($rootHtaccess, '<FilesMatch "^\.">')
    && str_contains($rootHtaccess, 'X-Content-Type-Options'),
    'root .htaccess disables directory listing, blocks dotfiles/.env, and sets security headers'
);
assert_true(
    str_contains($sessionMwSrc, 'HTTP_X_FORWARDED_PROTO'),
    'backend/middleware/session.php supports reverse-proxy HTTPS detection'
);
assert_true(
    !str_contains($loginKasirSrc, 'session_start(')
    && !str_contains($loginPemilikSrc, 'session_start(')
    && !str_contains($pelangganLoginSrc, 'session_start(')
    && !str_contains($pelangganDaftarSrc, 'session_start(')
    && !str_contains($headerSrc, 'session_start(')
    && !str_contains($apiClientSrc, 'session_start('),
    'no page/bootstrap calls bare session_start() bypassing session middleware'
);

fwrite(STDOUT, "\nRingkasan: {$passed} lulus, {$failed} gagal.\n");
exit($failed > 0 ? 1 : 0);
