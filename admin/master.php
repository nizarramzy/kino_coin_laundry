<?php
require_once __DIR__ . '/../includes/data.php';
check_auth_guard('pemilik');

$master_error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action'])) {
    if (!verify_form_csrf()) {
        $master_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $action = (string) $_POST['action'];

        if ($action === 'add_shift' || $action === 'edit_shift') {
            $selected_ids = isset($_POST['selected_staff']) && is_array($_POST['selected_staff'])
                ? array_values(array_filter(array_map('intval', $_POST['selected_staff'])))
                : [];

            $nama = trim((string) ($_POST['nama_shift'] ?? ''));
            $mulai = trim((string) ($_POST['mulai'] ?? '08:00'));
            $selesai = trim((string) ($_POST['selesai'] ?? '14:00'));
            $nama_bersih = trim((string) preg_replace('/^Shift\s+/i', '', $nama));

            if ($action === 'add_shift') {
                $response = api_call('shift', 'create', 'POST', [], [
                    'nama_shift' => $nama_bersih,
                    'jam_mulai' => $mulai,
                    'jam_selesai' => $selesai,
                ]);
                if (!api_ok($response)) {
                    $master_error = api_error_message($response);
                } else {
                    $new_id = (int) ($response['data']['data']['id_shift'] ?? 0);
                    if (!db_save_shift_roster($new_id, $selected_ids)) {
                        $master_error = $GLOBALS['kino_roster_error'] ?? 'Shift tersimpan, tetapi jadwal kasir gagal disimpan.';
                    } else {
                        sync_live_database(true);
                        header('Location: master.php?tab=shift&toast=saved');
                        exit;
                    }
                }
            } else {
                $shift_id = (int) ($_POST['shift_id'] ?? 0);
                $response = api_call('shift', 'update', 'POST', [], [
                    'id_shift' => $shift_id,
                    'nama_shift' => $nama_bersih,
                    'jam_mulai' => $mulai,
                    'jam_selesai' => $selesai,
                ]);
                if (!api_ok($response)) {
                    $master_error = api_error_message($response);
                } else {
                    if (!db_save_shift_roster($shift_id, $selected_ids)) {
                        $master_error = $GLOBALS['kino_roster_error'] ?? 'Shift tersimpan, tetapi jadwal kasir gagal disimpan.';
                    } else {
                        sync_live_database(true);
                        header('Location: master.php?tab=shift&toast=saved');
                        exit;
                    }
                }
            }
        } elseif ($action === 'delete_shift') {
            $shift_id = (int) ($_POST['shift_id'] ?? 0);
            $response = api_call('shift', 'delete', 'POST', [], ['id_shift' => $shift_id]);
            if (!api_ok($response)) {
                $master_error = api_error_message($response);
            } else {
                sync_live_database(true);
                header('Location: master.php?tab=shift&toast=deleted');
                exit;
            }
        } elseif ($action === 'add_service' || $action === 'edit_service') {
            $namaLayanan = trim((string) ($_POST['nama_layanan'] ?? ''));
            $harga = (int) ($_POST['harga'] ?? 0);
            $jumlahKoin = (int) ($_POST['jumlah_koin'] ?? 0);
            $beratRaw = trim((string) ($_POST['berat_standar'] ?? ''));
            $durasi = trim((string) ($_POST['durasi'] ?? '1 hari'));
            $aktif = isset($_POST['aktif']);

            $payload = [
                'nama_layanan' => $namaLayanan,
                'harga' => $harga,
                'jumlah_koin' => $jumlahKoin,
                'berat_standar' => $beratRaw !== '' ? (float) $beratRaw : null,
                'durasi' => $durasi !== '' ? $durasi : '1 hari',
                'aktif' => $aktif,
            ];

            if ($action === 'edit_service') {
                $payload['id_layanan'] = (int) ($_POST['id_layanan'] ?? 0);
                $response = api_call('layanan', 'update', 'POST', [], $payload);
            } else {
                $response = api_call('layanan', 'create', 'POST', [], $payload);
            }

            if (!api_ok($response)) {
                $master_error = api_error_message($response);
            } else {
                sync_live_database(true);
                header('Location: master.php?tab=layanan&toast=saved');
                exit;
            }
        } elseif ($action === 'toggle_service') {
            $idLayanan = (int) ($_POST['id_layanan'] ?? 0);
            $nextAktif = ($_POST['next_aktif'] ?? '1') === '1';
            $response = api_call('layanan', 'toggle', 'POST', [], [
                'id_layanan' => $idLayanan,
                'aktif' => $nextAktif,
            ]);
            if (!api_ok($response)) {
                $master_error = api_error_message($response);
            } else {
                sync_live_database(true);
                header('Location: master.php?tab=layanan&toast=saved');
                exit;
            }
        } elseif ($action === 'delete_service') {
            $idLayanan = (int) ($_POST['id_layanan'] ?? 0);
            $response = api_call('layanan', 'delete', 'POST', [], ['id_layanan' => $idLayanan]);
            if (!api_ok($response)) {
                $master_error = api_error_message($response);
            } else {
                sync_live_database(true);
                header('Location: master.php?tab=layanan&toast=deleted');
                exit;
            }
        }
    }
}

