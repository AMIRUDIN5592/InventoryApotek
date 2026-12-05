# Inventory Apotek Tobat Farma Dua

Aplikasi internal persediaan obat berdasarkan PRD-INV-001 v1.0 dan naskah skripsi revisi BAB I–II. Stack aplikasi menggunakan Laravel 13, PHP 8.5 atau lebih baru dalam seri PHP 8, Blade, CSS lokal, JavaScript, dan MySQL. SQLite digunakan untuk demonstrasi lokal dan pengujian otomatis.

## Menjalankan aplikasi

Gunakan PHP 8.5, Composer 2, dan ekstensi PDO yang sesuai dengan database. Aset antarmuka tersedia langsung di `public/assets`.

1. Jalankan `composer install`.
2. Untuk instalasi baru, salin `.env.example` ke `.env` dan jalankan `php artisan key:generate`.
3. Buat database MySQL khusus aplikasi dan isi `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD`.
4. Jalankan `php artisan migrate`.
5. Buat administrator dengan `php artisan inventory:admin admin@example.test`. Perintah meminta kata sandi melalui prompt tersembunyi. Administrator dapat menambahkan akun petugas dan apoteker dari menu Pengguna.
6. Jalankan `php artisan serve --host=127.0.0.1 --port=8785` dan buka [aplikasi lokal](http://127.0.0.1:8785).

Pada volume exFAT, ekstraksi dependensi Composer dapat terganggu oleh metadata AppleDouble. Pasang dependensi pada checkout di volume APFS atau instal dari salinan `composer.json` dan `composer.lock` di direktori APFS sementara, salin `vendor` ke proyek, lalu jalankan `php artisan package:discover`.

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

- `php artisan inventory:analyze` membuat snapshot harian secara manual. Laravel Scheduler menjadwalkannya pukul 00.10 WIB. Jalankan `php artisan schedule:work` untuk lingkungan pengembangan atau daftarkan `schedule:run` pada cron server.
- `composer test` menjalankan tes PHPUnit. Tes alur kerja menggunakan database SQLite in-memory dan memeriksa isolasi sebelum memulai.
- Parameter operasional mengikuti usulan awal PRD. Apoteker perlu mengesahkan periode, ambang FSN, sumber lead time, cakupan MAX, dan kebijakan kedaluwarsa sebelum penggunaan lapangan.
- Untuk produksi, gunakan TLS, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `INVENTORY_SIMULATION=false`, dan web root `public/`. Jadwalkan backup MySQL harian ke lokasi terpisah. Uji pemulihan di database terisolasi dan rekonsiliasi jumlah dokumen, saldo per batch, dan outstanding sebelum menyetujui pemulihan.
- Migrasi historis massal, XLSX, dan UAT dengan pihak apotek masih memerlukan tindak lanjut. Validasi kebijakan dan data lapangan diperlukan sebelum hasil digunakan sebagai bukti empiris penelitian.
