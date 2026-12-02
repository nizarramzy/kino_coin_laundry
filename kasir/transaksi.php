<?php
require_once __DIR__ . '/../includes/data.php';
check_auth_guard('kasir');

$status_error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    if (!verify_form_csrf()) {
        $status_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $txId = (int) ($_POST['id_transaksi'] ?? 0);
        $newStatus = (string) ($_POST['status_pengerjaan'] ?? '');
        $resp = api_call('transaksi', 'status', 'POST', [], [
            'id_transaksi' => $txId,
            'status_pengerjaan' => $newStatus,
        ]);
        if (!api_ok($resp)) {
            $status_error = api_error_message($resp);
        } else {
            sync_live_database();
            $scope = (string) ($_POST['scope'] ?? 'shift');
            $filter = (string) ($_POST['filter'] ?? 'Semua');
            header('Location: transaksi.php?scope=' . urlencode($scope) . '&filter=' . urlencode($filter) . '&toast=status_updated');
            exit;
        }
    }
}

$page_title = 'Daftar Transaksi - Kino Coin Laundry';
$app_role = 'kasir';
$active_tab = 'transaksi';

require_once __DIR__ . '/../includes/header.php';

$scope = ($_GET['scope'] ?? 'shift') === 'antrian' ? 'antrian' : 'shift';
$filter = (string) ($_GET['filter'] ?? 'Semua');

if ($scope === 'antrian') {
    $queueRows = api_collect_all('transaksi', 'list', ['scope' => 'antrian', 'limit' => 100]);
    $tx_list = array_map(static fn(array $row): array => map_api_transaction_row($row), $queueRows);
} else {
    $tx_list = $_SESSION['transactions'] ?? [];
}

if ($filter === 'Self Service') {
    $tx_list = array_filter($tx_list, static fn(array $t): bool => ($t['kategori'] ?? '') === 'SELF_SERVICE' || ((int) ($t['koin_cuci'] ?? 0) + (int) ($t['koin_kering'] ?? 0)) > 0);
} elseif ($filter === 'Drop Off') {
    $tx_list = array_filter($tx_list, static fn(array $t): bool => ($t['kategori'] ?? '') !== 'SELF_SERVICE');
}

$workStatusOptions = [
    'antri'        => 'Antri',
    'proses'       => 'Diproses',
    'siap_diambil' => 'Siap Diambil',
    'selesai'      => 'Selesai',
    'diambil'      => 'Sudah Diambil',
];
?>

<?php if ($status_error !== ''): ?>
<div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
    <?= htmlspecialchars($status_error, ENT_QUOTES, 'UTF-8') ?>
</div>
<?php endif; ?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
    <div>
        <h2 style="font-size: 16px; font-weight: 800;"><?= $scope === 'antrian' ? 'Antrean Cucian Aktif' : 'Transaksi Shift Ini' ?></h2>
        <span style="font-size: 11px; color: var(--text-muted);"><?= count($tx_list) ?> transaksi ditemukan</span>
    </div>
    <a href="transaksi-baru.php" class="btn btn-primary" style="width: auto; padding: 7px 14px; font-size: 12px;">
        + Baru
    </a>
</div>

<div style="display: flex; background: #e2e8f0; border-radius: var(--radius-md); padding: 4px; margin-bottom: 12px;">
    <a href="transaksi.php?scope=shift&filter=<?= urlencode($filter) ?>" style="flex: 1; text-align: center; padding: 8px; font-size: 12.5px; font-weight: 800; text-decoration: none; border-radius: 8px; <?= $scope === 'shift' ? 'background: white; color: #1e3a8a; box-shadow: 0 2px 6px rgba(0,0,0,0.06);' : 'color: #64748b;' ?>">
        Shift Berjalan
    </a>
    <a href="transaksi.php?scope=antrian&filter=<?= urlencode($filter) ?>" style="flex: 1; text-align: center; padding: 8px; font-size: 12.5px; font-weight: 800; text-decoration: none; border-radius: 8px; <?= $scope === 'antrian' ? 'background: white; color: #1e3a8a; box-shadow: 0 2px 6px rgba(0,0,0,0.06);' : 'color: #64748b;' ?>">
        Antrean Cucian
    </a>
</div>

<?php if ($scope === 'shift' && db_active_shift((string) ($_SESSION['username'] ?? '')) === null): ?>
<div style="background:#eff6ff; border:1px solid #bfdbfe; color:#1e40af; padding:10px 12px; border-radius:10px; font-size:11px; font-weight:600; margin-bottom:12px;">
    Belum presensi. Tab Shift Berjalan hanya menampilkan transaksi shift aktif — mulai shift di Beranda untuk mencatat transaksi baru.
</div>
<?php endif; ?>

