<?php
// Skrip keluar akun (logout) yang dipanggil dari modal konfirmasi #modalLogoutConfirm di includes/footer.php.
// Memulai sesi PHP, menghapus identitas sesi aktif ($_SESSION['username'] dan $_SESSION['role']),
// lalu mengarahkan ke index.php?logout=1 agar assets/js/app.js menampilkan toast notifikasi "Anda telah logout".
session_start();
$_SESSION['username'] = null;
$_SESSION['role'] = null;
header('Location: index.php?logout=1');
exit;
