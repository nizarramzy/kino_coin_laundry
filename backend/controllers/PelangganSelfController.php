<?php
declare(strict_types=1);

if ($module === 'pelanggan-self') {
    method('GET');
    $customerId = customer_actor();

    if ($action === 'dashboard') {
        $customer = one(
            "SELECT id_pelanggan, nama_pelanggan, no_hp,
                    COALESCE(kode_kartu, CONCAT('KC-P-', LPAD(id_pelanggan::text, 4, '0'))) AS kode_kartu
             FROM pelanggan
             WHERE id_pelanggan = ?",
            [$customerId]
        );
        if (!$customer) {
            respond(['error' => 'Akun pelanggan tidak ditemukan'], 401);
        }

        $services = rows(
            'SELECT id_layanan, nama_layanan, harga, durasi
             FROM layanan
             WHERE aktif = TRUE
             ORDER BY nama_layanan'
        );

        $queue = rows(
            "SELECT t.id_transaksi,
                    t.no_invoice,
                    t.status_pengerjaan,
                    t.status_pembayaran,
                    t.jenis_pembayaran,
                    t.total_bayar,
                    t.tanggal_transaksi,
                    COALESCE(SUM(d.berat), 0)::numeric AS total_berat,
                    COALESCE(SUM(d.jumlah_koin), 0)::int AS total_koin,
                    COALESCE(STRING_AGG(l.nama_layanan, ' + ' ORDER BY d.id_detail), '') AS layanan,
                    COALESCE(
                        JSON_AGG(
                            JSON_BUILD_OBJECT(
                                'id_layanan', l.id_layanan,
                                'nama_layanan', l.nama_layanan,
                                'berat', d.berat,
                                'jumlah', d.jumlah,
                                'jumlah_koin', d.jumlah_koin,
                                'harga_satuan', d.harga_satuan,
                                'subtotal', d.subtotal
                            )
                            ORDER BY d.id_detail
                        ) FILTER (WHERE d.id_detail IS NOT NULL),
                        '[]'::json
                    ) AS detail_items
             FROM transaksi t
             LEFT JOIN detail_transaksi d USING (id_transaksi)
             LEFT JOIN layanan l USING (id_layanan)
             WHERE t.id_pelanggan = ?
               AND t.status_pengerjaan <> 'diambil'
             GROUP BY t.id_transaksi
             ORDER BY t.tanggal_transaksi DESC",
            [$customerId]
        );
        $queue = array_map(static function (array $q): array {
            $q['detail_items'] = decode_detail_items_json($q['detail_items'] ?? '[]');
            $q['kuantitas'] = format_order_qty_label($q['detail_items'], (float) ($q['total_berat'] ?? 0));
            return $q;
        }, $queue);

        $stats = one(
            "SELECT COUNT(DISTINCT t.id_transaksi)::int AS total_transaksi,
                    COALESCE(SUM(
                        CASE
                            WHEN LOWER(l.nama_layanan) LIKE '%cuci%' AND LOWER(l.nama_layanan) LIKE '%kering%' THEN CEIL(d.jumlah_koin / 2.0)::int
                            WHEN LOWER(l.nama_layanan) LIKE '%cuci%' THEN d.jumlah_koin
                            WHEN LOWER(l.nama_layanan) LIKE '%kering%' OR LOWER(l.nama_layanan) LIKE '%extra dry%' THEN 0
                            ELSE d.jumlah_koin
                        END
                    ), 0)::int AS total_koin_cuci,
                    COALESCE(SUM(
                        CASE
                            WHEN LOWER(l.nama_layanan) LIKE '%cuci%' AND LOWER(l.nama_layanan) LIKE '%kering%' THEN (d.jumlah_koin - CEIL(d.jumlah_koin / 2.0)::int)
                            WHEN LOWER(l.nama_layanan) LIKE '%kering%' OR LOWER(l.nama_layanan) LIKE '%extra dry%' THEN d.jumlah_koin
                            ELSE 0
                        END
                    ), 0)::int AS total_koin_kering
             FROM transaksi t
             LEFT JOIN detail_transaksi d USING (id_transaksi)
             LEFT JOIN layanan l USING (id_layanan)
             WHERE t.id_pelanggan = ?",
            [$customerId]
        );

        respond([
            'data' => [
                'pelanggan' => $customer,
                'layanan'   => $services,
                'antrian'   => $queue,
                'statistik' => [
                    'total_transaksi'   => (int) ($stats['total_transaksi'] ?? 0),
                    'total_koin_cuci'   => (int) ($stats['total_koin_cuci'] ?? 0),
                    'total_koin_kering' => (int) ($stats['total_koin_kering'] ?? 0),
                ],
            ],
        ]);
    }

    respond(['error' => 'Action tidak ditemukan'], 404);
}
