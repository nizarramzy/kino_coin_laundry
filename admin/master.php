<?php
// Halaman Master Data pemilik untuk melihat katalog layanan dan mengelola jadwal shift kerja kasir.
// Memuat includes/data.php lalu langsung memanggil check_auth_guard('pemilik') sebelum memproses POST
// agar redirect setelah simpan data tetap bersih tanpa terhalang output HTML dari includes/header.php.
require_once __DIR__ . '/../includes/data.php';
check_auth_guard('pemilik');

$shift_error = '';

// Menangani pengiriman form POST untuk menambah atau mengubah shift kerja beserta kasir bertugas.
// Perubahan data shift dikirim ke ShiftController.php via api_call(), sedangkan daftar kasir disimpan
// ke JadwalShiftController.php lewat db_save_shift_roster() sebelum menyegarkan sesi dan redirect.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action'])) {

    // Mengumpulkan ID kasir yang dicentang pada checkbox selected_staff[] (kosong berarti belum ada kasir ditugaskan)
    $selected_ids = isset($_POST['selected_staff']) && is_array($_POST['selected_staff'])
        ? array_values(array_filter(array_map('intval', $_POST['selected_staff'])))
        : [];

    // Memetakan ID terpilih menjadi daftar nama kasir dari $_SESSION['users'] untuk kebutuhan tampilan/log
    $selected_names = [];
    foreach (($_SESSION['users'] ?? []) as $u) {
        if (in_array((int) ($u['id'] ?? 0), $selected_ids, true)) {
            $selected_names[] = $u['nama'];
        }
    }

    // Blok tambah shift baru: menormalkan nama shift, mengecek duplikasi terhadap $_SESSION['shifts'],
    // lalu mengirim ke ShiftController.php (action 'create'), menyimpan roster lewat db_save_shift_roster(),
    // menyegarkan cache sesi dengan sync_live_database(), dan redirect ke master.php?tab=shift&toast=saved.
    if ($_POST['action'] === 'add_shift') {
        $nama = trim($_POST['nama_shift'] ?? '');
        $mulai = trim($_POST['mulai'] ?? '08:00');
        $selesai = trim($_POST['selesai'] ?? '14:00');

        $nama_bersih = preg_replace('/^Shift\s+/i', '', $nama);

        // Bandingkan nama shift tanpa awalan "Shift " dan tanpa membedakan huruf besar-kecil agar terhindar dari duplikat database
        $nama_bentrok = null;
        $normal_shift = static function ($v): string {
            return strtolower(trim(preg_replace('/^shift\s+/i', '', trim((string) $v))));
        };
        foreach (($_SESSION['shifts'] ?? []) as $s) {
            if ($normal_shift($s['nama'] ?? '') === $normal_shift($nama_bersih)) {
                $nama_bentrok = (string) ($s['nama'] ?? $nama_bersih);
                break;
            }
        }

        if ($nama !== '' && $nama_bentrok !== null) {
            $shift_error = 'Shift "' . $nama_bentrok . '" sudah ada. Pakai nama lain atau edit shift tersebut.';
        } elseif ($nama !== '') {
            $response = api_call('shift', 'create', 'POST', [], [
                'nama_shift' => preg_replace('/^Shift\s+/i', '', $nama),
                'jam_mulai' => $mulai,
                'jam_selesai' => $selesai,
            ]);

            if (!api_ok($response)) {
                $shift_error = api_error_message($response);
            } else {
                $new_id = (int) ($response['data']['data']['id_shift'] ?? 0);
                db_save_shift_roster($new_id, $selected_ids);
                sync_live_database();

                header('Location: master.php?tab=shift&toast=saved');
                exit;
            }
        }
    // Blok ubah shift yang sudah ada: mengirim nama dan jam baru ke ShiftController.php (action 'update'),
    // memperbarui jadwal kasir lewat db_save_shift_roster() di JadwalShiftController.php, lalu memanggil
    // sync_live_database() dan redirect ke master.php?tab=shift&toast=saved.
    } elseif ($_POST['action'] === 'edit_shift') {
        $shift_id = intval($_POST['shift_id'] ?? 0);
        $nama = trim($_POST['nama_shift'] ?? '');
        $mulai = trim($_POST['mulai'] ?? '08:00');
        $selesai = trim($_POST['selesai'] ?? '14:00');

        if ($shift_id > 0 && $nama !== '') {
            $response = api_call('shift', 'update', 'POST', [], [
                'id_shift' => $shift_id,
                'nama_shift' => preg_replace('/^Shift\s+/i', '', $nama),
                'jam_mulai' => $mulai,
                'jam_selesai' => $selesai,
            ]);

            if (!api_ok($response)) {
                $shift_error = api_error_message($response);
            } else {
                db_save_shift_roster($shift_id, $selected_ids);
                sync_live_database();

                header('Location: master.php?tab=shift&toast=saved');
                exit;
            }
        }
    }
}

