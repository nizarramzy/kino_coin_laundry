<?php
// Pusat helper data, sesi, otorisasi halaman, dan sinkronisasi backend untuk seluruh aplikasi PHP.
// Output buffering diaktifkan sejak awal agar redirect header() di check_auth_guard() tidak gagal
// walau ada output sebelumnya, dan zona waktu dikunci ke WIB (Asia/Jakarta) supaya jam shift akurat.
if (ob_get_level() === 0) ob_start();

date_default_timezone_set('Asia/Jakarta');

// Kembalikan sapaan waktu lokal (Selamat pagi/siang/sore/malam) berdasarkan jam WIB saat ini.
// Dipakai oleh includes/header.php untuk menyapa kasir, pemilik, maupun pelanggan di bagian atas layar.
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

// Pastikan sesi PHP aktif lalu muat koneksi database (backend/config/database.php)
// serta klien API in-process (includes/api_client.php) sebagai jembatan ke backend/controllers/.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../backend/config/database.php';
require_once __DIR__ . '/api_client.php';

// Setel zona waktu koneksi PostgreSQL ke 'Asia/Jakarta' sekali per request (pakai static $applied)
// agar query pencatatan shift dan transaksi di backend konsisten memakai WIB, bukan UTC.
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

// Buat token CSRF acak 32-byte sekali per sesi untuk melindungi form dan request API dari pemalsuan.
// Token ini disuntikkan ke window.__CSRF_TOKEN di includes/header.php dan dikirim oleh assets/js/api.js serta api_call().
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// Helper paginasi yang memanggil api_call() berulang kali (page=1, 2, dst.) hingga semua data terkumpul
// atau batas $maxPages tercapai. Digunakan oleh sync_live_database() agar tidak perlu menulis loop paginasi berulang.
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

