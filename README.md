# Sunfloristincraft

**Website E-Commerce UMKM Toko Bunga** — aplikasi web berbasis PHP dan MySQL untuk toko bunga *Sunfloristincraft*, mencakup katalog produk, keranjang belanja, alur checkout berlangkah, pembayaran, pelacakan pesanan, retur, hingga panel administrasi lengkap.

Proyek ini dikembangkan sebagai kebutuhan tugas kuliah dan disusun sebagai repositori **publik** yang aman — seluruh source code bersih dari kredensial maupun data pribadi pelanggan.

---

## Daftar Isi

1. [Tujuan dan Fitur Utama](#1-tujuan-dan-fitur-utama)
2. [Teknologi yang Digunakan](#2-teknologi-yang-digunakan)
3. [Struktur Folder](#3-struktur-folder)
4. [Instalasi dan Menjalankan Secara Lokal (XAMPP)](#4-instalasi-dan-menjalankan-secara-lokal-xampp)
5. [Konfigurasi Database](#5-konfigurasi-database)
6. [Keterangan Repositori Publik](#6-keterangan-repositori-publik)

---

## 1. Tujuan dan Fitur Utama

### Tujuan

- Menyediakan storefront online lengkap untuk UMKM toko bunga: mulai dari katalog hingga pemesanan, pembayaran, dan purna-jual.
- Menerapkan praktik pengembangan web modern (pemisahan konfigurasi, keamanan sesi, validasi input, desain responsif) dalam lingkungan PHP–MySQL.

### Fitur Utama — Halaman Pelanggan

- **Beranda** — hero sorotan, produk unggulan, dan navigasi cepat.
- **Katalog & pencarian produk** — filter kategori, pencarian, dan kartu produk dengan rating, harga, serta stok.
- **Detail produk** — galeri foto, deskripsi, dan ulasan pembeli.
- **Keranjang belanja** — ubah jumlah item dan hapus item dengan konfirmasi.
- **Checkout berlangkah (6 langkah)** — alamat pengiriman, jasa kirim, pemilihan pembayaran (transfer bank / e-wallet), dan konfirmasi pesanan.
- **Pembayaran** — instruksi bayar dengan tombol salin nomor rekening/e-wallet serta penanda status pembayaran.
- **Pelacakan pesanan** — pelacakan status pengiriman dan riwayat status pesanan.
- **Riwayat pesanan & akun** — daftar pesanan, detail, dan pembatalan dengan masa berlaku yang dikontrol server.
- **Retur / pengembalian** — pengajuan retur dengan unggah bukti.
- **Ulasan produk** — rating dan foto ulasan.
- **Akun** — profil, pengelolaan alamat, voucher & diskon, serta lupa/reset password.

### Fitur Utama — Panel Admin

- **Dashboard** — statistik penjualan, ikhtisar, dan grafik performa.
- **Manajemen produk & stok** — CRUD produk, pergerakan stok, dan riwayat harga.
- **Manajemen pesanan** — daftar pesanan, detail pesanan, dan perubahan status.
- **Laporan** — penjualan, keuntungan, dan pengeluaran toko.
- **Promo & diskon (voucher)** — pembuatan voucher dan dampak diskonnya.
- **CRM pelanggan**, moderasi **ulasan**, dan penanganan **retur**.
- **Notifikasi** serta **pengaturan toko** (identitas, kontak, jam buka, dan lainnya).
- **Tampilan responsif** — sidebar ringkas berbentuk chip pada layar mobile.

---

## 2. Teknologi yang Digunakan

| Komponen          | Teknologi                                                             |
| ----------------- | --------------------------------------------------------------------- |
| Bahasa server     | **PHP 8.x** (akses database via PDO)                                  |
| Database          | **MySQL / MariaDB** (dikembangkan dengan MariaDB 10.4 melalui XAMPP)  |
| Frontend          | **HTML5**, **CSS3** (vanilla, responsif), dan **JavaScript** vanilla   |
| Server lokal      | **XAMPP** (Apache + MySQL + PHP)                                      |
| Geolokasi & rute  | API publik OpenStreetMap *Nominatim*, *Photon*, dan *OSRM* (tanpa API key) |
| Hosting produksi  | Layanan hosting PHP + MySQL apa pun                                   |

> Tidak ada framework pihak ketiga, build tool, atau dependensi eksternal yang perlu diinstal.

---

## 3. Struktur Folder

```text
bunga_erp/
├── admin/                          # 14 halaman panel administrasi
│   ├── index.php                   # Dashboard admin
│   ├── orders.php                  # Daftar pesanan
│   ├── order_detail.php            # Detail pesanan
│   ├── products.php                # Produk & stok
│   ├── report.php                  # Laporan penjualan & pengeluaran
│   ├── profit.php                  # Laporan keuntungan
│   ├── sales.php                   # Laporan penjualan
│   ├── vouchers.php                # Promo & diskon
│   ├── crm.php                     # CRM pelanggan
│   ├── crm_detail.php              # Detail pelanggan
│   ├── reviews.php                 # Moderasi ulasan
│   ├── returns.php                 # Penanganan retur
│   ├── notifications.php           # Notifikasi
│   └── settings.php                # Pengaturan toko
├── assets/                         # Aset statis
│   ├── style.css                   # Gaya utama + layout responsif
│   ├── checkout.css                # Gaya keranjang & checkout
│   ├── account.css                 # Gaya halaman autentikasi & akun
│   ├── checkout.js                 # Interaksi checkout & menu hamburger
│   ├── reveal.js                   # Animasi tampilan elemen
│   ├── logo.png                    # Logo toko
│   └── banner-bunga.jpg / banner-tentang.jpg / banner-wedding.jpeg
├── lib/                            # Library inti
│   ├── store.php                   # Fungsi toko bersama (voucher, pesanan, dll.)
│   └── shipping.php                # Estimasi ongkir & geolokasi (API publik)
├── uploads/                        # Unggahan (47 file secara lokal)
│   ├── 1791*.jpg, 1796*.jpg        # 32 foto produk — ikut repositori
│   ├── ava_*, ret_*, rev_*         # 14 file pribadi — TIDAK ikut repositori
│   └── .htaccess                   # Options -Indexes
├── index.php                       # Beranda
├── product.php                     # Detail produk
├── cart.php                        # Keranjang belanja
├── checkout.php                    # Checkout 6 langkah
├── pay.php                         # Instruksi pembayaran
├── success.php                     # Konfirmasi pesanan
├── track.php                       # Pelacakan pesanan
├── account.php                     # Riwayat pesanan
├── profile.php                     # Profil & alamat
├── retur.php                       # Pengajuan retur
├── auth.php                        # Masuk / lupa password
├── register.php                    # Pendaftaran akun
├── about.php                       # Tentang kami
├── api.php                         # API status pembayaran (JSON)
├── config.example.php              # Template konfigurasi — ikut repositori
├── config.php                      # Konfigurasi lokal — TIDAK ikut repositori
├── README.md                       # Dokumentasi proyek (file ini)
└── .gitignore                      # Aturan file yang dikecualikan
```

---

## 4. Instalasi dan Menjalankan Secara Lokal (XAMPP)

### Prasyarat

- [XAMPP](https://www.apachefriends.org/) dengan modul **Apache** dan **MySQL/MariaDB**
- PHP 8.x (sudah termasuk dalam XAMPP) — tanpa dependensi tambahan

### Langkah

1. **Salin folder proyek** ke direktori `htdocs` XAMPP:

   ```text
   C:\xampp\htdocs\bunga_erp\
   ```

2. **Jalankan XAMPP**, lalu klik **Start** pada modul **Apache** dan **MySQL**.

3. **Siapkan database** melalui phpMyAdmin (`http://localhost/phpmyadmin`):

   - Buat database baru bernama `bunga_erp` dengan collation `utf8mb4_general_ci`.
   - **Import struktur tabel dan data contoh** dari file dump yang Anda miliki.

   > ⚠️ **Repositori ini tidak menyertakan file SQL apa pun.** File dump (`bunga_erp.sql`) berisi struktur tabel dan data pelanggan, sehingga sengaja dikecualikan dari repositori publik (detail di Bagian 6). Dapatkan file tersebut dari dosen atau gunakan salinan dump lokal Anda.

4. **Buat file konfigurasi** dari template (lihat [Bagian 5](#5-konfigurasi-database)):

   Windows:

   ```powershell
   copy config.example.php config.php
   ```

   macOS / Linux:

   ```bash
   cp config.example.php config.php
   ```

   Lalu isi kredensial database lokal Anda di `config.php`.

5. **Buka website** di browser:

   ```text
   http://localhost/bunga_erp/
   ```

6. **Masuk ke panel admin** menggunakan akun admin yang terdapat dalam dump database Anda (`http://localhost/bunga_erp/admin/`).

---

## 5. Konfigurasi Database

Semua kredensial database hanya berada di `config.php`, yang **Anda buat sendiri** dari template `config.example.php`. Template tersebut berisi placeholder, bukan kredensial nyata.

### Langkah konfigurasi

**1. Salin template menjadi `config.php`:**

Windows:

```powershell
copy config.example.php config.php
```

macOS / Linux:

```bash
cp config.example.php config.php
```

**2. Buka `config.php` dan isi placeholder kredensial:**

```php
/* Lingkungan lokal (XAMPP) */
$dsn = 'mysql:host=localhost;dbname=bunga_erp;charset=utf8mb4';
$dbu = 'USER_LOKAL_ANDA';
$dbp = 'PASSWORD_LOKAL_ANDA';

/* Lingkungan hosting produksi */
$dsn = 'mysql:host=HOST_DATABASE_ANDA;port=3306;dbname=NAMA_DATABASE_ANDA;charset=utf8mb4';
$dbu = 'USER_DATABASE_ANDA';
$dbp = 'PASSWORD_DATABASE_ANDA';
```

**3. Cara kerja pemilihan lingkungan:**

`config.php` menentukan konfigurasi lokal atau hosting **secara otomatis** berdasarkan hostname website yang sedang dijalankan:

- `localhost`, `127.0.0.1`, `::1`, domain `*.localhost`, atau IP privat → memakai blok **lokal**.
- Hostname lain (misalnya domain hosting Anda) → memakai blok **hosting**.

Jadi Anda tidak perlu mengganti file ini setelah dipindahkan dari XAMPP ke hosting — cukup isi kedua blok dengan kredensial yang benar.

> **Aturan penting:** `config.php` masuk daftar `.gitignore`, sehingga **tidak akan pernah ikut ter-commit** ke repositori publik. Hanya `config.example.php` yang dipublikasikan.

---

## 6. Keterangan Repositori Publik

Repositori ini dipublikasikan dengan status **public** untuk kebutuhan tugas kuliah. Pengkecualian diatur oleh file `.gitignore`. Berikut yang **sengaja tidak disertakan** demi keamanan:

| Yang tidak disertakan                       | Aturan di `.gitignore`                     | Alasan                                                                  |
| ------------------------------------------- | ------------------------------------------- | ----------------------------------------------------------------------- |
| `config.php`                                | `config.php`                                | Berisi kredensial database (host, user, password)                       |
| Dump database                               | `*.sql`, `*.sql.gz`                         | Berisi data pribadi pelanggan: nama, email, telepon, alamat, transaksi  |
| File pribadi di `uploads/`                  | `uploads/ava_*`, `uploads/ret_*`, `uploads/rev_*` | Avatar, bukti retur, dan foto ulasan milik pelanggan              |
| File environment & backup                   | `.env`, `*.env`, `*.zip`, `*.bak`, `*.old`  | Berpotensi berisi rahasia atau salinan data lama                        |
| Log & file sementara                        | `*.log`, `*.tmp`, `.cache/`                 | Jejak debug yang tidak perlu dipublikasikan                             |
| Konfigurasi IDE & sistem                    | `.vscode/`, `.idea/`, `Thumbs.db`, `.DS_Store` | Spesifik mesin pengembang, tidak relevan untuk repo publik         |

### Yang tetap disertakan

- Seluruh **source code** (PHP, CSS, JavaScript) beserta `config.example.php` (template tanpa kredensial), `.gitignore`, dan `README.md`.
- **32 gambar produk** (`uploads/1791*.jpg` dan `uploads/1796*.jpg`) — foto katalog publik agar tampilan website langsung lengkap saat repositori di-*clone*.
- `uploads/.htaccess` (`Options -Indexes`) untuk keamanan dasar direktori unggahan.

### Hasil pemeriksaan staging

Pemeriksaan `git status` terakhir menghasilkan **75 file masuk staging** dan **16 file dikecualikan** (`config.php`, dump SQL, serta 14 file pribadi di `uploads/`) — tidak ada file terlarang yang lolos. Seluruh file teks dalam staging juga telah dipindai terhadap pola kredensial (password, API key, token) dan dinyatakan bersih.

File yang dikecualikan **tetap tersedia secara lokal** untuk menjalankan website, namun **tidak pernah masuk ke repositori**.

---

*Proyek Sunfloristincraft — tugas kuliah pengembangan web berbasis PHP & MySQL.*
