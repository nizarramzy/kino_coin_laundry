# Kino Coin Laundry - Sistem Informasi Manajemen Operasional (PBL TI Polinema)

Aplikasi manajemen operasional laundry koin mandiri 24 jam berbasis web PHP Native dengan arsitektur modular, responsive mobile/desktop, dan integrasi REST API PostgreSQL / Supabase.

## Struktur Direktori

```text
kino_coin_laundry-git/
├── admin/                         <- Modul Pemilik / Owner
│   ├── index.php                  (Dashboard monitoring omset harian & audit shift)
│   ├── laporan.php                (Laporan transaksi, breakdown Cash/QRIS, grafik tren & export CSV)
│   ├── master.php                 (CRUD Master Layanan & Master Jadwal Shift + Roster Kasir)
│   ├── pelanggan.php              (Daftar pelanggan, edit profil, kartu QR & kirim OTP WA)
│   ├── presensi.php               (Log presensi kehadiran kasir dengan filter periode & export CSV)
│   └── users.php                  (Manajemen akun staf kasir & pemilik)
├── api/                           <- Router REST API JSON (`api/index.php`)
├── assets/
│   ├── css/style.css              (Desain mobile/desktop responsive + gaya cetak struk)
│   ├── img/                       (Logo Kino Coin Laundry)
│   └── js/
│       ├── api.js                 (Client API REST frontend)
│       ├── app.js                 (Kalkulator POS, QR generator/scanner, detail struk, export CSV)
│       └── vendor/                (Alpine.js, Html5-Qrcode, QRCode)
├── backend/
│   ├── config/
│   │   ├── database.example.php   (Contoh konfigurasi PostgreSQL lokal)
│   │   └── database.php           (Koneksi PostgreSQL via .env / database.local.php)
│   ├── controllers/               (Controller REST API modular)
│   ├── helpers/
│   │   └── PhoneHelper.php        (Normalisasi format nomor WhatsApp 08... / 62...)
│   ├── middleware/
│   │   └── session.php            (Konfigurasi cookie & keamanan sesi PHP)
│   ├── models/                    (Model tabel PostgreSQL)
│   └── test_connection.php        (Skrip CLI uji koneksi database)
├── database/
│   ├── migrations/
│   │   ├── 20261123_jadwal_multi_shift.sql
│   │   └── 20261202_password_reset_otp.sql
│   └── REBUILD_kino_coin_laundry2_FINAL.sql
├── includes/                      <- Template & helper reusable
│   ├── api_client.php             (Pemanggil controller backend in-process)
│   ├── data.php                   (Sinkronisasi sesi, helper shift, koin & status cucian)
│   ├── footer.php                 (Navigasi bawah/sidebar & modal konfirmasi logout)
│   ├── header.php                 (Header aplikasi & injeksi data aman ke JS)
│   ├── helpers.php                (Query helper SQLSTATE, CSRF helper, validasi input)
│   ├── icons.php                  (Ikon SVG monoline)
│   ├── password_reset_otp_modal.php
│   └── validation.php
├── kasir/                         <- Modul Kasir / POS Operasional
│   ├── index.php                  (Dashboard kasir, check-in shift & peringatan overtime)
│   ├── pelanggan.php              (Daftar member, tambah/edit pelanggan, QR & kirim OTP WA)
│   ├── rekap.php                  (Rekapitulasi shift, rekonsiliasi kas cash vs QRIS & tutup shift)
│   ├── transaksi.php              (Transaksi shift berjalan, antrean cucian, update status & cetak struk)
│   └── transaksi-baru.php         (Form POS multi-item, Cash/QRIS, kembalian & scan QR)
├── pelanggan/                     <- Modul Pelanggan / Konsumen
│   ├── daftar.php                 (Pendaftaran / aktivasi akun member mandiri)
│   ├── index.php                  (Beranda pelanggan, antrean aktif, riwayat & kartu QR)
│   ├── login.php                  (Login pelanggan nomor WhatsApp & password)
│   └── lupa-password.php          (Pemulihan password via OTP 8 digit WhatsApp)
├── postman/                       (Koleksi endpoint API Postman)
├── scripts/
│   ├── reset_owner_password.php   (Skrip CLI reset password pemilik)
│   └── reset_password.php         (Skrip CLI reset password pengguna)
├── tests/
│   ├── HASIL_PENGECEKAN.txt
│   └── run_tests.php              (Pengujian sintaks PHP & unit/regresi CLI)
├── .env.example
├── .gitignore
├── API_CONTRACT.md
├── index.php                      (Landing page publik & modal Lacak Status Cucian)
├── login-kasir.php
├── login-pemilik.php
├── logout.php
└── README.md
```