// Sinkronisasi utama database ke $_SESSION: menarik layanan, staf, pelanggan, jadwal shift, transaksi, dan rekap
// dari controller backend lewat api_call() sekali per request ($alreadySynced) agar semua halaman punya data segar.
// Dipanggil oleh includes/header.php dan check_auth_guard(), lalu hasilnya ikut disuntikkan ke JS lewat window.__LIVE_*.
function sync_live_database(): bool
{
    static $alreadySynced = false;
    if ($alreadySynced) {
        return true;
    }
    $alreadySynced = true;

    try {
        $isOwner = strtolower((string) ($_SESSION['role'] ?? '')) === 'pemilik';
        $isKasir = strtolower((string) ($_SESSION['role'] ?? '')) === 'kasir';
        $isCustomer = !empty($_SESSION['customer_id']);

        // Tutup otomatis shift kasir dari hari sebelumnya yang lupa ditutup lewat ShiftOperasionalController.php
        // agar kasir tetap bisa membuka shift baru hari ini tanpa terblokir oleh shift lama.
        if (($isOwner || $isKasir) && empty($GLOBALS['kino_sweep_done'])) {
            $GLOBALS['kino_sweep_done'] = true;
            api_call('shift-operasional', 'sweep', 'POST', [], []);
        }

        // Ambil katalog layanan dari LayananController.php, buang nama duplikat, lalu petakan ke kategori
        // SELF_SERVICE, DROP_OFF, atau ADDITIONAL untuk mengisi $_SESSION['services'] (dipakai di kasir/transaksi-baru.php & admin/master.php).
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

                $kategori = 'SELF_SERVICE';
                $label = 'Self Service (Token)';
                $satuan = '7.5 kg';

                if (stripos($nama, 'Drop Off') !== false) {
                    $kategori = 'DROP_OFF';
                    $label = 'Drop Off (Tunai)';
                    $satuan = '7.5 kg';
                } elseif (stripos($nama, 'Lipat') !== false) {
                    $kategori = 'DROP_OFF';
                    $label = 'Drop Off (Tunai)';
                    $satuan = 'kg';
                } elseif (stripos($nama, 'extra dry') !== false) {
                    $kategori = 'ADDITIONAL';
                    $label = 'Additional (Tambahan)';
                    $satuan = '20 menit';
                } elseif (stripos($nama, 'extra spin') !== false) {
                    $kategori = 'ADDITIONAL';
                    $label = 'Additional (Tambahan)';
                    $satuan = '15 menit';
                } elseif (stripos($nama, 'sabun') !== false || stripos($nama, 'softener') !== false || stripos($nama, 'kresek') !== false) {
                    $kategori = 'ADDITIONAL';
                    $label = 'Additional (Tambahan)';
                    $satuan = 'pcs';
                }

                $isSelfService = ($kategori === 'SELF_SERVICE');
                $services[] = [
                    'id' => (int) $row['id_layanan'],
                    'kategori' => $kategori,
                    'kategori_label' => $label,
                    'nama' => $nama,
                    'deskripsi' => (function ($durasi, $satuan) {
                        $durasi = trim((string) $durasi);
                        if ($satuan === '' || $satuan === null) return $durasi;
                        if ($durasi !== '' && stripos($durasi, $satuan) !== false) return $durasi;
                        return $durasi !== '' ? "{$durasi} • {$satuan}" : $satuan;
                    })((string) ($row['durasi'] ?? ''), (string) $satuan),
                    'tarif' => (int) $row['harga'],
                    'koin_cuci_req' => ($isSelfService && stripos($nama, 'cuci') !== false ? 1 : 0),
                    'koin_kering_req' => ($isSelfService && stripos($nama, 'kering') !== false ? 1 : 0),
                    'jumlah_koin' => (int) ($row['jumlah_koin'] ?? 0),
                    'satuan' => $satuan,
                    'durasi' => (string) ($row['durasi'] ?? ''),
                    'status' => in_array($row['aktif'], [true, 't', 1, '1'], true) ? 'Aktif' : 'Nonaktif',
                    'icon' => '',
                ];
            }
            if ($services !== []) {
                $_SESSION['services'] = $services;
            }
        }

        // Khusus role pemilik, tarik daftar akun staf (kasir & pemilik) dari PenggunaController.php
        // dan simpan ke $_SESSION['users'] untuk ditampilkan dan dikelola di halaman admin/users.php.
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

        // Ambil daftar pelanggan beserta no_hp, kode_kartu, status member, dan saldo koin dari PelangganController.php
        // ke $_SESSION['members'] untuk fitur autocomplete/scan QR kasir dan tabel kasir/pelanggan.php.
        $memberRows = api_collect_all('pelanggan', 'list', ['limit' => 100]);
        $members = [];
        foreach ($memberRows as $row) {
            $members[] = [
                'id' => (int) $row['id_pelanggan'],
                'nama' => (string) $row['nama_pelanggan'],
                'wa' => (string) $row['no_hp'],
                'kode_kartu' => (string) ($row['kode_kartu'] ?? ''),
                'is_member' => in_array($row['is_member'], [true, 't', 1, '1'], true),
                'tx_count' => (int) ($row['tx_count'] ?? 0),
                'coin_cuci' => (int) ($row['koin_cuci'] ?? $row['total_koin'] ?? 0),
                'coin_kering' => (int) ($row['koin_kering'] ?? 0),
                'password' => '',
            ];
        }
        if ($members !== [] || $memberRows === []) {
            $_SESSION['members'] = $members;
        }

        // Ambil master shift dari ShiftController.php dan gabungkan dengan daftar kasir bertugas hari ini dari
        // JadwalShiftController.php ke $_SESSION['shifts'] untuk badge shift di includes/header.php & validasi presensi.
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

        // Tarik riwayat transaksi dari TransaksiController.php, cocokkan kode kartu pelanggan, serta klasifikasikan
        // kategori & porsi koin cuci/kering ke $_SESSION['transactions'] untuk kasir/transaksi.php, admin/laporan.php, dan pelanggan/index.php.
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
                $layananText = (string) ($row['layanan'] ?? '');
                $isTrue = static fn($v): bool => ($v === true || $v === 't' || $v === '1' || $v === 1);

                if (stripos($layananText, 'drop off') !== false || stripos($layananText, 'lipat') !== false) {
                    $kategori_trx = 'DROP_OFF';
                    $layanan_tipe = 'Drop Off (Tunai)';
                } elseif (stripos($layananText, 'cuci') !== false || stripos($layananText, 'kering') !== false || stripos($layananText, 'extra') !== false) {
                    $kategori_trx = 'SELF_SERVICE';
                    $layanan_tipe = 'Self Service (Token)';
                } else {
                    $kategori_trx = 'ADDITIONAL';
                    $layanan_tipe = 'Additional (Tunai)';
                }

                $berat = (float) ($row['total_berat'] ?? 0);
                $waktu = strtotime((string) $row['tanggal_transaksi']);

                // Ambil porsi koin_cuci dan koin_kering akurat langsung dari detail_transaksi di backend
                // agar transaksi campuran (mis. Kering + Extra Spin + Extra Dry) tidak keliru terbagi.
                if (array_key_exists('koin_cuci', $row) && array_key_exists('koin_kering', $row)) {
                    $koin_cuci = (int) $row['koin_cuci'];
                    $koin_kering = (int) $row['koin_kering'];
                } else {
                    $totalKoin = (int) ($row['total_koin'] ?? 0);
                    $coinText = str_ireplace('cuci kering drop off', '', $layananText);
                    $adaCuci = stripos($coinText, 'cuci') !== false || stripos($coinText, 'extra spin') !== false;
                    $adaKering = stripos($coinText, 'kering') !== false || stripos($coinText, 'extra dry') !== false;

                    if ($adaCuci && $adaKering) {
                        $koin_cuci = (int) ceil($totalKoin / 2);
                        $koin_kering = $totalKoin - $koin_cuci;
                    } elseif ($adaCuci) {
                        $koin_cuci = $totalKoin;
                        $koin_kering = 0;
                    } elseif ($adaKering) {
                        $koin_cuci = 0;
                        $koin_kering = $totalKoin;
                    } else {
                        $koin_cuci = $totalKoin;
                        $koin_kering = 0;
                    }
                }

                $txs[] = [
                    'id' => (string) ($row['no_invoice'] ?? ''),
                    'pelanggan' => (string) $row['nama_pelanggan'],
                    'wa' => (string) ($row['no_hp'] ?? ''),
                    'kode_kartu' => $cardByWa[(string) ($row['no_hp'] ?? '')] ?? '',
                    'layanan' => $layananText !== '' ? $layananText : 'Cuci Kering',
                    'layanan_tipe' => $layanan_tipe,
                    'kategori' => $kategori_trx,
                    'kuantitas' => $berat > 0
                        ? (rtrim(rtrim(number_format($berat, 1, ',', ''), '0'), ',') . ' kg')
                        : 'item',
                    'qty_num' => 1,
                    'berat_kg' => $berat,
                    'total_biaya' => (int) $row['total_bayar'],
                    'metode' => ucfirst((string) $row['jenis_pembayaran']),
                    'koin_cuci' => $koin_cuci,
                    'koin_kering' => $koin_kering,
                    'total_bayar' => (int) $row['total_bayar'],
                    'status' => ucfirst((string) ($row['status_pembayaran'] ?: 'lunas')),
                    'kasir' => (string) $row['nama_kasir'],
                    'shift' => 'Shift ' . $row['nama_shift'],
                    'waktu' => date('H:i', $waktu) . ' WIB',
                    'tanggal' => date('d M Y', $waktu),
                    'filter_date' => date('Y-m-d', $waktu),
                ];
            }
            $_SESSION['transactions'] = $txs;
        }

        // Khusus pemilik dan kasir, tarik rekap shift operasional dari DashboardRekapController.php untuk mengisi
        // $_SESSION['shifts_recap'] (halaman kasir/rekap.php & admin/laporan.php) dan $_SESSION['presensi'] (admin/presensi.php).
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

                $recaps[] = [
                    'id' => (int) $row['id_shift_operasional'],
                    'kasir' => (string) $row['nama_kasir'],
                    'shift' => 'Shift ' . $row['nama_shift'],
                    'tanggal' => date('d M Y', $mulai),
                    'trx_count' => (int) $row['jumlah_transaksi'],
                    'total_kg' => (float) $row['total_berat'],
                    'pendapatan' => (int) $row['total_omzet'],
                    'koin_cuci' => (int) ($row['koin_cuci'] ?? $row['total_koin'] ?? 0),
                    'koin_kering' => (int) ($row['koin_kering'] ?? 0),
                    'status' => $is_active ? 'Aktif' : 'Valid',
                    'total_sistem' => (int) ($row['total_sistem'] ?? $row['total_omzet'] ?? 0),
                    'total_fisik' => $row['total_fisik'] !== null ? (int) $row['total_fisik'] : null,
                    'selisih' => (int) ($row['selisih'] ?? 0),
                    'catatan' => (string) ($row['catatan'] ?? ''),
                ];

                $presensi[] = [
                    'id' => (int) $row['id_shift_operasional'],
                    'kasir' => (string) $row['nama_kasir'],
                    'shift' => 'Shift ' . $row['nama_shift'],
                    'tanggal' => date('d M Y', $mulai),
                    'filter_date' => date('Y-m-d', $mulai),
                    'jam_masuk' => date('H:i', $mulai),
                    'jam_keluar' => $row['ditutup_pada'] ? date('H:i', strtotime((string) $row['ditutup_pada'])) : null,
                    'status' => $is_active ? 'Berjalan' : 'Selesai',
                ];
            }
            $_SESSION['shifts_recap'] = $recaps;
            $_SESSION['presensi'] = $presensi;
        }

        return true;
    } catch (Throwable $e) {
        error_log('API sync error: ' . $e->getMessage());
        return false;
    }
}

