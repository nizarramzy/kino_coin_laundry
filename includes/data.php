<?php
// Output buffering to prevent headers already sent
if (ob_get_level() === 0) ob_start();

// Zona waktu operasional toko (WIB). Tanpa ini, PHP memakai UTC server sehingga
// transaksi dini hari WIB bisa tercatat pada tanggal yang salah.
date_default_timezone_set('Asia/Jakarta');

/**
 * Sapaan sesuai jam lokal (WIB), bukan teks statis.
 */
function salam_waktu(?int $timestamp = null): string
{
    $hour = (int) date('G', $timestamp ?? time());

    if ($hour >= 4 && $hour < 11) {
        return 'Selamat pagi';
    }
    if ($hour >= 11 && $hour < 15) {
        return 'Selamat siang';
    }
    if ($hour >= 15 && $hour < 18) {
        return 'Selamat sore';
    }

    return 'Selamat malam';
}

require_once __DIR__ . '/../backend/middleware/session.php';
require_once __DIR__ . '/../backend/config/database.php';
require_once __DIR__ . '/api_client.php';

// Produksi: sembunyikan pesan error mentah PHP dari output HTML dan kirim header keamanan dasar.
if (PHP_SAPI !== 'cli') {
    $appDebug = strtolower(trim((string) ($_ENV['APP_DEBUG'] ?? $_SERVER['APP_DEBUG'] ?? getenv('APP_DEBUG') ?: 'false')));
    if (!in_array($appDebug, ['1', 'true', 'yes'], true)) {
        ini_set('display_errors', '0');
    }
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
    }
}

foreach (['services', 'members', 'transactions', 'users', 'shifts', 'shifts_recap', 'presensi', 'attendance_today', 'customer_queue'] as $session_list) {
    if (!isset($_SESSION[$session_list]) || !is_array($_SESSION[$session_list])) {
        $_SESSION[$session_list] = [];
    }
}

// Inisialisasi token CSRF jika belum ada di sesi
ensure_csrf_token();

/**
 * Supabase berjalan pada zona UTC, sedangkan jam operasional laundry memakai WIB.
 * Tanpa ini, CURRENT_TIME/CURRENT_DATE di query shift meleset 7 jam.
 */
function db_apply_timezone(): void
{
    static $applied = false;
    if ($applied) {
        return;
    }
    $conn = getConnection();
    @pg_query($conn, "SET TIME ZONE 'Asia/Jakarta'");
    $applied = true;
}

/**
 * Ambil tarif satuan koin cuci dan koin kering dari katalog layanan aktif.
 * Fallback ke 7000 dan 10000 hanya jika katalog belum dimuat.
 *
 * @return array{cuci:int, kering:int}
 */
function koin_unit_rates(): array
{
    $cuci = 7000;
    $kering = 10000;
    foreach ($_SESSION['services'] ?? [] as $svc) {
        $name = strtolower(trim((string) ($svc['nama'] ?? '')));
        $tarif = (int) ($svc['tarif'] ?? 0);
        if ($tarif <= 0) {
            continue;
        }
        if ($name === 'cuci') {
            $cuci = $tarif;
        } elseif ($name === 'kering') {
            $kering = $tarif;
        }
    }
    return ['cuci' => $cuci, 'kering' => $kering];
}

/**
 * Label dan badge CSS untuk status pengerjaan cucian.
 *
 * @return array{label:string, class:string}
 */
function work_status_meta(string $status): array
{
    return match (strtolower(trim($status))) {
        'proses'       => ['label' => 'Diproses', 'class' => 'badge-proses'],
        'siap_diambil' => ['label' => 'Siap Diambil', 'class' => 'badge-token'],
        'selesai'      => ['label' => 'Selesai', 'class' => 'badge-lunas'],
        'diambil'      => ['label' => 'Sudah Diambil', 'class' => 'badge-lunas'],
        default        => ['label' => 'Antri', 'class' => 'badge-tunai'],
    };
}

/**
 * Sinkronisasi data real-time langsung dari PostgreSQL lewat endpoint controller.
 */
function api_collect_all(string $module, string $action, array $query = [], int $maxPages = 20): array
{
    $collected = [];
    $page = 1;

    do {
        $response = api_call($module, $action, 'GET', array_merge($query, ['page' => $page]));
        if (!api_ok($response)) {
            return $collected;
        }

        $batch = $response['data']['data'] ?? [];
        if (!is_array($batch) || $batch === []) {
            break;
        }

        $collected = array_merge($collected, $batch);
        $total = (int) ($response['data']['total'] ?? count($collected));
        $limit = (int) ($response['data']['limit'] ?? count($batch));

        if (count($collected) >= $total || $limit <= 0) {
            break;
        }

        $page++;
    } while ($page <= $maxPages);

    return $collected;
}