## Cara Menjalankan

1. **Konfigurasi Database**
   - **Mode Supabase / `.env`**: salin `.env.example` menjadi `.env`, lalu isi `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` dari **Supabase Dashboard → Connect → Session pooler**. Biarkan `DB_SSLMODE=require`.
   - **Mode PostgreSQL lokal**: salin `backend/config/database.example.php` menjadi `backend/config/database.local.php` dan isi kredensial PostgreSQL lokal Anda.
   - Jangan commit atau membagikan `.env` maupun `backend/config/database.local.php`.

2. **Inisialisasi / Migrasi Database**
   - Untuk database baru, jalankan `database/REBUILD_kino_coin_laundry2_FINAL.sql`.
   - Untuk database yang sudah ada sebelum pembaruan terbaru, jalankan juga:
     - `database/migrations/20261123_jadwal_multi_shift.sql`
     - `database/migrations/20261202_password_reset_otp.sql`

3. **Uji Koneksi & Pengujian Otomatis (CLI)**
   ```bash
   php backend/test_connection.php
   php tests/run_tests.php
   ```

4. **Jalankan Server Lokal**
   ```bash
   php -S localhost:8000
   ```
   Akses melalui browser di: `http://localhost:8000` (catatan: untuk deploy produksi gunakan Apache/Nginx karena `php -S` tidak memproses aturan `.htaccess`).

## Pemulihan Password

- **Pelanggan:** minta kode OTP 8 digit kepada Kasir atau Pemilik melalui WhatsApp,
  lalu masukkan nomor akun, OTP, dan password baru di halaman **Lupa password?**.
- **Kasir/Pemilik:** buka daftar pelanggan, pilih **Kirim OTP WA** pada pelanggan
  yang memiliki akun, lalu kirim pesan melalui tautan WhatsApp yang disiapkan sistem.
  Nomor kontak Pemilik diatur dengan `ADMIN_WA_NUMBER` pada `.env`.
- **Kasir:** minta Pemilik mengatur password baru melalui **Manajemen Pengguna**.
- **Pemilik:** minta administrator server menjalankan skrip CLI berikut. Tetapkan
  `OWNER_NEW_PASSWORD` dengan input rahasia, jangan menaruh password pada command history:

  ```powershell
  $secure = Read-Host "Password Pemilik baru" -AsSecureString
  $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
  try {
      $env:OWNER_NEW_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr)
      php scripts/reset_owner_password.php pemilik
  } finally {
      Remove-Item Env:OWNER_NEW_PASSWORD -ErrorAction SilentlyContinue
      [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr)
      $secure.Dispose()
  }
  ```

---

## Ringkasan Perubahan & Penyempurnaan

Berikut ringkasan perubahan yang telah dilakukan untuk memperbaiki bug, menutup celah keamanan, serta melengkapi integrasi antara backend, database, dan antarmuka pengguna:

### 1. Perbaikan Bug Kritis & Stabilitas Backend
- **Penanganan error PostgreSQL (`includes/helpers.php`, `backend/models/BaseModel.php`, `includes/api_client.php`, `api/index.php`)**:
  Sebelumnya `api/index.php` menangkap `PDOException`, padahal koneksi memakai `ext-pgsql` (`pg_*`) yang melempar `RuntimeException`. Kini seluruh query memakai `pg_exec_checked()` dan `DatabaseException` yang membaca `PGSQL_DIAG_SQLSTATE` secara langsung, serta `map_api_exception()` memetakan error constraint (`23505` → `409`, `23503` → `409`, `23514` → `422`) tanpa membocorkan detail SQL mentah ke frontend. Parameter boolean PHP juga dinormalisasi agar nilai `false` tersimpan valid di PostgreSQL.
