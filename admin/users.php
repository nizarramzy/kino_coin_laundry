<?php
require_once __DIR__ . '/../includes/data.php';
check_auth_guard('pemilik');

$user_error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action'])) {
    if (!verify_form_csrf()) {
        $user_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $action = (string) $_POST['action'];

        if ($action === 'add_user') {
            $nama = trim((string) ($_POST['nama'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $role = trim((string) ($_POST['role'] ?? 'Kasir'));
            $pass = (string) ($_POST['password'] ?? '');

            if ($nama === '' || $username === '') {
                $user_error = 'Nama staf dan username wajib diisi.';
            } elseif (strlen($pass) < 8 || strlen($pass) > 72) {
                $user_error = 'Password harus 8 sampai 72 karakter.';
            } else {
                $is_duplicate = false;
                foreach ($_SESSION['users'] as $u) {
                    if (strcasecmp((string) $u['username'], $username) === 0) {
                        $is_duplicate = true;
                        break;
                    }
                }
                if ($is_duplicate) {
                    $user_error = 'Username ' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . ' sudah digunakan oleh staf lain.';
                } else {
                    $resp = api_call('pengguna', 'create', 'POST', [], [
                        'nama' => $nama,
                        'username' => $username,
                        'role' => strtolower($role) === 'pemilik' ? 'pemilik' : 'kasir',
                        'password' => $pass,
                    ]);

                    if (!api_ok($resp)) {
                        $user_error = api_error_message($resp);
                    } else {
                        sync_live_database();
                        header('Location: users.php?toast=saved');
                        exit;
                    }
                }
            }
        } elseif ($action === 'edit_user') {
            $user_id = (int) ($_POST['user_id'] ?? 0);
            $nama = trim((string) ($_POST['nama'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));

            if ($user_id <= 0 || $nama === '' || $username === '') {
                $user_error = 'Nama staf dan username tidak boleh kosong.';
            } else {
                $target = null;
                foreach ($_SESSION['users'] ?? [] as $u) {
                    if ((int) ($u['id'] ?? 0) === $user_id) {
                        $target = $u;
                        break;
                    }
                }

                $resp = api_call('pengguna', 'update', 'POST', [], [
                    'id_pengguna' => $user_id,
                    'nama' => $nama,
                    'username' => $username,
                    'role' => strtolower((string) ($target['role'] ?? 'kasir')) === 'pemilik' ? 'pemilik' : 'kasir',
                ]);

                $new_pass = (string) ($_POST['password'] ?? '');
                if (api_ok($resp) && $new_pass !== '') {
                    if (strlen($new_pass) < 8 || strlen($new_pass) > 72) {
                        $user_error = 'Password baru harus 8 sampai 72 karakter.';
                    } else {
                        $passResp = api_call('pengguna', 'password', 'POST', [], [
                            'id_pengguna' => $user_id,
                            'password' => $new_pass,
                        ]);
                        if (!api_ok($passResp)) {
                            $user_error = api_error_message($passResp);
                        }
                    }
                }

                if ($user_error === '') {
                    if (!api_ok($resp)) {
                        $user_error = api_error_message($resp);
                    } else {
                        sync_live_database();
                        header('Location: users.php?toast=saved');
                        exit;
                    }
                }
            }
        } elseif ($action === 'deactivate_user') {
            $user_id = (int) ($_POST['user_id'] ?? 0);
            $target_role = '';
            foreach ($_SESSION['users'] ?? [] as $u) {
                if ((int) ($u['id'] ?? 0) === $user_id) {
                    $target_role = strtolower((string) ($u['role'] ?? ''));
                    break;
                }
            }

            if ($user_id <= 0 || $target_role === 'pemilik') {
                $user_error = 'Akun Pemilik tidak bisa dinonaktifkan.';
            } else {
                $resp = api_call('pengguna', 'delete', 'POST', [], ['id_pengguna' => $user_id]);
                if (!api_ok($resp)) {
                    $user_error = api_error_message($resp);
                } else {
                    sync_live_database();
                    header('Location: users.php?toast=deactivated');
                    exit;
                }
            }
        }
    }
}

$page_title = 'Manajemen Pengguna - Kino Coin Laundry';
$app_role = 'pemilik';
$active_tab = 'user';

require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($user_error !== ''): ?>
    <div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:16px;">
        <?= htmlspecialchars($user_error, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
    <div>
        <h2 style="font-size: 16px; font-weight: 800;">Manajemen Pengguna</h2>
        <span style="font-size: 11px; color: var(--text-muted);"><?= count($_SESSION['users']) ?> staf &amp; akun terdaftar</span>
    </div>
    <button type="button" class="btn btn-primary" style="width: auto; padding: 6px 14px; font-size: 12px;" onclick="openModal('modalAddUser')">
        + Tambah
    </button>
</div>

<?php foreach ($_SESSION['users'] as $u):
    $is_owner = ($u['role'] === 'Pemilik');
?>
<div class="card" style="margin-bottom: 10px; padding: 14px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 4px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <div class="header-avatar <?= $is_owner ? 'blue-avatar' : '' ?>" style="width: 34px; height: 34px; font-size: 14px;">
                <?= htmlspecialchars(strtoupper(substr((string) $u['nama'], 0, 1)), ENT_QUOTES, 'UTF-8') ?>
            </div>
            <div>
                <strong style="font-size: 14px; color: var(--text-main);"><?= htmlspecialchars((string) $u['nama'], ENT_QUOTES, 'UTF-8') ?></strong>
                <div style="font-size: 11px; color: var(--text-muted);">@<?= htmlspecialchars((string) $u['username'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
        <span class="badge <?= $is_owner ? 'badge-token' : 'badge-tunai' ?>">
            <?= $is_owner ? 'Pemilik' : 'Kasir' ?>
        </span>
    </div>

    <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 10px; border-top: 1px dashed var(--border); padding-top: 8px;">
        <button type="button" class="btn btn-outline" style="width: auto; padding: 4px 12px; font-size: 11px;"
                onclick='editUser(<?= json_encode($u, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
            Edit
        </button>
        <?php if (!$is_owner): ?>
            <form action="users.php" method="POST" style="margin: 0;" onsubmit="return confirm('Hapus akun staf <?= htmlspecialchars((string) $u['nama'], ENT_QUOTES, 'UTF-8') ?>?')">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="deactivate_user">
                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                <button type="submit" class="btn btn-outline" style="width: auto; padding: 4px 10px; font-size: 11px; color: #dc2626;" title="Hapus akun">
                    &times;
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>

<!-- Modal Tambah Pengguna -->
<div class="sheet-overlay" id="modalAddUser">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Tambah Staf / Pengguna</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalAddUser')">&times;</button>
        </div>
        <form action="users.php" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_user">
            <div class="form-group">
                <label class="form-label">Nama Lengkap *</label>
                <input type="text" name="nama" class="form-control" placeholder="Contoh: Rian Pratama" value="<?= htmlspecialchars((($_POST['action'] ?? '') === 'add_user') ? (string) ($_POST['nama'] ?? '') : '', ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Username *</label>
                <input type="text" name="username" class="form-control" placeholder="Contoh: rian" value="<?= htmlspecialchars(($_POST['action'] ?? '') === 'add_user' ? (string) ($_POST['username'] ?? '') : '', ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Password *</label>
                <input type="password" name="password" class="form-control" placeholder="8-72 karakter" minlength="8" maxlength="72" required>
                <span style="font-size: 11px; color: var(--text-muted);">Dipakai staf untuk login di portal Kasir / Pemilik.</span>
            </div>
            <div class="form-group">
                <label class="form-label">Role Akses *</label>
                <select name="role" class="form-control" required>
                    <option value="Kasir">Kasir</option>
                    <option value="Pemilik">Pemilik</option>
                </select>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 14px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalAddUser')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Pengguna -->
<div class="sheet-overlay" id="modalEditUser">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Edit Pengguna</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalEditUser')">&times;</button>
        </div>
        <form action="users.php" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit_user">
            <input type="hidden" id="editUserId" name="user_id" value="<?= htmlspecialchars((($_POST['action'] ?? '') === 'edit_user') ? (string) ($_POST['user_id'] ?? '') : '', ENT_QUOTES, 'UTF-8') ?>">
            <div class="form-group">
                <label class="form-label">Nama Lengkap *</label>
                <input type="text" id="editUserNama" name="nama" class="form-control" value="<?= htmlspecialchars((($_POST['action'] ?? '') === 'edit_user') ? (string) ($_POST['nama'] ?? '') : '', ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Username *</label>
                <input type="text" id="editUserUsername" name="username" class="form-control" value="<?= htmlspecialchars((($_POST['action'] ?? '') === 'edit_user') ? (string) ($_POST['username'] ?? '') : '', ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Password Baru</label>
                <input type="password" name="password" class="form-control" placeholder="Kosongkan jika tidak diubah" minlength="8" maxlength="72">
                <span style="font-size: 11px; color: var(--text-muted);">Isi hanya kalau ingin mengganti password staf ini.</span>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 14px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalEditUser')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
function editUser(u) {
    document.getElementById('editUserId').value = u.id;
    document.getElementById('editUserNama').value = u.nama || '';
    document.getElementById('editUserUsername').value = u.username || '';
    openModal('modalEditUser');
}
</script>

<?php if ($user_error !== ''): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var target = '<?= (($_POST['action'] ?? '') === 'edit_user') ? 'modalEditUser' : 'modalAddUser' ?>';
    if (typeof openModal === 'function') { openModal(target); }
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
