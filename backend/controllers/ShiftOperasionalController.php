<?php
declare(strict_types=1);

if ($module === 'shift-operasional') {
        $u = actor();
    $role = (string)($u['role'] ?? '');

    // Log presensi untuk pemilik toko (admin/presensi.php)
    if ($action === 'logs' || ($action === 'list' && $role === 'pemilik')) {
        if ($role !== 'pemilik') {
            respond(['error' => 'Akses hanya untuk pemilik'], 403);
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
            'SELECT
                COUNT(DISTINCT t.id_transaksi)::int AS total_transaksi,
                COALESCE(SUM(t.total_bayar), 0)::bigint AS total_pendapatan,
                COALESCE(
                    SUM(t.jumlah_dibayar - t.uang_kembalian) FILTER (
                        WHERE t.jenis_pembayaran = \'cash\'
                    ), 0
                )::bigint AS total_cash,
                COALESCE(
                    SUM(t.total_bayar) FILTER (
                        WHERE t.jenis_pembayaran = \'qris\'
                    ), 0
                )::bigint AS total_qris,
                COALESCE(SUM(d.total_berat), 0)::numeric AS total_berat
             FROM transaksi t
             LEFT JOIN (
                SELECT
                    id_transaksi,
                    SUM(COALESCE(berat, 0)) AS total_berat
                FROM detail_transaksi
                GROUP BY id_transaksi
             ) d USING (id_transaksi)
             WHERE t.id_shift_operasional = ?',
            [(int)$active['id_shift_operasional']]
        );

        respond([
            'data' => array_merge($active, $summary ?? [])
        ]);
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
            execute_sql(
                "UPDATE shift_operasional
                 SET status = 'ditutup', ditutup_pada = CURRENT_TIMESTAMP,
                     total_fisik = COALESCE(total_fisik, 0), selisih = 0,
                     catatan = COALESCE(catatan, 'Auto-tutup: shift hari sebelumnya tidak ditutup')
                 WHERE id_shift_operasional = ? AND status = 'aktif'",
                [(int) $row['id_shift_operasional']]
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

        // Pastikan roster hari ini sudah terisi otomatis dari jadwal terakhir yang dikonfigurasi
        if (function_exists('ensure_daily_shift_roster')) {
            $todayDb = (string) (one('SELECT CURRENT_DATE::text AS d')['d'] ?? date('Y-m-d'));
            ensure_daily_shift_roster($todayDb);
        }

        $scheduled = rows(
            "SELECT j.id_jadwal, j.id_shift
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
            respond(['error' => 'Jadwal shift aktif bertabrakan'], 409);
        }
        if (count($scheduled) === 1 && (int)$scheduled[0]['id_shift'] !== $shiftId) {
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
                 WHERE id_kasir = ? AND tanggal = CURRENT_DATE AND status = 'selesai'
                 LIMIT 1",
                [$kasirId]
            );
            if ($closedToday) {
                respond(['error' => 'Shift kamu hari ini sudah ditutup. Presensi berikutnya menunggu jadwal baru dari pemilik.'], 409);
            }
            if ($dayScheduleCount > 0) {
                respond(['error' => 'Kamu tidak memiliki jadwal shift hari ini. Minta pemilik menjadwalkan kasir pengganti.'], 409);
            }
            $scheduled = rows(
                'SELECT NULL::bigint AS id_jadwal, id_shift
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
                respond(['error' => 'Jadwal shift aktif tidak ditemukan atau bertabrakan'], 409);
            }
        }

        // Cek apakah kasir masih memiliki shift aktif
        $active = one(
            'SELECT id_shift_operasional, id_jadwal
             FROM shift_operasional
             WHERE id_kasir = ? AND status = ?
             LIMIT 1',
            [$kasirId, 'aktif']
        );

        if ($active) {
            // Shift lama yang sudah lewat jauh (mis. lupa ditutup) ditutup otomatis
            // supaya kasir bisa membuka shift baru, tanpa memutus layanan yang masih jalan.
            $stale = one(
                "SELECT so.id_shift_operasional,
                        (CURRENT_TIMESTAMP > (so.mulai_pada::date + s.jam_selesai
                            + CASE WHEN s.jam_selesai <= s.jam_mulai THEN INTERVAL '1 day' ELSE INTERVAL '0 day' END
                            + INTERVAL '2 hours')) AS basi
                 FROM shift_operasional so JOIN shift s USING (id_shift)
                 WHERE so.id_kasir = ? AND so.status = 'aktif'
                 LIMIT 1",
                [$kasirId]
            );

            if ($stale && ($stale['basi'] ?? 'f') === 't') {
                execute_sql(
                    "UPDATE shift_operasional
                     SET status = 'ditutup', ditutup_pada = CURRENT_TIMESTAMP,
                         total_fisik = COALESCE(total_fisik, 0), selisih = 0,
                         catatan = COALESCE(catatan, 'Auto-tutup: shift lama tidak ditutup')
                     WHERE id_shift_operasional = ?",
                    [(int) $stale['id_shift_operasional']]
                );
            } else {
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
            respond([
                'error' => 'Shift ini sudah kamu tutup hari ini. Presensi berikutnya menunggu jadwal baru dari pemilik.'
            ], 409);
        }

        // Simpan shift baru
        $result = one(
            'INSERT INTO shift_operasional
                (id_kasir, id_shift, id_jadwal, status, mulai_pada)
             VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)
             RETURNING id_shift_operasional, mulai_pada, status',
            [$kasirId, $shiftId, $scheduled[0]['id_jadwal'] !== null
                ? (int)$scheduled[0]['id_jadwal']
                : null, 'aktif']
        );
        if (!empty($scheduled[0]['id_jadwal'])) {
            execute_sql(
                "UPDATE jadwal_shift SET status = 'dimulai' WHERE id_jadwal = ?",
                [(int)$scheduled[0]['id_jadwal']]
            );
        }

        respond([
            'message' => 'Shift berhasil dibuka',
            'data' => $result
        ], 201);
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
                "SELECT so.id_shift_operasional, so.id_jadwal, so.id_shift,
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
                    $note !== '' ? $note : null,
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