- **Terminasi sesi saat logout (`logout.php`, `includes/footer.php`, `backend/controllers/AuthController.php`)**:
  `logout.php` sebelumnya hanya mengosongkan `username` dan `role` tanpa menghapus `user_id`, `customer_id`, `csrf`, dan cookie sesi. Sekarang `logout.php` membersihkan `$_SESSION`, menghapus cookie sesi, dan memanggil `session_destroy()`, serta tombol keluar di modal footer dikirim melalui form `POST` dengan token CSRF.
- **Perbaikan bug simpan pelanggan gagal (`kasir/pelanggan.php`)**:
  Menghapus `exit;` nyasar setelah penanganan error `db_save_member()` yang sebelumnya menyebabkan layar putih ketika pendaftaran pelanggan gagal.
- **Konsistensi skema database (`database/REBUILD_kino_coin_laundry2_FINAL.sql`)**:
  Memperbarui constraint unik pada tabel `jadwal_shift` menjadi `UNIQUE (id_kasir, id_shift, tanggal)` agar langsung cocok dengan logika multi-shift pada `JadwalShiftController.php`.
- **Perbaikan skrip CLI & uji koneksi (`scripts/reset_password.php`, `backend/test_connection.php`, `backend/config/database.php`)**:
  Memperbaiki `scripts/reset_password.php` yang sebelumnya memanggil fungsi `db()` (PDO) yang tidak ada menjadi `getConnection()` + `pg_query_params`, menambahkan skrip CLI-only `backend/test_connection.php`, dan menghapus fallback password hardcoded `'12345678'` di `backend/config/database.php`.

### 2. Penguatan Keamanan Aplikasi
- **Pembatasan akses data pelanggan (`backend/controllers/PelangganController.php`, `includes/data.php`, `includes/header.php`)**:
  Menambahkan verifikasi role `pemilik`/`kasir` pada seluruh action `PelangganController` sehingga akun pelanggan tidak bisa mengakses daftar pelanggan lain lewat API. Sinkronisasi untuk pelanggan kini memakai `PelangganSelfController` (`pelanggan-self.dashboard`), dan `window.__LIVE_MEMBERS` / `window.__LIVE_PRESENSI` dikosongkan pada halaman pelanggan.
- **Proteksi CSRF pada seluruh form HTML (`includes/helpers.php` dan seluruh file form `POST`)**:
  Menambahkan `ensure_csrf_token()`, `csrf_field()`, dan `verify_form_csrf()` di seluruh form login, registrasi, reset password, POS kasir, dan manajemen pemilik.
- **Pencegahan XSS di JavaScript (`assets/js/app.js`, `index.php`, `kasir/index.php`, `kasir/transaksi.php`)**:
  Menambahkan `escapeHtml()` pada seluruh pembaruan DOM berbasis `innerHTML` (detail struk transaksi, autocomplete pelanggan, hasil scan QR, toast, dan hasil tracking publik).
- **Identifikasi pelanggan berbasis ID sesi (`pelanggan/index.php`)**:
  Menghapus pencocokan nama substring (`stripos`) dan data fallback acak; halaman pelanggan kini membaca profil, antrean berjalan, dan riwayat berdasarkan `customer_id` yang terautentikasi.

### 3. Penyempurnaan Fitur POS Kasir, Pemilik, dan Pelanggan
- **Metode pembayaran Cash/QRIS, kembalian, dan multi-layanan (`kasir/transaksi-baru.php`, `assets/js/app.js`, `includes/data.php`)**:
  Kasir kini dapat memilih metode **Cash** atau **QRIS**, mengisi nominal uang diterima dengan tombol cepat (`Uang Pas`, `20rb`, `50rb`, `100rb`) beserta hitungan kembalian real-time, serta menggabungkan lebih dari satu item layanan utama dalam satu invoice. Pendaftaran pelanggan baru dari kasir tidak lagi mewajibkan kasir membuatkan password (bersifat opsional).
