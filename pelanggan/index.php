<?php
$page_title = 'Beranda Pelanggan - Kino Coin Laundry';
$app_role = 'pelanggan';
$active_tab = 'riwayat';

require_once __DIR__ . '/../includes/header.php';

$filter = (string) ($_GET['filter'] ?? 'Semua');
$customerId = (int) ($_SESSION['customer_id'] ?? 0);
$profile = $_SESSION['customer_profile'] ?? [];

$kodeKartu = (string) ($profile['kode_kartu'] ?? ('KC-P-' . str_pad((string) max(1, $customerId), 4, '0', STR_PAD_LEFT)));
$namaPelanggan = (string) ($profile['nama_pelanggan'] ?? $_SESSION['username'] ?? 'Pelanggan');
$activeQueue = $_SESSION['customer_queue'] ?? [];
$customer_txs = $_SESSION['transactions'] ?? [];

if ($filter === '7 Hari') {
    $seven_days_ago = date('Y-m-d', strtotime('-6 days'));
    $customer_txs = array_values(array_filter($customer_txs, static function (array $t) use ($seven_days_ago): bool {
        $fdate = (string) ($t['filter_date'] ?? date('Y-m-d'));
        return $fdate >= $seven_days_ago;
    }));
}

$total_tx_count = count($customer_txs);
$total_wash_count = 0;
$total_dry_count = 0;
foreach ($customer_txs as $t) {
    $total_wash_count += (int) ($t['koin_cuci'] ?? 0);
    $total_dry_count += (int) ($t['koin_kering'] ?? 0);
}

$disp_tx = $total_tx_count . 'x';
$disp_wash = $total_wash_count . ' pcs';
$disp_dry = $total_dry_count . ' pcs';
?>

<script>
    window.__CURRENT_MEMBER_CODE = <?= json_encode($kodeKartu, JSON_UNESCAPED_UNICODE) ?>;
    window.__CURRENT_MEMBER_NAME = <?= json_encode($namaPelanggan, JSON_UNESCAPED_UNICODE) ?>;
</script>

<!-- Banner Kartu Member Saya -->
<div style="background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%); border-radius: var(--radius-md); padding: 16px; color: #ffffff; display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; box-shadow: 0 4px 14px rgba(30, 58, 138, 0.25);">
    <div>
        <span style="font-size: 11px; font-weight: 700; opacity: 0.85;">ID MEMBER: <?= htmlspecialchars($kodeKartu, ENT_QUOTES, 'UTF-8') ?></span>
        <h3 style="font-size: 16px; font-weight: 900; margin-top: 2px;">Kartu Member Saya</h3>
        <p style="font-size: 11px; opacity: 0.85; margin-top: 2px;">Tunjukkan QR ke kasir saat memesan koin</p>
    </div>
    <button type="button" class="btn" style="width: auto; background: #f59e0b; color: #1e3a8a; padding: 8px 14px; font-size: 12px; font-weight: 800; border-radius: 10px;" onclick="handleOpenCustomerQR()">
        Lihat QR →
    </button>
</div>

<!-- Metrik Pribadi Pelanggan -->
<div class="metrics-row" style="margin-bottom: 14px;">
    <div class="metric-box blue">
        <div class="label">Total Transaksi</div>
        <div class="value"><?= $disp_tx ?></div>
        <div class="sub"><?= $filter === '7 Hari' ? '7 hari terakhir' : 'Semua riwayat' ?></div>
    </div>
    <div class="metric-box orange">
        <div class="label">Coin Cuci</div>
        <div class="value"><?= $disp_wash ?></div>
        <div class="sub">Telah digunakan</div>
    </div>
    <div class="metric-box amber">
        <div class="label">Coin Kering</div>
        <div class="value"><?= $disp_dry ?></div>
        <div class="sub">Telah digunakan</div>
    </div>
</div>