// Mengatur judul halaman, role pemilik, dan tab aktif 'master' sebelum memuat includes/header.php.
// Header akan menyinkronkan $_SESSION['services'], $_SESSION['shifts'], dan $_SESSION['users'] via
// sync_live_database() serta merender kerangka atas halaman.
$page_title = 'Master Data - Kino Coin Laundry';
$app_role = 'pemilik';
$active_tab = 'master';

require_once __DIR__ . '/../includes/header.php';

// Menyaring daftar akun dari $_SESSION['users'] agar hanya staf ber-role 'Kasir' yang muncul sebagai
// pilihan checkbox penugasan shift di modal Tambah Shift dan Edit Shift.
$kasir_users = array_filter($_SESSION['users'] ?? [], function($u) {
    return ($u['role'] ?? '') === 'Kasir';
});

$subtab = $_GET['tab'] ?? 'layanan';


?>

<!-- Banner pesan error jika validasi nama shift duplikat atau panggilan API ke ShiftController.php
     maupun JadwalShiftController.php gagal saat form POST diproses di bagian atas file -->
<?php if (!empty($shift_error)): ?>
<div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
    <?= htmlspecialchars($shift_error) ?>
</div>
<?php endif; ?>

<div style="margin-bottom: 12px;">
    <h2 style="font-size: 16px; font-weight: 800;">Master Data</h2>
    <span style="font-size: 11px; color: var(--text-muted);">Pengaturan katalog layanan &amp; shift</span>
</div>

<!-- Navigasi sub-tab di dalam Master Data untuk berpindah antara katalog Layanan (?tab=layanan)
     dan manajemen jadwal Shift (?tab=shift) pada halaman master.php ini -->
<div class="master-tabs" style="display: flex; background: #e2e8f0; border-radius: var(--radius-md); padding: 4px; margin-bottom: 16px;">
    <a href="master.php?tab=layanan" style="flex: 1; text-align: center; padding: 8px; font-size: 13px; font-weight: 800; text-decoration: none; border-radius: 8px; <?= $subtab === 'layanan' ? 'background: white; color: #1e3a8a; box-shadow: 0 2px 6px rgba(0,0,0,0.06);' : 'color: #64748b;' ?>">
        Layanan
    </a>
    <a href="master.php?tab=shift" style="flex: 1; text-align: center; padding: 8px; font-size: 13px; font-weight: 800; text-decoration: none; border-radius: 8px; <?= $subtab === 'shift' ? 'background: white; color: #1e3a8a; box-shadow: 0 2px 6px rgba(0,0,0,0.06);' : 'color: #64748b;' ?>">
        Shift
    </a>
</div>

