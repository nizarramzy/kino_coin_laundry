<?php
require_once __DIR__ . '/../includes/data.php';
require_once __DIR__ . '/../backend/helpers/PhoneHelper.php';

check_auth_guard('kasir');

$member_error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verify_form_csrf()) {
        $member_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $postAction = (string) ($_POST['action'] ?? 'add_member');

        if ($postAction === 'edit_member') {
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
                    header('Location: pelanggan.php?toast=member_updated');
                    exit;
                }
            }
        } else {
            $nama = trim((string) ($_POST['nama'] ?? ''));
            $wa = preg_replace('/[\s()-]+/', '', trim((string) ($_POST['wa'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');

            if ($nama === '') {
                $member_error = 'Nama pelanggan wajib diisi.';
            } elseif ($wa === '') {
                $member_error = 'Nomor WhatsApp wajib diisi.';
            } elseif (!preg_match('/^\+?[0-9]{9,15}$/', $wa)) {
                $member_error = 'Nomor WhatsApp tidak valid (9-15 digit angka).';
            } elseif ($password !== '' && (strlen($password) < 8 || strlen($password) > 72)) {
                $member_error = 'Jika diisi, password pelanggan harus 8 sampai 72 karakter.';
            } else {
                $variants = password_reset_phone_variants($wa);
                $is_duplicate = false;
                foreach ($_SESSION['members'] as $m) {
                    if (in_array((string) ($m['wa'] ?? ''), $variants, true)) {
                        $is_duplicate = true;
                        break;
                    }
                }

                if ($is_duplicate) {
                    $member_error = 'Nomor WhatsApp ' . htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') . ' sudah terdaftar atas nama pelanggan lain.';
                } else {
                    $saved = db_save_member($nama, $wa, $password !== '' ? $password : null);
                    if ($saved === null) {
                        $member_error = $GLOBALS['kino_last_db_error'] ?? 'Gagal menyimpan pelanggan ke database.';
                    } else {
                        header('Location: pelanggan.php?toast=saved');
                        exit;
                    }
                }
            }
        }
    }
}

$page_title = 'Pelanggan Member - Kino Coin Laundry';
$app_role = 'kasir';
$active_tab = 'pelanggan';

require_once __DIR__ . '/../includes/header.php';

$search = trim((string) ($_GET['q'] ?? ''));
$members = $_SESSION['members'] ?? [];

if ($search !== '') {
    $members = array_filter($members, static function (array $m) use ($search): bool {
        return stripos((string) $m['nama'], $search) !== false
            || stripos((string) $m['wa'], $search) !== false
            || stripos((string) $m['kode_kartu'], $search) !== false;
    });
}
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
    <div>
        <h2 style="font-size: 16px; font-weight: 800;">Pelanggan Member</h2>
        <span style="font-size: 11px; color: var(--text-muted);"><?= count($members) ?> pelanggan terdaftar</span>
    </div>
    <button type="button" class="btn btn-primary" style="width: auto; padding: 7px 14px; font-size: 12px;" onclick="openModal('modalAddMember')">
        + Tambah
    </button>
</div>

<?php if ($member_error !== ''): ?>
    <div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:10px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
        <?= htmlspecialchars($member_error, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>

<form action="pelanggan.php" method="GET" style="margin-bottom: 14px;">
    <input type="search" name="q" class="form-control" placeholder="Cari nama / WA / kode..." value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
</form>

<?php if ($members === []): ?>
    <div class="card" style="text-align: center; padding: 30px; color: var(--text-muted); font-size: 13px;">
        Tidak ada data member yang cocok dengan pencarian "<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>".
    </div>
<?php else: ?>
    <?php foreach ($members as $m): ?>
    <div class="card" style="margin-bottom: 10px; padding: 14px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 6px;">
            <div>
                <strong style="font-size: 14px; color: var(--text-main);"><?= htmlspecialchars((string) $m['nama'], ENT_QUOTES, 'UTF-8') ?></strong>
                <span style="font-size: 11px; color: var(--primary); font-weight: 800; margin-left: 6px;"><?= htmlspecialchars((string) $m['kode_kartu'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <span class="badge <?= !empty($m['has_account']) ? 'badge-token' : 'badge-tunai' ?>">
                <?= !empty($m['has_account']) ? 'Akun Aktif' : 'Tanpa Akun Portal' ?>
            </span>
        </div>

        <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 10px;">
            WhatsApp: <?= htmlspecialchars((string) $m['wa'], ENT_QUOTES, 'UTF-8') ?> • <?= (int) $m['tx_count'] ?> kali transaksi
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap;">
            <button type="button" class="btn btn-outline" style="width: auto; padding: 5px 12px; font-size: 11px;"
                    onclick='openEditMemberModal(<?= json_encode($m, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
                Edit
            </button>
            <?php if (!empty($m['has_account'])): ?>
                <button type="button" class="btn btn-primary" style="width: auto; padding: 5px 12px; font-size: 11px;"
                        onclick="requestCustomerPasswordResetOtp(<?= (int) $m['id'] ?>, this)">
                    Kirim OTP WA
                </button>
            <?php endif; ?>
            <button type="button" class="btn btn-outline" style="width: auto; padding: 5px 12px; font-size: 11px;"
                    onclick='viewMemberCard(<?= json_encode($m, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
                <?= get_icon('qr', 14) ?> Kartu QR
            </button>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<!-- Modal M7: Kartu Member Digital -->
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

        <button type="button" class="btn btn-outline" onclick="closeModal('modalMemberCard')">
            Tutup
        </button>
    </div>
</div>

<?php require __DIR__ . '/../includes/password_reset_otp_modal.php'; ?>

<!-- Modal Tambah Member -->
<div class="sheet-overlay" id="modalAddMember">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Pelanggan Baru</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalAddMember')">&times;</button>
        </div>

        <form method="POST" action="pelanggan.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_member">
            <div class="form-group">
                <label class="form-label">Nama Lengkap *</label>
                <input type="text" name="nama" class="form-control" placeholder="Contoh: Dewi Lestari" required>
            </div>
            <div class="form-group">
                <label class="form-label">Nomor WhatsApp *</label>
                <input type="text" id="memberWaInput" name="wa" class="form-control" placeholder="Contoh: 08155556666" inputmode="numeric" pattern="[0-9]{9,15}" title="Nomor WhatsApp hanya boleh berisi 9-15 digit angka" aria-describedby="memberWaWarning" oninput="validateMemberWaInput(this)" required>
                <small id="memberWaWarning" role="alert" aria-live="polite" style="display:none; color:#dc2626; font-size:12px; margin-top:5px;">
                    Nomor WhatsApp hanya boleh berisi angka.
                </small>
            </div>
            <div class="form-group">
                <label class="form-label">Password Portal Pelanggan (opsional)</label>
                <input type="password" name="password" class="form-control" placeholder="Kosongkan jika pelanggan daftar mandiri nanti" minlength="8" maxlength="72">
                <span style="font-size: 11px; color: var(--text-muted);">Kartu QR otomatis dibuat. Jika dikosongkan, pelanggan bisa mengaktifkan akun sendiri di menu Daftar.</span>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 18px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalAddMember')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Member -->
<div class="sheet-overlay" id="modalEditMember">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Edit Data Pelanggan</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalEditMember')">&times;</button>
        </div>

        <form method="POST" action="pelanggan.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit_member">
            <input type="hidden" id="editMemberId" name="id_pelanggan" value="">
            <div class="form-group">
                <label class="form-label">Nama Lengkap *</label>
                <input type="text" id="editMemberNama" name="nama" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label">Nomor WhatsApp *</label>
                <input type="text" id="editMemberWa" name="wa" class="form-control" inputmode="numeric" pattern="[0-9]{9,15}" oninput="this.value = this.value.replace(/[^0-9]/g, '')" required>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 18px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalEditMember')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<script>
function validateMemberWaInput(input) {
    const hasNonDigits = /[^0-9]/.test(input.value);
    input.value = input.value.replace(/[^0-9]/g, '');
    document.getElementById('memberWaWarning').style.display = hasNonDigits ? 'block' : 'none';
}

function openEditMemberModal(m) {
    document.getElementById('editMemberId').value = m.id;
    document.getElementById('editMemberNama').value = m.nama || '';
    document.getElementById('editMemberWa').value = m.wa || '';
    openModal('modalEditMember');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
