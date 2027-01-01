# Menjalankan proses Ruang Belajar secara terpisah

Gateway meneruskan halaman materi, ceklis, kuis, dan unggahan peserta ke proses Ruang Belajar. Integral Utama melayani login, pendaftaran, pengelolaan kelas, laporan, dan penerbitan sertifikat. Kedua proses memakai rilis aplikasi yang sama.

## Database

Isi `DB_LEARNING_DATABASE=integral_learning` pada kedua proses sebelum menjalankan migrasi pemindahan tabel. Migrasi memindahkan `learning_activities`, `learning_progress`, dan `learning_project_groups` dalam satu perintah SQL. ID, indeks, dan relasi InnoDB tetap dipakai lintas database pada server yang sama. Siapkan hak akses ke kedua database. Untuk menjalankan migrasi tanpa hak membuat database, minta DBA membuat database tujuan terlebih dahulu dan jalankan migrasi dengan akun yang berwenang melakukan pemindahan tabel.

Terapkan pemindahan saat kedua proses aplikasi dan job yang memakai tabel belajar berhenti. Untuk mengembalikan tabel, hentikan kedua proses, jalankan `php artisan migrate:rollback --path=database/migrations/2026_12_07_010000_move_learning_tables_to_learning_database.php --step=1` ketika migrasi tersebut merupakan migrasi terakhir, lalu kosongkan `DB_LEARNING_DATABASE` dan muat ulang konfigurasi kedua proses.

## Gateway

### Uji di Windows

Gateway lokal berbasis Node.js dapat dipakai ketika Nginx belum terpasang. Biarkan Integral Utama berjalan pada port 8000. Jalankan dua perintah berikut dari direktori proyek, masing-masing di terminal PowerShell tersendiri.

```powershell
$env:INTEGRAL_RUNTIME = 'learning'
$env:APP_URL = 'http://127.0.0.1:8080'
php artisan serve --host=127.0.0.1 --port=8001 --tries=1 --no-reload
```

```powershell
node deploy/integral-learning-gateway.mjs
```

Buka `http://127.0.0.1:8080`. Gateway dapat mengambil aset publik dari proses belajar saat proses web utama berhenti agar CSS dan JavaScript tetap tersedia. Untuk menguji login Google dari alamat gateway, URL callback yang digunakan Integral harus terdaftar pada OAuth client. Gateway lokal hanya mendengarkan di loopback.

### Produksi

Contoh konfigurasi tersedia di `integral-learning.nginx.conf`. Jalankan rilis yang sama untuk kedua proses dengan `INTEGRAL_RUNTIME=web` dan `INTEGRAL_RUNTIME=learning`. Gunakan `APP_URL` sesuai alamat publik gateway dan `APP_KEY` yang sama. Jika memakai cache konfigurasi, bangun cache per proses dengan lokasi `APP_CONFIG_CACHE` yang berbeda agar masing-masing membaca profil runtime yang sesuai.

Pada satu mesin, proses dapat berbagi direktori penyimpanan. Pada mesin terpisah, gunakan penyimpanan berkas bersama dan penyimpanan sesi bersama. Jalankan proses produksi pada server aplikasi seperti PHP-FPM. Ikat proses upstream ke jaringan privat dan arahkan trafik peserta melalui gateway.

## Worker sertifikat peserta

Jalankan worker ini sebagai proses terpisah yang diawasi oleh pengelola proses. Worker memakai tabel antrean database, skema pelatihan, dan penyimpanan sertifikat yang sama dengan aplikasi. Pasang LibreOffice di mesin worker dan gunakan `APP_URL` publik untuk tautan validasi sertifikat.

```sh
php artisan queue:work certificate-generation --queue=certificates --sleep=2 --timeout=300 --tries=3
```

Saat melakukan deploy, jalankan migrasi sebelum memulai worker dan muat ulang worker agar memuat rilis baru.

## Batas isolasi

Proses belajar terpisah dari proses web utama. Kedua skema database saat ini berada di satu server SQL dan Ruang Belajar masih membaca akun, sesi, data kelas, dan peserta dari Integral. Untuk ketahanan terhadap gangguan database Integral, tahap lanjutan memerlukan penyimpanan akses kelas dan sesi pada sisi belajar serta sinkronisasi data lintas layanan. Ukur kapasitas dengan uji beban gabungan sebelum pembukaan massal.