// Simpan transaksi baru dari form kasir/transaksi-baru.php ke TransaksiController.php.
// Menyusun array detail_transaksi (layanan utama + item addons), memanggil api_call('transaksi', 'create', 'POST'),
// lalu menyinkronkan ulang sesi agar invoice baru langsung muncul (atau mencatat error ke $GLOBALS['kino_last_db_error']).
function db_save_transaction(array $data): ?string
{
    if (empty($_SESSION['user_id'])) {
        $GLOBALS['kino_last_db_error'] = 'Sesi login tidak valid. Silakan login ulang.';
        return null;
    }

    // Susun rincian item transaksi sesuai format endpoint TransaksiController.php:
    // layanan utama memakai 'jumlah' & 'berat', sedangkan setiap addon memakai 'jumlah'.
    $details = [];
    $mode = $data['pricing_mode'] ?? 'unit';

    if ($mode === 'unit') {
        // Untuk layanan mode satuan, kirim berat setara (7.5 kg * qty) agar perhitungan putaran backend tetap cocok.
        $unitQty = max(1, (int) ($data['qty'] ?? 1));
        $details[] = [
            'id_layanan' => (int) ($data['service_id'] ?? 1),
            'jumlah' => $unitQty,
            'berat' => 7.5 * $unitQty,
        ];
    } else {
        $details[] = [
            'id_layanan' => (int) ($data['service_id'] ?? 1),
            'berat' => (float) ($data['berat'] ?? 7.5),
        ];
    }

    foreach (($data['addons'] ?? []) as $addon) {
        $details[] = [
            'id_layanan' => (int) $addon['id'],
            'jumlah' => max(1, (int) $addon['qty']),
        ];
    }

    $response = api_call('transaksi', 'create', 'POST', [], [
        'nama_pelanggan' => (string) ($data['nama'] ?? ''),
        'no_hp' => (string) ($data['wa'] ?? ''),
        'detail_transaksi' => $details,
        'jenis_pembayaran' => 'cash',
        'jumlah_dibayar' => (int) ($data['total_bayar'] ?? 0),
    ]);

    if (!api_ok($response)) {
        $GLOBALS['kino_last_db_error'] = api_error_message($response);
        return null;
    }

    sync_live_database();

    return (string) ($response['data']['data']['no_invoice'] ?? '');
}

