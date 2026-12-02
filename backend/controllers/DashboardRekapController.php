<?php
declare(strict_types=1);

if ($module === 'dashboard' || $module === 'rekap') {

    method('GET');

    $user = actor();
    $role = strtolower(trim((string) ($user['role'] ?? '')));
    $userId = (int) ($user['id_pengguna'] ?? 0);

    $rekapActions = [
        'layanan',
        'koin',
        'shift',
        'dropoff-harian',
        'kasir',
        'periode',
        'pembayaran'
    ];

    if ($module === 'dashboard') {

        if ($action === 'kasir') {
            if ($role !== 'kasir') {
                respond(['error' => 'Akses dashboard kasir ditolak'], 403);
            }

            if ($userId <= 0) {
                respond(['error' => 'ID kasir tidak ditemukan'], 401);
            }

        } elseif (in_array($action, ['index', 'pemilik'], true)) {
            if ($role !== 'pemilik') {
                respond(['error' => 'Akses dashboard pemilik ditolak'], 403);
            }

        } else {
            respond(['error' => 'Action dashboard tidak valid'], 404);
        }

    } else {

        if (!in_array($role, ['pemilik', 'kasir'], true)) {
            respond(['error' => 'Akses rekap ditolak'], 403);
        }

        if (!in_array($action, $rekapActions, true)) {
            respond(['error' => 'Action rekap tidak ditemukan'], 404);
        }
    }

    if ($module === 'rekap' && $action === 'dropoff-harian') {
        $tanggal = trim((string) ($_GET['tanggal'] ?? date('Y-m-d')));
        $dateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $tanggal) {
            respond(['error' => 'Tanggal harus YYYY-MM-DD'], 422);
        }

        $whereParts = [];
        $dropParams = [];
        $activeMeta = null;
        $scopeMode = (string) ($_GET['scope'] ?? 'shift');

        if ($role === 'kasir') {
            $activeOp = one(
                "SELECT so.id_shift_operasional, so.id_shift, s.nama_shift,
                        to_char(s.jam_mulai, 'HH24:MI') AS jam_mulai,
                        to_char(s.jam_selesai, 'HH24:MI') AS jam_selesai,
                        so.mulai_pada::date::text AS mulai_tanggal
                 FROM shift_operasional so
                 JOIN shift s USING (id_shift)
                 WHERE so.id_kasir = ? AND so.status = ?
                 ORDER BY so.id_shift_operasional DESC
                 LIMIT 1",
                [$userId, 'aktif']
            );

            if ($activeOp && $scopeMode !== 'hari') {
                $activeMeta = [
                    'id_shift_operasional' => (int) $activeOp['id_shift_operasional'],
                    'id_shift' => (int) $activeOp['id_shift'],
                    'nama_shift' => 'Shift ' . $activeOp['nama_shift'],
                    'jam_shift' => $activeOp['jam_mulai'] . ' - ' . $activeOp['jam_selesai'],
                ];
                $tanggal = (string) ($activeOp['mulai_tanggal'] ?: $tanggal);
                $dateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal) ?: $dateObj;
                $whereParts[] = 't.id_shift_operasional = ?';
                $dropParams[] = (int) $activeOp['id_shift_operasional'];
                $scopeMode = 'shift';
            } else {
                $whereParts[] = 't.id_kasir = ?';
                $dropParams[] = $userId;
                $whereParts[] = 't.tanggal_transaksi::date = ?::date';
                $dropParams[] = $tanggal;
                $scopeMode = 'hari';
            }
        } else {
            $whereParts[] = 't.tanggal_transaksi::date = ?::date';
            $dropParams[] = $tanggal;
            if (isset($_GET['shift']) && $_GET['shift'] !== '') {
                $whereParts[] = 't.id_shift = ?';
                $dropParams[] = integer($_GET['shift']);
            }
            $scopeMode = 'owner';
        }

        $rows = rows(
            "SELECT t.id_transaksi,
                    t.no_invoice,
                    t.tanggal_transaksi::text AS tanggal_transaksi,
                    t.id_kasir,
                    u.nama AS nama_kasir,
                    t.id_shift,
                    s.nama_shift,
                    to_char(s.jam_mulai, 'HH24:MI') AS jam_mulai,
                    to_char(s.jam_selesai, 'HH24:MI') AS jam_selesai,
                    p.nama_pelanggan,
                    t.jenis_pembayaran,
                    t.total_bayar,
                    COALESCE(SUM(d.jumlah) FILTER (WHERE LOWER(l.nama_layanan) LIKE '%drop%'), 0)::int AS jumlah_load,
                    COALESCE(MAX(d.berat) FILTER (WHERE LOWER(l.nama_layanan) LIKE '%lipat%'), 0)::numeric(10,2) AS berat_lipat,
                    BOOL_OR(LOWER(l.nama_layanan) LIKE '%lipat%') AS ada_lipat,
                    COALESCE(
                        STRING_AGG(
                            CASE
                                WHEN LOWER(l.nama_layanan) NOT LIKE '%drop%'
                                     AND LOWER(l.nama_layanan) NOT LIKE '%lipat%'
                                THEN CONCAT(l.nama_layanan, ' (', d.jumlah, 'x)')
                            END,
                            ', ' ORDER BY d.id_detail
                        ),
                        ''
                    ) AS additional_items
             FROM transaksi t
             JOIN pengguna u ON u.id_pengguna = t.id_kasir
             JOIN shift s ON s.id_shift = t.id_shift
             JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
             JOIN detail_transaksi d ON d.id_transaksi = t.id_transaksi
             JOIN layanan l ON l.id_layanan = d.id_layanan
             WHERE " . implode(' AND ', $whereParts) . "
             GROUP BY t.id_transaksi, t.no_invoice, t.tanggal_transaksi, t.id_kasir, u.nama,
                      t.id_shift, s.nama_shift, s.jam_mulai, s.jam_selesai, p.nama_pelanggan,
                      t.jenis_pembayaran, t.total_bayar
             HAVING COALESCE(SUM(d.jumlah) FILTER (WHERE LOWER(l.nama_layanan) LIKE '%drop%'), 0) > 0
             ORDER BY t.id_shift ASC, u.nama ASC, t.tanggal_transaksi ASC, t.id_transaksi ASC",
            $dropParams
        );

        $grouped = [];
        $grandOrder = 0;
        $grandLoad = 0;
        $grandOmzet = 0;
        $showOmzet = ($role === 'pemilik');

        foreach ($rows as $r) {
            $kasirIdRow = (int) $r['id_kasir'];
            $shiftIdRow = (int) $r['id_shift'];
            $key = $shiftIdRow . '_' . $kasirIdRow;

            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'id_kasir' => $kasirIdRow,
                    'nama_kasir' => (string) $r['nama_kasir'],
                    'id_shift' => $shiftIdRow,
                    'nama_shift' => 'Shift ' . $r['nama_shift'],
                    'jam_shift' => $r['jam_mulai'] . ' - ' . $r['jam_selesai'],
                    'total_order' => 0,
                    'total_load' => 0,
                    'total_omzet' => $showOmzet ? 0 : null,
                    'items' => [],
                ];
            }

            $loadCount = max(1, (int) ($r['jumlah_load'] ?? 1));
            $rowOmzet = (int) ($r['total_bayar'] ?? 0);
            $tsRow = strtotime((string) $r['tanggal_transaksi']);

            $grouped[$key]['items'][] = [
                'id_transaksi' => (int) $r['id_transaksi'],
                'no_invoice' => (string) $r['no_invoice'],
                'nama_pelanggan' => (string) $r['nama_pelanggan'],
                'jumlah_load' => $loadCount,
                'ada_lipat' => in_array($r['ada_lipat'] ?? false, [true, 't', '1', 1], true),
                'berat_lipat' => (float) ($r['berat_lipat'] ?? 0),
                'additional_items' => (string) ($r['additional_items'] ?? ''),
                'jenis_pembayaran' => (string) $r['jenis_pembayaran'],
                'waktu' => $tsRow ? date('H:i', $tsRow) : '',
                'tanggal_transaksi' => (string) $r['tanggal_transaksi'],
                'total_bayar' => $showOmzet ? $rowOmzet : null,
            ];

            $grouped[$key]['total_order']++;
            $grouped[$key]['total_load'] += $loadCount;
            if ($showOmzet) {
                $grouped[$key]['total_omzet'] += $rowOmzet;
            }

            $grandOrder++;
            $grandLoad += $loadCount;
            $grandOmzet += $rowOmzet;
        }

        $groupList = array_values($grouped);

        respond([
            'data' => [
                'tanggal' => $tanggal,
                'tanggal_dd_mm' => $dateObj->format('d/m'),
                'scope' => $scopeMode,
                'active_shift' => $activeMeta,
                'summary' => [
                    'total_kasir' => count($groupList),
                    'total_order' => $grandOrder,
                    'total_load' => $grandLoad,
                    'total_omzet' => $showOmzet ? $grandOmzet : null,
                ],
                'groups' => $groupList,
            ],
        ]);
    }

    $start = (string) ($_GET['start'] ?? date('Y-m-01'));
    $end = (string) ($_GET['end'] ?? date('Y-m-d'));

    foreach ([$start, $end] as $value) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (!$date || $date->format('Y-m-d') !== $value) {
            respond(['error' => 'Tanggal harus YYYY-MM-DD'], 422);
        }
    }

    if ($start > $end) {
        respond(['error' => 'Tanggal awal melebihi tanggal akhir'], 422);
    }

    $where = ' WHERE t.tanggal_transaksi >= ?::date
               AND t.tanggal_transaksi < (?::date + INTERVAL \'1 day\')';

    $params = [$start, $end];

    if ($module === 'dashboard' && $action === 'kasir') {
        $where .= ' AND t.id_kasir = ?';
        $params[] = $userId;
    }

    $filters = [
        'shift' => 't.id_shift',
        'kasir' => 't.id_kasir',
        'pembayaran' => 't.jenis_pembayaran'
    ];

    foreach ($filters as $key => $column) {
        if (isset($_GET[$key]) && $_GET[$key] !== '') {
            $where .= ' AND ' . $column . ' = ?';

            if ($key === 'pembayaran') {
                $payment = strtolower(strval_required($_GET[$key], 10));

                if (!in_array($payment, ['cash', 'qris'], true)) {
                    respond(['error' => 'Jenis pembayaran tidak valid'], 422);
                }

                $params[] = $payment;
            } else {
                $params[] = integer($_GET[$key]);
            }
        }
    }

    $base = '
        FROM transaksi t
        LEFT JOIN (
            SELECT
                id_transaksi,
                SUM(COALESCE(berat, 0)) AS berat_total,
                SUM(COALESCE(jumlah_koin, 0)) AS koin_total
            FROM detail_transaksi
            GROUP BY id_transaksi
        ) d ON d.id_transaksi = t.id_transaksi
    ';

    // DASHBOARD
    if ($module === 'dashboard') {
        $data = one(
            'SELECT
                COUNT(*)::int AS jumlah_transaksi,
                COALESCE(SUM(t.total_bayar), 0)::bigint AS pendapatan,
                COALESCE(SUM(d.berat_total), 0)::numeric AS total_berat,
                COALESCE(SUM(d.koin_total), 0)::bigint AS total_koin_mesin,
                COALESCE(SUM(t.sisa_bayar), 0)::bigint AS sisa_pembayaran
             ' . $base . $where,
            $params
        );

        respond(['data' => $data]);
    }

    // REKAP LAYANAN
    if ($action === 'layanan') {
        $data = rows(
            'SELECT
                l.id_layanan,
                l.nama_layanan,
                COUNT(DISTINCT t.id_transaksi)::int AS jumlah_transaksi,
                COALESCE(SUM(d.berat), 0)::numeric AS total_berat,
                COALESCE(SUM(d.jumlah_koin), 0)::bigint AS total_koin_mesin,
                COALESCE(SUM(d.subtotal), 0)::bigint AS pendapatan
             FROM transaksi t
             JOIN detail_transaksi d USING (id_transaksi)
             JOIN layanan l USING (id_layanan)
             ' . $where . '
             GROUP BY l.id_layanan, l.nama_layanan
             ORDER BY pendapatan DESC',
            $params
        );

        respond(['data' => $data]);
    }

    // REKAP KOIN MESIN
    if ($action === 'koin') {
        $data = rows(
            'SELECT
                l.id_layanan,
                l.nama_layanan,
                COUNT(DISTINCT t.id_transaksi)::int AS jumlah_transaksi,
                COALESCE(SUM(d.jumlah_koin), 0)::bigint AS jumlah_koin_mesin
             FROM transaksi t
             JOIN detail_transaksi d USING (id_transaksi)
             JOIN layanan l USING (id_layanan)
             ' . $where . '
             GROUP BY l.id_layanan, l.nama_layanan
             ORDER BY jumlah_koin_mesin DESC',
            $params
        );

        $total = one(
            'SELECT COALESCE(SUM(d.jumlah_koin), 0)::bigint AS total_koin_mesin
             FROM transaksi t
             JOIN detail_transaksi d USING (id_transaksi)
             ' . $where,
            $params
        );

        respond([
            'data' => [
                'total_koin_mesin' => (int) ($total['total_koin_mesin'] ?? 0),
                'rincian_layanan' => $data
            ]
        ]);
    }

    // REKAP SHIFT OPERASIONAL (v_rekap_shift_operasional)
    if ($module === 'rekap' && $action === 'shift') {
        $limit = min(100, max(1, isset($_GET['limit']) ? integer($_GET['limit']) : 20));
        $page = max(1, isset($_GET['page']) ? integer($_GET['page']) : 1);
        $offset = ($page - 1) * $limit;

        $rekapWhere = ' WHERE v.mulai_pada::date >= ?::date AND v.mulai_pada::date <= ?::date';
        $rekapParams = [$start, $end];

        if ($role === 'kasir') {
            $rekapWhere .= ' AND so.id_kasir = ?';
            $rekapParams[] = $userId;
        }

        $countRow = one(
            'SELECT COUNT(v.id_shift_operasional)::int AS total
             FROM v_rekap_shift_operasional v
             JOIN shift_operasional so ON so.id_shift_operasional = v.id_shift_operasional' . $rekapWhere,
            $rekapParams
        );
        $total = (int) ($countRow['total'] ?? 0);

        $dataParams = array_merge($rekapParams, [$limit, $offset]);
        $rows = rows(
            "SELECT v.id_shift_operasional,
                    v.mulai_pada::date::text AS tanggal,
                    v.nama_kasir,
                    v.nama_shift,
                    v.mulai_pada::text AS mulai_pada,
                    v.ditutup_pada::text AS ditutup_pada,
                    v.status,
                    v.jumlah_transaksi,
                    v.total_berat_kg AS total_berat,
                    v.total_koin_mesin AS total_koin,
                    COALESCE(koin_split.total_koin_cuci, 0)::int AS total_koin_cuci,
                    COALESCE(koin_split.total_koin_kering, 0)::int AS total_koin_kering,
                    v.total_omzet,
                    COALESCE(pay_split.total_cash, v.total_sistem, 0)::bigint AS total_cash,
                    COALESCE(pay_split.total_qris, 0)::bigint AS total_qris,
                    v.total_sistem,
                    v.total_fisik,
                    v.selisih,
                    so.catatan,
                    so.id_shift,
                    s.jam_mulai::text AS jam_mulai_jadwal,
                    s.jam_selesai::text AS jam_selesai_jadwal,
                    j.tanggal::text AS tanggal_jadwal
             FROM v_rekap_shift_operasional v
             JOIN shift_operasional so ON so.id_shift_operasional = v.id_shift_operasional
             JOIN shift s ON s.id_shift = so.id_shift
             LEFT JOIN jadwal_shift j ON j.id_jadwal = so.id_jadwal
             LEFT JOIN (
                 SELECT t.id_shift_operasional,
                        COALESCE(SUM(t.jumlah_dibayar - t.uang_kembalian) FILTER (WHERE t.jenis_pembayaran = 'cash'), 0)::bigint AS total_cash,
                        COALESCE(SUM(t.total_bayar) FILTER (WHERE t.jenis_pembayaran = 'qris'), 0)::bigint AS total_qris
                 FROM transaksi t
                 GROUP BY t.id_shift_operasional
             ) pay_split ON pay_split.id_shift_operasional = v.id_shift_operasional
             LEFT JOIN (
                 SELECT t.id_shift_operasional,
                        SUM(
                            CASE
                                WHEN LOWER(l.nama_layanan) LIKE '%cuci%' AND LOWER(l.nama_layanan) LIKE '%kering%' THEN CEIL(d.jumlah_koin / 2.0)::int
                                WHEN LOWER(l.nama_layanan) LIKE '%cuci%' THEN d.jumlah_koin
                                WHEN LOWER(l.nama_layanan) LIKE '%kering%' OR LOWER(l.nama_layanan) LIKE '%extra dry%' THEN 0
                                ELSE d.jumlah_koin
                            END
                        ) AS total_koin_cuci,
                        SUM(
                            CASE
                                WHEN LOWER(l.nama_layanan) LIKE '%cuci%' AND LOWER(l.nama_layanan) LIKE '%kering%' THEN (d.jumlah_koin - CEIL(d.jumlah_koin / 2.0)::int)
                                WHEN LOWER(l.nama_layanan) LIKE '%kering%' OR LOWER(l.nama_layanan) LIKE '%extra dry%' THEN d.jumlah_koin
                                ELSE 0
                            END
                        ) AS total_koin_kering
                 FROM transaksi t
                 JOIN detail_transaksi d USING (id_transaksi)
                 JOIN layanan l USING (id_layanan)
                 GROUP BY t.id_shift_operasional
             ) koin_split ON koin_split.id_shift_operasional = v.id_shift_operasional" . $rekapWhere . "
             ORDER BY v.id_shift_operasional DESC
             LIMIT ? OFFSET ?",
            $dataParams
        );

        $data = array_map(static function (array $r): array {
            $late = calculate_shift_lateness(
                (string) $r['mulai_pada'],
                (string) ($r['jam_mulai_jadwal'] ?? ''),
                (string) ($r['jam_selesai_jadwal'] ?? ''),
                $r['tanggal_jadwal'] !== null ? (string) $r['tanggal_jadwal'] : null
            );

            return [
                'id_shift_operasional' => (int) $r['id_shift_operasional'],
                'id_shift'             => (int) ($r['id_shift'] ?? 0),
                'tanggal'              => (string) $r['tanggal'],
                'nama_kasir'           => (string) $r['nama_kasir'],
                'nama_shift'           => (string) $r['nama_shift'],
                'mulai_pada'           => (string) $r['mulai_pada'],
                'ditutup_pada'         => $r['ditutup_pada'] !== null ? (string) $r['ditutup_pada'] : null,
                'status'               => (string) $r['status'],
                'jumlah_transaksi'     => (int) ($r['jumlah_transaksi'] ?? 0),
                'total_berat'          => (float) ($r['total_berat'] ?? 0),
                'total_koin'           => (int) ($r['total_koin'] ?? 0),
                'total_koin_cuci'      => (int) ($r['total_koin_cuci'] ?? 0),
                'total_koin_kering'    => (int) ($r['total_koin_kering'] ?? 0),
                'total_omzet'          => (int) ($r['total_omzet'] ?? 0),
                'total_cash'           => (int) ($r['total_cash'] ?? $r['total_sistem'] ?? 0),
                'total_qris'           => (int) ($r['total_qris'] ?? 0),
                'total_sistem'         => (int) ($r['total_sistem'] ?? 0),
                'total_fisik'          => $r['total_fisik'] !== null ? (int) $r['total_fisik'] : null,
                'selisih'              => $r['selisih'] !== null ? (int) $r['selisih'] : null,
                'catatan'              => $r['catatan'] !== null ? (string) $r['catatan'] : null,
                'jam_mulai_jadwal'     => $late['jadwal_mulai'],
                'jam_selesai_jadwal'   => $late['jadwal_selesai'],
                'menit_terlambat'      => $late['menit_terlambat'],
                'terlambat'            => $late['terlambat'],
                'status_kehadiran'     => $late['status_kehadiran'],
            ];
        }, $rows);

        respond([
            'data'  => $data,
            'total' => $total,
        ]);
    }

    // REKAP KASIR, PERIODE, PEMBAYARAN
    if (in_array($action, ['kasir', 'periode', 'pembayaran'], true)) {

        $group = match ($action) {
            'kasir' => [
                'u.nama',
                ' JOIN pengguna u ON u.id_pengguna = t.id_kasir '
            ],
            'periode' => [
                't.tanggal_transaksi::date',
                ''
            ],
            'pembayaran' => [
                't.jenis_pembayaran',
                ''
            ]
        };

        $data = rows(
            'SELECT
                ' . $group[0] . ' AS kategori,
                COUNT(*)::int AS jumlah_transaksi,
                COALESCE(SUM(t.total_bayar), 0)::bigint AS pendapatan,
                COALESCE(SUM(d.berat_total), 0)::numeric AS total_berat,
                COALESCE(SUM(d.koin_total), 0)::bigint AS total_koin_mesin
             ' . $base . $group[1] . $where . '
             GROUP BY ' . $group[0] . '
             ORDER BY ' . $group[0],
            $params
        );

        respond(['data' => $data]);
    }

    respond(['error' => 'Action tidak ditemukan'], 404);
}