$page_title = 'Master Data - Kino Coin Laundry';
$app_role = 'pemilik';
$active_tab = 'master';

require_once __DIR__ . '/../includes/header.php';

$kasir_users = array_filter($_SESSION['users'] ?? [], static fn(array $u): bool => ($u['role'] ?? '') === 'Kasir');
$subtab = ($_GET['tab'] ?? 'layanan') === 'shift' ? 'shift' : 'layanan';
?>

<?php if ($master_error !== ''): ?>
<div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
    <?= htmlspecialchars($master_error, ENT_QUOTES, 'UTF-8') ?>
</div>
<?php endif; ?>

<div style="margin-bottom: 12px;">
    <h2 style="font-size: 16px; font-weight: 800;">Master Data</h2>
    <span style="font-size: 11px; color: var(--text-muted);">Pengaturan katalog layanan &amp; shift</span>
</div>

<!-- Toggle Tabs: Layanan vs Shift -->
<div class="master-tabs" style="display: flex; background: #e2e8f0; border-radius: var(--radius-md); padding: 4px; margin-bottom: 16px;">
    <a href="master.php?tab=layanan" style="flex: 1; text-align: center; padding: 8px; font-size: 13px; font-weight: 800; text-decoration: none; border-radius: 8px; <?= $subtab === 'layanan' ? 'background: white; color: #1e3a8a; box-shadow: 0 2px 6px rgba(0,0,0,0.06);' : 'color: #64748b;' ?>">
        Layanan
    </a>
    <a href="master.php?tab=shift" style="flex: 1; text-align: center; padding: 8px; font-size: 13px; font-weight: 800; text-decoration: none; border-radius: 8px; <?= $subtab === 'shift' ? 'background: white; color: #1e3a8a; box-shadow: 0 2px 6px rgba(0,0,0,0.06);' : 'color: #64748b;' ?>">
        Shift
    </a>
</div>