<?php if ($subtab === 'layanan'): ?>
    <!-- Kartu katalog layanan kategori SELF_SERVICE dari $_SESSION['services'] (hasil LayananController.php
         di sync_live_database()). Tarif diformat dengan format_rupiah() dari includes/data.php. -->
    <div class="card">
        <div class="card-title">
            <span>SELF SERVICE (TOKEN)</span>
            <span style="font-size: 11px; color: var(--primary);">Koin Mesin</span>
        </div>
        <?php foreach ($_SESSION['services'] as $svc): 
            if ($svc['kategori'] !== 'SELF_SERVICE') continue;
        ?>
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--border);">
            <div>
                <strong style="font-size: 14px;"><?= htmlspecialchars($svc['nama']) ?></strong>
                <div style="font-size: 11px; color: var(--text-muted);"><?= htmlspecialchars($svc['deskripsi']) ?></div>
            </div>
            <strong style="font-size: 14px; color: var(--primary-dark);"><?= format_rupiah($svc['tarif']) ?></strong>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Kartu katalog layanan kategori DROP_OFF dari $_SESSION['services'] untuk layanan kiloan/lipat tunai -->
    <div class="card">
        <div class="card-title">
            <span>DROP OFF (TUNAI)</span>
            <span style="font-size: 11px; color: var(--success);">Non-Token</span>
        </div>
        <?php foreach ($_SESSION['services'] as $svc): 
            if ($svc['kategori'] !== 'DROP_OFF') continue;
        ?>
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--border);">
            <div>
                <strong style="font-size: 14px;"><?= htmlspecialchars($svc['nama']) ?></strong>
                <div style="font-size: 11px; color: var(--text-muted);"><?= htmlspecialchars($svc['deskripsi']) ?></div>
            </div>
            <strong style="font-size: 14px; color: var(--success);"><?= format_rupiah($svc['tarif']) ?></strong>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Kartu katalog layanan kategori ADDITIONAL dari $_SESSION['services'] untuk item tambahan seperti sabun/kresek -->
    <div class="card">
        <div class="card-title">
            <span>ADDITIONAL (TAMBAHAN)</span>
            <span style="font-size: 11px; color: var(--warning);">Retail</span>
        </div>
        <?php foreach ($_SESSION['services'] as $svc): 
            if ($svc['kategori'] !== 'ADDITIONAL') continue;
        ?>
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--border);">
            <div>
                <strong style="font-size: 14px;"><?= htmlspecialchars($svc['nama']) ?></strong>
                <div style="font-size: 11px; color: var(--text-muted);"><?= htmlspecialchars($svc['deskripsi']) ?></div>
            </div>
            <strong style="font-size: 14px; color: var(--text-main);"><?= format_rupiah($svc['tarif']) ?></strong>
        </div>
        <?php endforeach; ?>
    </div>

<?php else: ?>
    <!-- Tampilan sub-tab Shift: menampilkan daftar shift kerja dari $_SESSION['shifts'] beserta jam dan kasirnya.
         Tombol + Tambah membuka #modalAddShift lewat openModal() di assets/js/app.js, sementara tombol Edit
         mengirim objek JSON shift ke fungsi JS editShift() untuk mengisi modal edit. -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
        <span style="font-size: 13px; font-weight: 700;">Daftar Shift Kerja</span>
        <button type="button" class="btn btn-primary" style="width: auto; padding: 6px 14px; font-size: 12px;" onclick="openModal('modalAddShift')">
            + Tambah
        </button>
    </div>

    <?php foreach ($_SESSION['shifts'] as $sh): ?>
    <div class="card" style="margin-bottom: 10px; padding: 14px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
            <strong style="font-size: 14px; color: var(--text-main);"><?= htmlspecialchars($sh['nama']) ?></strong>
            <button type="button" class="btn btn-outline" style="width: auto; padding: 3px 10px; font-size: 11px;" onclick="editShift(<?= htmlspecialchars(json_encode($sh)) ?>)">
                Edit
            </button>
        </div>
        <div style="font-size: 12px; color: var(--primary); font-weight: 700;">
            <?= htmlspecialchars($sh['jam_tampil']) ?> WIB
        </div>
        <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">
            Kasir: <?= $sh['staff'] !== '' ? htmlspecialchars($sh['staff']) : '<em style="color:#b91c1c;">Belum ada kasir</em>' ?>
        </div>
    </div>
    <?php endforeach; ?>

<?php endif; ?>

