<?php
// Halaman utama Dashboard Pemilik untuk memantau performa omset harian dan rekap shift kasir.
// Mengatur konfigurasi tab aktif sebelum memuat includes/header.php, yang otomatis menjalankan
// check_auth_guard('pemilik') serta sync_live_database() untuk menyegarkan data sesi dari backend.
$page_title = 'Dashboard Pemilik - Kino Coin Laundry';
$app_role = 'pemilik';
$active_tab = 'home';

require_once __DIR__ . '/../includes/header.php';

// Menghitung total omset hari ini, jumlah pemakaian koin cuci/kering, dan persentase selisih
// dibanding omset kemarin. Data diambil dari $_SESSION['transactions'] yang disinkronkan oleh
// sync_live_database() melalui TransaksiController.php, lalu disiapkan label warna naik/turunnya.
$current_tx_list = $_SESSION['transactions'] ?? [];
$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));

$owner_omset = 0;
$owner_wash = 0;
$owner_dry = 0;
$omset_kemarin = 0;

foreach ($current_tx_list as $t) {
    $tgl = (string) ($t['filter_date'] ?? '');
    $nominal = (int) ($t['total_bayar'] ?? $t['total_biaya'] ?? 0);

    if ($tgl === $today) {
        $owner_omset += $nominal;
        $owner_wash += (int) ($t['koin_cuci'] ?? 0);
        $owner_dry += (int) ($t['koin_kering'] ?? 0);
    } elseif ($tgl === $yesterday) {
        $omset_kemarin += $nominal;
    }
}

if ($omset_kemarin > 0) {
    $delta_persen = (int) round((($owner_omset - $omset_kemarin) / $omset_kemarin) * 100);
    $delta_label = ($delta_persen >= 0 ? '↑ ' : '↓ ') . abs($delta_persen) . '% vs kemarin';
    $delta_warna = $delta_persen >= 0 ? '#86efac' : '#fca5a5';
} else {
    $delta_label = 'Belum ada pembanding kemarin';
    $delta_warna = 'rgba(255,255,255,0.75)';
}
?>

<!-- Kartu ringkasan metrik bisnis hari ini: menampilkan Omset Hari Ini, Coin Cuci, dan Coin Kering.
     Angka didapat dari perhitungan $_SESSION['transactions'] di atas dan diformat memakai helper
     format_rupiah() dari includes/data.php agar nominal mudah dibaca pemilik. -->
<div class="card" style="padding: 16px; margin-bottom: 14px;">
    <div class="card-title" style="margin-bottom: 10px;">
        <span>Monitoring Bisnis</span>
        <span style="font-size: 11px; color: var(--text-muted);">Hari Ini</span>
    </div>
    <div class="metrics-row" style="margin-bottom: 0;">
        <div class="metric-box blue">
            <div class="label">Omset Hari Ini</div>
            <div class="value"><?= format_rupiah($owner_omset) ?></div>
            <div class="sub" style="color: <?= $delta_warna ?>; font-weight: 700;"><?= htmlspecialchars($delta_label) ?></div>
        </div>
        <div class="metric-box orange">
            <div class="label">Coin Cuci</div>
            <div class="value"><?= $owner_wash ?> pcs</div>
            <div class="sub">= <?= format_rupiah($owner_wash * 7000) ?></div>
        </div>
        <div class="metric-box amber">
            <div class="label">Coin Kering</div>
            <div class="value"><?= $owner_dry ?> pcs</div>
            <div class="sub">= <?= format_rupiah($owner_dry * 10000) ?></div>
        </div>
    </div>
</div>

<!-- Daftar rekapitulasi shift terbaru yang dibalik urutannya agar shift terakhir tampil paling atas.
     Data bersumber dari $_SESSION['shifts_recap'] (diisi sync_live_database() dari DashboardRekapController.php),
     dengan tautan cepat menuju admin/laporan.php untuk analisis grafik dan rincian transaksi. -->