// Daftarkan pelanggan baru (beserta password opsional untuk akun portal pelanggan) lewat PelangganController.php.
// Setelah sukses, panggil sync_live_database() untuk mengambil kode_kartu yang otomatis dibuat trigger database;
// dipakai oleh kasir/pelanggan.php dan pelanggan/daftar.php.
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

    sync_live_database();

    // Cari kode_kartu hasil trigger PostgreSQL dari $_SESSION['members'] yang baru disegarkan.
    $member = null;
    foreach ($_SESSION['members'] ?? [] as $m) {
        if ((string) ($m['wa'] ?? '') === $wa) {
            $member = $m;
            break;
        }
    }

    return [
        'id' => (int) ($member['id'] ?? 0),
        'nama' => (string) ($member['nama'] ?? $nama),
        'wa' => (string) ($member['wa'] ?? $wa),
        'kode_kartu' => (string) ($member['kode_kartu'] ?? ''),
    ];
}

// Cek apakah kasir sedang memiliki shift operasional aktif lewat ShiftOperasionalController.php ('current').
// Dipakai oleh kasir/index.php, kasir/transaksi-baru.php, dan kasir/rekap.php untuk menampilkan status shift
// sekaligus menutup otomatis shift dari hari sebelumnya yang lewat > 2 jam dari jam selesainya.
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

    // Tutup otomatis shift yang berasal dari hari sebelumnya jika sudah lewat 2 jam dari jam selesai
    // agar kasir tidak terkunci dari shift kemarin, sambil menjaga shift hari ini tetap aman.
    $mulaiTs = strtotime((string) ($row['mulai_pada'] ?? ''));
    $jamSelesai = (string) ($row['jam_selesai'] ?? '');
    if ($mulaiTs && $jamSelesai !== '') {
        $batas = strtotime(date('Y-m-d', $mulaiTs) . ' ' . substr($jamSelesai, 0, 5));
        if ($batas !== false && $batas <= $mulaiTs) {
            $batas += 86400;
        }
        // Jangan menutup paksa shift yang dimulai hari ini karena kasir mungkin masih lembur melayani pelanggan.
        $mulaiTanggal = date('Y-m-d', $mulaiTs);
        $lewatHari = $mulaiTanggal < date('Y-m-d');

        if ($batas !== false && $lewatHari && time() > $batas + 7200) {
            api_call('shift-operasional', 'close', 'POST', [], [
                'total_fisik' => 0,
                'catatan' => 'Auto-tutup: shift hari sebelumnya tidak ditutup',
            ]);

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
    ];
}

