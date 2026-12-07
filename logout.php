<?php
// Hapus data sesi login lalu arahkan pengguna kembali ke index.php
session_start();
$_SESSION['username'] = null;
$_SESSION['role'] = null;
header('Location: index.php?logout=1');
exit;
