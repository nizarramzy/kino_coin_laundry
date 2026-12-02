<?php
declare(strict_types=1);

if ($module === 'shift-operasional') {
        $u = actor();
    $role = (string)($u['role'] ?? '');

    // Log presensi & pantauan keterlambatan untuk pemilik toko
    if ($action === 'logs' || $action === 'pantauan-hari-ini' || ($action === 'list' && $role === 'pemilik')) {
        if ($role !== 'pemilik') {
            respond(['error' => 'Akses hanya untuk pemilik'], 403);
        }

        if ($action === 'pantauan-hari-ini') {
            method('GET');
            $today = date('Y-m-d');
            $scheduledRows = rows(
                "SELECT j.id_jadwal, j.tanggal::text AS tanggal, j.id_shift, j.id_kasir, j.status AS jadwal_status,
                        p.nama AS nama_kasir, s.nama_shift,
                        to_char(s.jam_mulai, 'HH24:MI') AS jam_mulai,
                        to_char(s.jam_selesai, 'HH24:MI') AS jam_selesai,
                        so.id_shift_operasional, so.mulai_pada::text AS mulai_pada,
                        so.ditutup_pada::text AS ditutup_pada, so.status AS op_status, so.catatan
                 FROM jadwal_shift j
                 JOIN pengguna p ON p.id_pengguna = j.id_kasir
                 JOIN shift s ON s.id_shift = j.id_shift
                 LEFT JOIN LATERAL (
                     SELECT id_shift_operasional, mulai_pada, ditutup_pada, status, catatan
                     FROM shift_operasional
                     WHERE id_jadwal = j.id_jadwal
                        OR (id_jadwal IS NULL AND id_kasir = j.id_kasir AND id_shift = j.id_shift AND mulai_pada::date = j.tanggal)
                     ORDER BY id_shift_operasional DESC
                     LIMIT 1
                 ) so ON true
                 WHERE j.tanggal = ?::date
                   AND j.status <> 'dibatalkan'
                 ORDER BY s.jam_mulai, s.id_shift, p.nama",
                [$today]
            );

            $now = time();
            $items = [];
            $seenOpIds = [];

            foreach ($scheduledRows as $r) {
                $jamMulai = (string) $r['jam_mulai'];
                $jamSelesai = (string) $r['jam_selesai'];
                $opId = $r['id_shift_operasional'] !== null ? (int) $r['id_shift_operasional'] : null;

                if ($opId !== null) {
                    $seenOpIds[$opId] = true;
                    $late = calculate_shift_lateness((string) $r['mulai_pada'], $jamMulai, $jamSelesai, (string) $r['tanggal']);
                    $items[] = [
                        'id_jadwal' => (int) $r['id_jadwal'],
                        'id_shift_operasional' => $opId,
                        'nama_kasir' => (string) $r['nama_kasir'],
                        'nama_shift' => 'Shift ' . $r['nama_shift'],
                        'jam_mulai' => $jamMulai,
                        'jam_selesai' => $jamSelesai,
                        'jam_masuk' => date('H:i', strtotime((string) $r['mulai_pada'])),
                        'jam_keluar' => $r['ditutup_pada'] ? date('H:i', strtotime((string) $r['ditutup_pada'])) : null,
                        'status_shift' => $r['op_status'] === 'aktif' ? 'Berjalan' : 'Selesai',
                        'status_kehadiran' => $late['status_kehadiran'],
                        'menit_terlambat' => $late['menit_terlambat'],
                        'terlambat' => $late['terlambat'],
                        'perlu_perhatian' => $late['terlambat'],
                        'catatan' => $r['catatan'] !== null ? (string) $r['catatan'] : '',
                    ];
                    continue;
                }

                $startTs = strtotime($today . ' ' . $jamMulai . ':00');
                $endTs = strtotime($today . ' ' . $jamSelesai . ':00');
                if ($endTs !== false && $startTs !== false && $endTs <= $startTs) {
                    $endTs += 86400;
                }

                if ($startTs !== false && $now < $startTs) {
                    $statusKehadiran = 'Belum Mulai';
                    $menit = 0;
                    $alert = false;
                } elseif ($endTs !== false && $now < $endTs) {
                    $menit = $startTs !== false ? max(0, (int) floor(($now - $startTs) / 60)) : 0;
                    if ($menit > SHIFT_LATE_TOLERANCE_MINUTES) {
                        $statusKehadiran = 'Belum Hadir';
                        $alert = true;
                    } else {
                        $statusKehadiran = 'Menunggu Check-in';
                        $alert = false;
                    }
                } else {
                    $statusKehadiran = 'Tidak Hadir';
                    $menit = ($startTs !== false && $endTs !== false) ? max(0, (int) floor(($endTs - $startTs) / 60)) : 0;
                    $alert = true;
                }

                $items[] = [
                    'id_jadwal' => (int) $r['id_jadwal'],
                    'id_shift_operasional' => null,
                    'nama_kasir' => (string) $r['nama_kasir'],
                    'nama_shift' => 'Shift ' . $r['nama_shift'],
                    'jam_mulai' => $jamMulai,
                    'jam_selesai' => $jamSelesai,
                    'jam_masuk' => null,
                    'jam_keluar' => null,
                    'status_shift' => 'Belum Masuk',
                    'status_kehadiran' => $statusKehadiran,
                    'menit_terlambat' => $menit,
                    'terlambat' => $alert,
                    'perlu_perhatian' => $alert,
                    'catatan' => '',
                ];
            }

            // Sertakan check-in hari ini yang terjadi lewat jalur fallback (tanpa jadwal)
            $unscheduledOps = rows(
                "SELECT so.id_shift_operasional, so.mulai_pada::text AS mulai_pada,
                        so.ditutup_pada::text AS ditutup_pada, so.status AS op_status, so.catatan,
                        p.nama AS nama_kasir, s.nama_shift,
                        to_char(s.jam_mulai, 'HH24:MI') AS jam_mulai,
                        to_char(s.jam_selesai, 'HH24:MI') AS jam_selesai
                 FROM shift_operasional so
                 JOIN pengguna p ON p.id_pengguna = so.id_kasir
                 JOIN shift s ON s.id_shift = so.id_shift
                 WHERE so.mulai_pada::date = ?::date
                 ORDER BY so.id_shift_operasional DESC",
                [$today]
            );
            foreach ($unscheduledOps as $uo) {
                $opId = (int) $uo['id_shift_operasional'];
                if (isset($seenOpIds[$opId])) {
                    continue;
                }
                $late = calculate_shift_lateness((string) $uo['mulai_pada'], (string) $uo['jam_mulai'], (string) $uo['jam_selesai'], $today);
                $items[] = [
                    'id_jadwal' => null,
                    'id_shift_operasional' => $opId,
                    'nama_kasir' => (string) $uo['nama_kasir'],
                    'nama_shift' => 'Shift ' . $uo['nama_shift'],
                    'jam_mulai' => (string) $uo['jam_mulai'],
                    'jam_selesai' => (string) $uo['jam_selesai'],
                    'jam_masuk' => date('H:i', strtotime((string) $uo['mulai_pada'])),
                    'jam_keluar' => $uo['ditutup_pada'] ? date('H:i', strtotime((string) $uo['ditutup_pada'])) : null,
                    'status_shift' => $uo['op_status'] === 'aktif' ? 'Berjalan' : 'Selesai',
                    'status_kehadiran' => $late['status_kehadiran'],
                    'menit_terlambat' => $late['menit_terlambat'],
                    'terlambat' => $late['terlambat'],
                    'perlu_perhatian' => $late['terlambat'],
                    'catatan' => $uo['catatan'] !== null ? (string) $uo['catatan'] : '',
                ];
            }

            respond(['data' => $items]);
        }

        $logs = rows(
            'SELECT so.id_shift_operasional, so.mulai_pada, so.ditutup_pada,
                    so.total_sistem, so.total_fisik, so.selisih, so.catatan,
                    so.status,
                    p.nama AS nama_kasir, s.nama_shift, s.jam_mulai, s.jam_selesai
             FROM shift_operasional so
             JOIN pengguna p ON so.id_kasir = p.id_pengguna
             JOIN shift s USING (id_shift)
             ORDER BY so.id_shift_operasional DESC
             LIMIT 100'
        );
        respond(['data' => $logs]);
    }

    // Sweep housekeeping boleh dijalankan pemilik maupun kasir
    if ($role !== 'kasir' && !($role === 'pemilik' && $action === 'sweep')) {
        respond(['error' => 'Akses operasional kasir hanya untuk kasir'], 403);
    }

    $kasirId = (int)($u['id_pengguna'] ?? 0);

    // ==========================================
    // MELIHAT SHIFT YANG SEDANG AKTIF
    // ==========================================
    if ($action === 'current') {
        method('GET');

        $active = one(
            'SELECT so.*, s.nama_shift, s.jam_mulai, s.jam_selesai
             FROM shift_operasional so
             JOIN shift s USING (id_shift)
             WHERE so.id_kasir = ? AND so.status = ?
             ORDER BY so.id_shift_operasional DESC
             LIMIT 1',
            [$kasirId, 'aktif']
        );

        if (!$active) {
            respond(['data' => null]);
        }

        $summary = one(
            "SELECT
                COUNT(DISTINCT t.id_transaksi)::int AS total_transaksi,
                COALESCE(SUM(t.total_bayar), 0)::bigint AS total_pendapatan,
                COALESCE(
                    SUM(t.jumlah_dibayar - t.uang_kembalian) FILTER (
                        WHERE t.jenis_pembayaran = 'cash'
                    ), 0
                )::bigint AS total_cash,
                COALESCE(
                    SUM(t.total_bayar) FILTER (
                        WHERE t.jenis_pembayaran = 'qris'
                    ), 0
                )::bigint AS total_qris,
                COALESCE(SUM(d.total_berat), 0)::numeric AS total_berat,
                COALESCE(SUM(d.total_koin), 0)::int AS total_koin,
                COALESCE(SUM(d.koin_cuci), 0)::int AS total_koin_cuci,
                COALESCE(SUM(d.koin_kering), 0)::int AS total_koin_kering
             FROM transaksi t
             LEFT JOIN (
                SELECT
                    dt.id_transaksi,
                    SUM(COALESCE(dt.berat, 0)) AS total_berat,
                    SUM(COALESCE(dt.jumlah_koin, 0)) AS total_koin,
                    SUM(
                        CASE
                            WHEN LOWER(l.nama_layanan) LIKE '%cuci%' AND LOWER(l.nama_layanan) LIKE '%kering%' THEN CEIL(dt.jumlah_koin / 2.0)::int
                            WHEN LOWER(l.nama_layanan) LIKE '%cuci%' THEN dt.jumlah_koin
                            WHEN LOWER(l.nama_layanan) LIKE '%kering%' OR LOWER(l.nama_layanan) LIKE '%extra dry%' THEN 0
                            ELSE dt.jumlah_koin
                        END
                    ) AS koin_cuci,
                    SUM(
                        CASE
                            WHEN LOWER(l.nama_layanan) LIKE '%cuci%' AND LOWER(l.nama_layanan) LIKE '%kering%' THEN (dt.jumlah_koin - CEIL(dt.jumlah_koin / 2.0)::int)
                            WHEN LOWER(l.nama_layanan) LIKE '%kering%' OR LOWER(l.nama_layanan) LIKE '%extra dry%' THEN dt.jumlah_koin
                            ELSE 0
                        END
                    ) AS koin_kering
                FROM detail_transaksi dt
                JOIN layanan l USING (id_layanan)
                GROUP BY dt.id_transaksi
             ) d USING (id_transaksi)
             WHERE t.id_shift_operasional = ?",
            [(int)$active['id_shift_operasional']]
        );

        respond([
            'data' => array_merge($active, $summary ?? [])
        ]);
    }

    // ==========================================
    // AUTO-TUTUP SHIFT HARI SEBELUMNYA (housekeeping)
    // ==========================================
    if ($action === 'sweep') {
        method('POST');
        csrf();
        actor();

        $stale = rows(
            "SELECT so.id_shift_operasional, so.id_jadwal, so.id_kasir, so.id_shift,
                    so.mulai_pada::date::text AS tanggal_shift
             FROM shift_operasional so
             JOIN shift s USING (id_shift)
             WHERE so.status = 'aktif'
               AND so.mulai_pada::date < CURRENT_DATE
               AND CURRENT_TIMESTAMP > (so.mulai_pada::date + s.jam_selesai
                    + CASE WHEN s.jam_selesai <= s.jam_mulai THEN INTERVAL '1 day' ELSE INTERVAL '0 day' END
                    + INTERVAL '2 hours')"
        );

        foreach ($stale as $row) {
            $sysRow = one(
                "SELECT COALESCE(SUM(jumlah_dibayar - uang_kembalian) FILTER (WHERE jenis_pembayaran = 'cash'), 0)::bigint AS total_sistem
                 FROM transaksi WHERE id_shift_operasional = ?",
                [(int) $row['id_shift_operasional']]
            );
            $sysCash = (int) ($sysRow['total_sistem'] ?? 0);
            execute_sql(
                "UPDATE shift_operasional
                 SET status = 'ditutup', ditutup_pada = CURRENT_TIMESTAMP,
                     total_sistem = ?,
                     total_fisik = COALESCE(total_fisik, 0),
                     selisih = COALESCE(total_fisik, 0) - ?,
                     catatan = COALESCE(catatan, 'Auto-tutup: shift hari sebelumnya tidak ditutup')
                 WHERE id_shift_operasional = ? AND status = 'aktif'",
                [$sysCash, $sysCash, (int) $row['id_shift_operasional']]
            );

            if (!empty($row['id_jadwal'])) {
                execute_sql("UPDATE jadwal_shift SET status = 'selesai' WHERE id_jadwal = ?", [(int) $row['id_jadwal']]);
            } else {
                execute_sql(
                    "UPDATE jadwal_shift SET status = 'selesai'
                     WHERE id_kasir = ? AND id_shift = ? AND tanggal = ? AND status <> 'dibatalkan'",
                    [(int) $row['id_kasir'], (int) $row['id_shift'], (string) $row['tanggal_shift']]
                );
            }
        }

        respond(['message' => 'Sweep selesai', 'closed' => count($stale)]);
    }

    // ==========================================
    // MEMBUKA SHIFT
    // ==========================================
    // ==========================================
    // AUTO-TUTUP SHIFT HARI SEBELUMNYA (housekeeping)
    // ==========================================
    if ($action === 'sweep') {
        method('POST');
        csrf();
        actor();

        $stale = rows(
            "SELECT so.id_shift_operasional, so.id_jadwal, so.id_kasir, so.id_shift,
                    so.mulai_pada::date::text AS tanggal_shift
             FROM shift_operasional so
             JOIN shift s USING (id_shift)
             WHERE so.status = 'aktif'
               AND so.mulai_pada::date < CURRENT_DATE
               AND CURRENT_TIMESTAMP > (so.mulai_pada::date + s.jam_selesai
                    + CASE WHEN s.jam_selesai <= s.jam_mulai THEN INTERVAL '1 day' ELSE INTERVAL '0 day' END
                    + INTERVAL '2 hours')"
        );

        foreach ($stale as $row) {
            $sysRow = one(
                "SELECT COALESCE(SUM(jumlah_dibayar - uang_kembalian) FILTER (WHERE jenis_pembayaran = 'cash'), 0)::bigint AS total_sistem
                 FROM transaksi WHERE id_shift_operasional = ?",
                [(int) $row['id_shift_operasional']]
            );
            $sysCash = (int) ($sysRow['total_sistem'] ?? 0);
            execute_sql(
                "UPDATE shift_operasional
                 SET status = 'ditutup', ditutup_pada = CURRENT_TIMESTAMP,
                     total_sistem = ?,
                     total_fisik = COALESCE(total_fisik, 0),
                     selisih = COALESCE(total_fisik, 0) - ?,
                     catatan = COALESCE(catatan, 'Auto-tutup: shift hari sebelumnya tidak ditutup')
                 WHERE id_shift_operasional = ? AND status = 'aktif'",
                [$sysCash, $sysCash, (int) $row['id_shift_operasional']]
            );

            if (!empty($row['id_jadwal'])) {
                execute_sql("UPDATE jadwal_shift SET status = 'selesai' WHERE id_jadwal = ?", [(int) $row['id_jadwal']]);
            } else {
                execute_sql(
                    "UPDATE jadwal_shift SET status = 'selesai'
                     WHERE id_kasir = ? AND id_shift = ? AND tanggal = ? AND status <> 'dibatalkan'",
                    [(int) $row['id_kasir'], (int) $row['id_shift'], (string) $row['tanggal_shift']]
                );
            }
        }

        respond(['message' => 'Sweep selesai', 'closed' => count($stale)]);
    }

    if ($action === 'open') {
        method('POST');
        csrf();

        $b = body();
        need($b, ['id_shift']);

        $shiftId = integer($b['id_shift']);

        if ($shiftId <= 0) {
            respond(['error' => 'ID shift tidak valid'], 422);
        }

        $conn = getConnection();
        if (!pg_query($conn, 'BEGIN')) {
            throw new RuntimeException('Gagal memulai presensi shift.');
        }

        try {
            $scheduled = rows(
                "SELECT j.id_jadwal, j.id_shift, j.tanggal::text AS tanggal,
                        s.jam_mulai::text AS jam_mulai, s.jam_selesai::text AS jam_selesai
                 FROM jadwal_shift j
                 JOIN shift s USING (id_shift)
                 WHERE j.id_kasir = ?
                   AND j.tanggal = CURRENT_DATE
                   AND j.status IN ('dijadwalkan', 'dimulai')
                   AND ((s.jam_mulai < s.jam_selesai
                         AND CURRENT_TIME >= s.jam_mulai
                         AND CURRENT_TIME < s.jam_selesai)
                     OR (s.jam_mulai >= s.jam_selesai
                         AND (CURRENT_TIME >= s.jam_mulai
                              OR CURRENT_TIME < s.jam_selesai)))
                 FOR UPDATE OF j",
                [$kasirId]
            );

            if (count($scheduled) > 1) {
                pg_query($conn, 'ROLLBACK');
                respond(['error' => 'Jadwal shift aktif bertabrakan'], 409);
            }
            if (count($scheduled) === 1 && (int)$scheduled[0]['id_shift'] !== $shiftId) {
                pg_query($conn, 'ROLLBACK');
                respond(['error' => 'Check-in hanya dapat dilakukan untuk shift yang dijadwalkan'], 422);
            }
            if (!$scheduled) {
                $dayScheduleCount = (int)(one(
                    "SELECT COUNT(*)::int AS total
                     FROM jadwal_shift
                     WHERE tanggal = CURRENT_DATE AND status <> 'dibatalkan'"
                )['total'] ?? 0);
                $closedToday = one(
                    "SELECT 1 FROM jadwal_shift
                     WHERE id_kasir = ? AND id_shift = ? AND tanggal = CURRENT_DATE AND status = 'selesai'
                     LIMIT 1",
                    [$kasirId, $shiftId]
                );
                if ($closedToday) {
                    pg_query($conn, 'ROLLBACK');
                    respond(['error' => 'Shift ini hari ini sudah ditutup. Presensi berikutnya menunggu jadwal baru dari pemilik.'], 409);
                }
                if ($dayScheduleCount > 0) {
                    pg_query($conn, 'ROLLBACK');
                    respond(['error' => 'Kamu tidak memiliki jadwal shift hari ini. Minta pemilik menjadwalkan kasir pengganti.'], 409);
                }
                $scheduled = rows(
                    'SELECT NULL::bigint AS id_jadwal, id_shift, CURRENT_DATE::text AS tanggal,
                            jam_mulai::text AS jam_mulai, jam_selesai::text AS jam_selesai
                     FROM shift
                     WHERE (jam_mulai < jam_selesai
                            AND CURRENT_TIME >= jam_mulai
                            AND CURRENT_TIME < jam_selesai)
                        OR (jam_mulai >= jam_selesai
                            AND (CURRENT_TIME >= jam_mulai
                                 OR CURRENT_TIME < jam_selesai))
                     ORDER BY id_shift'
                );
                if (count($scheduled) !== 1 || (int)$scheduled[0]['id_shift'] !== $shiftId) {
                    pg_query($conn, 'ROLLBACK');
                    respond(['error' => 'Jadwal shift aktif tidak ditemukan atau bertabrakan'], 409);
                }
            }

            // Cek apakah kasir masih memiliki shift aktif
            $active = one(
                'SELECT id_shift_operasional, id_jadwal
                 FROM shift_operasional
                 WHERE id_kasir = ? AND status = ?
                 FOR UPDATE',
                [$kasirId, 'aktif']
            );

            if ($active) {
                $stale = one(
                    "SELECT so.id_shift_operasional, so.id_jadwal, so.id_shift,
                            so.mulai_pada::date::text AS tanggal_shift,
                            (CURRENT_TIMESTAMP > (so.mulai_pada::date + s.jam_selesai
                                + CASE WHEN s.jam_selesai <= s.jam_mulai THEN INTERVAL '1 day' ELSE INTERVAL '0 day' END
                                + INTERVAL '2 hours')) AS basi
                     FROM shift_operasional so JOIN shift s USING (id_shift)
                     WHERE so.id_kasir = ? AND so.status = 'aktif'
                     LIMIT 1",
                    [$kasirId]
                );

                if ($stale && ($stale['basi'] ?? 'f') === 't') {
                    $sysRow = one(
                        "SELECT COALESCE(SUM(jumlah_dibayar - uang_kembalian) FILTER (WHERE jenis_pembayaran = 'cash'), 0)::bigint AS total_sistem
                         FROM transaksi WHERE id_shift_operasional = ?",
                        [(int) $stale['id_shift_operasional']]
                    );
                    $sysCash = (int) ($sysRow['total_sistem'] ?? 0);
                    execute_sql(
                        "UPDATE shift_operasional
                         SET status = 'ditutup', ditutup_pada = CURRENT_TIMESTAMP,
                             total_sistem = ?,
                             total_fisik = COALESCE(total_fisik, 0),
                             selisih = COALESCE(total_fisik, 0) - ?,
                             catatan = COALESCE(catatan, 'Auto-tutup: shift lama tidak ditutup')
                         WHERE id_shift_operasional = ?",
                        [$sysCash, $sysCash, (int) $stale['id_shift_operasional']]
                    );
                    if (!empty($stale['id_jadwal'])) {
                        execute_sql("UPDATE jadwal_shift SET status = 'selesai' WHERE id_jadwal = ?", [(int) $stale['id_jadwal']]);
                    } else {
                        execute_sql(
                            "UPDATE jadwal_shift SET status = 'selesai'
                             WHERE id_kasir = ? AND id_shift = ? AND tanggal = ? AND status <> 'dibatalkan'",
                            [$kasirId, (int) $stale['id_shift'], (string) $stale['tanggal_shift']]
                        );
                    }
                } else {
                    pg_query($conn, 'ROLLBACK');
                    respond([
                        'error' => 'Kamu masih memiliki shift aktif. Tutup shift sebelumnya terlebih dahulu.'
                    ], 409);
                }
            }

            // Satu shift hanya boleh dibuka sekali per hari, walau jadwal tidak tercatat.
            $sudahDitutup = one(
                "SELECT 1 FROM shift_operasional
                 WHERE id_kasir = ? AND id_shift = ?
                   AND mulai_pada::date = CURRENT_DATE
                   AND status = 'ditutup'
                 LIMIT 1",
                [$kasirId, $shiftId]
            );
            if ($sudahDitutup) {
                pg_query($conn, 'ROLLBACK');
                respond([
                    'error' => 'Shift ini sudah kamu tutup hari ini. Presensi berikutnya menunggu jadwal baru dari pemilik.'
                ], 409);
            }

            $lateReason = substr(trim((string) ($b['catatan'] ?? '')), 0, 500);
            $initialNote = $lateReason !== '' ? ('Masuk terlambat: ' . $lateReason) : null;

            $result = one(
                'INSERT INTO shift_operasional
                    (id_kasir, id_shift, id_jadwal, status, mulai_pada, catatan)
                 VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, ?)
                 RETURNING id_shift_operasional, mulai_pada, status',
                [
                    $kasirId,
                    $shiftId,
                    $scheduled[0]['id_jadwal'] !== null ? (int)$scheduled[0]['id_jadwal'] : null,
                    'aktif',
                    $initialNote,
                ]
            );
            if (!empty($scheduled[0]['id_jadwal'])) {
                execute_sql(
                    "UPDATE jadwal_shift SET status = 'dimulai' WHERE id_jadwal = ?",
                    [(int)$scheduled[0]['id_jadwal']]
                );
            }

            if (!pg_query($conn, 'COMMIT')) {
                throw new RuntimeException('Gagal menyimpan presensi shift.');
            }

            $lateness = calculate_shift_lateness(
                (string) ($result['mulai_pada'] ?? date('Y-m-d H:i:s')),
                (string) ($scheduled[0]['jam_mulai'] ?? ''),
                (string) ($scheduled[0]['jam_selesai'] ?? ''),
                (string) ($scheduled[0]['tanggal'] ?? date('Y-m-d'))
            );

            respond([
                'message' => 'Shift berhasil dibuka',
                'data' => array_merge($result ?? [], $lateness),
            ], 201);
        } catch (Throwable $e) {
            @pg_query($conn, 'ROLLBACK');
            throw $e;
        }
    }

    // ==========================================
    // MENUTUP SHIFT
    // ==========================================
    if ($action === 'close') {
        method('POST');
        csrf();

        $b = body();
        need($b, ['total_fisik']);

        $physical = integer($b['total_fisik'], 0);

        $conn = getConnection();

        if (!pg_query($conn, 'BEGIN')) {
            throw new RuntimeException(
                'Tidak dapat memulai penutupan shift'
            );
        }

        try {
            // Ambil shift aktif dan kunci barisnya
            $active = one(
                "SELECT so.id_shift_operasional, so.id_jadwal, so.id_shift, so.catatan,
                        CASE WHEN CURRENT_TIMESTAMP < (
                            so.mulai_pada::date + s.jam_selesai
                            + CASE WHEN s.jam_selesai <= s.jam_mulai THEN INTERVAL '1 day' ELSE INTERVAL '0 day' END
                        ) THEN true ELSE false END AS tutup_dini
                 FROM shift_operasional so
                 JOIN shift s USING (id_shift)
                 WHERE so.id_kasir = ? AND so.status = ?
                 FOR UPDATE OF so",
                [$kasirId, 'aktif']
            );

            if (!$active) {
                pg_query($conn, 'ROLLBACK');

                respond([
                    'error' => 'Tidak ada shift aktif untuk ditutup'
                ], 409);
            }

            $note = substr(trim((string)($b['catatan'] ?? '')), 0, 1000);
            if (($active['tutup_dini'] ?? 'f') === 't' && $note === '') {
                pg_query($conn, 'ROLLBACK');
                respond([
                    'error' => 'Alasan wajib diisi saat menutup shift sebelum jam selesai'
                ], 422);
            }

            $existingNote = trim((string) ($active['catatan'] ?? ''));
            if ($existingNote !== '' && $note !== '') {
                $combinedNote = $existingNote . ' | Catatan tutup: ' . $note;
            } elseif ($note !== '') {
                $combinedNote = $note;
            } else {
                $combinedNote = $existingNote !== '' ? $existingNote : null;
            }

            $id = (int)$active['id_shift_operasional'];

            // Hitung total pembayaran Cash saja
            $summary = one(
                'SELECT
                    COALESCE(
                        SUM(jumlah_dibayar - uang_kembalian) FILTER (
                            WHERE jenis_pembayaran = \'cash\'
                        ), 0
                    )::bigint AS total_sistem
                 FROM transaksi
                 WHERE id_shift_operasional = ?',
                [$id]
            );

            $system = (int)($summary['total_sistem'] ?? 0);

            // Hitung selisih uang fisik dengan uang Cash menurut sistem
            $difference = $physical - $system;

            // Simpan hasil penutupan shift
            execute_sql(
                'UPDATE shift_operasional
                 SET status = ?,
                     ditutup_pada = CURRENT_TIMESTAMP,
                     total_sistem = ?,
                     total_fisik = ?,
                     selisih = ?,
                     catatan = ?
                 WHERE id_shift_operasional = ?',
                [
                    'ditutup',
                    $system,
                    $physical,
                    $difference,
                    $combinedNote,
                    $id
                ]
            );
            if (!empty($active['id_jadwal'])) {
                execute_sql(
                    "UPDATE jadwal_shift SET status = 'selesai' WHERE id_jadwal = ?",
                    [(int)$active['id_jadwal']]
                );
            } else {
                // Shift dibuka lewat jalur fallback (tanpa jadwal): tetap tutup jadwal hari ini
                execute_sql(
                    "UPDATE jadwal_shift SET status = 'selesai'
                     WHERE id_kasir = ? AND id_shift = ?
                       AND tanggal = CURRENT_DATE AND status <> 'dibatalkan'",
                    [$kasirId, (int) $active['id_shift']]
                );
            }

            if (!pg_query($conn, 'COMMIT')) {
                throw new RuntimeException(
                    'Gagal menyelesaikan penutupan shift'
                );
            }

            respond([
                'message' => 'Shift berhasil ditutup',
                'data' => [
                    'total_sistem' => $system,
                    'total_fisik' => $physical,
                    'selisih' => $difference
                ]
            ]);

        } catch (Throwable $e) {
            pg_query($conn, 'ROLLBACK');
            throw $e;
        }
    }

    respond(['error' => 'Action tidak ditemukan'], 404);
}
