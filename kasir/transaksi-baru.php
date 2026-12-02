<?php
require_once __DIR__ . '/../includes/data.php';
require_once __DIR__ . '/../backend/helpers/PhoneHelper.php';
check_auth_guard('kasir');

// Wajib check-in presensi terlebih dahulu sebelum mencatat transaksi kasir.
if (db_active_shift((string) ($_SESSION['username'] ?? '')) === null) {
    $_SESSION['kasir_checked_in'] = false;
    $currentShiftMeta = get_active_kasir_shift((string) ($_SESSION['username'] ?? ''));
    $alasan = db_kasir_closed_today((string) ($_SESSION['username'] ?? ''), (int) ($currentShiftMeta['id'] ?? 0)) ? 'shift_closed' : 'need_checkin';
    header('Location: index.php?toast=' . $alasan);
    exit;
}

$trx_error = '';
$main_services = array_values(array_filter(
    $_SESSION['services'] ?? [],
    static fn(array $service): bool => ($service['kategori'] ?? '') !== 'ADDITIONAL' && !empty($service['aktif'])
));

// Handle tambah pelanggan cepat dari modal form transaksi
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'quick_member') {
    if (!verify_form_csrf()) {
        header('Location: transaksi-baru.php?toast=csrf_invalid');
        exit;
    }

    $qm_nama = trim((string) ($_POST['quick_nama'] ?? ''));
    $qm_wa = preg_replace('/[\s()-]+/', '', trim((string) ($_POST['quick_wa'] ?? '')));
    $qm_pass = (string) ($_POST['quick_password'] ?? '');

    if ($qm_nama === '' || !preg_match('/^\+?[0-9]{9,15}$/', $qm_wa)) {
        header('Location: transaksi-baru.php?toast=member_invalid');
        exit;
    }

    if ($qm_pass !== '' && (strlen($qm_pass) < 8 || strlen($qm_pass) > 72)) {
        header('Location: transaksi-baru.php?toast=member_password');
        exit;
    }

    $variants = password_reset_phone_variants($qm_wa);
    $existing = null;
    foreach ($_SESSION['members'] ?? [] as $m) {
        if (in_array((string) ($m['wa'] ?? ''), $variants, true)) {
            $existing = $m;
            break;
        }
    }

    if ($existing) {
        header('Location: transaksi-baru.php?scan_member=' . urlencode((string) $existing['kode_kartu']) . '&toast=member_exists');
        exit;
    }

    $saved_member = db_save_member($qm_nama, $qm_wa, $qm_pass !== '' ? $qm_pass : null);
    if ($saved_member) {
        header('Location: transaksi-baru.php?scan_member=' . urlencode((string) $saved_member['kode_kartu']) . '&toast=member_saved');
    } else {
        header('Location: transaksi-baru.php?toast=member_failed');
    }
    exit;
}

