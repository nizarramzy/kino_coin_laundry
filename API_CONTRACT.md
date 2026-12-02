# Kontrak API Integrasi Frontend <-> Backend (Kino Coin Laundry)

Dokumentasi resmi arsitektur komunikasi data antara **Frontend (Nizar Maulana Ramzy)** dan **Backend (Sarah Geiza)**.

- **Router Utama Backend**: `api/index.php?module={module}&action={action}`
- **Format Header**: `Content-Type: application/json`
- **Request POST yang dilindungi CSRF**: kirim token sesi pada header `X-CSRF-Token`.
- **Format Sukses**:
  ```json
  {
    "data": { ... }
  }
  ```
- **Format Gagal**:
  ```json
  {
    "error": "Deskripsi pesan error / validasi"
  }
  ```

---

## 1. Modul Autentikasi (`?module=auth`)

### A. Login Pelanggan (`action=login`) - Method: `POST`
* Kirim nomor WhatsApp pada `username` dan password yang dibuat saat pendaftaran.
  Akun pelanggan yang belum memiliki password dapat diaktifkan melalui
  `action=register` dengan nama dan nomor yang sama seperti catatan transaksi.

### B. Daftar / Aktifkan Akun Pelanggan (`action=register`) - Method: `POST`
* **Request Body**:
  ```json
  {
    "nama_pelanggan": "Nama sesuai transaksi",
    "no_hp": "081377889900",
    "password": "password-baru"
  }
  ```
* Password minimal 8 karakter. Untuk record pelanggan dari transaksi lama yang
  belum memiliki password, nama dan nomor harus cocok dengan data database;
  akun lama akan diaktifkan tanpa membuat duplikat pelanggan.

### C. Login Staf (`action=login`) - Method: `POST`
* **Request Body**:
  ```json
  {
    "username": "daniel",
    "password": "password123"
  }
  ```
* **Response Sukses (200)**:
  ```json
  {
    "message": "Login berhasil",
    "user": {
      "id_pengguna": 2,
      "nama": "Daniel Afifi",
      "role": "kasir"
    },
    "csrf_token": "a1b2c3d4..."
  }
  ```

### D. Cek Sesi (`action=me`) - Method: `GET`
Mengembalikan data pengguna yang sedang login beserta CSRF token aktif.

### E. Generate OTP Reset oleh Pemilik/Kasir (`action=admin-password-reset-generate`) - Method: `POST`
* Memerlukan sesi Pemilik atau Kasir dan token CSRF.
* **Request Body**:
  ```json
  {
    "id_pelanggan": 15
  }
  ```
* Hanya tersedia untuk pelanggan dengan akun (`password_hash` terisi). OTP 8 digit
  disimpan sebagai hash, berlaku 10 menit, dan maksimal 5 percobaan verifikasi.
  Respons berisi nomor tujuan internasional, pesan siap kirim, dan tautan `wa.me`.
  Pemilik/Kasir harus menekan tombol WhatsApp untuk benar-benar mengirim pesan.
* **Response Sukses (201)**:
  ```json
  {
    "recipient_number": "6281234567890",
    "message": "Kode OTP reset password Kino Coin Laundry: 12345678. Berlaku 10 menit. Jangan bagikan kode ini.",
    "wa_url": "https://wa.me/6281234567890?text=..."
  }
  ```

Nomor WhatsApp untuk tombol kontak pelanggan di halaman lupa password diatur lewat
`ADMIN_WA_NUMBER` pada `.env`.

### F. Simpan Password Baru (`action=password-reset-complete`) - Method: `POST`
* Endpoint publik dengan perlindungan CSRF.
* **Request Body**:
  ```json
  {
    "no_hp": "081377889900",
    "otp": "12345678",
    "new_password": "password-baru"
  }
  ```
* Password harus 8–72 byte. OTP sekali pakai; setelah berhasil, kode dihapus.
  Nomor pelanggan dicocokkan dalam format lokal `08...` maupun internasional `62...`.

---

## 2. Modul Pelanggan (`?module=pelanggan`)

* Seluruh endpoint modul ini hanya dapat diakses oleh sesi staf (**Pemilik** atau **Kasir**).

### A. Cari Pelanggan (`action=list`) - Method: `GET`
* **Query Params**: `q` (nama, nomor WhatsApp, atau kode kartu QR)
* **Response (200)**: Array data pelanggan beserta `tx_count`, `total_koin`, `has_account`, dan `kode_kartu`.

### B. Tambah Pelanggan Baru (`action=create`) - Method: `POST`
* **Request Body**:
  ```json
  {
    "nama_pelanggan": "Zaki Ramadhan",
    "no_hp": "081377889900"
  }
  ```
* `password` bersifat opsional (8–72 karakter jika diisi).

### C. Ubah Data & Password Pelanggan (`action=update`, `action=password`) - Method: `POST`
* Memerlukan sesi Pemilik/Kasir dan token CSRF.

