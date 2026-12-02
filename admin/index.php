<?php
$page_title = 'Dashboard Pemilik - Kino Coin Laundry';
$app_role = 'pemilik';
$active_tab = 'home';

require_once __DIR__ . '/../includes/header.php';

$rates = koin_unit_rates();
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

$attendanceToday = $_SESSION['attendance_today'] ?? [];
$attendanceAlerts = array_values(array_filter(
    $attendanceToday,
    static fn(array $row): bool => !empty($row['perlu_perhatian'])
));
?>

<?php if ($attendanceAlerts !== []): ?>
<!-- Peringatan Keterlambatan / Ketidakhadiran Kasir Hari Ini -->
<div class="card" style="padding: 14px 16px; margin-bottom: 14px; border-color: #fca5a5; background: #fef2f2;">
    <div class="card-title" style="margin-bottom: 8px;">
        <span style="color: #991b1b;">Peringatan Kehadiran Kasir (<?= count($attendanceAlerts) ?>)</span>
        <a href="presensi.php" style="font-size: 12px; color: #dc2626; text-decoration: none; font-weight: 700;">Lihat Presensi →</a>
    </div>
    <?php foreach ($attendanceAlerts as $alert):
        $st = (string) ($alert['status_kehadiran'] ?? 'Terlambat');
        $menit = (int) ($alert['menit_terlambat'] ?? 0);
        if ($st === 'Belum Hadir') {
            $ket = 'Belum check-in • telat berjalan ' . format_durasi_menit($menit) . ' (jadwal ' . $alert['jam_mulai'] . ')';
        } elseif ($st === 'Tidak Hadir') {
            $ket = 'Tidak hadir pada jadwal ' . $alert['jam_mulai'] . '–' . $alert['jam_selesai'];
        } else {
            $ket = 'Masuk ' . ($alert['jam_masuk'] ?? '-') . ' • terlambat ' . format_durasi_menit($menit) . ' dari jadwal ' . $alert['jam_mulai'];
        }
    ?>
    <div style="background: #ffffff; border: 1px solid #fecaca; border-radius: 10px; padding: 9px 12px; margin-bottom: 6px; font-size: 12px;">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <strong style="color: #7f1d1d;"><?= htmlspecialchars((string) $alert['nama_kasir'], ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars((string) $alert['nama_shift'], ENT_QUOTES, 'UTF-8') ?></strong>
            <span class="badge badge-kurang"><?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div style="color: #991b1b; font-size: 11px; margin-top: 2px;"><?= htmlspecialchars($ket, ENT_QUOTES, 'UTF-8') ?></div>
        <?php if (!empty($alert['catatan'])): ?>
            <div style="color: #475569; font-size: 11px; margin-top: 2px;">Catatan: <?= htmlspecialchars((string) $alert['catatan'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Section Monitoring Bisnis -->
<div class="card" style="padding: 16px; margin-bottom: 14px;">
    <div class="card-title" style="margin-bottom: 10px;">
        <span>Monitoring Bisnis</span>
        <span style="font-size: 11px; color: var(--text-muted);">Hari Ini</span>
    </div>
    <div class="metrics-row" style="margin-bottom: 0;">
        <div class="metric-box blue">
            <div class="label">Omset Hari Ini</div>
            <div class="value"><?= format_rupiah($owner_omset) ?></div>
            <div class="sub" style="color: <?= $delta_warna ?>; font-weight: 700;"><?= htmlspecialchars($delta_label, ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="metric-box orange">
            <div class="label">Coin Cuci</div>
            <div class="value"><?= $owner_wash ?> pcs</div>
            <div class="sub">= <?= format_rupiah($owner_wash * $rates['cuci']) ?></div>
        </div>
        <div class="metric-box amber">
            <div class="label">Coin Kering</div>
            <div class="value"><?= $owner_dry ?> pcs</div>
            <div class="sub">= <?= format_rupiah($owner_dry * $rates['kering']) ?></div>
        </div>
    </div>
</div>

<!-- Rekapitulasi Shift Terbaru -->
<div class="card">
    <div class="card-title">
        <span>Rekapitulasi Shift</span>
        <div style="display: flex; gap: 10px; align-items: center;">
            <a href="dropoff-harian.php" style="font-size: 12px; color: var(--primary-light); text-decoration: none; font-weight: 700;">Drop Off Harian</a>
            <span style="color: var(--border);">|</span>
            <a href="laporan.php" style="font-size: 12px; color: var(--primary-light); text-decoration: none; font-weight: 700;">Lihat Laporan →</a>
        </div>
    </div>

    <?php
    $recaps = $_SESSION['shifts_recap'] ?? [];
    if ($recaps === []):
    ?>
        <div style="text-align: center; padding: 24px 10px; color: var(--text-muted); font-size: 13px;">
            Belum ada riwayat shift operasional.
        </div>
    <?php
    else:
        foreach ($recaps as $sr):
            $srStatus = (string) ($sr['status'] ?? 'Valid');
            $selisih = (int) ($sr['selisih'] ?? 0);
            $isDiff = $srStatus === 'Selisih' || ($srStatus !== 'Aktif' && $selisih !== 0);
            $badgeClass = $srStatus === 'Aktif' ? 'badge-proses' : ($isDiff ? 'badge-kurang' : 'badge-lunas');
            $totalCash = (int) ($sr['total_cash'] ?? $sr['total_sistem'] ?? 0);
            $totalQris = (int) ($sr['total_qris'] ?? 0);
            $kasSistem = (int) ($sr['total_sistem'] ?? 0);
            $kasFisik = $sr['total_fisik'] ?? null;
    ?>
    <div style="background: <?= $isDiff ? '#fef2f2' : '#f8fafc' ?>; border: 1px solid <?= $isDiff ? '#fca5a5' : 'var(--border)' ?>; border-radius: var(--radius-md); padding: 12px; margin-bottom: 10px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px; gap: 8px;">
            <strong style="font-size: 13px; color: var(--text-main);">
                <?= htmlspecialchars(strtoupper((string) $sr['tanggal']), ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars(strtoupper((string) $sr['shift']), ENT_QUOTES, 'UTF-8') ?>
            </strong>
            <span class="badge <?= $badgeClass ?>">
                <?= htmlspecialchars($srStatus, ENT_QUOTES, 'UTF-8') ?>
            </span>
        </div>
        <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 6px;">
            Kasir: <strong><?= htmlspecialchars((string) $sr['kasir'], ENT_QUOTES, 'UTF-8') ?></strong> • <?= (int) $sr['trx_count'] ?> trx • <?= rtrim(rtrim(number_format((float) $sr['total_kg'], 2, ',', '.'), '0'), ',') ?: '0' ?> kg
            <div style="margin-top: 2px;">
                Cash: <strong><?= format_rupiah($totalCash) ?></strong> • QRIS: <strong><?= format_rupiah($totalQris) ?></strong>
            </div>
            <?php if ($srStatus !== 'Aktif'): ?>
            <div style="margin-top: 2px;">
                Kas Sistem: <strong><?= format_rupiah($kasSistem) ?></strong>
                • Kas Fisik: <strong><?= $kasFisik !== null ? format_rupiah((int) $kasFisik) : '—' ?></strong>
                • Selisih:
                <?php if ($selisih === 0): ?>
                    <strong style="color: var(--success);">Rp 0 (Sesuai)</strong>
                <?php elseif ($selisih < 0): ?>
                    <strong style="color: #dc2626;">-<?= format_rupiah(abs($selisih)) ?> (Kurang)</strong>
                <?php else: ?>
                    <strong style="color: #2563eb;">+<?= format_rupiah($selisih) ?> (Lebih)</strong>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if (!empty($sr['catatan'])): ?>
            <div style="margin-top: 3px; color: #475569;">
                Catatan: <?= htmlspecialchars((string) $sr['catatan'], ENT_QUOTES, 'UTF-8') ?>
            </div>
            <?php endif; ?>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px dashed var(--border); padding-top: 6px; font-size: 12px;">
            <span style="color: var(--text-muted);">Cuci: <?= (int) $sr['koin_cuci'] ?> pcs | Kering: <?= (int) $sr['koin_kering'] ?> pcs</span>
            <strong style="font-size: 14px; color: var(--primary-dark);"><?= format_rupiah((int) $sr['pendapatan']) ?></strong>
        </div>
    </div>
    <?php
        endforeach;
    endif;
    ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
