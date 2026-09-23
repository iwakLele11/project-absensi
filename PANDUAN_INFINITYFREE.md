# Panduan Deploy ke InfinityFree

Langkah lengkap meng-online-kan Absensi VIVA di hosting gratis InfinityFree.

---

## 1. Buat Database MySQL

1. Login ke [InfinityFree](https://infinityfree.net) → buka **Control Panel** akun hosting Anda.
2. Menu **Hosting Account → MySQL Databases**.
3. Buat database baru, misalnya beri nama akhiran: `absensi`.
4. **Catat 4 informasi ini** (tampil setelah database dibuat):

   | Keterangan | Contoh (punya Anda berbeda) |
   |---|---|
   | MySQL Host Name / Server | `sql309.infinityfree.com` |
   | MySQL Database Name       | `if0_42992706_absensi` |
   | MySQL User Name           | `if0_42992706` |
   | MySQL Password            | *(password akun InfinityFree Anda)* |

> Di InfinityFree, nama database & user **selalu diawali `if0_`** — bukan `root`.

---

## 2. Import Struktur Database

1. Di halaman MySQL Databases, klik **phpMyAdmin (Admin)** di sebelah database Anda.
2. Di phpMyAdmin, **klik dulu nama database** `if0_..._absensi` di panel kiri.
3. Buka tab **Import**.
4. **Choose File** → pilih **`database_infinityfree.sql`** (BUKAN `database.sql`).
5. Klik **Import / Go**.

Harus muncul pesan sukses tanpa error. Cek: database berisi 3 tabel — `users`, `absensi`, `pengajuan_izin`.

> ⚠️ Jangan pakai `database.sql` biasa di InfinityFree — file itu memuat `CREATE DATABASE` yang ditolak hosting shared (error `#1044 Access denied`). Gunakan `database_infinityfree.sql`.

---

## 3. Sesuaikan `koneksi.php`

Buka `koneksi.php`, ubah bagian atas menjadi mode hosting dan isi 4 nilai dari Langkah 1:

```php
$ENVIRONMENT = 'hosting';   // <— ubah dari 'lokal' ke 'hosting'

if ($ENVIRONMENT === 'hosting') {
    define('DB_HOST', 'sql309.infinityfree.com');   // MySQL Host Name Anda
    define('DB_USER', 'if0_42992706');              // MySQL User Name Anda
    define('DB_PASS', 'password_hosting_anda');     // MySQL Password Anda
    define('DB_NAME', 'if0_42992706_absensi');      // MySQL Database Name Anda
}
```

Bisa diedit langsung lewat **File Manager → klik `koneksi.php` → Edit**, atau edit di komputer lalu upload.

---

## 4. Upload Semua File

1. Panel → **File Manager** (atau pakai FTP, mis. FileZilla).
2. Masuk ke folder **`htdocs`** (ini root web-nya — jangan taruh di luar `htdocs`).
3. Upload SEMUA file `.php` + folder proyek ke dalam `htdocs`.

   > Tips: kompres proyek jadi `.zip`, upload zip-nya, lalu **Extract** di File Manager agar cepat.

   File yang perlu ada di `htdocs`: `index.php`, `login.php`, `logout.php`, `koneksi.php`,
   `functions.php`, `header.php`, `sidebar.php`, `footer.php`, `absensi.php`, `riwayat.php`,
   `izin.php`, `dashboard.php`, `persetujuan.php`, `karyawan.php`.

   > `database.sql`, `database_infinityfree.sql`, `cron_alpha.php`, dan file `.md` **tidak wajib** di-upload (hanya untuk keperluan setup/lokal).

4. **Upload logo VIVA:** di dalam `htdocs`, buat folder **`assets`**, lalu upload file logo dengan nama persis **`logo-viva.png`** (hasil: `htdocs/assets/logo-viva.png`). Logo akan tampil di halaman login dan sidebar. Jika dilewati, aplikasi memakai ikon bunga merah bawaan.

---

## 5. Buka Website

Akses domain Anda, contoh: `http://project-absensi.site.je/`

Login dengan akun demo:

| Username | Password | Role |
|---|---|---|
| `admin`   | `admin123`  | Admin |
| `manager` | `manage123` | Management |
| `budi`    | `staff123`  | Staff |

---

## Troubleshooting

| Gejala | Penyebab & Solusi |
|---|---|
| Halaman "Koneksi database gagal" | 4 kredензial di `koneksi.php` belum benar / `$ENVIRONMENT` masih `'lokal'`. |
| `#1044 Access denied to database 'db_absensi'` saat import | Anda memakai `database.sql`. Pakai `database_infinityfree.sql` dan pilih database dulu sebelum import. |
| Domain belum bisa dibuka | DNS domain baru bisa perlu waktu hingga 72 jam (info "Health Check" di panel). Coincidence normal — tunggu beberapa saat. |
| Jam absensi tidak sesuai WIB | Wajar bila server hosting memakai zona lain; aplikasi sudah memaksa `Asia/Jakarta` + `SET time_zone='+07:00'`, jadi umumnya tetap benar. |
| Error `Deprecated`/warning tampil | Bisa diabaikan; tidak menghentikan aplikasi. |

> Setelah online, jangan lupa **ganti password** akun demo (admin/manager) lewat menu Kelola Karyawan untuk keamanan.
