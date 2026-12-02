<?php
declare(strict_types=1);

// Controller modul layanan

if ($module === 'layanan') {
    $u = actor();

    if ($action === 'list') {
        method('GET');

        $sql = ($u['role'] ?? '') === 'pemilik'
            ? 'SELECT * FROM layanan ORDER BY id_layanan'
            : 'SELECT * FROM layanan WHERE aktif = TRUE ORDER BY id_layanan';

        respond(['data' => rows($sql)]);
    }

    if ($action === 'detail') {
        method('GET');

        $id = integer(idparam());

        $layanan = (new Layanan(getConnection()))->getById($id);

        if (!$layanan) {
            respond(['error' => 'Layanan tidak ditemukan'], 404);
        }

        respond(['data' => $layanan]);
    }

    if ($action === 'create' || $action === 'update') {
        method('POST');
        csrf();

        owner();

        $b = body();

        need($b, ['nama_layanan', 'harga', 'jumlah_koin']);

        $namaLayanan = strval_required($b['nama_layanan'], 50);
        $harga = integer($b['harga'], 1);
        $jumlahKoin = integer($b['jumlah_koin'], 0);

        if ($jumlahKoin > 100) {
            respond(['error' => 'Jumlah koin mesin maksimal 100'], 422);
        }

        $hasBerat = array_key_exists('berat_standar', $b) && $b['berat_standar'] !== null && trim((string) $b['berat_standar']) !== '';
        $berat = $hasBerat ? positive_weight($b['berat_standar']) : null;

        $durasi = isset($b['durasi']) && trim((string) $b['durasi']) !== ''
            ? strval_required($b['durasi'], 60)
            : '1 hari';

        $aktif = isset($b['aktif'])
            ? filter_var($b['aktif'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : null;

        if (isset($b['aktif']) && $aktif === null) {
            respond(['error' => 'Status layanan tidak valid'], 422);
        }

        if ($action === 'create') {
            $dup = one('SELECT id_layanan FROM layanan WHERE LOWER(BTRIM(nama_layanan)) = LOWER(?) LIMIT 1', [$namaLayanan]);
            if ($dup) {
                respond(['error' => 'Nama layanan sudah digunakan'], 409);
            }

            $aktif = $aktif ?? true;

            $r = one(
                'INSERT INTO layanan (
                    nama_layanan, harga, berat_standar,
                    durasi, aktif, jumlah_koin
                 )
                 VALUES (?, ?, ?, ?, ?, ?)
                 RETURNING id_layanan',
                [
                    $namaLayanan,
                    $harga,
                    $berat,
                    $durasi,
                    $aktif,
                    $jumlahKoin
                ]
            );

            respond(['data' => $r], 201);
        }

        need($b, ['id_layanan']);

        $id = integer($b['id_layanan']);

        $existing = one(
            'SELECT aktif FROM layanan WHERE id_layanan = ?',
            [$id]
        );
        if (!$existing) {
            respond(['error' => 'Layanan tidak ditemukan'], 404);
        }

        $dup = one(
            'SELECT id_layanan FROM layanan WHERE LOWER(BTRIM(nama_layanan)) = LOWER(?) AND id_layanan <> ? LIMIT 1',
            [$namaLayanan, $id]
        );
        if ($dup) {
            respond(['error' => 'Nama layanan sudah digunakan'], 409);
        }

        if ($aktif === null) {
            $aktif = in_array($existing['aktif'], [true, 't', '1', 1], true);
        }

        execute_sql(
            'UPDATE layanan
             SET nama_layanan = ?,
                 harga = ?,
                 berat_standar = ?,
                 durasi = ?,
                 aktif = ?,
                 jumlah_koin = ?
             WHERE id_layanan = ?',
            [
                $namaLayanan,
                $harga,
                $berat,
                $durasi,
                $aktif,
                $jumlahKoin,
                $id
            ]
        );

        respond(['message' => 'Layanan diperbarui']);
    }

    if ($action === 'toggle') {
        method('POST');
        csrf();
        owner();

        $b = body();
        need($b, ['id_layanan', 'aktif']);

        $active = filter_var(
            $b['aktif'],
            FILTER_VALIDATE_BOOLEAN,
            FILTER_NULL_ON_FAILURE
        );

        if ($active === null) {
            respond(['error' => 'Status tidak valid'], 422);
        }

        execute_sql(
            'UPDATE layanan SET aktif = ? WHERE id_layanan = ?',
            [$active, integer($b['id_layanan'])]
        );

        respond(['message' => 'Status layanan diperbarui']);
    }

    if ($action === 'delete') {
        method('POST');
        csrf();
        owner();

        $b = body();
        need($b, ['id_layanan']);

        $id = integer($b['id_layanan']);

        if (
            one(
                'SELECT 1 FROM detail_transaksi
                 WHERE id_layanan = ?
                 LIMIT 1',
                [$id]
            )
        ) {
            respond([
                'error' => 'Layanan sudah dipakai transaksi; tidak dapat dihapus'
            ], 409);
        }

        execute_sql(
            'DELETE FROM layanan WHERE id_layanan = ?',
            [$id]
        );

        respond(['message' => 'Layanan dihapus']);
    }
}
