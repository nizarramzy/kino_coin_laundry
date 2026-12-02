<?php
require_once __DIR__ . '/../includes/data.php';

check_auth_guard('pemilik');

$member_error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'edit_member') {
    if (!verify_form_csrf()) {
        $member_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $memberId = (int) ($_POST['id_pelanggan'] ?? 0);
        $nama = trim((string) ($_POST['nama'] ?? ''));
        $wa = preg_replace('/[\s()-]+/', '', trim((string) ($_POST['wa'] ?? '')));

        if ($memberId <= 0 || $nama === '') {
            $member_error = 'Nama pelanggan wajib diisi.';
        } elseif (!preg_match('/^\+?[0-9]{9,15}$/', $wa)) {
            $member_error = 'Nomor WhatsApp tidak valid (9-15 digit angka).';
        } else {
            $resp = api_call('pelanggan', 'update', 'POST', [], [
                'id_pelanggan' => $memberId,
                'nama_pelanggan' => $nama,
                'no_hp' => $wa,
            ]);
            if (!api_ok($resp)) {
                $member_error = api_error_message($resp);
            } else {
                sync_live_database();
                header('Location: pelanggan.php?toast=saved');
                exit;
            }
        }
    }
}

$page_title = 'Pelanggan - Kino Coin Laundry';
$app_role = 'pemilik';
$active_tab = 'pelanggan';

require_once __DIR__ . '/../includes/header.php';

$search = trim((string) ($_GET['q'] ?? ''));
$members = $_SESSION['members'] ?? [];
if ($search !== '') {
    $members = array_filter($members, static function (array $member) use ($search): bool {
        return stripos((string) $member['nama'], $search) !== false
            || stripos((string) $member['wa'], $search) !== false
            || stripos((string) $member['kode_kartu'], $search) !== false;
    });
}
?>

<div style="margin-bottom:14px;">
    <h2 style="font-size:16px; font-weight:800;">Daftar Pelanggan</h2>
    <span style="font-size:11px; color:var(--text-muted);"><?= count($members) ?> pelanggan</span>
</div>

<?php if ($member_error !== ''): ?>
<div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
    <?= htmlspecialchars($member_error, ENT_QUOTES, 'UTF-8') ?>
</div>
<?php endif; ?>

<form action="pelanggan.php" method="GET" style="margin-bottom:14px;">
    <input type="search" name="q" class="form-control" placeholder="Cari nama, WhatsApp, atau kode kartu"
           value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
</form>

<?php if ($members === []): ?>
    <div class="card" style="text-align:center; padding:30px; color:var(--text-muted); font-size:13px;">
        Tidak ada pelanggan yang cocok dengan pencarian.
    </div>
<?php else: ?>
    <?php foreach ($members as $member): ?>
        <div class="card" style="margin-bottom:10px; padding:14px;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:8px;">
                <div>
                    <strong style="font-size:14px; color:var(--text-main);">
                        <?= htmlspecialchars((string) $member['nama'], ENT_QUOTES, 'UTF-8') ?>
                    </strong>
                    <span style="font-size: 11px; color: var(--primary); font-weight: 800; margin-left: 6px;">
                        <?= htmlspecialchars((string) $member['kode_kartu'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <div style="font-size:11px; color:var(--text-muted); margin-top:4px;">
                        <?= htmlspecialchars((string) $member['wa'], ENT_QUOTES, 'UTF-8') ?> • <?= (int) ($member['tx_count'] ?? 0) ?> transaksi
                    </div>
                </div>
                <span class="badge <?= !empty($member['has_account']) ? 'badge-token' : 'badge-tunai' ?>">
                    <?= !empty($member['has_account']) ? 'Akun Aktif' : 'Tanpa Akun' ?>
                </span>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:8px; flex-wrap:wrap;">
                <button type="button" class="btn btn-outline" style="width:auto; padding:6px 12px; font-size:11px;"
                        onclick='openEditOwnerMember(<?= json_encode($member, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
                    Edit
                </button>
                <button type="button" class="btn btn-outline" style="width:auto; padding:6px 12px; font-size:11px;"
                        onclick='viewMemberCard(<?= json_encode($member, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
                    <?= get_icon('qr', 14) ?> Kartu QR
                </button>
                <?php if (!empty($member['has_account'])): ?>
                    <button type="button" class="btn btn-primary" style="width:auto; padding:6px 12px; font-size:11px;"
                            onclick="requestCustomerPasswordResetOtp(<?= (int) $member['id'] ?>, this)">
                        Kirim OTP WA
                    </button>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<!-- Modal Kartu Member -->
<div class="sheet-overlay" id="modalMemberCard">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Kartu Pelanggan</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalMemberCard')">&times;</button>
        </div>
        <div class="member-card-blue">
            <div class="store-name">KINO COIN LAUNDRY</div>
            <div class="cust-name" id="cardMemberName">Pelanggan</div>
            <div class="qr-box-white" id="modalMemberQrContainer" style="display:inline-flex; align-items:center; justify-content:center; min-width:130px; min-height:130px;"></div>
            <div class="cust-id" id="cardMemberId">KC-P-0001</div>
            <div class="tip">Tunjukkan kepada kasir saat bertransaksi</div>
        </div>
        <button type="button" class="btn btn-outline" onclick="closeModal('modalMemberCard')">Tutup</button>
    </div>
</div>

<!-- Modal Edit Pelanggan -->
<div class="sheet-overlay" id="modalEditOwnerMember">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Edit Data Pelanggan</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalEditOwnerMember')">&times;</button>
        </div>
        <form action="pelanggan.php" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit_member">
            <input type="hidden" id="ownerEditMemberId" name="id_pelanggan" value="">
            <div class="form-group">
                <label class="form-label">Nama Lengkap *</label>
                <input type="text" id="ownerEditMemberNama" name="nama" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label">Nomor WhatsApp *</label>
                <input type="text" id="ownerEditMemberWa" name="wa" class="form-control" inputmode="numeric" pattern="[0-9]{9,15}" oninput="this.value = this.value.replace(/[^0-9]/g, '')" required>
            </div>
            <div style="display:flex; gap:10px; margin-top:16px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalEditOwnerMember')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditOwnerMember(m) {
    document.getElementById('ownerEditMemberId').value = m.id;
    document.getElementById('ownerEditMemberNama').value = m.nama || '';
    document.getElementById('ownerEditMemberWa').value = m.wa || '';
    openModal('modalEditOwnerMember');
}
</script>

<?php require __DIR__ . '/../includes/password_reset_otp_modal.php'; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