// Periksa dari cache roster jadwal shift apakah kasir sudah berstatus 'selesai' menutup shift hari ini.
// Dipakai di kasir/index.php untuk mencegah kasir membuka ulang shift yang sudah ditutup pada hari yang sama.
function db_kasir_closed_today(string $kasir_name): bool
{
    foreach (db_shift_roster_cache()['rows'] as $row) {
        $nama = trim((string) ($row['nama_kasir'] ?? ''));
        $status = strtolower((string) ($row['status'] ?? ''));

        if ($nama !== '' && strcasecmp($nama, trim($kasir_name)) === 0 && $status === 'selesai') {
            return true;
        }
    }

    return false;
}

// Buka shift kerja baru untuk kasir yang sedang login lewat ShiftOperasionalController.php ('open').
// Dipanggil saat kasir menekan tombol presensi masuk di kasir/index.php, lalu menyegarkan sesi lewat sync_live_database()
// atau menyimpan pesan kegagalan ke $GLOBALS['shift_start_error'].
function db_start_shift(string $kasir_name, int $shift_id = 2): bool
{
    $response = api_call('shift-operasional', 'open', 'POST', [], [
        'id_shift' => $shift_id,
    ]);

    if (!api_ok($response)) {
        $GLOBALS['shift_start_error'] = api_error_message($response);
        return false;
    }

    sync_live_database();

    return true;
}

// Tutup shift aktif milik kasir beserta setoran kas fisik (total_fisik) dan catatan lewat ShiftOperasionalController.php.
// Dipanggil dari form tutup shift di kasir/rekap.php, lalu menyegarkan sesi atau menyimpan error ke $GLOBALS['shift_close_error'].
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

    sync_live_database();

    return true;
}

