# Panduan Validasi Lokasi Absensi (GPS / Geofencing)

Fitur ini membatasi absensi hanya bisa dilakukan dalam radius tertentu dari kantor.

## Status saat ini: MODE DEMO (nonaktif)

Koordinat kantor sengaja dibiarkan kosong (`null`), sehingga:

- Validasi lokasi **dilewati** — absensi bisa dilakukan dari mana saja.
- Browser **tidak** meminta izin akses lokasi (tidak ada popup).
- Halaman absensi menampilkan keterangan *"Validasi lokasi belum aktif"*.

Aplikasi berjalan normal seperti sebelumnya. Tidak ada yang perlu Anda lakukan selama masih tahap demo.

---

## Cara mengaktifkan saat aplikasi dipakai sungguhan

### 1. Ambil koordinat kantor

1. Buka [Google Maps](https://maps.google.com).
2. Klik kanan tepat pada lokasi kantor → klik angka koordinat yang muncul (otomatis tercopy).
3. Formatnya `latitude, longitude`, contoh: `-6.2000000, 106.8166660`.

### 2. Isi konfigurasi di `koneksi.php`

```php
define('KANTOR_LAT', -6.2000000);   // angka pertama dari Google Maps
define('KANTOR_LON', 106.8166660);  // angka kedua dari Google Maps

define('RADIUS_METER', 100);        // toleransi jarak (meter)
define('AKURASI_MAKS_METER', 150);  // tolak bila akurasi GPS lebih buruk dari ini
```

Begitu kedua koordinat terisi angka, validasi **langsung aktif** — tidak ada pengaturan lain yang perlu diubah.

### 3. Jalankan migrasi database (agar koordinat absen tersimpan)

Import **`migrasi_gps.sql`** lewat phpMyAdmin (pilih database dulu → tab SQL → tempel → Go).

Migrasi ini menambah 6 kolom pada tabel `absensi`: `lat_masuk`, `lon_masuk`, `jarak_masuk`, `lat_keluar`, `lon_keluar`, `jarak_keluar`.

> Aplikasi tetap berjalan meski migrasi ini belum dijalankan — kolom lokasi otomatis dilewati, hanya saja koordinat tidak tercatat. Jadi urutannya tidak kritis.

### 4. Aktifkan HTTPS (WAJIB)

GPS browser **hanya berfungsi pada koneksi `https://`** (pengecualian: `http://localhost` saat pengembangan).
Di InfinityFree, aktifkan SSL gratis lewat panel → menu SSL/TLS.

Bila situs masih `http://`, halaman absensi akan menampilkan peringatan *"Butuh koneksi HTTPS"* dan tombol absen dinonaktifkan.

---

## Cara kerja validasinya

### Alur

1. Halaman absensi terbuka → browser meminta koordinat (`navigator.geolocation`).
2. Panel status menampilkan hasilnya: jarak dari kantor + akurasi GPS.
3. Tombol absen hanya aktif bila berada di dalam radius.
4. Saat tombol ditekan, koordinat dikirim bersama form.
5. **Server menghitung ulang jarak** dan memutuskan diterima/ditolak.

Validasi di JavaScript hanya untuk kenyamanan pengguna. Keputusan sebenarnya ada di server (`validasi_lokasi()` pada `functions.php`), sehingga tidak bisa diakali lewat DevTools.

### Rumus jarak — Haversine

Menghitung jarak dua titik di permukaan bumi dengan memperhitungkan kelengkungannya:

```php
$a = sin²(Δlat/2) + cos(lat1)·cos(lat2)·sin²(Δlon/2)
jarak = 6.371.000 × 2 × atan2(√a, √(1−a))
```

Hasil uji: Monas → Bundaran HI ≈ 2.022 m, Jakarta → Bandung ≈ 118,3 km (sesuai jarak nyata).

### Kondisi penolakan

| Kondisi | Pesan ke pengguna |
|---|---|
| Koordinat tidak terkirim / izin ditolak | Lokasi tidak terdeteksi — izinkan akses lokasi |
| Akurasi GPS > `AKURASI_MAKS_METER` | Akurasi GPS terlalu rendah (±X m) |
| Jarak > `RADIUS_METER` | Anda berada X m dari kantor, melebihi batas |
| Koordinat di luar rentang wajar / bukan angka | Koordinat tidak valid |

---

## Batasan yang perlu diketahui

| Hal | Keterangan |
|---|---|
| **Akurasi perangkat** | HP dengan GPS: 5–20 m. Laptop/PC tanpa GPS memakai perkiraan WiFi/IP — bisa meleset ratusan meter. Filter `AKURASI_MAKS_METER` membantu menolak kasus ini. |
| **Fake GPS** | Aplikasi pemalsu lokasi di Android tetap bisa mengelabui, karena browser tidak dapat membedakannya. Mitigasi lanjutan: tambah foto selfie saat absen, atau kombinasikan dengan pengecekan jaringan WiFi kantor. |
| **Izin ditolak** | Karyawan yang menolak izin lokasi tidak bisa absen. Siapkan kebijakan cadangan (mis. absen manual yang disetujui management). |
| **Karyawan lapangan / WFH** | Bila ada yang perlu dikecualikan, fitur pengecualian per karyawan belum tersedia — bisa ditambahkan menyusul. |
| **Radius terlalu kecil** | Radius < 50 m berisiko menolak karyawan yang sah karena wajarnya GPS memiliki simpangan. Rekomendasi: 100–200 m. |
