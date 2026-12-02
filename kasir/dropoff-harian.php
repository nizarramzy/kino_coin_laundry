<?php
$page_title = 'Rekap Drop Off Hari Ini - Kino Coin Laundry';
$app_role = 'kasir';
$active_tab = 'dropoff';

require_once __DIR__ . '/../includes/header.php';

$scope = ($_GET['scope'] ?? 'shift') === 'hari' ? 'hari' : 'shift';
$tanggal = date('Y-m-d');
$rekap = db_rekap_dropoff_harian($tanggal, '', $scope);
$groups = $rekap['groups'] ?? [];
$summary = $rekap['summary'] ?? ['total_kasir' => 0, 'total_order' => 0, 'total_load' => 0];
$tanggalDdMm = (string) ($rekap['tanggal_dd_mm'] ?? date('d/m'));
$activeMeta = $rekap['active_shift'] ?? null;

$waLines = ['data drop off ' . $tanggalDdMm];
foreach ($groups as $gIdx => $g) {
    if ($gIdx > 0) {
        $waLines[] = '';
    }
    $waLines[] = (string) ($g['nama_kasir'] ?? $user_name);
    foreach ($g['items'] ?? [] as $itemIdx => $item) {
        $waLines[] = ($itemIdx + 1) . '. ' . (string) ($item['nama_pelanggan'] ?? '-') . ' ' . (int) ($item['jumlah_load'] ?? 0);
    }
}
if ($groups === []) {
    $waLines[] = $user_name;
}
$waPreviewText = implode("\n", $waLines);
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; gap: 8px; flex-wrap: wrap;">
    <div>
        <h2 style="font-size: 16px; font-weight: 800;">Rekap Drop Off Hari Ini</h2>
        <span style="font-size: 11px; color: var(--text-muted);">
            Kasir: <strong><?= htmlspecialchars((string) $user_name, ENT_QUOTES, 'UTF-8') ?></strong>
            <?= $activeMeta ? ' • ' . htmlspecialchars((string) $activeMeta['nama_shift'], ENT_QUOTES, 'UTF-8') : '' ?>
            • <?= htmlspecialchars(date('d M Y'), ENT_QUOTES, 'UTF-8') ?>
        </span>
    </div>
    <button type="button" class="btn btn-primary" style="width: auto; padding: 7px 14px; font-size: 12px;"
            onclick='copyDropOffWa(<?= json_encode($tanggalDdMm) ?>, <?= json_encode($groups, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
        Salin Teks WA
    </button>
</div>

<div style="display: flex; background: #e2e8f0; border-radius: var(--radius-md); padding: 4px; margin-bottom: 12px;">
    <a href="dropoff-harian.php?scope=shift" style="flex: 1; text-align: center; padding: 8px; font-size: 12.5px; font-weight: 800; text-decoration: none; border-radius: 8px; <?= $scope === 'shift' ? 'background: white; color: #1e3a8a; box-shadow: 0 2px 6px rgba(0,0,0,0.06);' : 'color: #64748b;' ?>">
        Shift Berjalan
    </a>
    <a href="dropoff-harian.php?scope=hari" style="flex: 1; text-align: center; padding: 8px; font-size: 12.5px; font-weight: 800; text-decoration: none; border-radius: 8px; <?= $scope === 'hari' ? 'background: white; color: #1e3a8a; box-shadow: 0 2px 6px rgba(0,0,0,0.06);' : 'color: #64748b;' ?>">
        Semua Shift Hari Ini
    </a>
</div>

<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 14px;">
    <div class="metric-box blue">
        <div class="label">Total Load Saya</div>
        <div class="value"><?= (int) ($summary['total_load'] ?? 0) ?> load</div>
        <div class="sub"><?= htmlspecialchars($tanggalDdMm, ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <div class="metric-box orange">
        <div class="label">Jumlah Pelanggan</div>
        <div class="value"><?= (int) ($summary['total_order'] ?? 0) ?> order</div>
        <div class="sub">Drop Off</div>
    </div>
</div>

<?php if (!empty($rekap['error'])): ?>
<div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
    Gagal memuat daftar Drop Off: <?= htmlspecialchars((string) $rekap['error'], ENT_QUOTES, 'UTF-8') ?>
</div>
<?php endif; ?>

<?php if ($groups === []): ?>
    <div class="card" style="text-align: center; padding: 34px 16px; color: var(--text-muted);">
        <strong style="font-size: 14px; color: var(--text-main); display: block;">Belum ada order Drop Off</strong>
        <p style="font-size: 12px; margin-top: 4px;">Order Drop Off yang Anda catat pada shift ini akan otomatis muncul di sini.</p>
        <a href="transaksi-baru.php" class="btn btn-primary" style="width: auto; margin-top: 12px; padding: 8px 16px; font-size: 12px;">+ Catat Transaksi Drop Off</a>
    </div>
<?php else: ?>
    <?php foreach ($groups as $g): ?>
    <div class="card" style="margin-bottom: 12px; padding: 14px 16px;">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 10px; padding-bottom: 8px; border-bottom: 1px solid var(--border);">
            <div>
                <strong style="font-size: 14px; color: var(--text-main);"><?= htmlspecialchars((string) $g['nama_kasir'], ENT_QUOTES, 'UTF-8') ?></strong>
                <span class="badge badge-token" style="margin-left: 6px; font-size: 10px;"><?= htmlspecialchars((string) $g['nama_shift'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <span style="font-size: 12px; font-weight: 800; color: var(--primary-dark);">
                Total: <?= (int) ($g['total_load'] ?? 0) ?> load
            </span>
        </div>

        <?php foreach ($g['items'] ?? [] as $idx => $item):
            $loadCount = (int) ($item['jumlah_load'] ?? 1);
        ?>
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 7px 0; border-bottom: 1px dashed #e2e8f0;">
            <div>
                <div style="font-size: 13.5px; font-weight: 800; color: var(--text-main);">
                    <?= $idx + 1 ?>. <?= htmlspecialchars((string) $item['nama_pelanggan'], ENT_QUOTES, 'UTF-8') ?>
                </div>
                <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">
                    <?= htmlspecialchars((string) $item['waktu'], ENT_QUOTES, 'UTF-8') ?> WIB
                    <?php if (!empty($item['ada_lipat'])): ?>
                        • Lipat <?= htmlspecialchars(format_berat_id((float) ($item['berat_lipat'] ?? 0)), ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                    <?php if (!empty($item['additional_items'])): ?>
                        • <?= htmlspecialchars((string) $item['additional_items'], ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                </div>
            </div>
            <span class="badge badge-token" style="font-size: 12px; font-weight: 800;">
                <?= $loadCount ?> load
            </span>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>

    <div class="card" style="padding: 14px 16px;">
        <div class="card-title" style="margin-bottom: 8px;">
            <span>Format Laporan WA</span>
            <button type="button" class="btn btn-primary" style="width: auto; padding: 5px 12px; font-size: 11px;"
                    onclick='copyDropOffWa(<?= json_encode($tanggalDdMm) ?>, <?= json_encode($groups, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
                Salin Teks WA
            </button>
        </div>
        <pre style="background: #f8fafc; border: 1px solid var(--border); border-radius: 10px; padding: 12px; font-size: 12px; line-height: 1.6; white-space: pre-wrap; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; color: var(--text-main);"><?= htmlspecialchars($waPreviewText, ENT_QUOTES, 'UTF-8') ?></pre>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
