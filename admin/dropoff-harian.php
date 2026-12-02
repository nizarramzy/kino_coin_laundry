<?php
$page_title = 'Rekap Drop Off Harian - Kino Coin Laundry';
$app_role = 'pemilik';
$active_tab = 'dropoff';

require_once __DIR__ . '/../includes/header.php';

$tanggal = trim((string) ($_GET['tanggal'] ?? date('Y-m-d')));
$dtCheck = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);
if (!$dtCheck || $dtCheck->format('Y-m-d') !== $tanggal) {
    $tanggal = date('Y-m-d');
    $dtCheck = new DateTimeImmutable($tanggal);
}

$shiftFilter = trim((string) ($_GET['shift'] ?? ''));
$rekap = db_rekap_dropoff_harian($tanggal, $shiftFilter);
$groups = $rekap['groups'] ?? [];
$summary = $rekap['summary'] ?? ['total_kasir' => 0, 'total_order' => 0, 'total_load' => 0, 'total_omzet' => 0];
$tanggalDdMm = (string) ($rekap['tanggal_dd_mm'] ?? $dtCheck->format('d/m'));
$allShifts = $_SESSION['shifts'] ?? [];

$waLinesAll = ['data drop off ' . $tanggalDdMm];
foreach ($groups as $gIdx => $g) {
    if ($gIdx > 0) {
        $waLinesAll[] = '';
    }
    $waLinesAll[] = (string) ($g['nama_kasir'] ?? 'Kasir');
    foreach ($g['items'] ?? [] as $itemIdx => $item) {
        $waLinesAll[] = ($itemIdx + 1) . '. ' . (string) ($item['nama_pelanggan'] ?? '-') . ' ' . (int) ($item['jumlah_load'] ?? 0);
    }
}
$waPreviewText = implode("\n", $waLinesAll);
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; gap: 8px; flex-wrap: wrap;">
    <div>
        <h2 style="font-size: 16px; font-weight: 800;">Rekap Drop Off Harian</h2>
        <span style="font-size: 11px; color: var(--text-muted);">
            Pantauan order Drop Off per kasir &amp; shift • <?= htmlspecialchars($dtCheck->format('d M Y'), ENT_QUOTES, 'UTF-8') ?>
        </span>
    </div>
    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
        <button type="button" class="btn btn-primary" style="width: auto; padding: 6px 12px; font-size: 12px;"
                onclick='copyDropOffWa(<?= json_encode($tanggalDdMm) ?>, <?= json_encode($groups, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
            Salin Semua WA
        </button>
        <button type="button" class="btn btn-outline" style="width: auto; padding: 6px 12px; font-size: 12px;"
                onclick='exportDropOffCSV(<?= json_encode($tanggal) ?>, <?= json_encode($groups, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
            <?= get_icon('export', 14) ?> Export CSV
        </button>
    </div>
</div>

<!-- Filter Tanggal & Shift -->
<div class="card" style="padding: 14px; margin-bottom: 14px;">
    <form action="dropoff-harian.php" method="GET" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 10px;">
        <input type="hidden" name="shift" value="<?= htmlspecialchars($shiftFilter, ENT_QUOTES, 'UTF-8') ?>">
        <input type="date" name="tanggal" class="form-control" value="<?= htmlspecialchars($tanggal, ENT_QUOTES, 'UTF-8') ?>" style="flex: 1; min-width: 140px; padding: 8px 10px; font-size: 13px;">
        <button type="submit" class="btn btn-primary" style="width: auto; padding: 8px 14px; font-size: 12px;">Tampilkan</button>
        <a href="dropoff-harian.php?tanggal=<?= date('Y-m-d') ?><?= $shiftFilter !== '' ? '&shift=' . urlencode($shiftFilter) : '' ?>"
           class="chip <?= $tanggal === date('Y-m-d') ? 'active' : '' ?>">Hari Ini</a>
        <a href="dropoff-harian.php?tanggal=<?= date('Y-m-d', strtotime('-1 day')) ?><?= $shiftFilter !== '' ? '&shift=' . urlencode($shiftFilter) : '' ?>"
           class="chip <?= $tanggal === date('Y-m-d', strtotime('-1 day')) ? 'active' : '' ?>">Kemarin</a>
    </form>

    <div class="filter-scroll" style="margin-bottom: 0;">
        <a href="dropoff-harian.php?tanggal=<?= urlencode($tanggal) ?>" class="chip <?= $shiftFilter === '' ? 'active' : '' ?>">Semua Shift</a>
        <?php foreach ($allShifts as $sh):
            $shId = (string) ($sh['id'] ?? '');
            $shNama = (string) ($sh['nama'] ?? '');
        ?>
            <a href="dropoff-harian.php?tanggal=<?= urlencode($tanggal) ?>&shift=<?= urlencode($shId) ?>"
               class="chip <?= $shiftFilter === $shId ? 'active' : '' ?>">
                <?= htmlspecialchars($shNama, ENT_QUOTES, 'UTF-8') ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php if (!empty($rekap['error'])): ?>
<div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
    Gagal memuat rekap Drop Off: <?= htmlspecialchars((string) $rekap['error'], ENT_QUOTES, 'UTF-8') ?>
</div>
<?php endif; ?>