// Handle Save Transaction POST
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'save_trx') {
    if (!verify_form_csrf()) {
        $trx_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $nama = trim((string) ($_POST['nama_pelanggan'] ?? ''));
        $wa = preg_replace('/[\s()-]+/', '', trim((string) ($_POST['wa_pelanggan'] ?? '')));

        if ($nama === '') {
            $trx_error = 'Nama pelanggan wajib diisi.';
        } elseif ($wa === '') {
            $trx_error = 'Nomor WhatsApp wajib diisi.';
        } elseif (!preg_match('/^\+?[0-9]{9,15}$/', $wa)) {
            $trx_error = 'Nomor WhatsApp tidak valid (9-15 digit angka).';
        } elseif ($main_services === []) {
            $trx_error = 'Katalog layanan belum tersedia. Muat ulang halaman atau hubungi Pemilik.';
        }

        if ($trx_error === '') {
            $serviceMap = [];
            foreach ($_SESSION['services'] ?? [] as $svc) {
                $serviceMap[(int) $svc['id']] = $svc;
            }

            $requestedLines = [];
            $primaryId = (int) ($_POST['service_id'] ?? 0);
            $primaryQty = (float) ($_POST['qty'] ?? 0);
            $requestedLines[] = ['id' => $primaryId, 'qty' => $primaryQty];

            $extraIds = is_array($_POST['extra_service_id'] ?? null) ? $_POST['extra_service_id'] : [];
            $extraQtys = is_array($_POST['extra_qty'] ?? null) ? $_POST['extra_qty'] : [];
            foreach ($extraIds as $idx => $eid) {
                $eidInt = (int) $eid;
                $eqtyFloat = (float) ($extraQtys[$idx] ?? 0);
                if ($eidInt > 0 && $eqtyFloat > 0) {
                    $requestedLines[] = ['id' => $eidInt, 'qty' => $eqtyFloat];
                }
            }

            $itemsPayload = [];
            $total_biaya = 0;

            foreach ($requestedLines as $lineIndex => $line) {
                $svc = $serviceMap[$line['id']] ?? null;
                if (!$svc || ($svc['kategori'] ?? '') === 'ADDITIONAL' || empty($svc['aktif'])) {
                    $trx_error = 'Layanan yang dipilih tidak tersedia.';
                    break;
                }
                $qtyRaw = $line['qty'];
                if ($qtyRaw <= 0 || $qtyRaw > 999.99) {
                    $trx_error = 'Berat / kuantitas layanan harus lebih dari 0 dan maksimal 999,99.';
                    break;
                }

                $mode = (string) ($svc['pricing_mode'] ?? 'block');
                $tarif = (int) ($svc['tarif'] ?? 0);
                $isDropOffSvc = is_dropoff_service_name((string) $svc['nama']);
                $stdWeight = (float) ($svc['berat_standar'] ?? ($isDropOffSvc ? 7.0 : 7.5));
                if ($stdWeight <= 0) {
                    $stdWeight = $isDropOffSvc ? 7.0 : 7.5;
                }

                if ($lineIndex === 0 && $isDropOffSvc) {
                    $loadCount = (int) round($qtyRaw);
                    if ($loadCount < 1 || abs($qtyRaw - $loadCount) > 0.001) {
                        $trx_error = 'Jumlah load/mesin Drop Off harus bilangan bulat minimal 1.';
                        break;
                    }
                    $total_biaya += $tarif * $loadCount;
                    $itemsPayload[] = [
                        'id_layanan' => (int) $svc['id'],
                        'jumlah' => $loadCount,
                    ];

                    if (!empty($_POST['dropoff_tambah_lipat'])) {
                        $foldWeight = round((float) ($_POST['dropoff_berat_lipat'] ?? 0), 2);
                        $foldSvc = null;
                        foreach ($serviceMap as $cand) {
                            if (stripos((string) ($cand['nama'] ?? ''), 'lipat') !== false && !empty($cand['aktif'])) {
                                $foldSvc = $cand;
                                break;
                            }
                        }
                        if (!$foldSvc) {
                            $trx_error = 'Layanan Lipat tidak ditemukan atau tidak aktif di Master Data.';
                            break;
                        }
                        if ($foldWeight < 0.1 || $foldWeight > 999.99) {
                            $trx_error = 'Berat cucian untuk Tambah Lipat wajib diisi minimal 0,1 kg (contoh: 3.2).';
                            break;
                        }
                        $total_biaya += (int) round((int) $foldSvc['tarif'] * $foldWeight);
                        $itemsPayload[] = [
                            'id_layanan' => (int) $foldSvc['id'],
                            'berat' => $foldWeight,
                        ];
                    }
                } elseif ($mode === 'block') {
                    $putaran = max(1, (int) ceil($qtyRaw / $stdWeight));
                    $total_biaya += $tarif * $putaran;
                    $itemsPayload[] = [
                        'id_layanan' => (int) $svc['id'],
                        'berat' => $qtyRaw,
                    ];
                } elseif ($mode === 'per_kg') {
                    $total_biaya += (int) round($tarif * $qtyRaw);
                    $itemsPayload[] = [
                        'id_layanan' => (int) $svc['id'],
                        'berat' => $qtyRaw,
                    ];
                } else {
                    $unitQty = max(1, (int) round($qtyRaw));
                    $total_biaya += $tarif * $unitQty;
                    $itemsPayload[] = [
                        'id_layanan' => (int) $svc['id'],
                        'jumlah' => $unitQty,
                    ];
                }
            }

            // Layanan tambahan (ADDITIONAL)
            $addon_rows = [];
            foreach (($_POST['addon'] ?? []) as $aid => $aqty) {
                $aid = (int) $aid;
                $aqty = (int) $aqty;
                if ($aqty <= 0) {
                    continue;
                }
                $svc = $serviceMap[$aid] ?? null;
                if ($svc && ($svc['kategori'] ?? '') === 'ADDITIONAL' && !empty($svc['aktif'])) {
                    $addon_rows[] = [
                        'id' => $aid,
                        'qty' => $aqty,
                    ];
                    $total_biaya += (int) $svc['tarif'] * $aqty;
                }
            }

            $paymentMethod = strtolower(trim((string) ($_POST['jenis_pembayaran'] ?? 'cash')));
            if (!in_array($paymentMethod, ['cash', 'qris'], true)) {
                $trx_error = 'Metode pembayaran harus Cash atau QRIS.';
            }

            $paidInputRaw = $_POST['jumlah_dibayar'] ?? '';
            $paidAmount = $paymentMethod === 'qris'
                ? $total_biaya
                : ($paidInputRaw !== '' ? (int) $paidInputRaw : $total_biaya);

            if ($trx_error === '' && $paidAmount < $total_biaya) {
                $trx_error = 'Jumlah dibayar kurang dari total tagihan (' . format_rupiah($total_biaya) . ').';
            }

            if ($trx_error === '') {
                $saved_inv = db_save_transaction([
                    'nama' => $nama,
                    'wa' => $wa,
                    'items' => $itemsPayload,
                    'addons' => $addon_rows,
                    'total_bayar' => $total_biaya,
                    'metode' => $paymentMethod,
                    'jumlah_dibayar' => $paidAmount,
                ]);

                if (!$saved_inv) {
                    $db_err = $GLOBALS['kino_last_db_error'] ?? '';
                    $trx_error = 'Transaksi GAGAL tersimpan ke database'
                        . ($db_err !== '' ? ': ' . $db_err : '. Periksa koneksi database.');
                } else {
                    $lastTx = $GLOBALS['kino_last_tx_data'] ?? [];
                    $kembalian = (int) ($lastTx['uang_kembalian'] ?? 0);
                    $_SESSION['last_tx_flash'] = 'Invoice ' . $saved_inv . ' tersimpan ('
                        . strtoupper($paymentMethod) . ' ' . format_rupiah((int) ($lastTx['total_bayar'] ?? $total_biaya))
                        . ($kembalian > 0 ? ', kembalian ' . format_rupiah($kembalian) : '')
                        . ').';
                    header('Location: index.php?toast=saved');
                    exit;
                }
            }
        }
    }
}