- **Antrean cucian, pembaruan status pengerjaan, dan cetak struk (`kasir/transaksi.php`, `kasir/index.php`, `backend/controllers/TransaksiController.php`, `assets/css/style.css`)**:
  Menambahkan tab **Antrean Cucian** (`scope=antrian`), form pembaruan `status_pengerjaan` (`Antri` → `Diproses` → `Siap Diambil` → `Selesai` → `Sudah Diambil`), rincian pembayaran & koin mesin pada modal detail, serta tombol **Cetak Struk** lengkap dengan gaya `@media print`.
- **Akurasi rekap kasir & sinkronisasi shift (`kasir/rekap.php`, `backend/controllers/ShiftOperasionalController.php`, `backend/controllers/DashboardRekapController.php`)**:
  Memperbaiki perhitungan berat total (memakai `total_berat` riil, bukan `qty_num * 7.5`), memisahkan omzet QRIS dan kas cash sistem pada rekonsiliasi tutup shift dengan pratinjau selisih kas live, menampilkan split `koin_cuci` dan `koin_kering` secara akurat dari database, serta menyertakan housekeeping `sweep` shift hari sebelumnya.
- **CRUD Master Layanan, Hapus Shift, Edit Pelanggan, dan Filter Presensi (`admin/master.php`, `admin/users.php`, `admin/pelanggan.php`, `admin/presensi.php`, `admin/laporan.php`, `admin/index.php`)**:
  Pemilik kini bisa menambah, mengedit, mengaktifkan/menonaktifkan, dan menghapus layanan (`LayananController`), menghapus shift yang belum dipakai (`ShiftController::delete`), mengedit data pelanggan, melihat breakdown Cash vs QRIS di laporan, serta memfilter dan mengekspor log presensi berdasarkan periode tanggal yang akurat. Input email palsu pada manajemen user diganti menjadi username yang benar-benar tersimpan ke database.
- **Lacak Status Cucian Publik & Dashboard Pelanggan (`index.php`, `pelanggan/index.php`, `backend/controllers/RiwayatController.php`, `backend/controllers/PelangganSelfController.php`)**:
  Landing page kini menyediakan modal **Lacak Status Cucian (Tanpa Login)** menggunakan nomor WhatsApp, dan beranda pelanggan menampilkan kartu antrean cucian yang sedang aktif beserta status pengerjaannya.

### 4. Deteksi Keterlambatan & Pantauan Kehadiran Kasir (Tanpa Perubahan Skema DB)
- **Perhitungan keterlambatan berbasis jadwal & timestamp check-in (`includes/helpers.php`, `backend/controllers/ShiftOperasionalController.php`, `backend/controllers/DashboardRekapController.php`)**:
  Menambahkan `SHIFT_LATE_TOLERANCE_MINUTES` (`15` menit), `format_durasi_menit()`, dan `calculate_shift_lateness()` (termasuk penanganan shift lintas hari). Status kehadiran dihitung langsung dari kolom Supabase yang sudah ada (`shift.jam_mulai`, `shift.jam_selesai`, `jadwal_shift.tanggal`, dan `shift_operasional.mulai_pada`) tanpa migrasi tabel atau kolom baru.
- **Alasan keterlambatan saat mulai shift & preservasi catatan (`kasir/index.php`, `includes/data.php`, `backend/controllers/ShiftOperasionalController.php`)**:
  Saat kasir menekan tombol mulai shift melewati batas toleransi 15 menit, modal mulai shift menampilkan peringatan oranye beserta kolom wajib `catatan_terlambat` yang disimpan sebagai `Masuk terlambat: ...` pada kolom `shift_operasional.catatan` dan tetap dipertahankan ketika shift ditutup dengan alasan tambahan. Endpoint `shift-operasional.open` juga membungkus penguncian `jadwal_shift` dengan `BEGIN ... COMMIT` (`FOR UPDATE OF j`).
