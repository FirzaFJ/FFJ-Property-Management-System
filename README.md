# Property Management System

Aplikasi web untuk membantu pemilik dan pengelola properti mengatur properti, unit, penyewa, masa sewa, tagihan, pembayaran, dan laporan perbaikan dalam satu tempat.

## Fitur

### Panel landlord

- Mengelola properti dan unit kamar.
- Membuat sewa baru dan memperpanjang masa sewa.
- Membatasi tenant hanya memiliki satu sewa aktif dalam satu waktu.
- Mengelola tenant dan melihat status sewa serta tagihannya.
- Membuat dan mengelola invoice, mencatat pembayaran tunai, serta memproses pembayaran online melalui Midtrans.
- Menangani status invoice, pembayaran, lease, dan unit pada proses jatuh tempo atau check-out.
- Mengelola laporan perbaikan tenant dan memperbarui status tindak lanjut.
- Melihat rekap pemasukan bulanan, rincian transaksi, filter periode/properti, dan mengunduh laporan CSV.

### Portal tenant

- Melihat unit dan informasi masa sewa.
- Melihat invoice, status tagihan, tenggat pembayaran, dan riwayat pembayaran.
- Membayar invoice melalui Midtrans.
- Mengirim dan memantau laporan perbaikan.
- Mengakses halaman melalui layout responsif untuk desktop maupun mobile.

## Teknologi

- **Backend:** Laravel 13, PHP 8.3, Laravel Sanctum
- **Frontend:** Vue 3, Vite, Tailwind CSS
- **Database default:** SQLite (dapat disesuaikan melalui konfigurasi Laravel)
- **Pembayaran:** Midtrans
- **PDF:** Laravel DomPDF

## Persyaratan

- PHP 8.3 atau lebih baru beserta ekstensi yang dibutuhkan Laravel.
- Composer.
- Node.js dan npm.
- SQLite atau database lain yang didukung Laravel.

## Instalasi lokal

Clone repository, lalu jalankan perintah berikut dari direktori proyek:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
```

`.env.example` menggunakan SQLite secara default. Jika menggunakan database lain, sesuaikan konfigurasi `DB_*` di `.env` sebelum menjalankan migrasi.

Jalankan server Laravel:

```powershell
php artisan serve
```

Untuk pengembangan frontend dengan hot reload, jalankan pada terminal lain:

```powershell
npm run dev
```

Buka alamat aplikasi yang ditampilkan oleh `php artisan serve` di browser.

> Seeder menyediakan data contoh untuk pengembangan lokal. Jangan gunakan akun atau kata sandi contoh dari seeder di lingkungan publik atau produksi; ubah kredensial dan tinjau konfigurasi sebelum deployment.

## Konfigurasi Midtrans

Pembayaran online memerlukan kredensial Midtrans. Aplikasi dapat menggunakan pengaturan Midtrans milik landlord atau konfigurasi fallback di `.env`:

```dotenv
MIDTRANS_SERVER_KEY=
MIDTRANS_CLIENT_KEY=
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_NOTIFICATION_URL=
```

Gunakan kredensial sandbox saat pengembangan. Untuk menerima notifikasi pembayaran, konfigurasikan URL notifikasi yang dapat dijangkau oleh Midtrans. Jangan commit file `.env` atau kredensial ke repository.

## Pengujian

Jalankan seluruh tes backend dengan:

```powershell
php artisan test
```

Tes menggunakan SQLite in-memory agar data pengujian terisolasi dari database aplikasi.

## Catatan bisnis

- Tanggal jatuh tempo invoice awal dihitung dari titik tengah periode sewa.
- Laporan keuangan menggunakan basis kas: hanya transaksi pembayaran berhasil yang dihitung sebagai pemasukan.
- Tagihan belum dibayar bukan pemasukan. Status pembayaran yang pending atau dibalik tidak dimasukkan ke rekap pemasukan.
- Tenant hanya dapat memiliki satu sewa aktif secara global. Tenant dapat menyewa kembali setelah sewa sebelumnya tidak lagi berstatus aktif.