---

## 3. Modul Layanan (`?module=layanan`)

### Daftar Layanan (`action=list`) - Method: `GET`
* Mengambil seluruh katalog tarif (Pemilik melihat layanan aktif dan nonaktif; Kasir/Pelanggan hanya melihat layanan aktif).

### Kelola Layanan (`action=create`, `action=update`, `action=toggle`, `action=delete`) - Method: `POST`
* Khusus sesi **Pemilik** + token CSRF. `berat_standar` dapat dikosongkan (`null`) untuk layanan per kg (`Lipat`) atau produk retail (`Sabun`, `Softener`, `Kresek`).

---

## 4. Modul Shift (`?module=shift`)

### Daftar Shift Kerja (`action=list`) - Method: `GET`
* Mengambil jadwal empat shift: Pagi (06:00–12:00), Siang (12:00–18:00),
  Malam (18:00–00:00), dan Midnight (00:00–06:00).

### Kelola Shift (`action=create`, `action=update`, `action=delete`) - Method: `POST`
* Khusus sesi **Pemilik** + token CSRF. Penghapusan ditolak (`409`) jika shift sudah memiliki riwayat jadwal, presensi, atau transaksi.

### Operasional Shift (`?module=shift-operasional`)
* `action=current` (`GET`) mengembalikan shift kasir yang aktif beserta ringkasan `total_cash`, `total_qris`, `total_koin_cuci`, dan `total_koin_kering`.
* `action=pantauan-hari-ini` (`GET`, khusus sesi **Pemilik**) mengembalikan daftar pantauan jadwal shift hari ini lengkap dengan status kehadiran (`Tepat Waktu`, `Terlambat`, `Belum Hadir`, `Tidak Hadir`, `Menunggu Check-in`, `Belum Mulai`), `menit_terlambat`, `catatan`, serta check-in fallback jika belum ada jadwal hari ini.
* `action=open` (`POST`) membuka shift yang sedang berjalan; body berisi `id_shift` dan opsional `catatan` (digunakan untuk mencatat alasan keterlambatan `Masuk terlambat: ...` tanpa mengubah skema database).
  Jika ada jadwal pada hari tersebut, kasir harus memiliki jadwal sendiri yang
  sedang berlangsung. Fallback ke shift yang sedang berjalan hanya berlaku jika
  belum ada jadwal yang dibuat untuk hari itu. Respons juga mengembalikan `id_shift`, `jam_mulai_jadwal`, `jam_selesai_jadwal`, `menit_terlambat`, `terlambat`, dan `status_kehadiran` (toleransi terlambat 15 menit).
* `action=close` (`POST`) menutup shift aktif; body berisi `total_fisik` dan dapat
  menyertakan `catatan` (catatan keterlambatan saat buka shift tetap dipertahankan ketika catatan tutup shift ditambahkan). Penutupan sebelum waktu selesai diperbolehkan, tetapi
  wajib menyertakan alasan. Backend menyimpan kas cash menurut sistem, kas fisik,
  dan selisihnya; QRIS tidak dihitung sebagai uang fisik.
* `action=sweep` (`POST`) menutup shift hari sebelumnya yang belum ditutup (> 2 jam melewati jam selesai) dan menandai jadwal terkait sebagai `selesai`. Dapat dipanggil oleh Pemilik maupun Kasir.
* `open`, `close`, dan `sweep` memerlukan token CSRF.

---

## 5. Modul Transaksi (`?module=transaksi`)

### A. Buat Transaksi Baru (`action=create`) - Method: `POST`
* **Batasan Kapasitas Mesin**: Maksimal **7.5 kg** per detail beban mesin (atau sesuai `berat_standar` layanan).
* **Request Body**:
  ```json
  {
    "no_hp": "081377889900",
    "nama_pelanggan": "Zaki Ramadhan",
    "jenis_pembayaran": "cash",
    "jumlah_dibayar": 7000,
    "detail_transaksi": [
      {
        "id_layanan": 1,
        "berat": 6.5
      }
    ]
  }
  ```
* `jumlah_dibayar` wajib dan harus minimal sama dengan total tagihan; pembayaran
  kurang ditolak (HTTP 422), sehingga transaksi baru selalu lunas. Cash boleh
  lebih dan backend menghitung kembalian. QRIS harus sama persis dengan total.