- **Peringatan di Dashboard Pemilik & Pantauan Presensi (`admin/index.php`, `admin/presensi.php`, `assets/js/app.js`)**:
  Beranda pemilik menampilkan kartu **Peringatan Kehadiran Kasir** untuk kasir yang `Terlambat`, `Belum Hadir` (melewati toleransi 15 menit dan belum check-in), maupun `Tidak Hadir`. Halaman `admin/presensi.php` kini memiliki panel **Pantauan Jadwal Hari Ini** (dari endpoint `shift-operasional.pantauan-hari-ini`), chip filter `Terlambat`, badge ketepatan waktu di tiap log, serta kolom tambahan (`Jadwal Mulai`, `Status Kehadiran`, `Terlambat (Menit)`, `Catatan`) pada ekspor CSV `exportPresensiCSV()`.

### 5. Perbaikan Bug Tambahan (Putaran Penyempurnaan)
- **Penguncian shift ganda per `id_shift` (`includes/data.php`, `backend/controllers/ShiftOperasionalController.php`, `kasir/index.php`, `kasir/rekap.php`, `kasir/transaksi-baru.php`)**:
  `db_kasir_closed_today()` dan pengecekan fallback di backend kini memfilter berdasarkan `id_shift` spesifik sehingga kasir yang menggantikan atau bertugas di dua shift berbeda pada hari yang sama tidak ikut terkunci setelah shift sebelumnya selesai.
- **Berat layanan unit tanpa kg semu & sinkronisasi step input JS (`backend/controllers/TransaksiController.php`, `kasir/transaksi-baru.php`, `includes/data.php`, `assets/js/app.js`)**:
  Layanan koin tanpa `berat_standar` (seperti `Extra Dry`) kini menerima `jumlah` tanpa menambahkan berat semu `7,5 kg`; `assets/js/app.js` juga menyesuaikan `min`/`step` input tambahan sesuai mode layanan (`1` untuk `unit`, `0.5` untuk `block`/`per_kg`) dan menyamakan pembulatan JS dengan PHP memakai `Math.round()`.
- **Keamanan & keakuratan laporan pemilik (`admin/laporan.php`, `admin/master.php`)**:
  Memperbaiki reflected XSS pada `currentActiveFilter` di `admin/laporan.php` dengan `json_encode(...)`, menaikkan batas `buildDays` menjadi `366` hari, dan memperbaiki urutan `collectTx` agar konsisten terbaru lebih dulu baik antar-hari maupun di dalam hari yang sama. `admin/master.php` kini memeriksa hasil `db_save_shift_roster()` sebelum redirect sukses dan memaksa refresh cache via `sync_live_database(true)`.
- **Pembersihan sesi, cooldown login, username case-insensitive, dan `kode_kartu` (`backend/controllers/AuthController.php`, `backend/controllers/PenggunaController.php`, `backend/controllers/PelangganController.php`, `includes/data.php`)**:
  Membersihkan `$_SESSION = []` saat `login`/`register` sukses, mereset `login_attempt` setelah cooldown berakhir, menegakkan keunikan username case-insensitive (`LOWER(username) = LOWER(?)`), menambahkan `COALESCE(p.kode_kartu, ...)` pada daftar pelanggan, dan mendukung `sync_live_database(bool $force = false)` untuk melewati cache sesi saat dibutuhkan.

- **Audit Cash, QRIS, & Selisih Kas per Shift untuk Pemilik (`backend/controllers/DashboardRekapController.php`, `includes/data.php`, `admin/index.php`, `admin/presensi.php`, `assets/js/app.js`)**:
  Menambahkan `total_cash` dan `total_qris` pada `rekap.shift` tanpa mengubah skema database, membedakan status rekap shift menjadi **`Valid`** (hijau, selisih `Rp 0`), **`Selisih`** (merah, kas kurang/lebih), atau **`Aktif`** di beranda pemilik beserta rincian **Kas Sistem**, **Kas Fisik**, dan **Selisih**. Halaman `admin/presensi.php` juga dilengkapi chip filter **`Selisih (N)`**, badge kesesuaian kas, rincian Cash/QRIS/Sistem/Fisik per shift, serta kolom keuangan lengkap pada `exportPresensiCSV()`.
