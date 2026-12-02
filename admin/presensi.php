<?php
$page_title = 'Presensi Kasir - Kino Coin Laundry';
$app_role = 'pemilik';
$active_tab = 'presensi';

require_once __DIR__ . '/../includes/header.php';

$filter = (string) ($_GET['filter'] ?? 'Hari Ini');
$raw_logs = $_SESSION['presensi'] ?? [];
$attendanceToday = $_SESSION['attendance_today'] ?? [];

$today = date('Y-m-d');
$sevenDaysAgo = date('Y-m-d', strtotime('-6 days'));
$currentMonth = date('Y-m');
$lastMonth = date('Y-m', strtotime('first day of last month'));

if ($filter === 'Hari Ini') {
    $logs = array_values(array_filter($raw_logs, static function (array $p) use ($today): bool {
        return ($p['status'] ?? '') === 'Berjalan' || ($p['filter_date'] ?? '') === $today;
    }));
} elseif ($filter === '7 Hari') {
    $logs = array_values(array_filter($raw_logs, static function (array $p) use ($sevenDaysAgo, $today): bool {
        $d = (string) ($p['filter_date'] ?? '');
        return $d >= $sevenDaysAgo && $d <= $today;
    }));
} elseif ($filter === 'Bulan Ini') {
    $logs = array_values(array_filter($raw_logs, static function (array $p) use ($currentMonth): bool {
        return str_starts_with((string) ($p['filter_date'] ?? ''), $currentMonth);
    }));
} elseif ($filter === 'Bulan Lalu') {
    $logs = array_values(array_filter($raw_logs, static function (array $p) use ($lastMonth): bool {
        return str_starts_with((string) ($p['filter_date'] ?? ''), $lastMonth);
    }));
} elseif ($filter === 'Terlambat') {
    $logs = array_values(array_filter($raw_logs, static function (array $p): bool {
        return !empty($p['terlambat']);
    }));
} elseif ($filter === 'Selisih') {
    $logs = array_values(array_filter($raw_logs, static function (array $p): bool {
        return ($p['status'] ?? '') === 'Selesai' && ((int) ($p['selisih'] ?? 0)) !== 0;
    }));
} else {
    $logs = array_values($raw_logs);
}

$lateTotal = count(array_filter($raw_logs, static fn(array $p): bool => !empty($p['terlambat'])));
$selisihTotal = count(array_filter($raw_logs, static fn(array $p): bool => ($p['status'] ?? '') === 'Selesai' && ((int) ($p['selisih'] ?? 0)) !== 0));
?>

<script>
window.__CURRENT_PRESENSI_LOGS = <?= json_encode(array_values($logs), JSON_UNESCAPED_UNICODE) ?>;
window.__CURRENT_PRESENSI_PERIODE = <?= json_encode($filter, JSON_UNESCAPED_UNICODE) ?>;
</script>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
    <div>
        <h2 style="font-size: 16px; font-weight: 800;">Presensi &amp; Keterlambatan Kasir</h2>
        <span style="font-size: 11px; color: var(--text-muted);">
            Toleransi <?= SHIFT_LATE_TOLERANCE_MINUTES ?> menit • <?= count($logs) ?> data ditampilkan
        </span>
    </div>
    <button type="button" class="btn btn-outline" style="width: auto; padding: 6px 12px; font-size: 12px;" onclick="exportPresensiCSV()">
        <?= get_icon('export', 14) ?> Export
    </button>
</div>

