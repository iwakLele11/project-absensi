# Absensi VIVA — Sistem Informasi Absensi Karyawan

Aplikasi absensi karyawan berbasis web dengan **PHP Native + MySQL (mysqli) + Tailwind CSS (CDN) + Chart.js (CDN)**.
UI/UX bertema **putih bersih dengan aksen merah marun VIVA** (`#B0242E`): kartu putih bersudut besar dengan shadow lembut, topbar & sidebar *frosted glass*, tombol pill, dan tipografi rapat. Warna *emerald* dipakai untuk kehadiran/sukses; tombol **Absen Keluar** dibuat netral (putih/gelap) agar tidak bentrok dengan aksen merah brand.

## Logo VIVA

Letakkan file logo di **`assets/logo-viva.png`**. Logo ini tampil di halaman **login** dan **sidebar**.
Bila file belum ada, aplikasi otomatis menampilkan ikon bunga merah (SVG) sebagai pengganti — jadi tetap berjalan tanpa error. Lihat `assets/LETAKKAN_LOGO_DISINI.md` untuk detail.

---

## 1. Instalasi

```bash
# 1. Salin folder ini ke document root web server
#    XAMPP  : C:\xampp\htdocs\absensi-karyawan
#    Laragon: C:\laragon\www\absensi-karyawan

# 2. Import database
mysql -u root -p < database.sql        # atau import database.sql via phpMyAdmin

# 3. Sesuaikan kredensial di koneksi.php bila perlu
#    DB_HOST / DB_USER / DB_PASS / DB_NAME (default: localhost, root, '', db_absensi)

# 4. Buka di browser
http://localhost/absensi-karyawan/
```

Kebutuhan minimum: **PHP 7.4+** (diuji pada PHP 8.4) dengan ekstensi `mysqli`, dan **MySQL 5.7+ / MariaDB 10.3+**.
Tailwind & Chart.js dimuat via CDN, jadi browser perlu koneksi internet saat halaman dibuka.

## 2. Akun demo

| Username | Password    | Role       | Menu yang tampil                                                        |
|----------|-------------|------------|-------------------------------------------------------------------------|
| `admin`  | `admin123`  | admin      | Catat Absensi, Riwayat, Pengajuan Izin, **Kelola Karyawan**             |
| `manager`| `manage123` | management | **Dashboard**, Catat Absensi, Riwayat, Pengajuan Izin, **Persetujuan Izin** |
| `budi`   | `staff123`  | staff      | Catat Absensi, Riwayat, Pengajuan Izin                                  |

Staff lain pada data awal: `siti`, `agus`, `rina`, `joko` (semua `staff123`).
Semua password tersimpan sebagai hash **bcrypt** (`password_hash`) dan diverifikasi dengan `password_verify`.

## 3. Struktur berkas

```
absensi-karyawan/
├── database.sql        Skema 3 tabel + data contoh (12 hari absensi & pengajuan izin)
├── koneksi.php         Koneksi mysqli + konfigurasi jam kerja & zona waktu
├── functions.php       Helper: session, auth guard, flash, CSRF, formatter tanggal, badge, paginasi
├── header.php          <head>, konfigurasi Tailwind, topbar glass, toast notifikasi
├── sidebar.php         Navigasi sidebar (menu dibentuk sesuai role)
├── footer.php          Penutup + script global (sidebar mobile, auto-dismiss toast, konfirmasi)
├── index.php           Router: arahkan user sesuai status login & role
├── login.php           Halaman masuk (password_verify + tombol isi cepat akun demo)
├── logout.php          Hapus session
├── absensi.php         [semua role]  Catat absensi: jam real-time, absen masuk/keluar
├── riwayat.php         [semua role]  Riwayat absensi: filter bulan + paginasi 10/halaman
├── izin.php            [semua role]  Form pengajuan izin/sakit/cuti + pemantauan status
├── dashboard.php       [management]  Statistik + grafik Bar & Doughnut (Chart.js)
├── persetujuan.php     [management]  Moderasi pengajuan: tombol Approve / Reject
├── karyawan.php        [admin]       CRUD karyawan + pencarian dinamis + hapus
└── cron_alpha.php      Utilitas CLI: tandai staff tanpa absensi sebagai "Alpha"
```

## 4. Struktur database

**users** — `id`, `nik` (unik), `username` (unik), `password` (bcrypt), `nama_lengkap`,
`status_karyawan` ENUM(`Magang`, `Karyawan Kontrak`, `Satpam`), `role` ENUM(`admin`, `management`, `staff`), `created_at`.

