# Aplikasi Amin — Aplikasi Masjid Nusantara

Aplikasi manajemen masjid berbasis web: jadwal sholat, arah kiblat, kajian & pengumuman, donasi (transfer bank + bukti upload + verifikasi manual), ZISWAF, kurban, layanan jamaah, pembukuan double-entry, laporan publik, dan dashboard admin berbasis peran.

Dibangun dengan **PHP 8 native (tanpa framework)** + **MySQL/MariaDB (PDO)**, frontend Bootstrap 5 lokal (tanpa CDN/Composer). Desain hijau-emas khas masjid.

## Kebutuhan

- PHP >= 8.1 (uji dengan XAMPP PHP 8.2) dengan ekstensi `pdo_mysql`, `fileinfo`, `gd` (opsional)
- MySQL / MariaDB 10.4+
- Apache (XAMPP sudah cukup; `AllowOverride All` aktif agar file `.htaccess` berlaku)

## Instalasi Cepat

1. Salin folder aplikasi ke `htdocs`, mis. `C:\xampp\htdocs\Aplikasi Masjid Nusantara`.
2. Pastikan layanan **Apache** dan **MySQL** XAMPP berjalan.
3. Buka `http://localhost/Aplikasi%20Masjid%20Nusantara/install.php` lalu klik **Instal Sekarang**.
   - Membuat database `amin_masjid`, mengimpor `database/schema.sql`, memuat data contoh.
   - **Hapus `install.php` setelah instalasi selesai.**
4. Login: `http://localhost/Aplikasi%20Masjid%20Nusantara/login.php`

### Instalasi manual

```
mysql -u root -e "CREATE DATABASE amin_masjid CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root amin_masjid < database/schema.sql
php database/seed.php          # data contoh + akun demo (opsional tapi disarankan)
```

### Akun demo

| Role        | Email             | Password  |
|-------------|-------------------|-----------|
| Admin       | admin@amin.id     | admin123  |
| Takmir      | takmir@amin.id    | admin123  |
| Bendahara   | bendahara@amin.id | admin123  |

Role **Sekretaris** tersedia dan dapat diberikan lewat menu **Pengguna**.