<div class="filter-scroll">
    <a href="transaksi.php?scope=<?= urlencode($scope) ?>&filter=Semua" class="chip <?= $filter === 'Semua' ? 'active' : '' ?>">Semua</a>
    <a href="transaksi.php?scope=<?= urlencode($scope) ?>&filter=Self+Service" class="chip <?= $filter === 'Self Service' ? 'active' : '' ?>">Pakai Koin</a>
    <a href="transaksi.php?scope=<?= urlencode($scope) ?>&filter=Drop+Off" class="chip <?= $filter === 'Drop Off' ? 'active' : '' ?>">Drop Off / Gabungan</a>
</div>

<?php if (empty($tx_list)): ?>
    <div class="card" style="text-align: center; padding: 30px; color: var(--text-muted); font-size: 13px;">
        Tidak ada transaksi pada tampilan ini.
    </div>
<?php else: ?>
    <?php foreach ($tx_list as $trx):
        $meta_coin = [];
        if (!empty($trx['koin_cuci'])) $meta_coin[] = $trx['koin_cuci'] . ' Coin Cuci';
        if (!empty($trx['koin_kering'])) $meta_coin[] = $trx['koin_kering'] . ' Coin Kering';
        $coin_desc = !empty($meta_coin) ? implode(' + ', $meta_coin) : ($trx['metode'] ?? 'Cash');
        $ws = work_status_meta((string) ($trx['status_pengerjaan'] ?? 'antri'));
    ?>
    <div class="trx-item" style="cursor: default;">
        <div class="trx-top" style="cursor: pointer;" onclick='showInvoiceDetail(<?= json_encode($trx, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
            <div>
                <span class="trx-id"><?= htmlspecialchars((string) $trx['id'], ENT_QUOTES, 'UTF-8') ?></span>
                <div class="trx-name"><?= htmlspecialchars((string) $trx['pelanggan'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div style="display:flex; gap:6px; align-items:center;">
                <span class="badge <?= $ws['class'] ?>"><?= htmlspecialchars($ws['label'], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="badge badge-lunas"><?= htmlspecialchars((string) $trx['status'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>
        <div class="trx-meta-line">
            <?= htmlspecialchars((string) $trx['layanan'], ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars((string) $trx['kuantitas'], ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars((string) ($trx['metode'] ?? 'Cash'), ENT_QUOTES, 'UTF-8') ?>
        </div>
        <div class="trx-bottom">
            <div>
                <div class="trx-price"><?= format_rupiah((int) $trx['total_bayar']) ?></div>
                <div style="font-size: 10px; color: var(--text-muted); margin-top: 2px;">
                    <?= htmlspecialchars((string) $trx['tanggal'], ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars((string) $trx['waktu'], ENT_QUOTES, 'UTF-8') ?> | <?= htmlspecialchars($coin_desc, ENT_QUOTES, 'UTF-8') ?>
                </div>
            </div>
            <button type="button" class="trx-details-btn" onclick='showInvoiceDetail(<?= json_encode($trx, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>Detail</button>
        </div>
        <?php if (!empty($trx['id_transaksi'])): ?>
        <form action="transaksi.php" method="POST" style="display:flex; gap:8px; align-items:center; margin-top:10px; padding-top:8px; border-top:1px dashed var(--border);">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_status">
            <input type="hidden" name="id_transaksi" value="<?= (int) $trx['id_transaksi'] ?>">
            <input type="hidden" name="scope" value="<?= htmlspecialchars($scope, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="filter" value="<?= htmlspecialchars($filter, ENT_QUOTES, 'UTF-8') ?>">
            <select name="status_pengerjaan" class="form-control" style="padding:6px 10px; font-size:12px; flex:1;" aria-label="Status pengerjaan">
                <?php foreach ($workStatusOptions as $val => $lbl): ?>
                    <option value="<?= $val ?>" <?= ($trx['status_pengerjaan'] ?? 'antri') === $val ? 'selected' : '' ?>>
                        Status: <?= $lbl ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-outline" style="width:auto; padding:6px 12px; font-size:11px;">Update</button>
        </form>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<a href="transaksi-baru.php" class="fab-btn" title="Transaksi Baru">+</a>

<!-- Modal M2 / M3: Detail Transaksi & Cetak Struk -->
<div class="sheet-overlay" id="modalTrxDetail">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <div>
                <span style="font-size: 11px; font-weight: 800; color: var(--primary);" id="detailInvoiceId">INV</span>
                <h3 class="sheet-title" id="detailCustomerName">Pelanggan</h3>
            </div>
            <button type="button" class="sheet-close" onclick="closeModal('modalTrxDetail')">&times;</button>
        </div>
        <div id="detailContentBody" style="font-size: 13px; line-height: 1.6;"></div>
        <div style="display: flex; gap: 10px; margin-top: 18px;" class="no-print">
            <button type="button" class="btn btn-outline" onclick="closeModal('modalTrxDetail')">Tutup</button>
            <button type="button" class="btn btn-primary" onclick="printReceiptModal()">Cetak Struk</button>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
