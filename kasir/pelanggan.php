<?php
/*
 * Halaman Pelanggan Member (kasir/pelanggan.php).
 * Menampilkan daftar member terdaftar, mendukung pencarian nama/WA/kode kartu, kartu QR digital, dan pendaftaran member baru.
 * Memuat includes/data.php dan mengunci akses khusus role kasir lewat check_auth_guard('kasir').
 */
require_once __DIR__ . '/../includes/data.php';

check_auth_guard('kasir');

$member_error = '';

// Tangani form POST pendaftaran pelanggan baru dari modal #modalAddMember sebelum HTML dirender.
// Memvalidasi nama, nomor WA (angka 10-15 digit, belum duplikat di $_SESSION['members']), dan password minimal 8 karakter,
// lalu menyimpan ke PelangganController.php (tabel pelanggan) lewat db_save_member() sebelum redirect PRG ke pelanggan.php?toast=saved.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $nama = trim($_POST['nama'] ?? '');
    $wa = trim($_POST['wa'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $is_member = isset($_POST['is_member']);

    if (empty($nama)) {
        $member_error = 'Nama pelanggan wajib diisi.';
    } elseif (empty($wa)) {
        $member_error = 'Nomor WhatsApp wajib diisi.';
    } elseif (!preg_match('/^[0-9]+$/', $wa)) {
        $member_error = 'Nomor WhatsApp hanya boleh berisi angka.';
    } elseif (strlen($wa) < 10 || strlen($wa) > 15) {
        $member_error = 'Nomor WhatsApp tidak valid (minimal 10 digit, maksimal 15 digit).';
    } elseif (strlen($password) < 8) {
        $member_error = 'Password pelanggan minimal 8 karakter.';
    } else {
        // Periksa kecocokan nomor WhatsApp pada $_SESSION['members'] (hasil sinkronisasi PelangganController.php)
        // agar tidak terjadi pendaftaran ganda dengan nomor yang sama.
        $is_duplicate = false;
        foreach ($_SESSION['members'] as $m) {
            if ($m['wa'] === $wa) {
                $is_duplicate = true;
                break;
            }
        }

        if ($is_duplicate) {
            $member_error = 'Nomor WhatsApp ' . htmlspecialchars($wa) . ' sudah terdaftar atas nama pelanggan lain.';
        } else {
            $saved = db_save_member($nama, $wa, $password);
            if ($saved === null) {
                $member_error = $GLOBALS['kino_last_db_error'] ?? 'Gagal menyimpan pelanggan ke database.';
            } else {
                header('Location: pelanggan.php?toast=saved');
                exit;
            }
            exit;
        }
    }
}

// Tetapkan metadata tab aktif, muat header & sinkronisasi data dari includes/header.php,
// lalu saring daftar member di $_SESSION['members'] berdasarkan kata kunci pencarian GET ?q= (nama, WA, atau kode_kartu).
$page_title = 'Pelanggan Member - Kino Coin Laundry';
$app_role = 'kasir';
$active_tab = 'pelanggan';

require_once __DIR__ . '/../includes/header.php';

$search = trim($_GET['q'] ?? '');
$members = $_SESSION['members'];

if (!empty($search)) {
    $members = array_filter($members, function($m) use ($search) {
        return (stripos($m['nama'], $search) !== false) || 
            (stripos($m['wa'], $search) !== false) || 
            (stripos($m['kode_kartu'], $search) !== false);
    });
}
?>

<!--
  Header halaman daftar member beserta jumlah hasil filter dan tombol "+ Tambah"
  yang membuka modal #modalAddMember via openModal() di assets/js/app.js; menampilkan alert jika $member_error terisi.
-->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
    <div>
        <h2 style="font-size: 16px; font-weight: 800;">Pelanggan Member</h2>
        <span style="font-size: 11px; color: var(--text-muted);"><?= count($members) ?> member terdaftar</span>
    </div>
    <button type="button" class="btn btn-primary" style="width: auto; padding: 7px 14px; font-size: 12px;" onclick="openModal('modalAddMember')">
        + Tambah
    </button>
</div>

<?php if ($member_error !== ''): ?>
    <div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:10px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
        <?= htmlspecialchars($member_error) ?>
    </div>
<?php endif; ?>

<!--
  Form pencarian member: mengirim parameter GET ?q= ke pelanggan.php
  setiap kali nilai input berubah (onchange) untuk menyaring daftar dari $_SESSION['members'].
-->
<form action="pelanggan.php" method="GET" style="margin-bottom: 14px;">
    <input type="text" name="q" class="form-control" placeholder="Cari nama / WA / kode..." value="<?= htmlspecialchars($search) ?>" onchange="this.form.submit()">
</form>

<!--
  Daftar kartu pelanggan dari $_SESSION['members'] (diambil dari PelangganController.php -> tabel pelanggan & hitung transaksi).
  Tiap kartu menampilkan badge status, nomor WA, jumlah transaksi, serta tombol "Kartu QR" yang memanggil viewMemberCard().
-->
<?php if (empty($members)): ?>
    <div class="card" style="text-align: center; padding: 30px; color: var(--text-muted); font-size: 13px;">
        Tidak ada data member yang cocok dengan pencarian "<?= htmlspecialchars($search) ?>".
    </div>
<?php else: ?>
    <?php foreach ($members as $m): ?>
    <div class="card" style="margin-bottom: 10px; padding: 14px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 6px;">
            <div>
                <strong style="font-size: 14px; color: var(--text-main);"><?= htmlspecialchars($m['nama']) ?></strong>
                <span style="font-size: 11px; color: var(--primary); font-weight: 800; margin-left: 6px;"><?= $m['kode_kartu'] ?></span>
            </div>
            <span class="badge <?= $m['is_member'] ? 'badge-token' : 'badge-tunai' ?>">
                <?= $m['is_member'] ? 'Member Aktif' : 'Reguler' ?>
            </span>
        </div>
        
        <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 10px;">
            WhatsApp: <?= htmlspecialchars($m['wa']) ?> • <?= $m['tx_count'] ?> kali transaksi
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 8px;">
            <button type="button" class="btn btn-outline" style="width: auto; padding: 5px 12px; font-size: 11px;" onclick="viewMemberCard(<?= htmlspecialchars(json_encode($m)) ?>)">
                <?= get_icon('qr', 14) ?> Kartu QR
            </button>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<!--
  Modal #modalMemberCard: menampilkan kartu member digital beserta kontainer #modalMemberQrContainer.
  Saat dibuka lewat viewMemberCard(), assets/js/qr.js akan merender QR code (generateQRCode) sesuai kode_kartu pelanggan.
-->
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

<!--
  Modal #modalAddMember: form pendaftaran member baru yang melakukan POST ke pelanggan.php (ditangani db_save_member()).
  Input nomor WA terhubung ke validateMemberWaInput() untuk memastikan hanya karakter angka yang dapat diketik.
-->
<div class="sheet-overlay" id="modalAddMember">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Pelanggan Baru</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalAddMember')">&times;</button>
        </div>

        <form method="POST" action="pelanggan.php">
            <div class="form-group">
                <label class="form-label">Nama Lengkap *</label>
                <input type="text" name="nama" class="form-control" placeholder="Contoh: Dewi Lestari" required>
            </div>
            <div class="form-group">
                <label class="form-label">Nomor WhatsApp *</label>
                <input type="text" id="memberWaInput" name="wa" class="form-control" placeholder="Contoh: 08155556666" inputmode="numeric" pattern="[0-9]+" title="Nomor WhatsApp hanya boleh berisi angka" aria-describedby="memberWaWarning" oninput="validateMemberWaInput(this)" required>
                <small id="memberWaWarning" role="alert" aria-live="polite" style="display:none; color:#dc2626; font-size:12px; margin-top:5px;">
                    Nomor WhatsApp hanya boleh berisi angka.
                </small>
            </div>
            <div class="form-group">
                <label class="form-label">Password Pelanggan *</label>
                <input type="password" name="password" class="form-control" placeholder="Minimal 8 karakter" minlength="8" required>
                <span style="font-size: 11px; color: var(--text-muted);">Dipakai pelanggan untuk login di Portal Pelanggan bersama nomor WhatsApp.</span>
            </div>
            <div class="form-group">
                <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; cursor: pointer;">
                    <input type="checkbox" name="is_member" value="1" checked>
                    <span>Jadikan Member &amp; buat kartu barcode</span>
                </label>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 18px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalAddMember')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
/*
 * Fungsi validateMemberWaInput(input): menyaring input nomor WhatsApp pada #modalAddMember secara real-time.
 * Menghapus karakter selain angka 0-9 dan menampilkan pesan peringatan #memberWaWarning jika ada karakter non-digit yang masuk.
 */
function validateMemberWaInput(input) {
    const hasNonDigits = /[^0-9]/.test(input.value);
    input.value = input.value.replace(/[^0-9]/g, '');
    document.getElementById('memberWaWarning').style.display = hasNonDigits ? 'block' : 'none';
}

/*
 * Fungsi viewMemberCard(m): mengisi nama dan kode kartu ke modal #modalMemberCard lalu memanggil openModal() dari assets/js/app.js.
 * Catatan: pada akhir halaman via includes/footer.php, assets/js/qr.js mendefinisikan ulang viewMemberCard() untuk sekalian merender QR code ke #modalMemberQrContainer.
 */
function viewMemberCard(m) {
    document.getElementById('cardMemberName').textContent = m.nama;
    document.getElementById('cardMemberId').textContent = m.kode_kartu;
    openModal('modalMemberCard');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