**absensi** — `id`, `user_id` (FK → users, ON DELETE CASCADE), `tanggal`, `jam_masuk`, `jam_keluar`,
`jam_lembur`, `status` ENUM(`Hadir`, `Terlambat`, `Alpha`). Unik per (`user_id`, `tanggal`) sehingga satu karyawan hanya punya satu baris per hari.

**pengajuan_izin** — `id`, `user_id` (FK → users), `jenis` ENUM(`Izin`, `Sakit`, `Cuti`),
`tanggal_mulai`, `tanggal_selesai`, `alasan`, `status` ENUM(`Pending`, `Approved`, `Rejected`), `created_at`.

Tidak ada konsep "Departemen" — pengelompokan karyawan cukup melalui `status_karyawan` dan `role`.

## 5. Logika bisnis

| Aturan | Implementasi |
|---|---|
| **Terlambat** | Absen masuk lewat dari `08:00:00` → `status = 'Terlambat'`, selain itu `'Hadir'`. |
| **Lembur** | Absen keluar lewat dari `17:00:00` → selisih waktu disimpan ke `jam_lembur` (format `HH:MM:SS`). |
| **Alpha** | Diisi oleh `cron_alpha.php` untuk staff yang tidak absen pada hari kerja dan tidak punya izin `Approved`. |
| **Dobel absen** | Dicegah: tombol dinonaktifkan + validasi di server, ditambah unique key (`user_id`, `tanggal`). |
| **Jam kerja** | Batas jam diatur lewat konstanta `JAM_MASUK_BATAS` & `JAM_KELUAR_NORMAL` di `koneksi.php`. |
| **Zona waktu** | PHP `Asia/Jakarta` + `SET time_zone = '+07:00'` agar jam PHP & MySQL konsisten. Jam real-time di halaman absensi berjalan dari waktu server, bukan jam lokal browser. |

Statistik pada Dashboard Management dihitung untuk karyawan dengan `role = 'staff'`
(Total Staff, Hadir Hari Ini, Terlambat Hari Ini, Belum Absen, tren harian, dan rasio kedisiplinan).

## 6. Hak akses per role

- **Staff** — Catat Absensi, Riwayat Absensi (filter bulan + paginasi), Pengajuan Izin (ajukan & batalkan yang masih `Pending`).
- **Management** — **hanya mengelola, tidak melakukan absensi di sistem ini** (punya mekanisme absensi sendiri). Menunya: Dashboard Statistik (Bar: tren kehadiran harian; Doughnut: rasio Hadir/Terlambat/Alpha) dan Persetujuan Izin (Approve hijau / Reject merah, filter status, pencarian nama/NIK). Halaman Catat Absensi, Riwayat, dan Pengajuan Izin tertutup untuk role ini.
- **Admin** — semua fitur Staff + Kelola Karyawan (tambah, ubah, hapus, pencarian dinamis berdasarkan nama/NIK/username, filter role).

| Halaman | Staff | Management | Admin |
|---|:--:|:--:|:--:|
| `absensi.php` (Catat Absensi) | ✅ | — | ✅ |
| `riwayat.php` (Riwayat Absensi) | ✅ | — | ✅ |
| `izin.php` (Pengajuan Izin) | ✅ | — | ✅ |
| `dashboard.php` (Statistik) | — | ✅ | — |
| `persetujuan.php` (Persetujuan Izin) | — | ✅ | — |
| `karyawan.php` (Kelola Karyawan) | — | — | ✅ |

Penjagaan akses dilakukan di sisi server melalui `require_login()` dan `require_role([...])`,
sehingga URL halaman lain tetap tertutup meski tidak tampil di sidebar.

## 7. Catatan keamanan

- Semua query memakai **prepared statement** (`mysqli::prepare` + `bind_param`).
- Seluruh output dilewatkan `e()` (`htmlspecialchars`) untuk mencegah XSS.
- Setiap form POST dilindungi **token CSRF** (`csrf_field()` / `csrf_verify()`).
- `session_regenerate_id(true)` dipanggil saat login & logout.
- Admin tidak dapat menghapus akunnya sendiri; perubahan data diri langsung menyegarkan session.
- Password minimal 6 karakter; saat edit karyawan, kolom password boleh dikosongkan agar password lama dipertahankan.

## 8. Catatan UI

- Sidebar tetap (fixed) pada layar ≥ 1024px dan berubah menjadi *off-canvas* dengan overlay blur di layar kecil.
- Notifikasi sukses/error muncul sebagai **toast** melayang yang hilang otomatis setelah ±4 detik.
- Semua tabel dapat di-scroll horizontal pada layar sempit; setiap tabel punya *empty state* yang informatif.
- Elemen interaktif memakai transisi halus (`cubic-bezier(.22,1,.36,1)`) dan efek `active:scale` seperti tombol di situs Apple.