Ubah kredensial database di `includes/config.php` (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`).
Set `APP_DEBUG` ke `false` pada produksi.

## Struktur

```
includes/         bootstrap, config, db (PDO), functions (helper), auth, layout admin/publik
includes/parts/   potongan tampilan HTML statis (tanpa tag PHP) — dirender lewat render_part()
admin/            dashboard, keuangan (jurnal), donasi, laporan, ziswaf, kurban,
                  data jamaah, aset, kegiatan, pengumuman, layanan, akun COA, pengguna,
                  surat (+ surat-cetak), permintaan-akses, pengaturan, log aktivitas
assets/css|js|img aset frontend lokal (Bootstrap, Icons, Chart.js, Leaflet — tanpa CDN)
database/         schema.sql + seed.php (CLI: php database/seed.php untuk reset data contoh)
uploads/          bukti donasi/kurban, poster, foto aset, branding (logo/gambar masjid)
storage/          berkas internal; akses HTTP diblokir oleh .htaccess
```

Halaman publik utama: `index.php`, `jadwal-sholat.php`, `arah-kiblat.php`, `kajian.php`, `pengumuman.php`, `transparansi.php`, `laporan-publik.php` (+`?format=csv`), `donasi.php`, `donasi-sukses.php`, `donasi-kwitansi.php`, `ziswaf.php`, `kurban.php`, `layanan.php`, `tentang.php`, `lupa-akses.php`.

## Fitur Inti

- **Surat & disposisi** (`admin/surat.php` + `admin/surat-cetak.php`): penyimpanan surat masuk/keluar dengan **penomoran otomatis** (`001/MJN/XII/2026`, kode bisa diubah di Pengaturan), 8 template siap pakai, pratinjau nomor, duplikasi, pencarian/filter, dan **cetak A4 berkop surat** — tombol **Unduh PDF** memakai dialog cetak browser (tanpa library eksternal).
- **Branding masjid**: unggah **logo** & **gambar masjid** di Pengaturan. Logo otomatis dipakai sebagai favicon, navbar, dan kop surat; gambar menjadi latar hero situs. Kode surat juga diatur di kartu yang sama.
- **Backup / Restore / Reset** (`includes/data_tools.php` + kartu *Pemeliharaan Data*): unduh cadangan **SQL** atau **ZIP (SQL + uploads)**, pulihkan dari berkas, atau kosongkan data operasional sambil mempertahankan `settings`, COA (`accounts`), `bank_accounts`, dan seluruh akun pengurus (admin, takmir, sekretaris, bendahara). Reset butuh frasa konfirmasi + password admin.
- **Rekening donasi**: tambah, **ubah**, dan aktif/nonaktif langsung di Pengaturan; rekening aktif tampil di halaman donasi publik.
- **Lupa password / lupa akun** (`lupa-akses.php`): pengurus menerima **tiket permintaan** (`AKS-YYYYMMDD-NNNN`) beserta tautan WhatsApp; diproses lewat `admin/permintaan-akses.php` (badge notifikasi di sidebar) — tanpa server mail.
- **Keuangan double-entry**: `journals` + `journal_lines`; setiap aksi (donasi terverifikasi, ZISWAF, kurban) membuat jurnal seimbang otomatis lewat `create_journal()`. Ringkasan periode lewat `finance_summary()`.
- **Donasi**: transfer bank (`bank_accounts`), upload bukti, status `pending → verified/rejected`, kwitansi `DON-YYYY-####`, tautan publik tanpa nama penyumbang sensitif.
- **ZISWAF**: penerimaan & penyaluran tercatat sebagai jurnal; dana amanah (akun 2002) terpisah dari operasional.
- **Kurban**: musim → hewan → share, pembayaran diverifikasi bendahara/admin, status distribusi.
- **Laporan**: ringkasan per bulan, ekspor CSV (BOM UTF-8), laporan cetak A4 `laporan-publik.php`.
- **Jadwal sholat**: API Aladhan (metode Kemenag `method=20`), cache harian, fallback statis, koreksi waktu per salat tersimpan di pengaturan.
- **Arah kiblat**: kompas `deviceorientation` + pratinjau Leaflet dari koordinat masjid.

### Bilah atas berbasis file HTML

Markup bilah atas (strip atas + navbar) disimpan di `includes/parts/header-public.html` — **HTML murni tanpa tag PHP**, sehingga bisa disunting di editor HTML apa pun. Nilai dinamis (URL, logo, status menu aktif, sesi login) disuntik lewat token `{{NAMA}}` oleh `render_part()` di `includes/functions.php`. Menambah menu cukup mengedit file `.html` lalu menambahkan token + nilai pada `layout_public_header.php`.

## Keamanan

- CSRF token otomatis divalidasi untuk **semua** POST (`verify_csrf()` di `includes/bootstrap.php`).
- Password `password_hash()` (bcrypt), guard peran: `require_staff()`, `require_admin_only()`.
- Semua output di-escape `e()`; input divalidasi sebelum query (prepared statement di mana pun).
- Upload bukti divalidasi MIME + ukuran (4 MB) dengan nama acak; `uploads/.htaccess` menonaktifkan eksekusi PHP.
- `.htaccess` memblokir akses HTTP ke `includes/`, `database/`, `storage/`, dan daftar direktori.
- **Pemulihan data** hanya menerima berkas `.sql`/`.zip` yang diunggah admin, aman dari zip-slip, dan memaksa login ulang setelah selesai.
- **Reset data** membutuhkan frasa konfirmasi `HAPUS DATA` + password admin; seluruh akun pengurus (admin, takmir, sekretaris, bendahara) dipertahankan.

## Reset Data Contoh

Dua cara:

**1. Lewat aplikasi (Pengaturan → Pemeliharaan Data)**
Mengosongkan seluruh data operasional (jamaah, donasi, jurnal, ZISWAF, kurban, aset, kegiatan, surat, permintaan akses, log) **tanpa** menghapus pengaturan, COA, rekening donasi, dan akun pengurus (admin, takmir, sekretaris, bendahara). Wajib frasa `HAPUS DATA` + password admin.

**2. Lewat CLI (data contoh lengkap)**

```
php database/seed.php
```

Mengosongkan dan mengisi ulang seluruh tabel demo (jurnal tetap seimbang: total debit = kredit = Rp 1.729.325.000).
