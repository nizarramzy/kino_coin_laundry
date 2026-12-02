<?php
declare(strict_types=1);

// Controller modul shift
if ($module === 'shift') {
    $u = actor();

    if ($action === 'list') {
        method('GET');
        respond(['data' => rows('SELECT * FROM shift ORDER BY id_shift')]);
    }

    if ($action === 'detail') {
        method('GET');
        $shift = one('SELECT * FROM shift WHERE id_shift = ?', [idparam()]);
        if (!$shift) {
            respond(['error' => 'Shift tidak ditemukan'], 404);
        }
        respond(['data' => $shift]);
    }

    if ($action === 'create' || $action === 'update') {
        method('POST');
        csrf();
        owner();

        $b = body();
        need($b, ['nama_shift', 'jam_mulai', 'jam_selesai']);

        $name = strval_required($b['nama_shift'], 30);
        $cleanName = trim((string) preg_replace('/^shift\s+/i', '', $name));
        if ($cleanName === '') {
            respond(['error' => 'Nama shift tidak valid'], 422);
        }

        foreach (['jam_mulai', 'jam_selesai'] as $k) {
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $b[$k])) {
                respond(['error' => "Format $k harus HH:MM atau HH:MM:SS"], 422);
            }
        }

        if (substr((string) $b['jam_mulai'], 0, 5) === substr((string) $b['jam_selesai'], 0, 5)) {
            respond(['error' => 'Jam mulai dan jam selesai tidak boleh sama'], 422);
        }

        if ($action === 'create') {
            $dup = one(
                "SELECT id_shift FROM shift
                 WHERE LOWER(BTRIM(REGEXP_REPLACE(nama_shift, '^shift\\s+', '', 'i'))) = LOWER(?)
                 LIMIT 1",
                [$cleanName]
            );
            if ($dup) {
                respond(['error' => 'Nama shift sudah digunakan'], 409);
            }

            $r = one(
                'INSERT INTO shift (nama_shift, jam_mulai, jam_selesai) VALUES (?, ?, ?) RETURNING id_shift',
                [$cleanName, $b['jam_mulai'], $b['jam_selesai']]
            );
            respond(['data' => $r], 201);
        }

        need($b, ['id_shift']);
        $id = integer($b['id_shift']);

        $existing = one('SELECT id_shift FROM shift WHERE id_shift = ?', [$id]);
        if (!$existing) {
            respond(['error' => 'Shift tidak ditemukan'], 404);
        }

        $dup = one(
            "SELECT id_shift FROM shift
             WHERE LOWER(BTRIM(REGEXP_REPLACE(nama_shift, '^shift\\s+', '', 'i'))) = LOWER(?)
               AND id_shift <> ?
             LIMIT 1",
            [$cleanName, $id]
        );
        if ($dup) {
            respond(['error' => 'Nama shift sudah digunakan'], 409);
        }

        execute_sql(
            'UPDATE shift SET nama_shift = ?, jam_mulai = ?, jam_selesai = ? WHERE id_shift = ?',
            [$cleanName, $b['jam_mulai'], $b['jam_selesai'], $id]
        );
        respond(['message' => 'Shift diperbarui']);
    }

    if ($action === 'delete') {
        method('POST');
        csrf();
        owner();

        $b = body();
        need($b, ['id_shift']);
        $id = integer($b['id_shift']);

        $existing = one('SELECT id_shift FROM shift WHERE id_shift = ?', [$id]);
        if (!$existing) {
            respond(['error' => 'Shift tidak ditemukan'], 404);
        }

        $usedOp = one('SELECT 1 FROM shift_operasional WHERE id_shift = ? LIMIT 1', [$id]);
        $usedJadwal = one('SELECT 1 FROM jadwal_shift WHERE id_shift = ? LIMIT 1', [$id]);
        $usedTx = one('SELECT 1 FROM transaksi WHERE id_shift = ? LIMIT 1', [$id]);
        if ($usedOp || $usedJadwal || $usedTx) {
            respond(['error' => 'Shift sudah memiliki riwayat jadwal/presensi/transaksi; tidak dapat dihapus'], 409);
        }

        execute_sql('DELETE FROM shift WHERE id_shift = ?', [$id]);
        respond(['message' => 'Shift dihapus']);
    }

    respond(['error' => 'Action tidak ditemukan'], 404);
}