<?php if ($subtab === 'layanan'): ?>
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
        <span style="font-size: 13px; font-weight: 700;">Katalog Tarif Layanan</span>
        <button type="button" class="btn btn-primary" style="width: auto; padding: 6px 14px; font-size: 12px;" onclick="openModal('modalAddService')">
            + Tambah Layanan
        </button>
    </div>

    <?php
    $groups = [
        ['key' => 'SELF_SERVICE', 'title' => 'SELF SERVICE (KOIN MESIN)', 'tag' => 'Koin Mesin • Cash / QRIS', 'color' => 'var(--primary-dark)', 'tagColor' => 'var(--primary)'],
        ['key' => 'DROP_OFF', 'title' => 'DROP OFF & LIPAT', 'tag' => 'Non-Koin • Cash / QRIS', 'color' => 'var(--success)', 'tagColor' => 'var(--success)'],
        ['key' => 'ADDITIONAL', 'title' => 'ADDITIONAL / RETAIL', 'tag' => 'Non-Koin • Cash / QRIS', 'color' => 'var(--text-main)', 'tagColor' => 'var(--warning)'],
    ];
    foreach ($groups as $g):
        $items = array_values(array_filter($_SESSION['services'] ?? [], static fn(array $s): bool => ($s['kategori'] ?? '') === $g['key']));
    ?>
    <div class="card">
        <div class="card-title">
            <span><?= $g['title'] ?></span>
            <span style="font-size: 11px; color: <?= $g['tagColor'] ?>;"><?= $g['tag'] ?></span>
        </div>
        <?php if ($items === []): ?>
            <div style="font-size: 12px; color: var(--text-muted); padding: 8px 0;">Belum ada layanan pada kategori ini.</div>
        <?php else: ?>
            <?php foreach ($items as $svc): ?>
            <div style="padding: 10px 0; border-bottom: 1px solid var(--border);">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">
                    <div>
                        <strong style="font-size: 14px;"><?= htmlspecialchars((string) $svc['nama'], ENT_QUOTES, 'UTF-8') ?></strong>
                        <span class="badge <?= !empty($svc['aktif']) ? 'badge-lunas' : 'badge-kurang' ?>" style="margin-left:6px; font-size:10px;">
                            <?= !empty($svc['aktif']) ? 'Aktif' : 'Nonaktif' ?>
                        </span>
                        <div style="font-size: 11px; color: var(--text-muted); margin-top:2px;">
                            <?= htmlspecialchars((string) $svc['deskripsi'], ENT_QUOTES, 'UTF-8') ?>
                            <?php if ((int) ($svc['jumlah_koin'] ?? 0) > 0): ?>
                                • <?= (int) $svc['jumlah_koin'] ?> koin
                            <?php endif; ?>
                        </div>
                    </div>
                    <strong style="font-size: 14px; color: <?= $g['color'] ?>; white-space:nowrap;"><?= format_rupiah((int) $svc['tarif']) ?></strong>
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 6px; margin-top: 8px;">
                    <button type="button" class="btn btn-outline" style="width:auto; padding:3px 10px; font-size:11px;"
                            onclick='openEditServiceModal(<?= json_encode($svc, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
                        Edit
                    </button>
                    <form action="master.php?tab=layanan" method="POST" style="margin:0;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_service">
                        <input type="hidden" name="id_layanan" value="<?= (int) $svc['id'] ?>">
                        <input type="hidden" name="next_aktif" value="<?= !empty($svc['aktif']) ? '0' : '1' ?>">
                        <button type="submit" class="btn btn-outline" style="width:auto; padding:3px 10px; font-size:11px;">
                            <?= !empty($svc['aktif']) ? 'Nonaktifkan' : 'Aktifkan' ?>
                        </button>
                    </form>
                    <form action="master.php?tab=layanan" method="POST" style="margin:0;" onsubmit="return confirm('Hapus layanan <?= htmlspecialchars((string) $svc['nama'], ENT_QUOTES, 'UTF-8') ?>?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_service">
                        <input type="hidden" name="id_layanan" value="<?= (int) $svc['id'] ?>">
                        <button type="submit" class="btn btn-outline" style="width:auto; padding:3px 10px; font-size:11px; color:#dc2626;" title="Hapus">
                            Hapus
                        </button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>