$scan_code = trim((string) ($_GET['scan_member'] ?? ''));
$prefilled_member = null;
if ($scan_code !== '') {
    foreach ($_SESSION['members'] ?? [] as $m) {
        if (strcasecmp((string) $m['kode_kartu'], $scan_code) === 0) {
            $prefilled_member = $m;
            break;
        }
    }
}

$page_title = 'Transaksi Baru - Kino Coin Laundry';
$app_role = 'kasir';
$active_tab = 'transaksi';
$page_class = 'page-narrow';

require_once __DIR__ . '/../includes/header.php';

$main_services = array_values(array_filter(
    $_SESSION['services'] ?? [],
    static fn(array $service): bool => ($service['kategori'] ?? '') !== 'ADDITIONAL' && !empty($service['aktif'])
));
if ($trx_error === '' && $main_services === []) {
    $trx_error = 'Katalog layanan belum tersedia. Muat ulang halaman atau hubungi Pemilik.';
}
$addon_services = array_values(array_filter(
    $_SESSION['services'] ?? [],
    static fn(array $s): bool => ($s['kategori'] ?? '') === 'ADDITIONAL' && !empty($s['aktif'])
));
$fold_service = null;
foreach ($main_services as $ms) {
    if (stripos((string) $ms['nama'], 'lipat') !== false) {
        $fold_service = $ms;
        break;
    }
}
$fold_rate = (int) ($fold_service['tarif'] ?? 1500);
$postedDropOffFoldChecked = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !empty($_POST['dropoff_tambah_lipat']));
$postedDropOffFoldWeight = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['dropoff_berat_lipat']))
    ? (string) $_POST['dropoff_berat_lipat']
    : '';
?>