<!-- Modal Tambah Shift (#modalAddShift) yang dibuka/ditutup lewat openModal() dan closeModal() di app.js.
     Form mengirimkan POST action=add_shift ke master.php?tab=shift bersama array selected_staff[] untuk
     disimpan ke ShiftController.php dan JadwalShiftController.php. -->
<div class="sheet-overlay" id="modalAddShift">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Tambah Shift</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalAddShift')">&times;</button>
        </div>
        <form action="master.php?tab=shift" method="POST">
            <input type="hidden" name="action" value="add_shift">
            <div class="form-group">
                <label class="form-label">Nama Shift</label>
                <input type="text" name="nama_shift" class="form-control" placeholder="Contoh: Shift Sore" required>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div class="form-group">
                    <label class="form-label">Jam Mulai</label>
                    <input type="time" name="mulai" class="form-control" value="08:00" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Jam Selesai</label>
                    <input type="time" name="selesai" class="form-control" value="14:00" required>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Pilih Kasir Bertugas *</label>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; max-height: 140px; overflow-y: auto; background: #f8fafc; padding: 10px; border-radius: 12px; border: 1.5px solid var(--border);">
                    <?php foreach ($kasir_users as $ku): ?>
                        <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 700; color: var(--text-main); cursor: pointer; padding: 6px 8px; border-radius: 8px; background: white; border: 1px solid var(--border);">
                            <input type="checkbox" class="staff-checkbox" name="selected_staff[]" value="<?= (int) $ku['id'] ?>" data-name="<?= htmlspecialchars($ku['nama']) ?>">
                            <span><?= htmlspecialchars($ku['nama']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <span style="font-size: 11px; color: var(--text-muted); margin-top: 4px; display: block;">
                    Pilih staf kasir yang ditugaskan (terhubung ke Manajemen Pengguna)
                </span>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 14px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalAddShift')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Shift (#modalEditShift) yang kolom input dan checkbox kasirnya diisi otomatis oleh fungsi JS
     editShift(). Saat disimpan, form mengirim POST action=edit_shift ke master.php?tab=shift untuk memperbarui
     data di ShiftController.php dan JadwalShiftController.php. -->
<div class="sheet-overlay" id="modalEditShift">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Edit Shift</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalEditShift')">&times;</button>
        </div>
        <form action="master.php?tab=shift" method="POST">
            <input type="hidden" name="action" value="edit_shift">
            <input type="hidden" id="editShiftId" name="shift_id" value="">
            <div class="form-group">
                <label class="form-label">Nama Shift</label>
                <input type="text" id="editShiftName" name="nama_shift" class="form-control" required>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div class="form-group">
                    <label class="form-label">Jam Mulai</label>
                    <input type="time" id="editShiftStart" name="mulai" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Jam Selesai</label>
                    <input type="time" id="editShiftEnd" name="selesai" class="form-control" required>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Pilih Kasir Bertugas *</label>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; max-height: 140px; overflow-y: auto; background: #f8fafc; padding: 10px; border-radius: 12px; border: 1.5px solid var(--border);">
                    <?php foreach ($kasir_users as $ku): ?>
                        <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 700; color: var(--text-main); cursor: pointer; padding: 6px 8px; border-radius: 8px; background: white; border: 1px solid var(--border);">
                            <input type="checkbox" class="edit-staff-checkbox" name="selected_staff[]" value="<?= (int) $ku['id'] ?>" data-name="<?= htmlspecialchars($ku['nama']) ?>">
                            <span><?= htmlspecialchars($ku['nama']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <span style="font-size: 11px; color: var(--text-muted); margin-top: 4px; display: block;">
                    Pilih staf kasir yang ditugaskan (terhubung ke Manajemen Pengguna)
                </span>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 14px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalEditShift')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
// Mengisi seluruh field di #modalEditShift sesuai objek shift yang diklik lalu membuka modalnya.
// Checkbox .edit-staff-checkbox di-reset terlebih dahulu agar kasir yang dilepas tidak tetap tercentang,
// kemudian modal ditampilkan memakai openModal('modalEditShift') dari assets/js/app.js.
function editShift(sh) {
    document.getElementById('editShiftId').value = sh.id;
    document.getElementById('editShiftName').value = sh.nama;
    document.getElementById('editShiftStart').value = sh.mulai;
    document.getElementById('editShiftEnd').value = sh.selesai;
    
    // Normalisasi daftar kasir bertugas ke huruf kecil supaya pencocokan checkbox akurat
    const assignedList = Array.isArray(sh.staff_list) && sh.staff_list.length
        ? sh.staff_list.map(s => String(s).trim().toLowerCase())
        : (sh.staff || '').split(',').map(s => s.trim().toLowerCase()).filter(Boolean);

    document.querySelectorAll('.edit-staff-checkbox').forEach(cb => {
        const name = (cb.dataset.name || '').trim().toLowerCase();
        cb.checked = name !== '' && assignedList.includes(name);
    });

    openModal('modalEditShift');
}
</script>

<!-- Memuat includes/footer.php untuk menampilkan navigasi bawah pemilik, modal logout, dan assets/js/app.js -->
<?php require_once __DIR__ . '/../includes/footer.php'; ?>