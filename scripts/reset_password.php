<?php
// Skrip terminal (CLI) untuk mereset password akun staf (pemilik/kasir) langsung ke database.
// Cara pakai di terminal: php scripts/reset_password.php pemilik

// Cek keamanan: tolak dengan HTTP 403 Forbidden jika file ini coba dibuka lewat browser (wajib lewat terminal/CLI).
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}

// Muat konfigurasi koneksi database PostgreSQL dari backend/config/database.php.
require __DIR__.'/../backend/config/database.php';

// Ambil argumen pertama setelah nama file sebagai username target (misal 'pemilik'); kosongkan jika tidak diisi.
$username=$argv[1]??'';

// Jika username tidak diberikan saat menjalankan perintah, tampilkan petunjuk cara pakai ke error output lalu hentikan skrip.
if ($username==='') {fwrite(STDERR,"Usage: php scripts/reset_password.php USERNAME\n");exit(1);}

// Tampilkan prompt di terminal untuk meminta admin mengetik password baru bagi username tersebut.
echo "Password baru untuk $username: ";

// Baca input password yang diketik di terminal (STDIN) dan hapus spasi/enter di awal & akhir dengan trim().
$pass=trim(fgets(STDIN));

// Validasi panjang password: tolak dan hentikan skrip jika kurang dari 8 karakter.
if(strlen($pass)<8){fwrite(STDERR,"Minimal 8 karakter\n");exit(1);}

// Siapkan query SQL prepared statement untuk mengubah kolom password di tabel pengguna berdasarkan username (aman dari SQL injection).
$s=db()->prepare('UPDATE pengguna SET password=? WHERE username=?');

// Jalankan query sambil mengacak (hash) password baru memakai password_hash() sebelum disimpan ke database.
$s->execute([password_hash($pass,PASSWORD_DEFAULT),$username]);

// Cek jumlah baris yang berubah: jika > 0 berarti sukses diubah, jika 0 berarti username tidak ditemukan di tabel pengguna.
echo $s->rowCount()?"Password berhasil diubah\n":"Username tidak ditemukan\n";