<?php if ($attendanceToday !== []): ?>
<!-- Pantauan Jadwal & Ketepatan Hadir Hari Ini -->
<div class="card" style="margin-bottom: 14px; padding: 14px;">
    <div class="card-title" style="margin-bottom: 10px;">
        <span>Pantauan Jadwal Hari Ini (<?= date('d M Y') ?>)</span>
        <span style="font-size: 11px; color: var(--text-muted);"><?= count($attendanceToday) ?> penugasan</span>
    </div>
    <?php foreach ($attendanceToday as $at):
        $st = (string) ($at['status_kehadiran'] ?? 'Menunggu Check-in');
        $menit = (int) ($at['menit_terlambat'] ?? 0);
        if ($st === 'Tepat Waktu') {
            $badgeClass = 'badge-lunas';
            $badgeText = 'Tepat Waktu';
        } elseif ($st === 'Terlambat') {
            $badgeClass = 'badge-kurang';
            $badgeText = 'Terlambat ' . format_durasi_menit($menit);
        } elseif ($st === 'Belum Hadir') {
            $badgeClass = 'badge-kurang';
            $badgeText = 'Belum Hadir (+' . format_durasi_menit($menit) . ')';
        } elseif ($st === 'Tidak Hadir') {
            $badgeClass = 'badge-kurang';
            $badgeText = 'Tidak Hadir (Alpha)';
        } elseif ($st === 'Menunggu Check-in') {
            $badgeClass = 'badge-proses';
            $badgeText = 'Menunggu Check-in';
        } else {
            $badgeClass = 'badge-tunai';
            $badgeText = 'Belum Mulai';
        }
    ?>
    <div style="background:#f8fafc; border:1px solid var(--border); border-radius:10px; padding:10px 12px; margin-bottom:8px;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
            <div>
                <strong style="font-size:13px; color:var(--text-main);"><?= htmlspecialchars((string) $at['nama_kasir'], ENT_QUOTES, 'UTF-8') ?></strong>
                <span style="font-size:11px; color:var(--text-muted); margin-left:6px;">
                    <?= htmlspecialchars((string) $at['nama_shift'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) $at['jam_mulai'], ENT_QUOTES, 'UTF-8') ?>–<?= htmlspecialchars((string) $at['jam_selesai'], ENT_QUOTES, 'UTF-8') ?>)
                </span>
            </div>
            <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($badgeText, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <?php if (!empty($at['jam_masuk']) || !empty($at['catatan'])): ?>
        <div style="font-size:11px; color:var(--text-muted); margin-top:4px;">
            <?php if (!empty($at['jam_masuk'])): ?>
                Masuk: <strong><?= htmlspecialchars((string) $at['jam_masuk'], ENT_QUOTES, 'UTF-8') ?></strong>
                • Keluar: <strong><?= htmlspecialchars((string) ($at['jam_keluar'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></strong>
            <?php endif; ?>
            <?php if (!empty($at['catatan'])): ?>
                <div>Catatan: <?= htmlspecialchars((string) $at['catatan'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="filter-scroll">
    <a href="presensi.php?filter=Hari+Ini" class="chip <?= $filter === 'Hari Ini' ? 'active' : '' ?>">Hari Ini</a>
    <a href="presensi.php?filter=Terlambat" class="chip <?= $filter === 'Terlambat' ? 'active' : '' ?>">Terlambat (<?= $lateTotal ?>)</a>
    <a href="presensi.php?filter=Selisih" class="chip <?= $filter === 'Selisih' ? 'active' : '' ?>">Selisih (<?= $selisihTotal ?>)</a>
    <a href="presensi.php?filter=7+Hari" class="chip <?= $filter === '7 Hari' ? 'active' : '' ?>">7 Hari</a>
    <a href="presensi.php?filter=Bulan+Ini" class="chip <?= $filter === 'Bulan Ini' ? 'active' : '' ?>">Bulan Ini</a>
    <a href="presensi.php?filter=Bulan+Lalu" class="chip <?= $filter === 'Bulan Lalu' ? 'active' : '' ?>">Bulan Lalu</a>
    <a href="presensi.php?filter=Semua" class="chip <?= $filter === 'Semua' ? 'active' : '' ?>">Semua</a>
</div>

<?php if (empty($logs)): ?>
    <div class="card" style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
        <div style="margin-bottom: 8px;"><?= get_icon('clock', 36, '#94a3b8') ?></div>
        <strong style="font-size: 14px; color: var(--text-main);">Tidak ada data presensi di periode ini</strong>
        <p style="font-size: 12px; margin-top: 4px;">Pilih filter lain untuk melihat log absensi kasir.</p>
    </div>
<?php else: ?>
    <?php foreach ($logs as $p):
        $isLate = !empty($p['terlambat']);
        $lateMin = (int) ($p['menit_terlambat'] ?? 0);
        $jadwalMulai = (string) ($p['jadwal_mulai'] ?? '');
        $isClosedLog = ($p['status'] ?? '') === 'Selesai';
        $selisihLog = (int) ($p['selisih'] ?? 0);
        $hasSelisihLog = $isClosedLog && $selisihLog !== 0;
        $cashLog = (int) ($p['total_cash'] ?? $p['total_sistem'] ?? 0);
        $qrisLog = (int) ($p['total_qris'] ?? 0);
        $sistemLog = (int) ($p['total_sistem'] ?? 0);
        $fisikLog = $p['total_fisik'] ?? null;
    ?>
    <div class="card" style="margin-bottom: 10px; padding: 14px;<?= $hasSelisihLog ? ' border-color: #fca5a5;' : '' ?>">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; gap: 8px; flex-wrap: wrap;">
            <div>
                <strong style="font-size: 14px; color: var(--text-main);"><?= htmlspecialchars((string) $p['kasir'], ENT_QUOTES, 'UTF-8') ?></strong>
                <span style="font-size: 11px; color: var(--text-muted); margin-left: 6px;">— <?= htmlspecialchars((string) $p['shift'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                <?php if ($isLate): ?>
                    <span class="badge badge-kurang">Terlambat <?= htmlspecialchars(format_durasi_menit($lateMin), ENT_QUOTES, 'UTF-8') ?></span>
                <?php else: ?>
                    <span class="badge badge-lunas">Tepat Waktu</span>
                <?php endif; ?>
                <?php if ($isClosedLog): ?>
                    <?php if ($selisihLog === 0): ?>
                        <span class="badge badge-lunas">Kas Sesuai</span>
                    <?php elseif ($selisihLog < 0): ?>
                        <span class="badge badge-kurang">Selisih -<?= format_rupiah(abs($selisihLog)) ?></span>
                    <?php else: ?>
                        <span class="badge badge-token">Lebih +<?= format_rupiah($selisihLog) ?></span>
                    <?php endif; ?>
                <?php endif; ?>
                <span class="badge <?= ($p['status'] ?? '') === 'Berjalan' ? 'badge-proses' : 'badge-lunas' ?>">
                    <?= htmlspecialchars((string) $p['status'], ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>
        </div>
        <div style="font-size: 12px; color: var(--text-muted); display: flex; justify-content: space-between; border-top: 1px dashed var(--border); padding-top: 8px; margin-top: 4px; flex-wrap: wrap; gap: 6px;">
            <span>Tanggal: <strong><?= htmlspecialchars((string) $p['tanggal'], ENT_QUOTES, 'UTF-8') ?></strong><?= $jadwalMulai !== '' ? ' • Jadwal: <strong>' . htmlspecialchars($jadwalMulai, ENT_QUOTES, 'UTF-8') . '</strong>' : '' ?></span>
            <span>Masuk: <strong><?= htmlspecialchars((string) $p['jam_masuk'], ENT_QUOTES, 'UTF-8') ?></strong> | Keluar: <strong><?= htmlspecialchars((string) ($p['jam_keluar'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></strong></span>
        </div>
        <div style="font-size: 11.5px; color: #334155; background: <?= $hasSelisihLog ? '#fef2f2' : '#f8fafc' ?>; border-radius: 8px; padding: 6px 10px; margin-top: 6px; display:flex; justify-content:space-between; flex-wrap:wrap; gap:6px;">
            <span>Cash: <strong><?= format_rupiah($cashLog) ?></strong> • QRIS: <strong><?= format_rupiah($qrisLog) ?></strong></span>
            <?php if ($isClosedLog): ?>
                <span>
                    Sistem: <strong><?= format_rupiah($sistemLog) ?></strong> • Fisik: <strong><?= $fisikLog !== null ? format_rupiah((int) $fisikLog) : '—' ?></strong>
                    • Selisih: <strong style="color:<?= $selisihLog < 0 ? '#dc2626' : ($selisihLog > 0 ? '#2563eb' : 'var(--success)') ?>;"><?= $selisihLog === 0 ? 'Rp 0' : (($selisihLog > 0 ? '+' : '-') . format_rupiah(abs($selisihLog))) ?></strong>
                </span>
            <?php endif; ?>
        </div>
        <?php if (!empty($p['catatan'])): ?>
            <div style="font-size: 11.5px; color: #475569; margin-top: 6px; background: #f8fafc; padding: 6px 10px; border-radius: 8px;">
                Catatan: <?= htmlspecialchars((string) $p['catatan'], ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