<?php if (!empty($activeQueue)): ?>
<!-- Antrean Cucian Berjalan (PelangganSelfController) -->
<div class="card" style="margin-bottom: 14px; border-color: #bfdbfe; background: #f8fbff;">
    <div class="card-title">
        <span>Cucian Sedang Berjalan</span>
        <span class="badge badge-proses"><?= count($activeQueue) ?> aktif</span>
    </div>
    <?php foreach ($activeQueue as $q):
        $ws = work_status_meta((string) ($q['status_pengerjaan'] ?? 'antri'));
        $waktuQ = strtotime((string) ($q['tanggal_transaksi'] ?? 'now'));
    ?>
    <div style="background: #ffffff; border: 1px solid var(--border); border-radius: 10px; padding: 10px 12px; margin-bottom: 8px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
            <strong style="font-size:12.5px; color:var(--primary-dark);"><?= htmlspecialchars((string) ($q['no_invoice'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
            <span class="badge <?= $ws['class'] ?>"><?= htmlspecialchars($ws['label'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div style="font-size:12px; color:var(--text-main); font-weight:700;">
            <?= htmlspecialchars((string) ($q['layanan'] ?: 'Layanan Laundry'), ENT_QUOTES, 'UTF-8') ?>
            <?php if (!empty($q['kuantitas'])): ?>
                • <?= htmlspecialchars((string) $q['kuantitas'], ENT_QUOTES, 'UTF-8') ?>
            <?php elseif ((float) ($q['total_berat'] ?? 0) > 0): ?>
                • <?= rtrim(rtrim(number_format((float) $q['total_berat'], 1, ',', ''), '0'), ',') ?> kg
            <?php endif; ?>
        </div>
        <div style="font-size:11px; color:var(--text-muted); margin-top:2px;">
            <?= date('d M Y • H:i', $waktuQ) ?> WIB • <?= strtoupper((string) ($q['jenis_pembayaran'] ?? 'cash')) ?> • <?= format_rupiah((int) ($q['total_bayar'] ?? 0)) ?>
            <?php if ((int) ($q['total_koin'] ?? 0) > 0): ?>
                • <?= (int) $q['total_koin'] ?> koin
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Riwayat Cucian & Filter -->
<div class="card">
    <div class="card-title">
        <span>Riwayat Cucian: <?= htmlspecialchars($namaPelanggan, ENT_QUOTES, 'UTF-8') ?></span>
        <span style="font-size: 11px; color: var(--text-muted);">Real-time tracking</span>
    </div>

    <div class="filter-scroll" style="margin-bottom: 12px;">
        <a href="index.php?filter=Semua" class="chip chip-orange <?= $filter === 'Semua' ? 'active' : '' ?>">Semua</a>
        <a href="index.php?filter=7+Hari" class="chip chip-orange <?= $filter === '7 Hari' ? 'active' : '' ?>">7 Hari</a>
    </div>

    <?php if (empty($customer_txs)): ?>
        <div style="text-align: center; padding: 30px 10px; color: var(--text-muted); font-size: 13px;">
            <div style="margin-bottom: 8px;"><?= get_icon('master', 32, '#94a3b8') ?></div>
            <strong style="color: var(--text-main);">Belum ada transaksi pada periode ini.</strong>
            <p style="font-size: 11px; margin-top: 4px;">Pilih filter "Semua" atau tunjukkan QR member Anda ke kasir.</p>
        </div>
    <?php else: ?>
        <?php foreach ($customer_txs as $ctx):
            $ws = work_status_meta((string) ($ctx['status_pengerjaan'] ?? 'antri'));
            $hasCoins = !empty($ctx['koin_cuci']) || !empty($ctx['koin_kering']);
        ?>
        <div class="trx-item" onclick='showInvoiceDetail(<?= json_encode($ctx, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
            <div class="trx-top">
                <span class="trx-id"><?= htmlspecialchars((string) $ctx['id'], ENT_QUOTES, 'UTF-8') ?></span>
                <div style="display:flex; gap:6px; align-items:center;">
                    <span class="badge <?= $ws['class'] ?>"><?= htmlspecialchars($ws['label'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="badge badge-lunas"><?= htmlspecialchars((string) $ctx['status'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            </div>
            <div class="trx-name" style="font-size: 13px; margin: 2px 0;"><?= htmlspecialchars((string) $ctx['layanan'], ENT_QUOTES, 'UTF-8') ?></div>
            <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 6px;">
                <?= htmlspecialchars((string) $ctx['kuantitas'], ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars((string) ($ctx['metode'] ?? 'Cash'), ENT_QUOTES, 'UTF-8') ?>
                <?php if ($hasCoins): ?>
                    • <?= (int) $ctx['koin_cuci'] ?> Cuci / <?= (int) $ctx['koin_kering'] ?> Kering
                <?php endif; ?>
            </div>
            <div class="trx-bottom" style="padding-top: 6px;">
                <span style="font-size: 11px; color: var(--text-muted);"><?= htmlspecialchars((string) $ctx['tanggal'], ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars((string) $ctx['waktu'], ENT_QUOTES, 'UTF-8') ?></span>
                <strong style="font-size: 14px; color: var(--primary-dark);"><?= format_rupiah((int) $ctx['total_bayar']) ?></strong>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Modal Detail Transaksi Pelanggan -->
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
        <button type="button" class="btn btn-outline" style="margin-top: 18px;" onclick="closeModal('modalTrxDetail')">Tutup</button>
    </div>
</div>

<!-- Modal C2: Kartu Member Digital Pelanggan -->
<div class="sheet-overlay" id="modalCustomerQrCard">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Kartu Pelanggan</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalCustomerQrCard')">&times;</button>
        </div>

        <div class="member-card-blue">
            <div class="store-name">KINO COIN LAUNDRY</div>
            <div class="cust-name" id="custModalName"><?= htmlspecialchars($namaPelanggan, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="qr-box-white" id="customerQrContainer" style="display:inline-flex; align-items:center; justify-content:center; min-width:130px; min-height:130px;"></div>
            <div class="cust-id" id="custModalId"><?= htmlspecialchars($kodeKartu, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="tip">Tingkatkan kecerahan layar saat kasir memindai kode</div>
        </div>

        <button type="button" class="btn btn-outline" onclick="closeModal('modalCustomerQrCard')">
            Tutup
        </button>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
