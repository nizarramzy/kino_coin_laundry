<?php
// Halaman Manajemen Pengguna untuk pemilik menambah, mengubah, atau menonaktifkan akun kasir dan pemilik.
// Memuat includes/data.php lalu memanggil check_auth_guard('pemilik') paling awal sebelum output HTML
// agar pemrosesan form POST serta redirect header('Location: ...') dapat berjalan tanpa error.
require_once __DIR__ . '/../includes/data.php';
check_auth_guard('pemilik');

// Penangan seluruh aksi POST CRUD akun (add_user, edit_user, deactivate_user) sebelum render HTML.
// Setiap aksi memanggil PenggunaController.php lewat api_call('pengguna', ...), menyegarkan cache
// $_SESSION['users'] via sync_live_database(), lalu redirect kembali ke users.php dengan pesan toast.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    $user_error = '';
    // Aksi tambah pengguna baru: memvalidasi input wajib, minimal 8 karakter password, dan keunikan
    // username di $_SESSION['users'], lalu mengirim ke PenggunaController.php ('create') sebelum redirect.
    if ($action === 'add_user') {
        $nama = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $role = trim($_POST['role'] ?? 'Kasir');
        $pass = (string) ($_POST['password'] ?? '');

        if (empty($nama) || empty($username)) {
            $user_error = 'Nama staf dan username wajib diisi.';
        } elseif (strlen($pass) < 8) {
            $user_error = 'Password minimal 8 karakter.';
        } else {
            // Periksa $_SESSION['users'] tanpa membedakan huruf besar-kecil agar tidak ada username ganda
            $is_duplicate = false;
            foreach ($_SESSION['users'] as $u) {
                if (strcasecmp($u['username'], $username) === 0) {
                    $is_duplicate = true;
                    break;
                }
            }
            if ($is_duplicate) {
                $user_error = 'Username ' . htmlspecialchars($username) . ' sudah digunakan oleh staf lain.';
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
    // Aksi ubah profil pengguna: memperbarui nama lewat PenggunaController.php ('update') sambil menjaga
    // username dan role asli; jika kolom password baru diisi, juga memanggil endpoint 'password' sebelum
    // menyegarkan sesi lewat sync_live_database() dan redirect dengan ?toast=saved.
    } elseif ($action === 'edit_user') {
        $user_id = intval($_POST['user_id'] ?? 0);
        $nama = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        
        if ($user_id <= 0 || $nama === '') {
            $user_error = 'Nama staf tidak boleh kosong.';
        } else {
            $target = null;
            foreach ($_SESSION['users'] ?? [] as $u) {
                if ((int) ($u['id'] ?? 0) === $user_id) { $target = $u; break; }
            }

            $resp = api_call('pengguna', 'update', 'POST', [], [
                'id_pengguna' => $user_id,
                'nama' => $nama,
                'username' => (string) ($target['username'] ?? ''),
                'role' => strtolower((string) ($target['role'] ?? 'kasir')) === 'pemilik' ? 'pemilik' : 'kasir',
            ]);

            $new_pass = (string) ($_POST['password'] ?? '');
            if (api_ok($resp) && $new_pass !== '') {
                if (strlen($new_pass) < 8) {
                    $user_error = 'Password minimal 8 karakter.';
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

            if ($user_error !== '') {
                // Jangan redirect bila ada error validasi/password supaya pesan error tampil di form modal
            } elseif (!api_ok($resp)) {
                $user_error = api_error_message($resp);
            } else {
                sync_live_database();
                header('Location: users.php?toast=saved');
                exit;
            }
        }
    } elseif ($action === 'deactivate_user') {
        $user_id = intval($_POST['user_id'] ?? 0);
        // Penjagaan role: pastikan akun yang akan dinonaktifkan bukan 'pemilik' sebelum mengirim
        // permintaan hapus/nonaktif ke PenggunaController.php ('delete') dan menyegarkan sesi.
        $target_role = '';
        foreach ($_SESSION['users'] ?? [] as $u) {
            if ((int) ($u['id'] ?? 0) === $user_id) { $target_role = strtolower($u['role'] ?? ''); break; }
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

// Mengatur metadata halaman tab 'user' dan memuat includes/header.php untuk menampilkan header pemilik
// serta menjalankan sync_live_database() agar $_SESSION['users'] terisi daftar akun terbaru.
$page_title = 'Manajemen Pengguna - Kino Coin Laundry';
$app_role = 'pemilik';
$active_tab = 'user';

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Kotak peringatan error apabila validasi input atau panggilan API ke PenggunaController.php gagal -->
<?php if (!empty($user_error)): ?>
    <div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:16px;">
        <?= htmlspecialchars($user_error) ?>
    </div>
<?php endif; ?>
<!-- Header halaman Manajemen Pengguna: menampilkan total akun di $_SESSION['users'] dan tombol
     + Tambah yang memanggil openModal('modalAddUser') di assets/js/app.js -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
    <div>
        <h2 style="font-size: 16px; font-weight: 800;">Manajemen Pengguna</h2>
        <span style="font-size: 11px; color: var(--text-muted);"><?= count($_SESSION['users']) ?> staf &amp; akun terdaftar</span>
    </div>
    <button type="button" class="btn btn-primary" style="width: auto; padding: 6px 14px; font-size: 12px;" onclick="openModal('modalAddUser')">
        + Tambah
    </button>
</div>

<!-- Daftar kartu staf dan pemilik dari $_SESSION['users'] (hasil sinkronisasi PenggunaController.php).
     Setiap kartu memiliki tombol Edit yang memanggil fungsi JS editUser(), serta form POST
     deactivate_user ke users.php khusus akun non-pemilik agar pemilik utama tidak terhapus. -->
<?php foreach ($_SESSION['users'] as $u): 
    $is_owner = ($u['role'] === 'Pemilik');
?>
<div class="card" style="margin-bottom: 10px; padding: 14px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 4px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <div class="header-avatar <?= $is_owner ? 'blue-avatar' : '' ?>" style="width: 34px; height: 34px; font-size: 14px;">
                <?= substr($u['nama'], 0, 1) ?>
            </div>
            <div>
                <strong style="font-size: 14px; color: var(--text-main);"><?= htmlspecialchars($u['nama']) ?></strong>
                <div style="font-size: 11px; color: var(--text-muted);"><?= htmlspecialchars($u['email']) ?></div>
            </div>
        </div>
        <span class="badge <?= $is_owner ? 'badge-token' : 'badge-tunai' ?>">
            <?= $is_owner ? 'Pemilik' : 'Kasir' ?>
        </span>
    </div>

    <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 10px; border-top: 1px dashed var(--border); padding-top: 8px;">
        <button type="button" class="btn btn-outline" style="width: auto; padding: 4px 12px; font-size: 11px;" onclick="editUser(<?= htmlspecialchars(json_encode($u)) ?>)">
            Edit
        </button>
        <?php if (!$is_owner): ?>
            <form action="users.php" method="POST" style="margin: 0;" onsubmit="return confirm('Nonaktifkan staf <?= htmlspecialchars($u['nama']) ?>?')">
                <input type="hidden" name="action" value="deactivate_user">
                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                <button type="submit" class="btn btn-outline" style="width: auto; padding: 4px 10px; font-size: 11px; color: #dc2626;" title="Nonaktifkan">
                    &times;
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>

<!-- Modal Tambah Pengguna (#modalAddUser) yang dikontrol openModal() dan closeModal() di assets/js/app.js.
     Mengirim POST action=add_user ke users.php untuk membuat akun baru lewat PenggunaController.php,
     dan mempertahankan isian nama/username/email jika terjadi error validasi. -->
<div class="sheet-overlay" id="modalAddUser">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Tambah Staf / Pengguna</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalAddUser')">&times;</button>
        </div>
        <form action="users.php" method="POST">
            <input type="hidden" name="action" value="add_user">
            <div class="form-group">
                <label class="form-label">Nama Lengkap *</label>
                <input type="text" name="nama" class="form-control" placeholder="Contoh: Rian Pratama" value="<?= htmlspecialchars((($_POST['action'] ?? '') === 'add_user') ? (string) ($_POST['nama'] ?? '') : '') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Username *</label>
                <input type="text" name="username" class="form-control" placeholder="Contoh: rian" value="<?= htmlspecialchars(($_POST['action'] ?? '') === 'add_user' ? (string) ($_POST['username'] ?? '') : '') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Password *</label>
                <input type="password" name="password" class="form-control" placeholder="Minimal 8 karakter" minlength="8" required>
                <span style="font-size: 11px; color: var(--text-muted);">Dipakai staf untuk login di portal Kasir / Pemilik.</span>
            </div>
            <div class="form-group">
                <label class="form-label">Email</label>
                <input type="email" name="email" class="form-control" placeholder="Contoh: rian@kino.com" value="<?= htmlspecialchars(($_POST['action'] ?? '') === 'add_user' ? (string) ($_POST['email'] ?? '') : '') ?>">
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

<!-- Modal Edit Pengguna (#modalEditUser) yang nilainya diisi otomatis oleh fungsi JS editUser().
     Form mengirimkan POST action=edit_user ke users.php untuk memperbarui nama (dan password baru
     bila kolomnya diisi) melalui PenggunaController.php. -->
<div class="sheet-overlay" id="modalEditUser">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Edit Pengguna</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalEditUser')">&times;</button>
        </div>
        <form action="users.php" method="POST">
            <input type="hidden" name="action" value="edit_user">
            <input type="hidden" id="editUserId" name="user_id" value="<?= htmlspecialchars((($_POST['action'] ?? '') === 'edit_user') ? (string) ($_POST['user_id'] ?? '') : '') ?>">
            <div class="form-group">
                <label class="form-label">Nama Lengkap</label>
                <input type="text" id="editUserNama" name="nama" class="form-control" value="<?= htmlspecialchars((($_POST['action'] ?? '') === 'edit_user') ? (string) ($_POST['nama'] ?? '') : '') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Email</label>
                <input type="email" id="editUserEmail" name="email" class="form-control">
            </div>
            <div class="form-group">
                <label class="form-label">Password Baru</label>
                <input type="password" name="password" class="form-control" placeholder="Kosongkan jika tidak diubah" minlength="8">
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
// Menyalin data objek pengguna (id, nama, email) ke dalam input modal #modalEditUser lalu
// memanggil openModal('modalEditUser') di assets/js/app.js untuk menampilkan form editnya.
function editUser(u) {
    document.getElementById('editUserId').value = u.id;
    document.getElementById('editUserNama').value = u.nama;
    document.getElementById('editUserEmail').value = u.email || '';
    openModal('modalEditUser');
}
</script>

<!-- Skrip pemulihan UI: jika submit POST tambah/edit menghasilkan $user_error, modal terkait
     otomatis dibuka kembali lewat openModal() di assets/js/app.js saat halaman selesai dimuat -->
<?php if (!empty($user_error)): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var target = '<?= (($_POST['action'] ?? '') === 'edit_user') ? 'modalEditUser' : 'modalAddUser' ?>';
    if (typeof openModal === 'function') { openModal(target); }
});
</script>
<?php endif; ?>

<!-- Memuat includes/footer.php untuk navigasi bawah pemilik, modal konfirmasi keluar, dan assets/js/app.js -->
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
