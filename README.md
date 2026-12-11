# Inventory Apotek Tobat Farma Dua

Aplikasi internal persediaan obat berdasarkan PRD-INV-001 v1.0 dan naskah skripsi revisi BAB I–II. Stack aplikasi menggunakan Laravel 13, PHP 8.5 atau lebih baru dalam seri PHP 8, Blade, CSS lokal, JavaScript, dan MySQL. SQLite digunakan untuk demonstrasi lokal dan pengujian otomatis.

## Pengembangan di Windows dan macOS

Pasang PHP 8.5 dan Composer 2.8 atau lebih baru, lalu pastikan `php` dan `composer` tersedia di Terminal atau PowerShell. Di Windows, aktifkan `pdo_sqlite` pada `php.ini` yang ditampilkan oleh `php --ini`. Aset antarmuka tersedia langsung di `public/assets`, sehingga Node.js bersifat opsional untuk alur ini.

Dari folder proyek, jalankan `composer setup` sekali untuk memasang dependensi dan menyiapkan konfigurasi lokal beserta database SQLite baru. Pada database tanpa pengguna, setup membuat `admin-lokal` dengan kata sandi acak di `storage/app/private/development-admin.txt`. Simpan folder proyek di lokasi pribadi pada akun Windows Anda. Setup menolak menerapkan migrasi tertunda pada database yang sudah berisi data.

Selanjutnya jalankan `composer dev` dan buka [aplikasi lokal](http://127.0.0.1:8785). Perintah ini menjalankan web server dan scheduler dalam satu terminal. Tekan Ctrl+C untuk menghentikannya. Jika port 8785 terpakai, gunakan `composer dev -- --port=8786` dan sesuaikan `APP_URL` pada `.env` jika proyek akan terus memakai port tersebut. Jika scheduler sudah berjalan sebagai layanan lokal, gunakan `composer dev -- --no-scheduler`.

Git mengabaikan `.env` dan `database/database.sqlite`. Untuk melanjutkan data pengembangan dari perangkat lain, salin kedua file tersebut secara privat, sesuaikan path absolut di `.env` bila ada, lalu jalankan `composer setup`.

Pada volume exFAT, ekstraksi dependensi Composer dapat terganggu oleh metadata AppleDouble. Pasang dependensi pada checkout di volume APFS atau instal dari salinan `composer.json` dan `composer.lock` di direktori APFS sementara, salin `vendor` ke proyek, lalu jalankan `php artisan package:discover`.

Untuk upgrade instalasi lama, pastikan ada administrator dengan kata sandi yang sudah diganti sebelum migrasi. Jika diperlukan, buat admin pengganti memakai email yang unik dan opsi `--username` yang berbeda. Migrasi menonaktifkan akun yang masih memakai kata sandi bawaan lama dan mengganti hash tersebut. Admin dapat mengaktifkan kembali akun setelah menetapkan kata sandi baru.

Untuk MySQL, jalankan `composer install`, siapkan `.env` dari `.env.example`, dan gunakan `DB_CONNECTION=mysql` beserta `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD`. Untuk instalasi baru, jalankan `php artisan key:generate`, `php artisan migrate`, dan `php artisan inventory:admin admin@example.test`.

## Data simulasi

Gunakan instalasi lokal dengan database kosong yang terpisah. Atur `APP_ENV=local` dan `INVENTORY_SIMULATION=true`. Untuk SQLite, buat `database/database.sqlite`, atur `DB_CONNECTION=sqlite`, dan kosongkan atau hapus pengaturan `DB_DATABASE` agar Laravel memakai file tersebut.

Jalankan `php artisan migrate --seed`. Seeder membuat 24 obat sintetis, ledger historis, contoh pesanan, snapshot analisis, dan akun `simulasi`. Kata sandi dihasilkan saat seeding dan disimpan di `storage/app/private/demo-login.txt`. Laporan dan antarmuka menandai bahwa data bersifat simulasi.

## Alur kerja dan sumber perhitungan

| Alur | Sumber yang dapat ditelusuri |
| --- | --- |
| Master, mutasi dan FEFO | Obat, faktor satuan, distributor, batch, draft, dan ledger sebelum/sesudah |
| PO dan opname | Status persetujuan, transaksi penerimaan, outstanding, cutoff batch, dan penyesuaian |
| Min-Max dan FSN | Snapshot versi parameter, histori harian, status kualitas data, masukan dan keluaran rumus |
| Rekomendasi | Status Min-Max, kategori FSN, Q, batch berisiko, PO aktif, dan keputusan apoteker |
| Peringatan dan laporan | Kondisi stok, DTE, kualitas data, pengakuan peringatan, filter, cetak, dan ekspor CSV |

Apoteker mengonfirmasi saldo awal dan cakupan dari **Laporan → Stok per tanggal**. Tanggal dokumen tercatat terpisah dari waktu posting. Histori prospektif dimulai pada hari berikutnya. Tandai tanggal yang sumbernya belum lengkap agar penghitungan menahan Q dan klasifikasi yang tidak memenuhi data.

Penerimaan dicatat per obat dan batch. Faktur yang sama dapat mencakup beberapa baris penerimaan dengan kombinasi obat atau batch berbeda. Purchase order dan stock opname mendukung banyak baris dalam satu dokumen.

## Analisis, pengujian, dan operasi

- `php artisan inventory:analyze` membuat snapshot manual. Scheduler memeriksa kemutakhiran snapshot setiap sepuluh menit mulai pukul 00.10 WIB dan mengejar jadwal yang terlewat saat runner aktif kembali. `composer dev` sudah menjalankan scheduler pengembangan. Di server, daftarkan `schedule:run` setiap menit melalui scheduler sistem.
- `composer test` menjalankan tes PHPUnit. Tes alur kerja menggunakan database SQLite in-memory dan memeriksa isolasi sebelum memulai.
- Parameter operasional mengikuti usulan awal PRD. Apoteker perlu mengesahkan periode, ambang FSN, sumber lead time, cakupan MAX, dan kebijakan kedaluwarsa sebelum penggunaan lapangan.
- Untuk produksi, gunakan TLS, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `INVENTORY_SIMULATION=false`, dan web root `public/`. Jadwalkan backup MySQL harian ke lokasi terpisah. Uji pemulihan di database terisolasi dan rekonsiliasi jumlah dokumen, saldo per batch, dan outstanding sebelum menyetujui pemulihan.
- Migrasi historis massal, XLSX, dan UAT dengan pihak apotek masih memerlukan tindak lanjut. Validasi kebijakan dan data lapangan diperlukan sebelum hasil digunakan sebagai bukti empiris penelitian.