- **Preservasi item tambahan & nominal bayar di POS saat validasi gagal (`kasir/transaksi-baru.php`, `assets/js/app.js`, `admin/laporan.php`)**:
  Menyimpan sementara `extra_service_id[]`/`extra_qty[]` (`window.__POSTED_EXTRAS`) dan `jumlah_dibayar` (`window.__POSTED_PAID`) ketika submit form gagal validasi, serta merapikan pembanding `filter_date` pada pengurutan transaksi `admin/laporan.php` dan daftar file abaikan di `.gitignore`.
- **QRIS tetap mengeluarkan koin mesin & paket gabungan 1 nota `Drop + Kering + Lipat` (`backend/controllers/TransaksiController.php`, `PelangganSelfController.php`, `RiwayatController.php`, `includes/helpers.php`, `includes/data.php`, `kasir/transaksi-baru.php`, `kasir/transaksi.php`, `kasir/index.php`, `kasir/rekap.php`, `assets/js/app.js`, `assets/css/style.css`)**:
  - Menegaskan di UI POS kasir (`#qrisCoinNotice`), banner kasir, rekap token, master data, dan detail struk bahwa semua kategori layanan mendukung Cash maupun QRIS dan pembayaran QRIS pada layanan koin tetap mengeluarkan koin mesin.
  - Menambahkan tombol paket cepat **`+ Drop + Lipat (1 Nota)`** & **`+ Drop + Kering + Lipat (1 Nota)`**, sinkronisasi berat otomatis antar-item, panel live **`Ringkasan Item (1 Nota)`** sebelum simpan, serta `detail_items` di endpoint API agar struk cetak, riwayat pelanggan, dan pelacakan publik menampilkan rincian per baris layanan dalam satu transaksi terpadu.
  - Merapikan CSS `.toast-info`, tombol `:disabled`, kartu form yang stabil saat hover di desktop, struk thermal `@media print`, serta badge metode Cash/QRIS di `admin/laporan.php` dan `index.php`.
- **Transaksi Drop Off 7 kg/load, Checkbox Tambah Lipat (`0.1 kg`), & Rekap Drop Off Harian (`database/migrations/20261202_dropoff_7kg.sql`, `TransaksiController.php`, `DashboardRekapController.php`, `kasir/transaksi-baru.php`, `admin/dropoff-harian.php`, `kasir/dropoff-harian.php`, `includes/footer.php`, `assets/js/app.js`)**:
  - Menyesuaikan `Cuci Kering Drop Off` menjadi **Rp 20.000 per 7 kg (1 load/mesin)** di migrasi & database Supabase tanpa mengubah struktur kolom tabel, serta mendukung input langsung `jumlah` load maupun `berat`.
  - Di form POS kasir saat memilih **Drop Off**, kasir mengisi **Jumlah Load / Mesin**, lalu bisa mencentang opsi **`Tambah Lipat`** (`dropoff_tambah_lipat`) untuk memunculkan input berat timbangan desimal (`step="0.1"`, `min="0.1"`) dengan tarif otomatis `Rp 1.500/kg`, serta menambah produk Additional (`Sabun`, `Softener`, `Kresek`).
  - Menambahkan endpoint `rekap.dropoff-harian`, halaman **`admin/dropoff-harian.php`** (Pemilik: filter tanggal & shift, daftar bernomor per kasir, total load, omzet, Export CSV, Salin WA), dan **`kasir/dropoff-harian.php`** (Kasir: hanya nama pelanggan & jumlah load tanpa omzet) beserta tombol **Salin Teks WA** berformat ringkas `data drop off DD/MM`.

### 6. Pengujian Otomatis (`tests/run_tests.php`)
- Menambahkan skrip `tests/run_tests.php` untuk memverifikasi sintaks seluruh file PHP (`php -l`), normalisasi nomor WA, pemetaan SQLSTATE error database, validasi CSRF form, helper waktu/rupiah/status, deteksi keterlambatan & toleransi 15 menit, logika shift ganda per `id_shift`, sinkronisasi skema multi-shift, audit selisih kas & metode Cash/QRIS per shift, aturan QRIS tetap pakai koin & paket gabungan 1 nota `Drop + Kering + Lipat`, transaksi Drop Off 7 kg + Lipat 0,1 kg + rekap harian WA, serta guard otorisasi, keamanan laporan/username, & logout.