<!-- Metrik Ringkas Drop Off -->
<div class="metrics-row" style="margin-bottom: 14px;">
    <div class="metric-box blue">
        <div class="label">Total Load Drop Off</div>
        <div class="value"><?= (int) ($summary['total_load'] ?? 0) ?> load</div>
        <div class="sub"><?= (int) ($summary['total_kasir'] ?? 0) ?> grup kasir/shift</div>
    </div>
    <div class="metric-box orange">
        <div class="label">Total Order</div>
        <div class="value"><?= (int) ($summary['total_order'] ?? 0) ?> order</div>
        <div class="sub">Tanggal <?= htmlspecialchars($tanggalDdMm, ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <div class="metric-box amber">
        <div class="label">Omzet Drop Off</div>
        <div class="value" style="font-size: 17px;"><?= format_rupiah((int) ($summary['total_omzet'] ?? 0)) ?></div>
        <div class="sub">Termasuk lipat &amp; retail</div>
    </div>
</div>

<?php if ($groups === []): ?>
    <div class="card" style="text-align: center; padding: 36px 16px; color: var(--text-muted);">
        <strong style="font-size: 14px; color: var(--text-main); display: block;">Belum ada transaksi Drop Off pada tanggal <?= htmlspecialchars($dtCheck->format('d M Y'), ENT_QUOTES, 'UTF-8') ?></strong>
        <p style="font-size: 12px; margin-top: 4px;">Pilih tanggal lain di atas untuk melihat rekap hari sebelumnya.</p>
    </div>
<?php else: ?>
    <?php foreach ($groups as $g): ?>
    <div class="card" style="margin-bottom: 12px; padding: 14px 16px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; flex-wrap: wrap; margin-bottom: 10px; padding-bottom: 8px; border-bottom: 1px solid var(--border);">
            <div>
                <strong style="font-size: 15px; color: var(--text-main);"><?= htmlspecialchars((string) $g['nama_kasir'], ENT_QUOTES, 'UTF-8') ?></strong>
                <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px;">
                    <span class="badge badge-token" style="font-size: 10px;"><?= htmlspecialchars((string) $g['nama_shift'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span style="margin-left: 4px;"><?= htmlspecialchars((string) $g['jam_shift'], ENT_QUOTES, 'UTF-8') ?> WIB</span>
                </div>
            </div>
            <button type="button" class="btn btn-outline" style="width: auto; padding: 5px 12px; font-size: 11px;"
                    onclick='copyDropOffWa(<?= json_encode($tanggalDdMm) ?>, <?= json_encode($g, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
                Salin WA
            </button>
        </div>

        <div style="margin-bottom: 10px;">
            <?php foreach ($g['items'] ?? [] as $idx => $item):
                $loadCount = (int) ($item['jumlah_load'] ?? 1);
                $metode = strtolower((string) ($item['jenis_pembayaran'] ?? 'cash')) === 'qris' ? 'QRIS' : 'Cash';
            ?>
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; padding: 7px 0; border-bottom: 1px dashed #e2e8f0;">
                <div>
                    <div style="font-size: 13.5px; font-weight: 800; color: var(--text-main);">
                        <?= $idx + 1 ?>. <?= htmlspecialchars((string) $item['nama_pelanggan'], ENT_QUOTES, 'UTF-8') ?> &mdash; <?= $loadCount ?> load
                    </div>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">
                        <?= htmlspecialchars((string) $item['waktu'], ENT_QUOTES, 'UTF-8') ?> WIB
                        • <span style="font-weight: 700;"><?= $metode ?></span>
                        <?php if (!empty($item['ada_lipat'])): ?>
                            • <span style="color: var(--primary); font-weight: 700;">Lipat <?= htmlspecialchars(format_berat_id((float) ($item['berat_lipat'] ?? 0)), ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                        <?php if (!empty($item['additional_items'])): ?>
                            • <?= htmlspecialchars((string) $item['additional_items'], ENT_QUOTES, 'UTF-8') ?>
                        <?php endif; ?>
                    </div>
                </div>
                <strong style="font-size: 12.5px; color: var(--primary-dark); white-space: nowrap;">
                    <?= format_rupiah((int) ($item['total_bayar'] ?? 0)) ?>
                </strong>
            </div>
            <?php endforeach; ?>
        </div>

        <div style="display: flex; justify-content: space-between; align-items: center; background: #f8fafc; border-radius: 10px; padding: 8px 12px; font-size: 12.5px;">
            <span>Total Dicuci: <strong style="color: var(--primary-dark); font-size: 14px;"><?= (int) ($g['total_load'] ?? 0) ?> load</strong> (<?= (int) ($g['total_order'] ?? 0) ?> order)</span>
            <strong style="color: var(--text-main);"><?= format_rupiah((int) ($g['total_omzet'] ?? 0)) ?></strong>
        </div>
    </div>
    <?php endforeach; ?>

    <div class="card" style="padding: 14px 16px;">
        <div class="card-title" style="margin-bottom: 8px;">
            <span>Pratinjau Format Laporan WA</span>
            <button type="button" class="btn btn-outline" style="width: auto; padding: 4px 10px; font-size: 11px;"
                    onclick='copyDropOffWa(<?= json_encode($tanggalDdMm) ?>, <?= json_encode($groups, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
                Salin Teks
            </button>
        </div>
        <pre style="background: #f8fafc; border: 1px solid var(--border); border-radius: 10px; padding: 12px; font-size: 12px; line-height: 1.6; white-space: pre-wrap; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; color: var(--text-main);"><?= htmlspecialchars($waPreviewText, ENT_QUOTES, 'UTF-8') ?></pre>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