<div style="margin-bottom: 12px; font-size: 12px; color: var(--text-muted); display: flex; justify-content: space-between; align-items: center;">
    <div>
        <strong style="color: var(--text-main);">Transaksi Baru</strong>
        <span>• Kasir: <?= htmlspecialchars((string) $user_name, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <span style="font-size: 11px;"><?= date('d/m/Y H.i.s') ?></span>
</div>

<form action="transaksi-baru.php" method="POST" id="formTransaksiBaru">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_trx">

    <?php if ($trx_error !== ''): ?>
    <div style="background:#fee2e2; border:1px solid #fca5a5; color:#dc2626; padding:12px 14px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:14px;">
        <?= htmlspecialchars($trx_error, ENT_QUOTES, 'UTF-8') ?>
    </div>
    <?php endif; ?>

    <!-- Card 1: Data Pelanggan -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
            <label class="form-label" style="margin-bottom: 0;">Pelanggan *</label>
            <div style="display: flex; gap: 6px;">
                <button type="button" class="btn btn-outline" style="width: auto; padding: 4px 10px; font-size: 11px;" onclick="openModal('modalScanQr')">
                    <?= get_icon('camera', 14) ?> Scan Kartu
                </button>
                <button type="button" class="btn btn-outline" style="width: auto; padding: 4px 10px; font-size: 11px;" onclick="openModal('modalNewMember')">
                    + Pelanggan Baru
                </button>
            </div>
        </div>

        <div id="memberSelectedBadge" style="display: <?= $prefilled_member ? 'block' : 'none' ?>; background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; padding: 8px 12px; border-radius: 8px; font-size: 12px; margin-bottom: 10px;">
            <?= $prefilled_member ? 'Member Terpilih: <strong>' . htmlspecialchars((string) $prefilled_member['nama'], ENT_QUOTES, 'UTF-8') . '</strong> (' . htmlspecialchars((string) $prefilled_member['kode_kartu'], ENT_QUOTES, 'UTF-8') . ')' : '' ?>
        </div>

        <div style="position: relative;">
            <input type="text" id="inputPelangganNama" name="nama_pelanggan" class="form-control" placeholder="Ketik nama / WA / scan kartu..." value="<?= htmlspecialchars((string) ($prefilled_member['nama'] ?? ($_POST['nama_pelanggan'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" autocomplete="off" required>
            <div id="customerSuggestBox" style="display: none; position: absolute; top: 100%; left: 0; right: 0; background: white; border: 1.5px solid var(--primary-light); border-radius: 8px; box-shadow: var(--shadow-lg); z-index: 30; max-height: 180px; overflow-y: auto;"></div>
        </div>

        <div class="form-group" style="margin-top: 10px; margin-bottom: 0;">
            <label class="form-label">Nomor WhatsApp *</label>
            <input type="text" id="inputPelangganWA" name="wa_pelanggan" class="form-control" value="<?= htmlspecialchars((string) ($prefilled_member['wa'] ?? ($_POST['wa_pelanggan'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" placeholder="08123456789" inputmode="numeric" pattern="[0-9]{9,15}" title="Nomor WhatsApp hanya boleh berisi 9-15 digit angka" oninput="this.value = this.value.replace(/[^0-9]/g, '')" required>
        </div>
    </div>

    <!-- Card 2: Pemilihan Layanan -->
    <div class="card">
        <label class="form-label">Pilih Cepat Layanan</label>
        <div class="filter-scroll" id="quickServiceChips" style="margin-bottom: 8px;">
            <button type="button" class="chip" data-category="cuci" onclick="selectServiceByCategory('cuci', this)">Cuci</button>
            <button type="button" class="chip" data-category="kering" onclick="selectServiceByCategory('kering', this)">Kering</button>
            <button type="button" class="chip" data-category="cuci kering" onclick="selectServiceByCategory('cuci kering', this)">Cuci + Kering</button>
            <button type="button" class="chip" data-category="drop off" onclick="selectServiceByCategory('drop off', this)">Drop Off</button>
            <button type="button" class="chip" data-category="lipat" onclick="selectServiceByCategory('lipat', this)">Lipat</button>
        </div>

        <label class="form-label" style="font-size: 11px; color: var(--text-muted); margin-bottom: 6px;">Paket Gabungan (Ditotal Dalam 1 Nota)</label>
        <div class="filter-scroll" id="comboPackageChips" style="margin-bottom: 10px;">
            <button type="button" class="chip chip-combo" data-combo="drop_lipat" onclick="applyComboPackage('drop_lipat', this)">+ Drop + Lipat (1 Nota)</button>
            <button type="button" class="chip chip-combo" data-combo="drop_kering_lipat" onclick="applyComboPackage('drop_kering_lipat', this)">+ Drop + Kering + Lipat (1 Nota)</button>
        </div>
        <div id="comboPackageHint" class="package-hint" style="display: none; margin-bottom: 12px;">
            <strong>Mode Gabungan 1 Nota:</strong> seluruh item di bawah akan ditotal menjadi satu tagihan &amp; satu invoice, termasuk koin mesin jika ada layanan koin (berlaku untuk Cash maupun QRIS).
        </div>

        <div class="form-group">
            <label class="form-label">Paket Layanan Utama *</label>
            <select name="service_id" id="serviceSelect" class="form-control" required>
                <?php
                $defaultSvcId = (int) ($main_services[0]['id'] ?? 0);
                foreach ($main_services as $sCandidate) {
                    if (stripos((string) $sCandidate['nama'], 'cuci kering') !== false && !is_dropoff_service_name((string) $sCandidate['nama'])) {
                        $defaultSvcId = (int) $sCandidate['id'];
                        break;
                    }
                }
                $postedSvcId = (int) ($_POST['service_id'] ?? $defaultSvcId);
                foreach ($main_services as $s):
                    $isDropOption = !empty($s['is_dropoff']) || is_dropoff_service_name((string) $s['nama']);
                ?>
                    <option value="<?= (int) $s['id'] ?>"
                            data-price="<?= (int) $s['tarif'] ?>"
                            data-category="<?= htmlspecialchars((string) $s['kategori'], ENT_QUOTES, 'UTF-8') ?>"
                            data-unit="<?= htmlspecialchars((string) $s['satuan'], ENT_QUOTES, 'UTF-8') ?>"
                            data-mode="<?= htmlspecialchars((string) ($s['pricing_mode'] ?? 'block'), ENT_QUOTES, 'UTF-8') ?>"
                            data-is-dropoff="<?= $isDropOption ? '1' : '0' ?>"
                            data-coins="<?= (int) ($s['jumlah_koin'] ?? 0) ?>"
                            data-standard-weight="<?= htmlspecialchars((string) ($s['berat_standar'] ?? ($isDropOption ? '7.0' : '7.5')), ENT_QUOTES, 'UTF-8') ?>"
                            data-has-wash="<?= (int) ($s['koin_cuci_req'] ?? 0) ?>"
                            data-has-dry="<?= (int) ($s['koin_kering_req'] ?? 0) ?>"
                            <?= ((int) $s['id'] === $postedSvcId ? 'selected' : '') ?>>
                        <?= htmlspecialchars((string) $s['nama'], ENT_QUOTES, 'UTF-8') ?> — <?= format_rupiah((int) $s['tarif']) ?> (<?= htmlspecialchars((string) $s['satuan'], ENT_QUOTES, 'UTF-8') ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" id="qtyFieldLabel">Kuantitas (<span id="qtyUnitLabel">kg</span>) *</label>
            <div style="display: flex; align-items: center; gap: 10px;">
                <button type="button" class="btn btn-outline" style="width: 44px; height: 44px; padding: 0; font-size: 20px;" onclick="changeQty(-1)">-</button>
                <input type="number" min="0.5" step="0.5" id="qtyInput" name="qty" class="form-control" value="<?= htmlspecialchars((string) ($_POST['qty'] ?? '1'), ENT_QUOTES, 'UTF-8') ?>" style="text-align: center; font-size: 16px; font-weight: 800;" required>
                <button type="button" class="btn btn-outline" style="width: 44px; height: 44px; padding: 0; font-size: 20px;" onclick="changeQty(1)">+</button>
            </div>
            <input type="hidden" id="cyclesInput" name="putaran" value="1">
            <div id="putaranHint" style="display: none; margin-top: 8px; font-size: 11px; color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 7px 10px;"></div>

            <!-- Opsi Khusus Drop Off: Checkbox Tambah Lipat (Rp 1.500/kg, input desimal 0.1 kg) -->
            <div id="dropOffFoldSection" style="display: none; margin-top: 12px; background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 12px; padding: 12px;">
                <label for="dropOffAddFoldCheckbox" style="display: flex; align-items: center; justify-content: space-between; gap: 10px; cursor: pointer; margin: 0;">
                    <span style="display: flex; align-items: center; gap: 10px;">
                        <input type="checkbox" id="dropOffAddFoldCheckbox" name="dropoff_tambah_lipat" value="1" <?= $postedDropOffFoldChecked ? 'checked' : '' ?> style="width: 20px; height: 20px; accent-color: var(--primary); cursor: pointer;">
                        <span>
                            <strong style="font-size: 13px; color: var(--text-main); display: block;">Tambah Lipat</strong>
                            <span style="font-size: 11px; color: var(--text-muted);">Opsional sesuai permintaan pelanggan (+ <?= format_rupiah($fold_rate) ?>/kg)</span>
                        </span>
                    </span>
                    <span class="badge badge-token" style="font-size: 10.5px;">+<?= format_rupiah($fold_rate) ?>/kg</span>
                </label>

                <div id="dropOffFoldWeightGroup" style="display: <?= $postedDropOffFoldChecked ? 'block' : 'none' ?>; margin-top: 10px; padding-top: 10px; border-top: 1px dashed var(--border);">
                    <label class="form-label" for="dropOffFoldWeightInput" style="font-size: 12px;">Berat Cucian untuk Lipat (kg) *</label>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <input type="number" id="dropOffFoldWeightInput" name="dropoff_berat_lipat" class="form-control" min="0.1" step="0.1" value="<?= htmlspecialchars($postedDropOffFoldWeight, ENT_QUOTES, 'UTF-8') ?>" placeholder="Contoh: 3.2" style="font-weight: 800;">
                        <span id="dropOffFoldFeePreview" style="font-size: 12px; font-weight: 800; color: var(--primary-dark); white-space: nowrap;">Rp 0</span>
                    </div>
                    <span style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 4px;">Bisa desimal sesuai timbangan (misal 3.2 kg).</span>
                </div>
            </div>
        </div>

        <!-- Layanan Tambahan Multi-Item dalam 1 Nota (opsional, mis. Drop Off + Kering + Lipat) -->
        <div style="margin-top: 14px; padding-top: 12px; border-top: 1px dashed var(--border);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; gap: 8px; flex-wrap: wrap;">
                <span style="font-size: 12px; font-weight: 700; color: var(--text-muted);">Gabung Layanan Lain dalam 1 Nota (opsional)</span>
                <div style="display: flex; gap: 6px; align-items: center;">
                    <button type="button" id="btnSyncExtraWeight" class="btn btn-outline" style="width: auto; padding: 4px 10px; font-size: 11px; display: none;" onclick="syncAllExtraWeights()">
                        Samakan Berat
                    </button>
                    <button type="button" class="btn btn-outline" style="width: auto; padding: 4px 10px; font-size: 11px;" onclick="addExtraServiceRow()">
                        + Tambah Item Layanan
                    </button>
                </div>
            </div>
            <div id="extraServicesContainer"></div>
        </div>

        <?php if (!empty($addon_services)):
            $postedAddons = is_array($_POST['addon'] ?? null) ? $_POST['addon'] : [];
        ?>
        <div style="margin-top: 16px; padding-top: 16px; border-top: 1px dashed var(--border-color, #e2e8f0);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                <label class="form-label" style="margin-bottom: 0;">Produk Tambahan / Additional (opsional)</label>
                <span style="font-size: 11px; color: var(--text-muted);">Sabun • Softener • Kresek</span>
            </div>
            <?php foreach ($addon_services as $a):
                $postedAddonVal = max(0, (int) ($postedAddons[$a['id']] ?? 0));
            ?>
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 9px 0; border-bottom: 1px solid #f1f5f9;">
                <div>
                    <div style="font-size: 13px; font-weight: 700;"><?= htmlspecialchars((string) $a['nama'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div style="font-size: 11px; color: var(--text-muted);"><?= format_rupiah((int) $a['tarif']) ?> / <?= htmlspecialchars((string) $a['satuan'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div style="display: flex; align-items: center; gap: 6px;">
                    <button type="button" class="btn btn-outline" style="width: 34px; height: 34px; padding: 0; font-size: 16px;" onclick="changeAddon(<?= (int) $a['id'] ?>, -1)">-</button>
                    <input type="number" min="0" step="1" id="addonInput<?= (int) $a['id'] ?>" name="addon[<?= (int) $a['id'] ?>]" class="form-control" value="<?= $postedAddonVal ?>" style="width: 52px; text-align: center; font-weight: 800; padding: 6px;" oninput="clampAddon(this)">
                    <button type="button" class="btn btn-outline" style="width: 34px; height: 34px; padding: 0; font-size: 16px;" onclick="changeAddon(<?= (int) $a['id'] ?>, 1)">+</button>
                    <span id="addonSubtotal<?= (int) $a['id'] ?>" style="font-size: 12px; font-weight: 700; min-width: 74px; text-align: right; color: var(--text-muted);">Rp 0</span>
                </div>
            </div>
            <?php endforeach; ?>
            <div style="display: flex; justify-content: space-between; margin-top: 10px; font-size: 12px; font-weight: 700;">
                <span style="color: var(--text-muted);">Subtotal produk tambahan</span>
                <span id="addonTotalDisplay">Rp 0</span>
            </div>
        </div>
        <?php endif; ?>

        <div id="kuantitasErrorAlert" style="display: none; color: #dc2626; font-size: 12px; font-weight: 700; margin-top: 6px;">
            Kuantitas harus &gt; 0
        </div>
    </div>

    <!-- Card 3: Rincian Koin & Metode Pembayaran (Cash / QRIS) -->
    <div class="card">
        <div id="tokenInputSection">
            <div class="card-title">
                <span>Kebutuhan Koin Mesin</span>
                <span style="font-size: 11px; color: var(--text-muted);">Otomatis Sistem</span>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--border);">
                <div>
                    <strong>Coin Cuci</strong>
                    <div id="coinWashRate" style="font-size: 11px; color: var(--text-muted);">@ Rp 7.000 / pcs</div>
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <input type="number" min="0" id="coinWashInput" name="koin_cuci" class="form-control" value="1" style="width: 65px; text-align: center; font-weight: 800;" readonly>
                    <span id="subtotalWashDisplay" style="font-size: 13px; font-weight: 700; min-width: 85px; text-align: right;">Rp 7.000</span>
                </div>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 0; margin-bottom: 8px;">
                <div>
                    <strong>Coin Kering</strong>
                    <div id="coinDryRate" style="font-size: 11px; color: var(--text-muted);">@ Rp 10.000 / pcs</div>
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <input type="number" min="0" id="coinDryInput" name="koin_kering" class="form-control" value="1" style="width: 65px; text-align: center; font-weight: 800;" readonly>
                    <span id="subtotalDryDisplay" style="font-size: 13px; font-weight: 700; min-width: 85px; text-align: right;">Rp 10.000</span>
                </div>
            </div>

            <div id="qrisCoinNotice" style="display: none; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: var(--radius-md); padding: 9px 12px; color: #1e40af; font-size: 12px; margin-bottom: 12px;">
                <strong>QRIS Tetap Pakai Koin:</strong> pembayaran non-tunai berhasil tetap mengeluarkan <strong id="qrisCoinCountText">0 koin mesin</strong> sesuai layanan di atas.
            </div>
        </div>

        <div id="tunaiAlertBox" style="display: none; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: var(--radius-md); padding: 10px 12px; color: #15803d; font-size: 12px; margin-bottom: 12px;">
            <strong>Layanan Non-Koin</strong> — Drop Off / Lipat / Retail (tidak memakai koin mesin; berlaku untuk Cash maupun QRIS).
        </div>

        <?php
        $postedMethod = strtolower((string) ($_POST['jenis_pembayaran'] ?? 'cash')) === 'qris' ? 'qris' : 'cash';
        $postedPaid = isset($_POST['jumlah_dibayar']) && $_POST['jumlah_dibayar'] !== '' ? (int) $_POST['jumlah_dibayar'] : 16000;
        ?>
        <div class="form-group">
            <label class="form-label">Metode Pembayaran *</label>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                <label class="chip" id="payChipCash" style="justify-content:center; padding:10px; font-size:13px; cursor:pointer;">
                    <input type="radio" name="jenis_pembayaran" value="cash" <?= $postedMethod === 'cash' ? 'checked' : '' ?> style="display:none;"> Cash (Tunai)
                </label>
                <label class="chip" id="payChipQris" style="justify-content:center; padding:10px; font-size:13px; cursor:pointer;">
                    <input type="radio" name="jenis_pembayaran" value="qris" <?= $postedMethod === 'qris' ? 'checked' : '' ?> style="display:none;"> QRIS
                </label>
            </div>
        </div>

        <div class="form-group" id="cashPaidGroup">
            <label class="form-label" for="paidAmountInput">Uang Diterima (Rp) *</label>
            <input type="number" id="paidAmountInput" name="jumlah_dibayar" class="form-control" min="0" step="100" value="<?= $postedPaid ?>" required>
            <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:8px;">
                <button type="button" class="chip" style="font-size:11px; padding:4px 10px;" onclick="setExactCash()">Uang Pas</button>
                <button type="button" class="chip" style="font-size:11px; padding:4px 10px;" onclick="setCashAmount(20000)">20rb</button>
                <button type="button" class="chip" style="font-size:11px; padding:4px 10px;" onclick="setCashAmount(50000)">50rb</button>
                <button type="button" class="chip" style="font-size:11px; padding:4px 10px;" onclick="setCashAmount(100000)">100rb</button>
            </div>
        </div>

        <div id="invoiceBreakdownBox" style="background: #ffffff; border: 1px solid var(--border); border-radius: var(--radius-md); padding: 12px 14px; margin-top: 10px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                <span style="font-size: 11.5px; font-weight: 800; color: var(--primary-dark); text-transform: uppercase; letter-spacing: 0.4px;">Ringkasan Item (1 Nota)</span>
                <span id="invoiceItemCountBadge" class="badge badge-token" style="font-size: 10px;">1 item</span>
            </div>
            <div id="invoiceBreakdownList" style="font-size: 12px; line-height: 1.6;"></div>
        </div>

        <div style="background: #f8fafc; border: 1.5px dashed var(--border); border-radius: var(--radius-md); padding: 14px; margin-top: 10px;">
            <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 6px;">
                <span>Total Tagihan (1 Nota):</span>
                <strong id="totalBillDisplay" style="font-size: 15px;">Rp 16.000</strong>
            </div>
            <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 8px;">
                <span>Total Dibayar:</span>
                <strong id="totalPaidDisplay" style="color: var(--primary); font-size: 15px;">Rp 16.000</strong>
            </div>
            <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border); padding-top: 8px;">
                <span style="font-size: 12px; font-weight: 700;">Status &amp; Kembalian:</span>
                <span id="statusBadgeDisplay" class="badge badge-lunas">Lunas (pas)</span>
            </div>
        </div>
    </div>

    <div style="display: flex; gap: 10px; margin-top: 6px;">
        <a href="index.php" class="btn btn-outline" style="width: 35%;">Batal</a>
        <button type="submit" class="btn btn-primary" style="width: 65%;">Simpan Transaksi</button>
    </div>
</form>

<!-- Modal Pelanggan Baru -->
<div class="sheet-overlay" id="modalNewMember">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Pelanggan Baru</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalNewMember')">&times;</button>
        </div>

        <form id="formNewMemberModal" method="POST" action="transaksi-baru.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="quick_member">
            <div class="form-group">
                <label class="form-label">Nama Lengkap *</label>
                <input type="text" id="modalMemberNama" name="quick_nama" class="form-control" placeholder="Contoh: Dewi Lestari" required>
            </div>
            <div class="form-group">
                <label class="form-label">Nomor WhatsApp *</label>
                <input type="text" id="modalMemberWA" name="quick_wa" class="form-control" placeholder="Contoh: 08155556666" inputmode="numeric" pattern="[0-9]{9,15}" title="Nomor WhatsApp hanya boleh berisi 9-15 digit angka" oninput="this.setCustomValidity(''); this.value = this.value.replace(/[^0-9]/g, '')" required>
            </div>
            <div class="form-group">
                <label class="form-label">Password Portal Pelanggan (opsional)</label>
                <input type="password" name="quick_password" class="form-control" placeholder="Kosongkan jika pelanggan daftar mandiri nanti" minlength="8" maxlength="72">
                <span style="font-size: 11px; color: var(--text-muted);">Kartu QR member otomatis dibuat.</span>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 18px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalNewMember')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Scan QR -->
<div class="sheet-overlay" id="modalScanQr">
    <div class="sheet-card">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Scan QR Kartu Pelanggan</h3>
            <button type="button" class="sheet-close" onclick="closeModal('modalScanQr')">&times;</button>
        </div>

        <div id="qrViewfinder" style="width: 100%; border: 2.5px dashed #ea580c; border-radius: 16px;
            background: rgba(234, 88, 12, 0.05); display: flex; flex-direction: column;
            align-items: center; justify-content: center; margin-bottom: 12px;
            padding: 12px; position: relative; overflow: hidden; min-height: 180px;">
            <div id="cameraReader" style="width: 100%; max-width: 240px; margin: 0 auto;"></div>
            <div id="qrStatusText" style="font-size: 12px; font-weight: 700; color: #ea580c; text-align: center; margin-top: 8px;">
                Arahkan QR ke kamera...
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Atau ketik kode kartu / nomor WA manual:</label>
            <input type="text" id="qrManualInput" class="form-control" placeholder="Contoh: KC-P-0001" value="">
        </div>

        <div style="display: flex; gap: 10px; margin-top: 14px;">
            <button type="button" class="btn btn-outline" onclick="closeModal('modalScanQr')">Tutup</button>
            <button type="button" class="btn btn-primary" onclick="applyScannedCode()">Gunakan Kode</button>
        </div>
    </div>
</div>

<?php if (!empty($_GET['toast'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var messages = {
        member_saved: ['Pelanggan baru tersimpan di database', 'success'],
        member_exists: ['Nomor WA sudah terdaftar, memakai data lama', 'info'],
        member_invalid: ['Nama dan nomor WhatsApp tidak valid', 'error'],
        member_password: ['Password pelanggan harus 8-72 karakter', 'error'],
        member_failed: ['Gagal menyimpan pelanggan ke database', 'error'],
        csrf_invalid: ['Sesi formulir kedaluwarsa, silakan coba ulang', 'error']
    };
    var key = <?= json_encode($_GET['toast']) ?>;
    var item = messages[key];
    if (item && typeof showToast === 'function') showToast(item[0], item[1]);
});
</script>
<?php endif; ?>

<script>
window.__MAIN_SERVICES = <?= json_encode(array_map(
    static fn(array $s): array => [
        'id' => (int) $s['id'],
        'nama' => (string) $s['nama'],
        'tarif' => (int) $s['tarif'],
        'satuan' => (string) $s['satuan'],
        'kategori' => (string) $s['kategori'],
        'mode' => (string) ($s['pricing_mode'] ?? 'block'),
        'is_dropoff' => !empty($s['is_dropoff']) || is_dropoff_service_name((string) $s['nama']),
        'coins' => (int) ($s['jumlah_koin'] ?? 0),
        'std_weight' => (float) ($s['berat_standar'] ?? ((!empty($s['is_dropoff']) || is_dropoff_service_name((string) $s['nama'])) ? 7.0 : 7.5)),
        'has_wash' => (int) ($s['koin_cuci_req'] ?? 0),
        'has_dry' => (int) ($s['koin_kering_req'] ?? 0),
    ],
    $main_services
), JSON_UNESCAPED_UNICODE) ?>;

window.__FOLD_SERVICE = <?= json_encode([
    'id' => (int) ($fold_service['id'] ?? 0),
    'nama' => (string) ($fold_service['nama'] ?? 'Lipat'),
    'tarif' => $fold_rate,
], JSON_UNESCAPED_UNICODE) ?>;

window.__POSTED_DROPOFF_FOLD = <?= json_encode([
    'checked' => $postedDropOffFoldChecked,
    'weight' => $postedDropOffFoldWeight,
], JSON_UNESCAPED_UNICODE) ?>;

window.__ADDON_SERVICES = <?= json_encode(array_map(
    static fn(array $a): array => ['id' => (int) $a['id'], 'nama' => (string) $a['nama'], 'tarif' => (int) $a['tarif'], 'satuan' => (string) $a['satuan']],
    $addon_services
), JSON_UNESCAPED_UNICODE) ?>;
<?php
$postedExtras = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && is_array($_POST['extra_service_id'] ?? null)) {
    $postedExtraIds = $_POST['extra_service_id'];
    $postedExtraQtys = is_array($_POST['extra_qty'] ?? null) ? $_POST['extra_qty'] : [];
    foreach ($postedExtraIds as $idx => $exId) {
        $eid = (int) $exId;
        $eqty = (float) ($postedExtraQtys[$idx] ?? 1);
        if ($eid > 0 && $eqty > 0) {
            $postedExtras[] = ['id' => $eid, 'qty' => $eqty];
        }
    }
}
?>
window.__POSTED_EXTRAS = <?= json_encode($postedExtras, JSON_UNESCAPED_UNICODE) ?>;
window.__POSTED_PAID = <?= (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['jumlah_dibayar']) && $_POST['jumlah_dibayar'] !== '') ? (int) $_POST['jumlah_dibayar'] : 'null' ?>;
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