<?php else: ?>
    <!-- TAB SHIFT -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
        <span style="font-size: 13px; font-weight: 700;">Daftar Shift Kerja</span>
        <button type="button" class="btn btn-primary" style="width: auto; padding: 6px 14px; font-size: 12px;" onclick="openModal('modalAddShift')">
            + Tambah
        </button>
    </div>

    <?php foreach ($_SESSION['shifts'] as $sh): ?>
    <div class="card" style="margin-bottom: 10px; padding: 14px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
            <strong style="font-size: 14px; color: var(--text-main);"><?= htmlspecialchars((string) $sh['nama'], ENT_QUOTES, 'UTF-8') ?></strong>
            <div style="display: flex; gap: 6px;">
                <button type="button" class="btn btn-outline" style="width: auto; padding: 3px 10px; font-size: 11px;"
                        onclick='editShift(<?= json_encode($sh, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
                    Edit
                </button>
                <form action="master.php?tab=shift" method="POST" style="margin:0;" onsubmit="return confirm('Hapus <?= htmlspecialchars((string) $sh['nama'], ENT_QUOTES, 'UTF-8') ?>?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_shift">
                    <input type="hidden" name="shift_id" value="<?= (int) $sh['id'] ?>">
                    <button type="submit" class="btn btn-outline" style="width: auto; padding: 3px 10px; font-size: 11px; color: #dc2626;">
                        Hapus
                    </button>
                </form>
            </div>
        </div>
        <div style="font-size: 12px; color: var(--primary); font-weight: 700;">
            <?= htmlspecialchars((string) $sh['jam_tampil'], ENT_QUOTES, 'UTF-8') ?> WIB
        </div>
        <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">
            Kasir: <?= $sh['staff'] !== '' ? htmlspecialchars((string) $sh['staff'], ENT_QUOTES, 'UTF-8') : '<em style="color:#b91c1c;">Belum ada kasir</em>' ?>
        </div>
    </div>
    <?php endforeach; ?>

<?php endif; ?>

<!-- Modal Tambah Layanan -->
<div class="sheet-overlay" id="modalAddService">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Tambah Layanan</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalAddService')">&times;</button>
        </div>
        <form action="master.php?tab=layanan" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_service">
            <div class="form-group">
                <label class="form-label">Nama Layanan *</label>
                <input type="text" name="nama_layanan" class="form-control" maxlength="50" placeholder="Contoh: Cuci Express" required>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div class="form-group">
                    <label class="form-label">Harga (Rp) *</label>
                    <input type="number" name="harga" class="form-control" min="100" step="100" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Jumlah Koin Mesin *</label>
                    <input type="number" name="jumlah_koin" class="form-control" min="0" max="100" value="1" required>
                </div>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div class="form-group">
                    <label class="form-label">Berat Standar / Proses (kg)</label>
                    <input type="number" name="berat_standar" class="form-control" min="0.5" max="999" step="0.5" placeholder="7.5 (kosong jika per kg/pcs)">
                </div>
                <div class="form-group">
                    <label class="form-label">Estimasi Durasi</label>
                    <input type="text" name="durasi" class="form-control" maxlength="60" value="1 hari" placeholder="Contoh: 1 hari / Langsung">
                </div>
            </div>
            <div class="form-group">
                <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
                    <input type="checkbox" name="aktif" value="1" checked>
                    <span>Layanan Aktif</span>
                </label>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 14px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalAddService')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Layanan -->
<div class="sheet-overlay" id="modalEditService">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Edit Layanan</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalEditService')">&times;</button>
        </div>
        <form action="master.php?tab=layanan" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit_service">
            <input type="hidden" id="editServiceId" name="id_layanan" value="">
            <div class="form-group">
                <label class="form-label">Nama Layanan *</label>
                <input type="text" id="editServiceName" name="nama_layanan" class="form-control" maxlength="50" required>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div class="form-group">
                    <label class="form-label">Harga (Rp) *</label>
                    <input type="number" id="editServicePrice" name="harga" class="form-control" min="100" step="100" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Jumlah Koin Mesin *</label>
                    <input type="number" id="editServiceCoins" name="jumlah_koin" class="form-control" min="0" max="100" required>
                </div>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div class="form-group">
                    <label class="form-label">Berat Standar / Proses (kg)</label>
                    <input type="number" id="editServiceWeight" name="berat_standar" class="form-control" min="0.5" max="999" step="0.5" placeholder="Kosongkan jika per kg/pcs">
                </div>
                <div class="form-group">
                    <label class="form-label">Estimasi Durasi</label>
                    <input type="text" id="editServiceDuration" name="durasi" class="form-control" maxlength="60">
                </div>
            </div>
            <div class="form-group">
                <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
                    <input type="checkbox" id="editServiceActive" name="aktif" value="1">
                    <span>Layanan Aktif</span>
                </label>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 14px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalEditService')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Tambah Shift -->