// Format angka nominal menjadi teks Rupiah bertitik ribuan (contoh: 'Rp 15.000').
// Dipakai di berbagai halaman tampilan PHP pada folder kasir/, admin/, dan pelanggan/.
function format_rupiah(int $angka): string
{
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

// Ambil jadwal shift hari ini dari JadwalShiftController.php dan simpan di $GLOBALS sebagai cache satu-request
// agar pemanggilan berulang dari db_kasir_closed_today(), db_shift_roster(), dan db_roster_configured() tidak boros query.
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

// Hapus cache roster di $GLOBALS setelah jadwal shift diubah oleh pemilik di admin/master.php
// agar pemanggilan db_shift_roster_cache() berikutnya mengambil data terbaru dari backend.
function db_shift_roster_flush(): void
{
    unset($GLOBALS['kino_shift_roster_snapshot']);
}

// Normalisasi nama shift menjadi huruf kecil tanpa awalan 'shift ' dan tanpa spasi berlebih
// untuk kebutuhan pencocokan nama shift secara konsisten di helper PHP.
function shift_roster_key(string $name): string
{
    $n = strtolower(trim($name));
    $n = preg_replace('/^shift\s+/i', '', $n);

    return preg_replace('/\s+/', ' ', $n);
}

// Kembalikan ID shift apa adanya sebagai wrapper kompatibilitas karena pemetaan ID
// sudah ditangani langsung oleh tabel shift di backend.
function db_shift_canonical_id(int $shift_id): int
{
    return $shift_id;
}

// Simpan daftar ID kasir yang bertugas pada shift hari ini lewat JadwalShiftController.php ('save'),
// lalu hapus cache roster agar perubahan langsung terbaca; dipanggil saat pemilik mengatur jadwal di admin/master.php.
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

// Ambil daftar nama kasir yang dijadwalkan pada suatu $shift_id hari ini dari db_shift_roster_cache().
// Mengembalikan null jika belum ada kasir terdaftar; dipakai oleh kasir_shift_assignment() dan get_active_kasir_shift().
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

// Cek apakah pemilik sudah menyimpan konfigurasi jadwal shift untuk hari ini di admin/master.php.
// Digunakan oleh kasir_shift_assignment() untuk membedakan jadwal yang belum dibuat vs jadwal yang sengaja dikosongkan.
function db_roster_configured(): bool
{
    return (bool) db_shift_roster_cache()['configured'];
}


// Validasi apakah kasir boleh melakukan presensi pada $shift tertentu berdasarkan roster hari ini.
// Mengembalikan array ['allowed', 'reason', 'roster'] yang dipakai oleh kasir/index.php sebelum memanggil db_start_shift().
function kasir_shift_assignment(string $kasir_name, array $shift): array
{
    $shift_id = (int) ($shift['id'] ?? 0);
    $shift_label = (string) ($shift['nama'] ?? 'shift ini');
    $roster = db_shift_roster($shift_id);

    // Tolak presensi jika jadwal shift hari ini belum dikonfigurasi pemilik atau tidak ada kasir di shift ini.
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

// Tentukan shift yang sedang aktif saat ini dengan membandingkan jam sekarang terhadap rentang jam shift.
// Jika ada lebih dari satu shift yang jamnya bertumpuk, prioritas diberikan pada shift yang memuat nama kasir di roster;
// dipanggil oleh includes/header.php (untuk badge header) dan kasir/index.php (untuk kartu presensi).
function get_active_kasir_shift(string $kasir_name): array
{
    $all_shifts = $_SESSION['shifts'] ?? [];

    // Jika $_SESSION['shifts'] masih kosong, tarik data shift dari backend dulu sebelum menghitung shift aktif.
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

    // Kumpulkan semua shift yang jam mulainya-selesainya mencakup waktu sekarang (termasuk shift lintas tengah malam),
    // lalu jika ada yang bertumpuk, pilih yang memuat nama kasir pada roster hari ini.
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

    // Jika jam sekarang tidak masuk rentang shift mana pun, kembalikan shift pertama sebagai cadangan.
    return $all_shifts[0];
}

// Penjaga akses halaman (auth guard): memastikan sesi pengguna valid dan role-nya cocok dengan halaman tujuan.
// Jika belum login atau salah role, redirect ke login-kasir.php, login-pemilik.php, atau pelanggan/login.php;
// jika lolos, langsung menjalankan sync_live_database() dan dipanggil di awal includes/header.php.
function check_auth_guard(string $role): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $sess_role = (string) ($_SESSION['role'] ?? '');

    // Akun staf (kasir/pemilik) diverifikasi lewat $_SESSION['user_id'], sedangkan pelanggan lewat $_SESSION['customer_id'].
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

    // Pastikan cache data sesi terisi sebelum halaman pemanggil memproses request form POST.
    sync_live_database();
}