* Cuci, Kering, Cuci Kering, dan Extra Spin yang memiliki
  `berat_standar` (default 7,5 kg) dihitung per proses dengan pembulatan ke atas.
  Khusus **Cuci Kering Drop Off** menggunakan kapasitas **`berat_standar = 7,0 kg`**
  (Rp20.000 per load/mesin, `jumlah_koin = 0`), dan mendukung input langsung
  `jumlah` load (`>= 1`) tanpa wajib mengirim `berat` (mis. saat pelanggan tidak
  memilih Tambah Lipat) maupun input `berat`. Layanan koin tanpa `berat_standar`
  (seperti `Extra Dry`) dan produk retail (`Sabun`, `Softener`, `Kresek`) menerima
  `jumlah` unit tanpa menambahkan berat kg semu (`berat` tetap opsional untuk
  kompatibilitas pemanggil lama). Lipat memakai `berat` (mendukung desimal `0,1 kg`)
  dan dihitung per kg. Parfum gratis sudah termasuk dan bukan item berbayar terpisah.
  Harga selalu diambil dari tabel `layanan`.
* Beberapa layanan dapat digabung dalam satu `detail_transaksi` (misalnya **Drop Off + Kering + Lipat**) agar menjadi **satu nota dan satu total tagihan**. Pembayaran **QRIS tetap menghitung dan mengeluarkan `total_koin_mesin`** apabila ada layanan berkoin di dalam transaksi (QRIS hanya tidak dihitung ke target kas fisik laci saat tutup shift).
* `id_shift` pada request lama tidak lagi digunakan; transaksi mengikuti shift
  operasional aktif yang tersimpan untuk kasir.
* **Response (201)**:
  ```json
  {
    "message": "Transaksi berhasil disimpan",
    "data": {
      "id_transaksi": 105,
      "no_invoice": "INV-20261104-AB12CD34",
      "total_bayar": 7000,
      "jenis_pembayaran": "cash",
      "jumlah_dibayar": 7000,
      "sisa_bayar": 0,
      "uang_kembalian": 0,
      "status_pembayaran": "lunas",
      "total_koin_mesin": 1
    }
  }
  ```

### B. Riwayat & Antrean Transaksi (`action=list`) - Method: `GET`
* **Query Params**: `page` (default 1), `limit` (maks 100), `start`, `end`, `summary` (`0`/`1`), `scope=antrian` (khusus kasir untuk melihat cucian dengan `status_pengerjaan <> 'diambil'`).
* Mengembalikan juga `koin_cuci`, `koin_kering`, `jumlah_dibayar`, `sisa_bayar`, `uang_kembalian`, serta array `detail_items` terurut per baris layanan untuk rincian struk satu nota.

### C. Ubah Status Pengerjaan (`action=status`) - Method: `POST`
* Khusus Pemilik atau Kasir + token CSRF. Nilai `status_pengerjaan`: `antri`, `proses`, `siap_diambil`, `selesai`, `diambil`.

---

## 6. Modul Dashboard & Rekapitulasi (`?module=dashboard` / `?module=rekap`)

### Ringkasan Omset & Metrik (`action=index`) - Method: `GET`
* **Query Params**: `start` (YYYY-MM-DD), `end` (YYYY-MM-DD), `kasir`, `shift`.
* **Response (200)**:
  ```json
  {
    "data": {
      "jumlah_transaksi": "25",
      "pendapatan": "520000",
      "total_berat": "112.5",
      "total_koin": "55"
    }
  }
  ```

### Rekapitulasi Shift & Keterlambatan (`?module=rekap&action=shift`) - Method: `GET`
* Khusus Pemilik atau Kasir (kasir hanya melihat shift miliknya jika difilter di UI).
* Mengembalikan daftar shift operasional lengkap dengan `id_shift`, `total_omzet`, `total_cash`, `total_qris`, `total_sistem`, `total_fisik`, `selisih`, `jam_mulai_jadwal`, `jam_selesai_jadwal`, `menit_terlambat`, `terlambat`, `status_kehadiran`, serta `catatan` (termasuk alasan terlambat dan alasan tutup awal).

### Rekap Drop Off Harian (`?module=rekap&action=dropoff-harian`) - Method: `GET`
* Khusus Pemilik atau Kasir.
* **Query Params**:
  * Untuk **Pemilik**: `tanggal` (`YYYY-MM-DD`, default hari ini WIB), `shift` (opsional `id_shift`). Mengembalikan `summary` dan `groups` per `(id_kasir, id_shift)` lengkap dengan `nama_kasir`, `nama_shift`, `jam_shift`, daftar item (`nama_pelanggan`, `jumlah_load`, `ada_lipat`, `berat_lipat`, `additional_items`, `jenis_pembayaran`, `waktu`, `total_bayar`), `total_load`, dan `total_omzet`.
  * Untuk **Kasir**: otomatis terfilter ke shift aktif (`scope=shift`) atau transaksi kasir hari ini (`scope=hari`), **tanpa menyertakan data omzet** (`total_omzet` dan `total_bayar` bernilai `null`).

---

## 7. Modul Tracking Pelanggan (`?module=riwayat`)

### Lacak Cucian Pelanggan (`action=tracking`) - Method: `POST`
* **Request Body**:
  ```json
  {
    "no_hp": "08123456789"
  }
  ```
* **Response**: Data riwayat cucian pelanggan berdasarkan nomor WhatsApp.