<div class="sheet-overlay" id="modalAddShift">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Tambah Shift</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalAddShift')">&times;</button>
        </div>
        <form action="master.php?tab=shift" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_shift">
            <div class="form-group">
                <label class="form-label">Nama Shift</label>
                <input type="text" name="nama_shift" class="form-control" placeholder="Contoh: Sore" required>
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
                <label class="form-label">Pilih Kasir Bertugas</label>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; max-height: 140px; overflow-y: auto; background: #f8fafc; padding: 10px; border-radius: 12px; border: 1.5px solid var(--border);">
                    <?php foreach ($kasir_users as $ku): ?>
                        <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 700; color: var(--text-main); cursor: pointer; padding: 6px 8px; border-radius: 8px; background: white; border: 1px solid var(--border);">
                            <input type="checkbox" class="staff-checkbox" name="selected_staff[]" value="<?= (int) $ku['id'] ?>" data-name="<?= htmlspecialchars((string) $ku['nama'], ENT_QUOTES, 'UTF-8') ?>">
                            <span><?= htmlspecialchars((string) $ku['nama'], ENT_QUOTES, 'UTF-8') ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 14px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalAddShift')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Shift -->
<div class="sheet-overlay" id="modalEditShift">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Edit Shift</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalEditShift')">&times;</button>
        </div>
        <form action="master.php?tab=shift" method="POST">
            <?= csrf_field() ?>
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
                <label class="form-label">Pilih Kasir Bertugas</label>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; max-height: 140px; overflow-y: auto; background: #f8fafc; padding: 10px; border-radius: 12px; border: 1.5px solid var(--border);">
                    <?php foreach ($kasir_users as $ku): ?>
                        <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 700; color: var(--text-main); cursor: pointer; padding: 6px 8px; border-radius: 8px; background: white; border: 1px solid var(--border);">
                            <input type="checkbox" class="edit-staff-checkbox" name="selected_staff[]" value="<?= (int) $ku['id'] ?>" data-name="<?= htmlspecialchars((string) $ku['nama'], ENT_QUOTES, 'UTF-8') ?>">
                            <span><?= htmlspecialchars((string) $ku['nama'], ENT_QUOTES, 'UTF-8') ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 14px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalEditShift')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
function editShift(sh) {
    document.getElementById('editShiftId').value = sh.id;
    document.getElementById('editShiftName').value = String(sh.nama || '').replace(/^Shift\s+/i, '');
    document.getElementById('editShiftStart').value = sh.mulai;
    document.getElementById('editShiftEnd').value = sh.selesai;

    const assignedList = Array.isArray(sh.staff_list) && sh.staff_list.length
        ? sh.staff_list.map(s => String(s).trim().toLowerCase())
        : (sh.staff || '').split(',').map(s => s.trim().toLowerCase()).filter(Boolean);

    document.querySelectorAll('.edit-staff-checkbox').forEach(cb => {
        const name = (cb.dataset.name || '').trim().toLowerCase();
        cb.checked = name !== '' && assignedList.includes(name);
    });

    openModal('modalEditShift');
}

function openEditServiceModal(svc) {
    document.getElementById('editServiceId').value = svc.id;
    document.getElementById('editServiceName').value = svc.nama || '';
    document.getElementById('editServicePrice').value = svc.tarif || 0;
    document.getElementById('editServiceCoins').value = svc.jumlah_koin ?? 0;
    document.getElementById('editServiceWeight').value = svc.berat_standar !== null && svc.berat_standar !== undefined ? svc.berat_standar : '';
    document.getElementById('editServiceDuration').value = svc.durasi || '';
    document.getElementById('editServiceActive').checked = Boolean(svc.aktif);
    openModal('modalEditService');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