/**
 * Sinkronisasi seluruh data dari backend (controller API).
 * Semua data halaman berasal dari endpoint backend, bukan query langsung.
 */
function sync_live_database(bool $force = false): bool
{
    static $alreadySynced = false;
    if ($alreadySynced && !$force) {
        return true;
    }
    $alreadySynced = true;

    try {
        $isOwner = strtolower((string) ($_SESSION['role'] ?? '')) === 'pemilik';
        $isKasir = strtolower((string) ($_SESSION['role'] ?? '')) === 'kasir';
        $isCustomer = !empty($_SESSION['customer_id']) && strtolower((string) ($_SESSION['role'] ?? '')) === 'pelanggan';

        // Tutup shift yang tertinggal dari hari sebelumnya supaya tidak "Berjalan" selamanya.
        if (($isOwner || $isKasir) && empty($GLOBALS['kino_sweep_done'])) {
            $GLOBALS['kino_sweep_done'] = true;
            api_call('shift-operasional', 'sweep', 'POST', [], []);
        }

        // 1. Katalog layanan (hanya untuk user terautentikasi)
        if ($isOwner || $isKasir || $isCustomer) {
            $serviceRows = api_collect_all('layanan', 'list');
            if ($serviceRows !== []) {
                $services = [];
                $seen_names = [];
                foreach ($serviceRows as $row) {
                    $nama = (string) $row['nama_layanan'];
                    $nama_key = strtolower(trim($nama));
                    if (isset($seen_names[$nama_key])) {
                        continue;
                    }
                    $seen_names[$nama_key] = true;

                    $jumlahKoin = (int) ($row['jumlah_koin'] ?? 0);
                    $beratStandar = isset($row['berat_standar']) && $row['berat_standar'] !== null
                        ? (float) $row['berat_standar']
                        : null;

                    if (is_dropoff_service_name($nama)) {
                        $kategori = 'DROP_OFF';
                        $label = 'Drop Off & Lipat';
                        $capKg = $beratStandar ?: 7.0;
                        $capStr = rtrim(rtrim(number_format((float) $capKg, 2, ',', ''), '0'), ',');
                        $satuan = 'load (maks ' . $capStr . ' kg)';
                        $pricingMode = 'block';
                        $jumlahKoin = 0;
                    } elseif (stripos($nama, 'lipat') !== false) {
                        $kategori = 'DROP_OFF';
                        $label = 'Drop Off & Lipat';
                        $satuan = 'kg';
                        $pricingMode = 'per_kg';
                    } elseif ($jumlahKoin > 0 || ($beratStandar !== null && $beratStandar > 0)) {
                        $kategori = 'SELF_SERVICE';
                        $label = 'Self Service (Koin Mesin)';
                        $satuan = stripos($nama, 'extra dry') !== false ? '20 menit' : 'putaran';
                        $pricingMode = ($beratStandar !== null && $beratStandar > 0) ? 'block' : 'unit';
                    } else {
                        $kategori = 'ADDITIONAL';
                        $label = 'Additional / Retail';
                        $satuan = 'pcs';
                        $pricingMode = 'unit';
                    }

                    $durasiStr = trim((string) ($row['durasi'] ?? ''));
                    if ($satuan === '') {
                        $desc = $durasiStr;
                    } elseif ($durasiStr !== '' && stripos($durasiStr, $satuan) !== false) {
                        $desc = $durasiStr;
                    } else {
                        $desc = $durasiStr !== '' ? "{$durasiStr} • {$satuan}" : $satuan;
                    }

                    $isDropService = is_dropoff_service_name($nama);
                    $services[] = [
                        'id' => (int) $row['id_layanan'],
                        'kategori' => $kategori,
                        'kategori_label' => $label,
                        'pricing_mode' => $pricingMode,
                        'nama' => $nama,
                        'deskripsi' => $desc,
                        'tarif' => (int) $row['harga'],
                        'berat_standar' => $beratStandar,
                        'is_dropoff' => $isDropService,
                        'jumlah_koin' => $jumlahKoin,
                        'koin_cuci_req' => (stripos($nama, 'cuci') !== false && !$isDropService ? 1 : 0),
                        'koin_kering_req' => ((stripos($nama, 'kering') !== false || stripos($nama, 'extra dry') !== false) && !$isDropService ? 1 : 0),
                        'satuan' => $satuan,
                        'durasi' => $durasiStr,
                        'aktif' => in_array($row['aktif'], [true, 't', 1, '1'], true),
                        'status' => in_array($row['aktif'], [true, 't', 1, '1'], true) ? 'Aktif' : 'Nonaktif',
                        'icon' => '',
                    ];
                }
                if ($services !== []) {
                    $_SESSION['services'] = $services;
                }
            }
        }

        // 2. Akun staf (hanya pemilik yang boleh membaca daftar pengguna)
        if ($isOwner) {
            $userRows = api_collect_all('pengguna', 'list');
            if ($userRows !== []) {
                $users = [];
                foreach ($userRows as $row) {
                    $users[] = [
                        'id' => (int) $row['id_pengguna'],
                        'nama' => (string) $row['nama'],
                        'username' => (string) $row['username'],
                        'role' => ucfirst((string) $row['role']),
                        'email' => $row['username'] . '@kino.com',
                        'password' => '',
                    ];
                }
                $_SESSION['users'] = $users;
            }
        }

        // 3. Pelanggan & kartu member (KHUSUS staf pemilik/kasir — jangan bocor ke pelanggan)
        if ($isOwner || $isKasir) {
            $memberRows = api_collect_all('pelanggan', 'list', ['limit' => 100]);
            $members = [];
            foreach ($memberRows as $row) {
                $members[] = [
                    'id' => (int) $row['id_pelanggan'],
                    'nama' => (string) $row['nama_pelanggan'],
                    'wa' => (string) $row['no_hp'],
                    'kode_kartu' => (string) ($row['kode_kartu'] ?? ''),
                    'is_member' => in_array($row['is_member'], [true, 't', 1, '1'], true),
                    'has_account' => in_array($row['has_account'] ?? false, [true, 't', 1, '1'], true),
                    'tx_count' => (int) ($row['tx_count'] ?? 0),
                    'coin_cuci' => (int) ($row['total_koin'] ?? 0),
                    'coin_kering' => 0,
                    'password' => '',
                ];
            }
            $_SESSION['members'] = $members;
        } elseif ($isCustomer) {
            $_SESSION['members'] = [];
            $selfResp = api_call('pelanggan-self', 'dashboard', 'GET');
            if (api_ok($selfResp) && is_array($selfResp['data']['data'] ?? null)) {
                $selfData = $selfResp['data']['data'];
                $_SESSION['customer_profile'] = $selfData['pelanggan'] ?? [];
                $_SESSION['customer_queue'] = $selfData['antrian'] ?? [];
                $_SESSION['customer_stats'] = $selfData['statistik'] ?? [];
            }
        }

        // 4. Master shift + roster hari ini (khusus staf)
        if ($isOwner || $isKasir) {
            $shiftRows = api_collect_all('shift', 'list');
            $rosterRows = api_collect_all('jadwal-shift', 'list', ['tanggal' => date('Y-m-d')]);

            $rosterByShift = [];
            foreach ($rosterRows as $r) {
                $rosterByShift[(int) $r['id_shift']][] = (string) $r['nama_kasir'];
            }

            if ($shiftRows !== []) {
                $shifts = [];
                $seen_shift = [];
                foreach ($shiftRows as $row) {
                    $nama_shift = (str_starts_with((string) $row['nama_shift'], 'Shift') ? '' : 'Shift ') . $row['nama_shift'];
                    $key = strtolower(trim($nama_shift));
                    if (isset($seen_shift[$key])) {
                        continue;
                    }
                    $seen_shift[$key] = true;

                    $m = substr((string) $row['jam_mulai'], 0, 5);
                    $s = substr((string) $row['jam_selesai'], 0, 5);
                    $roster = $rosterByShift[(int) $row['id_shift']] ?? [];

                    $shifts[] = [
                        'id' => (int) $row['id_shift'],
                        'nama' => $nama_shift,
                        'mulai' => $m,
                        'selesai' => $s,
                        'jam_tampil' => "$m — $s",
                        'staff' => implode(', ', $roster),
                        'staff_list' => array_values($roster),
                    ];
                }
                if ($shifts !== []) {
                    $_SESSION['shifts'] = $shifts;
                }
            }
        }

        // 5. Transaksi (pemilik & kasir: sesuai scope backend; pelanggan: miliknya sendiri)
        if ($isOwner || $isKasir || $isCustomer) {
            $txRows = api_collect_all('transaksi', 'list', [
                'start' => '2000-01-01',
                'end' => date('Y-m-d'),
                'limit' => 100,
            ]);

            $cardByWa = [];
            foreach ($_SESSION['members'] ?? [] as $m) {
                $cardByWa[(string) $m['wa']] = (string) $m['kode_kartu'];
            }

            $txs = [];
            foreach ($txRows as $row) {
                $txs[] = map_api_transaction_row($row, $cardByWa);
            }
            $_SESSION['transactions'] = $txs;
        }

        // 6. Rekap shift & presensi
        if ($isOwner || $isKasir) {
            $recapRows = api_collect_all('rekap', 'shift', [
                'start' => '2000-01-01',
                'end' => date('Y-m-d'),
                'limit' => 100,
            ]);

            $recaps = [];
            $presensi = [];
            foreach ($recapRows as $row) {
                $is_active = ($row['status'] === 'aktif' && empty($row['ditutup_pada']));
                $mulai = strtotime((string) $row['mulai_pada']);
                $selisihVal = (int) ($row['selisih'] ?? 0);
                $recapStatus = $is_active ? 'Aktif' : ($selisihVal !== 0 ? 'Selisih' : 'Valid');
                $totalOmzet = (int) ($row['total_omzet'] ?? 0);
                $totalSistem = (int) ($row['total_sistem'] ?? 0);
                $totalCash = (int) ($row['total_cash'] ?? $totalSistem);
                $totalQris = (int) ($row['total_qris'] ?? max(0, $totalOmzet - $totalCash));

                $recaps[] = [
                    'id' => (int) $row['id_shift_operasional'],
                    'kasir' => (string) $row['nama_kasir'],
                    'shift' => 'Shift ' . $row['nama_shift'],
                    'tanggal' => date('d M Y', $mulai),
                    'trx_count' => (int) $row['jumlah_transaksi'],
                    'total_kg' => (float) $row['total_berat'],
                    'pendapatan' => $totalOmzet,
                    'total_cash' => $totalCash,
                    'total_qris' => $totalQris,
                    'koin_cuci' => (int) ($row['total_koin_cuci'] ?? $row['total_koin'] ?? 0),
                    'koin_kering' => (int) ($row['total_koin_kering'] ?? 0),
                    'status' => $recapStatus,
                    'total_sistem' => $totalSistem,
                    'total_fisik' => $row['total_fisik'] !== null ? (int) $row['total_fisik'] : null,
                    'selisih' => $selisihVal,
                    'catatan' => (string) ($row['catatan'] ?? ''),
                ];

                $presensi[] = [
                    'id' => (int) $row['id_shift_operasional'],
                    'id_shift' => (int) ($row['id_shift'] ?? 0),
                    'kasir' => (string) $row['nama_kasir'],
                    'shift' => 'Shift ' . $row['nama_shift'],
                    'tanggal' => date('d M Y', $mulai),
                    'filter_date' => date('Y-m-d', $mulai),
                    'jam_masuk' => date('H:i', $mulai),
                    'jam_keluar' => $row['ditutup_pada'] ? date('H:i', strtotime((string) $row['ditutup_pada'])) : null,
                    'status' => $is_active ? 'Berjalan' : 'Selesai',
                    'status_kas' => $recapStatus,
                    'total_omzet' => $totalOmzet,
                    'total_cash' => $totalCash,
                    'total_qris' => $totalQris,
                    'total_sistem' => $totalSistem,
                    'total_fisik' => $row['total_fisik'] !== null ? (int) $row['total_fisik'] : null,
                    'selisih' => $row['selisih'] !== null ? (int) $row['selisih'] : null,
                    'jadwal_mulai' => (string) ($row['jam_mulai_jadwal'] ?? ''),
                    'menit_terlambat' => (int) ($row['menit_terlambat'] ?? 0),
                    'terlambat' => !empty($row['terlambat']),
                    'status_kehadiran' => (string) ($row['status_kehadiran'] ?? 'Tepat Waktu'),
                    'catatan' => (string) ($row['catatan'] ?? ''),
                ];
            }
            $_SESSION['shifts_recap'] = $recaps;
            $_SESSION['presensi'] = $presensi;
        }

        // 7. Pantauan kehadiran & keterlambatan hari ini (khusus pemilik)
        if ($isOwner) {
            $attResp = api_call('shift-operasional', 'pantauan-hari-ini', 'GET');
            if (api_ok($attResp) && is_array($attResp['data']['data'] ?? null)) {
                $_SESSION['attendance_today'] = $attResp['data']['data'];
            }
        } else {
            $_SESSION['attendance_today'] = [];
        }

        return true;
    } catch (Throwable $e) {
        error_log('API sync error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Memetakan baris respons API transaksi ke struktur tampilan UI konsisten.
 */
function map_api_transaction_row(array $row, array $cardByWa = []): array
{
    $layananText = (string) ($row['layanan'] ?? '');
    $detailItems = decode_detail_items_json($row['detail_items'] ?? []);

    $hasDropOrLipat = is_dropoff_service_name($layananText) || stripos($layananText, 'lipat') !== false;
    $hasKoinService = false;

    $totalKoin = (int) ($row['total_koin'] ?? 0);
    if (isset($row['koin_cuci']) || isset($row['koin_kering'])) {
        $koin_cuci = (int) ($row['koin_cuci'] ?? 0);
        $koin_kering = (int) ($row['koin_kering'] ?? 0);
    } else {
        $adaCuci = stripos($layananText, 'cuci') !== false && !is_dropoff_service_name($layananText);
        $adaKering = stripos($layananText, 'kering') !== false && !is_dropoff_service_name($layananText);
        $adaExtraDry = stripos($layananText, 'extra dry') !== false;
        if ($adaCuci && $adaKering) {
            $koin_cuci = (int) ceil($totalKoin / 2);
            $koin_kering = $totalKoin - $koin_cuci;
        } elseif ($adaCuci) {
            $koin_cuci = $totalKoin;
            $koin_kering = 0;
        } elseif ($adaKering || $adaExtraDry) {
            $koin_cuci = 0;
            $koin_kering = $totalKoin;
        } else {
            $koin_cuci = $totalKoin;
            $koin_kering = 0;
        }
    }

    if (($koin_cuci + $koin_kering) > 0 || stripos($layananText, 'extra') !== false) {
        $hasKoinService = true;
    }

    if ($hasDropOrLipat && $hasKoinService) {
        $kategori_trx = 'GABUNGAN';
        $layanan_tipe = 'Gabungan (Koin + Drop Off/Lipat)';
    } elseif ($hasDropOrLipat) {
        $kategori_trx = 'DROP_OFF';
        $layanan_tipe = 'Drop Off & Lipat';
    } elseif ($hasKoinService || stripos($layananText, 'cuci') !== false || stripos($layananText, 'kering') !== false) {
        $kategori_trx = 'SELF_SERVICE';
        $layanan_tipe = 'Self Service (Koin Mesin)';
    } else {
        $kategori_trx = 'ADDITIONAL';
        $layanan_tipe = 'Additional / Retail';
    }

    $berat = (float) ($row['total_berat'] ?? 0);
    $waktu = strtotime((string) ($row['tanggal_transaksi'] ?? 'now'));
    $jenisPembayaran = strtolower((string) ($row['jenis_pembayaran'] ?? 'cash'));
    $metodeLabel = $jenisPembayaran === 'qris' ? 'QRIS' : 'Cash';
    $noHp = (string) ($row['no_hp'] ?? '');

    return [
        'id_transaksi' => (int) ($row['id_transaksi'] ?? 0),
        'id' => (string) ($row['no_invoice'] ?? ''),
        'pelanggan' => (string) ($row['nama_pelanggan'] ?? ''),
        'wa' => $noHp,
        'kode_kartu' => (string) ($row['kode_kartu'] ?? ($cardByWa[$noHp] ?? '')),
        'layanan' => $layananText !== '' ? $layananText : 'Cuci Kering',
        'layanan_tipe' => $layanan_tipe,
        'kategori' => $kategori_trx,
        'kuantitas' => format_order_qty_label($detailItems, $berat),
        'detail_items' => $detailItems,
        'berat' => $berat,
        'qty_num' => $berat > 0 ? ($berat / 7.5) : 0,
        'total_biaya' => (int) ($row['total_bayar'] ?? 0),
        'jenis_pembayaran' => $jenisPembayaran,
        'metode' => $metodeLabel,
        'jumlah_dibayar' => (int) ($row['jumlah_dibayar'] ?? ($row['total_bayar'] ?? 0)),
        'uang_kembalian' => (int) ($row['uang_kembalian'] ?? 0),
        'sisa_bayar' => (int) ($row['sisa_bayar'] ?? 0),
        'koin_cuci' => $koin_cuci,
        'koin_kering' => $koin_kering,
        'total_bayar' => (int) ($row['total_bayar'] ?? 0),
        'status' => ucfirst((string) (($row['status_pembayaran'] ?? '') ?: 'lunas')),
        'status_pengerjaan' => (string) ($row['status_pengerjaan'] ?? 'antri'),
        'kasir' => (string) ($row['nama_kasir'] ?? ''),
        'shift' => 'Shift ' . ($row['nama_shift'] ?? ''),
        'waktu' => date('H:i', $waktu) . ' WIB',
        'tanggal' => date('d M Y', $waktu),
        'filter_date' => date('Y-m-d', $waktu),
    ];
}

/**
 * Menyimpan transaksi baru melalui controller backend.
 */
function db_save_transaction(array $data): ?string
{
    if (empty($_SESSION['user_id'])) {
        $GLOBALS['kino_last_db_error'] = 'Sesi login tidak valid. Silakan login ulang.';
        return null;
    }

    $details = [];
    if (!empty($data['items']) && is_array($data['items'])) {
        $details = $data['items'];
    } else {
        $mode = $data['pricing_mode'] ?? 'unit';
        if ($mode === 'unit') {
            $unitQty = max(1, (int) ($data['qty'] ?? 1));
            $details[] = [
                'id_layanan' => (int) ($data['service_id'] ?? 1),
                'jumlah' => $unitQty,
            ];
        } else {
            $details[] = [
                'id_layanan' => (int) ($data['service_id'] ?? 1),
                'berat' => (float) ($data['berat'] ?? 7.0),
            ];
        }
    }

    foreach (($data['addons'] ?? []) as $addon) {
        $details[] = [
            'id_layanan' => (int) $addon['id'],
            'jumlah' => max(1, (int) $addon['qty']),
        ];
    }

    $paymentMethod = strtolower(trim((string) ($data['metode'] ?? 'cash')));
    if (!in_array($paymentMethod, ['cash', 'qris'], true)) {
        $paymentMethod = 'cash';
    }
    $paidAmount = isset($data['jumlah_dibayar'])
        ? (int) $data['jumlah_dibayar']
        : (int) ($data['total_bayar'] ?? 0);

    $response = api_call('transaksi', 'create', 'POST', [], [
        'nama_pelanggan' => (string) ($data['nama'] ?? ''),
        'no_hp' => (string) ($data['wa'] ?? ''),
        'detail_transaksi' => $details,
        'jenis_pembayaran' => $paymentMethod,
        'jumlah_dibayar' => $paidAmount,
    ]);

    if (!api_ok($response)) {
        $GLOBALS['kino_last_db_error'] = api_error_message($response);
        return null;
    }

    $GLOBALS['kino_last_tx_data'] = $response['data']['data'] ?? null;
    sync_live_database(true);

    return (string) ($response['data']['data']['no_invoice'] ?? '');
}

/**
 * Mendaftarkan pelanggan baru melalui controller backend.
 */
function db_save_member(string $nama, string $wa, ?string $password = null): ?array
{
    $payload = [
        'nama_pelanggan' => $nama,
        'no_hp' => $wa,
    ];
    if ($password !== null && $password !== '') {
        $payload['password'] = $password;
    }

    $response = api_call('pelanggan', 'create', 'POST', [], $payload);

    if (!api_ok($response)) {
        $GLOBALS['kino_last_db_error'] = api_error_message($response);
        return null;
    }

    $created = $response['data']['data'] ?? [];
    sync_live_database(true);

    $member = null;
    foreach ($_SESSION['members'] ?? [] as $m) {
        if ((int) ($m['id'] ?? 0) === (int) ($created['id_pelanggan'] ?? 0) || (string) ($m['wa'] ?? '') === $wa) {
            $member = $m;
            break;
        }
    }

    return [
        'id' => (int) ($created['id_pelanggan'] ?? $member['id'] ?? 0),
        'nama' => (string) ($created['nama_pelanggan'] ?? $member['nama'] ?? $nama),
        'wa' => (string) ($created['no_hp'] ?? $member['wa'] ?? $wa),
        'kode_kartu' => (string) ($created['kode_kartu'] ?? $member['kode_kartu'] ?? ''),
    ];
}

/**
 * Ambil shift operasional yang sedang AKTIF milik kasir tertentu.
 */
function db_active_shift(string $kasir_name = ''): ?array
{
    $response = api_call('shift-operasional', 'current', 'GET');

    if (!api_ok($response)) {
        return null;
    }

    $row = $response['data']['data'] ?? null;
    if (!is_array($row) || empty($row['id_shift_operasional'])) {
        return null;
    }

    // Shift yang masih berjalan di hari yang sama TIDAK ditutup paksa:
    // kasir mungkin masih melayani pelanggan melewati jam selesai.
    $mulaiTs = strtotime((string) ($row['mulai_pada'] ?? ''));
    $jamSelesai = (string) ($row['jam_selesai'] ?? '');
    if ($mulaiTs && $jamSelesai !== '') {
        $batas = strtotime(date('Y-m-d', $mulaiTs) . ' ' . substr($jamSelesai, 0, 5));
        if ($batas !== false && $batas <= $mulaiTs) {
            $batas += 86400;
        }
        // Shift yang masih berjalan di hari yang sama TIDAK ditutup paksa:
        // kasir mungkin masih melayani pelanggan melewati jam selesai.
        $mulaiTanggal = date('Y-m-d', $mulaiTs);
        $lewatHari = $mulaiTanggal < date('Y-m-d');

        if ($batas !== false && $lewatHari && time() > $batas + 7200) {
            api_call('shift-operasional', 'close', 'POST', [], [
                'total_fisik' => 0,
                'catatan' => 'Auto-tutup: shift hari sebelumnya tidak ditutup',
            ]);
            sync_live_database(true);

            return null;
        }
    }

    return [
        'id_shift_operasional' => (int) $row['id_shift_operasional'],
        'id_shift' => (int) $row['id_shift'],
        'mulai_pada' => (string) ($row['mulai_pada'] ?? ''),
        'nama_shift' => (string) ($row['nama_shift'] ?? ''),
        'jam_mulai' => (string) ($row['jam_mulai'] ?? ''),
        'jam_selesai' => (string) ($row['jam_selesai'] ?? ''),
        'total_transaksi' => (int) ($row['total_transaksi'] ?? 0),
        'total_pendapatan' => (int) ($row['total_pendapatan'] ?? 0),
        'total_cash' => (int) ($row['total_cash'] ?? 0),
        'total_qris' => (int) ($row['total_qris'] ?? 0),
        'total_berat' => (float) ($row['total_berat'] ?? 0),
        'total_koin' => (int) ($row['total_koin'] ?? 0),
        'total_koin_cuci' => (int) ($row['total_koin_cuci'] ?? 0),
        'total_koin_kering' => (int) ($row['total_koin_kering'] ?? 0),
    ];
}

/**
 * Apakah kasir ini sudah menyelesaikan shiftnya hari ini?
 * Dipakai untuk membedakan "belum presensi" vs "shift sudah ditutup".
 * Memeriksa per shift (jika $shift_id diberikan) agar kasir double-shift tidak terkunci.
 */
function db_kasir_closed_today(string $kasir_name, int $shift_id = 0): bool
{
    foreach (db_shift_roster_cache()['rows'] as $row) {
        $nama = trim((string) ($row['nama_kasir'] ?? ''));
        $status = strtolower((string) ($row['status'] ?? ''));
        $rowShiftId = (int) ($row['id_shift'] ?? 0);

        if ($shift_id > 0 && $rowShiftId > 0 && $rowShiftId !== $shift_id) {
            continue;
        }
        if ($nama !== '' && strcasecmp($nama, trim($kasir_name)) === 0 && $status === 'selesai') {
            return true;
        }
    }

    foreach ($_SESSION['presensi'] ?? [] as $p) {
        $pShiftId = (int) ($p['id_shift'] ?? 0);
        if ($shift_id > 0 && $pShiftId > 0 && $pShiftId !== $shift_id) {
            continue;
        }
        if (
            strcasecmp(trim((string) ($p['kasir'] ?? '')), trim($kasir_name)) === 0
            && ($p['filter_date'] ?? '') === date('Y-m-d')
            && ($p['status'] ?? '') === 'Selesai'
        ) {
            return true;
        }
    }

    return false;
}

function db_start_shift(string $kasir_name, int $shift_id = 2, string $catatan = ''): bool
{
    $payload = ['id_shift' => $shift_id];
    if (trim($catatan) !== '') {
        $payload['catatan'] = trim($catatan);
    }

    $response = api_call('shift-operasional', 'open', 'POST', [], $payload);

    if (!api_ok($response)) {
        $GLOBALS['shift_start_error'] = api_error_message($response);
        return false;
    }

    sync_live_database(true);

    return true;
}

/**
 * Tutup shift kasir & audit selisih kas fisik.
 */
function db_close_shift(string $kasir_name, int $total_fisik = 0, int $selisih = 0, string $catatan = ''): bool
{
    $payload = ['total_fisik' => $total_fisik];
    if (trim($catatan) !== '') {
        $payload['catatan'] = trim($catatan);
    }

    $response = api_call('shift-operasional', 'close', 'POST', [], $payload);

    if (!api_ok($response)) {
        $GLOBALS['shift_close_error'] = api_error_message($response);
        return false;
    }

    sync_live_database(true);

    return true;
}

function format_rupiah(int $angka): string
{
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function db_shift_roster_cache(): array
{
    if (!isset($GLOBALS['kino_shift_roster_snapshot'])) {
        $response = api_call('jadwal-shift', 'list', 'GET', ['tanggal' => date('Y-m-d')]);
        $GLOBALS['kino_shift_roster_snapshot'] = [
            'rows' => api_ok($response) ? ($response['data']['data'] ?? []) : [],
            'configured' => (bool) ($response['data']['configured'] ?? false),
        ];
    }

    return $GLOBALS['kino_shift_roster_snapshot'];
}

function db_shift_roster_flush(): void
{
    unset($GLOBALS['kino_shift_roster_snapshot']);
}

function shift_roster_key(string $name): string
{
    $n = strtolower(trim($name));
    $n = preg_replace('/^shift\s+/i', '', $n);

    return preg_replace('/\s+/', ' ', $n);
}

function db_shift_canonical_id(int $shift_id): int
{
    return $shift_id;
}

function db_save_shift_roster(int $shift_id, array $kasir_ids): bool
{
    $response = api_call('jadwal-shift', 'save', 'POST', [], [
        'tanggal' => date('Y-m-d'),
        'id_shift' => $shift_id,
        'kasir_ids' => array_values(array_map('intval', $kasir_ids)),
    ]);

    db_shift_roster_flush();

    if (!api_ok($response)) {
        $GLOBALS['kino_roster_error'] = api_error_message($response);

        return false;
    }

    return true;
}

function db_shift_roster(int $shift_id): ?array
{
    $names = [];

    foreach (db_shift_roster_cache()['rows'] as $row) {
        if ((int) $row['id_shift'] === $shift_id) {
            $names[] = (string) $row['nama_kasir'];
        }
    }

    return $names === [] ? null : $names;
}

function db_roster_configured(): bool
{
    return (bool) db_shift_roster_cache()['configured'];
}

function kasir_shift_assignment(string $kasir_name, array $shift): array
{
    $shift_id = (int) ($shift['id'] ?? 0);
    $shift_label = (string) ($shift['nama'] ?? 'shift ini');
    $roster = db_shift_roster($shift_id);

    if ($roster === null) {
        if (!db_roster_configured()) {
            return [
                'allowed' => false,
                'reason' => 'Belum ada jadwal shift untuk hari ini. Minta Pemilik mengatur jadwal di menu Master → Shift.',
                'roster' => [],
            ];
        }

        return [
            'allowed' => false,
            'reason' => 'Tidak ada kasir yang dijadwalkan pada ' . $shift_label . '. Hubungi Pemilik untuk mengatur jadwal shift.',
            'roster' => [],
        ];
    }

    foreach ($roster as $r) {
        if (stripos($r, $kasir_name) !== false || stripos($kasir_name, $r) !== false) {
            return ['allowed' => true, 'reason' => '', 'roster' => $roster];
        }
    }

    return [
        'allowed' => false,
        'reason' => 'Anda tidak dijadwalkan pada ' . $shift_label . '. Hubungi Pemilik untuk mengatur jadwal shift.',
        'roster' => $roster,
    ];
}

function get_active_kasir_shift(string $kasir_name): array
{
    $all_shifts = $_SESSION['shifts'] ?? [];

    if (empty($all_shifts)) {
        sync_live_database();
        $all_shifts = $_SESSION['shifts'] ?? [];
    }

    if (empty($all_shifts)) {
        return [
            'id' => 0,
            'nama' => 'Shift',
            'mulai' => '00:00',
            'selesai' => '00:00',
            'jam_tampil' => '-',
            'staff' => '',
        ];
    }

    $now = date('H:i');

    // Shift ditentukan oleh jam berjalan. Kalau master punya beberapa shift
    // yang tumpang tindih, utamakan shift tempat kasir ini dijadwalkan.
    $cocok = [];
    foreach ($all_shifts as $s) {
        $start = (string) ($s['mulai'] ?? '');
        $end = (string) ($s['selesai'] ?? '');
        if ($start === '' || $end === '') {
            continue;
        }

        $isActive = $start <= $end
            ? ($now >= $start && $now < $end)
            : ($now >= $start || $now < $end);

        if ($isActive) {
            $cocok[] = $s;
        }
    }

    if (count($cocok) > 1) {
        foreach ($cocok as $s) {
            $roster = db_shift_roster((int) ($s['id'] ?? 0)) ?? [];
            foreach ($roster as $nama) {
                if ($nama !== '' && (stripos($nama, $kasir_name) !== false || stripos($kasir_name, $nama) !== false)) {
                    return $s;
                }
            }
        }
    }

    if ($cocok !== []) {
        return $cocok[0];
    }

    // Tidak ada jendela yang cocok (mis. jam shift tidak lengkap): pakai shift pertama.
    return $all_shifts[0];
}

/**
 * Mengambil rekap Drop Off harian dikelompokkan per kasir dan shift.
 */
function db_rekap_dropoff_harian(string $tanggal = '', string $shiftId = '', string $scope = ''): array
{
    $params = [];
    if ($tanggal !== '') {
        $params['tanggal'] = $tanggal;
    }
    if ($shiftId !== '') {
        $params['shift'] = $shiftId;
    }
    if ($scope !== '') {
        $params['scope'] = $scope;
    }

    $resp = api_call('rekap', 'dropoff-harian', 'GET', $params);
    if (!api_ok($resp) || !is_array($resp['data']['data'] ?? null)) {
        return [
            'tanggal' => $tanggal !== '' ? $tanggal : date('Y-m-d'),
            'tanggal_dd_mm' => date('d/m', strtotime($tanggal !== '' ? $tanggal : 'now')),
            'scope' => $scope,
            'active_shift' => null,
            'summary' => ['total_kasir' => 0, 'total_order' => 0, 'total_load' => 0, 'total_omzet' => null],
            'groups' => [],
            'error' => api_error_message($resp),
        ];
    }

    return $resp['data']['data'];
}

function check_auth_guard(string $role): void
{
    require_once __DIR__ . '/../backend/middleware/session.php';

    $sess_role = (string) ($_SESSION['role'] ?? '');

    $is_staff = in_array($role, ['kasir', 'pemilik'], true);
    $authenticated = $is_staff
        ? (!empty($_SESSION['user_id']) && $sess_role === $role)
        : (!empty($_SESSION['customer_id']) && $sess_role === $role);

    if (!$authenticated) {
        if ($role === 'kasir') {
            header('Location: ../login-kasir.php');
        } elseif ($role === 'pemilik') {
            header('Location: ../login-pemilik.php');
        } else {
            header('Location: login.php');
        }
        exit;
    }
}