<div class="card">
    <div class="card-title">
        <span>Rekapitulasi Shift</span>
        <a href="laporan.php" style="font-size: 12px; color: var(--primary-light); text-decoration: none; font-weight: 700;">Lihat Laporan →</a>
    </div>

    <?php foreach (array_reverse($_SESSION['shifts_recap'] ?? []) as $sr):
        $sr_aktif = ($sr['status'] === 'Aktif');
        $sr_selisih = (int) ($sr['selisih'] ?? 0);
        $sr_fisik = $sr['total_fisik'] ?? null;
        $sr_sistem = (int) ($sr['total_sistem'] ?? $sr['pendapatan'] ?? 0);
        $sr_catatan = trim((string) ($sr['catatan'] ?? ''));

        if ($sr_aktif) {
            $badge_class = 'badge-kurang';
            $badge_style = 'background:#fef3c7; color:#92400e;';
            $badge_text = 'Aktif';
        } elseif ($sr_selisih < 0) {
            $badge_class = 'badge-kurang';
            $badge_style = 'background:#fee2e2; color:#b91c1c;';
            $badge_text = 'Selisih -' . format_rupiah(abs($sr_selisih));
        } elseif ($sr_selisih > 0) {
            $badge_class = 'badge-kurang';
            $badge_style = 'background:#fef3c7; color:#92400e;';
            $badge_text = 'Lebih +' . format_rupiah($sr_selisih);
        } else {
            $badge_class = 'badge-lunas';
            $badge_style = '';
            $badge_text = 'Sesuai';
        }
    ?>
    <div style="background: #f8fafc; border: 1px solid var(--border); border-radius: var(--radius-md); padding: 12px; margin-bottom: 10px;">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 4px;">
            <strong style="font-size: 13px; color: var(--text-main);">
                <?= strtoupper($sr['tanggal']) ?> • <?= strtoupper($sr['shift']) ?>
            </strong>
            <span class="badge <?= $badge_class ?>" style="<?= $badge_style ?>">
                <?= htmlspecialchars($badge_text) ?>
            </span>
        </div>
        <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 6px;">
            Kasir: <strong><?= htmlspecialchars($sr['kasir']) ?></strong> • <?= $sr['trx_count'] ?> trx • <?= $sr['total_kg'] ?> kg
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px dashed var(--border); padding-top: 6px; font-size: 12px;">
            <span style="color: var(--text-muted);">Cuci: <?= $sr['koin_cuci'] ?> pcs | Kering: <?= $sr['koin_kering'] ?> pcs</span>
            <strong style="font-size: 14px; color: var(--primary-dark);"><?= format_rupiah($sr['pendapatan']) ?></strong>
        </div>
        <?php if (!$sr_aktif && $sr_fisik !== null): ?>
        <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 6px; margin-top: 6px; padding-top: 6px; border-top: 1px solid #eef2f7; font-size: 11px; color: var(--text-muted);">
            <span>Sistem: <strong><?= format_rupiah($sr_sistem) ?></strong> • Fisik: <strong><?= format_rupiah((int) $sr_fisik) ?></strong></span>
            <strong style="color: <?= $sr_selisih === 0 ? 'var(--success)' : ($sr_selisih < 0 ? 'var(--danger)' : 'var(--warning)') ?>;">
                Selisih: <?= $sr_selisih === 0 ? 'Rp 0' : (($sr_selisih > 0 ? '+' : '-') . format_rupiah(abs($sr_selisih))) ?>
            </strong>
        </div>
        <?php endif; ?>
        <?php if ($sr_catatan !== ''): ?>
        <div style="margin-top: 4px; font-size: 11px; color: var(--text-muted); font-style: italic;">
            Catatan: <?= htmlspecialchars($sr_catatan) ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<!-- Memuat includes/footer.php untuk menutup area konten utama, menampilkan navigasi bawah
     khusus pemilik, menyertakan modal konfirmasi logout, dan memuat skrip global assets/js/app.js. -->
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
