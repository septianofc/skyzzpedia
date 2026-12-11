# Skyzz Pedia — Panduan Instalasi & Operasional cPanel Subdomain

**Identitas Aplikasi & Subdomain:**
- **Nama Aplikasi:** Skyzz Pedia
- **Package Name:** `com.skyzzpediapay.app.id`
- **App ID:** `APP-SKYZZ-001`
- **Versi:** `v1.0.0.0` (`versionCode: 1`)
- **Subdomain URL:** `https://app.septianfr.web.id`
- **API Base URL:** `https://app.septianfr.web.id/api/v1`
- **Document Root cPanel:** `/home/caspedia/app.septianfr.web.id/` *(bukan `/home/caspedia/public_html/`)*
- **Arsitektur:** PHP 8.2+ Native + MySQL/MariaDB + REST API JSON (100% Kompatibel cPanel Shared Hosting, tanpa Node.js/Docker/VPS, mendukung Verified Android App Links)

---

## 1. Instalasi Otomatis 1-Klik di Subdomain cPanel (Disarankan)
1. Upload seluruh isi folder `/hosting/` langsung ke direktori subdomain:
   `/home/caspedia/app.septianfr.web.id/`
   *(Pastikan file tersembunyi `.htaccess` di root, `api/v1/.htaccess`, dan `uploads/.htaccess` ikut ter-upload).*
2. Pastikan PHP aktif versi **8.2 atau lebih baru** dengan ekstensi `pdo_mysql`, `curl`, `fileinfo`, `openssl`, dan `mbstring`.
3. Buat database MySQL/MariaDB dan user database di menu **MySQL Databases** cPanel, lalu berikan **ALL PRIVILEGES**.
4. Buka installer otomatis di browser:
   **`https://app.septianfr.web.id/install.php`**
   - Installer akan mengecek environment PHP, menulis `config/config.php` dengan secret 64-karakter acak, mengimpor `database/schema.sql`, membuat akun Super Admin, dan langsung mengunci installer (`.installed.lock`).
   - **Upgrade Instalasi Lama:** Jika database sudah pernah dipasang sebelumnya, jalankan file migrasi SQL **`database/migrations/2026_12_upgrade.sql`** (atau khusus tambahan MotaZR: **`database/migrations/motazr_direct_payment.sql`**) melalui phpMyAdmin (kompatibel MySQL 5.7/8.0 & MariaDB, aman & idempoten).
5. *(Opsional keamanan tambahan)* Hapus file `install.php` setelah selesai.
6. Login ke Admin Panel di **`https://app.septianfr.web.id/admin/`** menggunakan akun Super Admin yang Anda buat saat menjalankan `install.php` (atau buat akun admin pertama melalui CLI/SQL dengan `password_hash(..., PASSWORD_ARGON2ID)` jika mengimpor `schema.sql` secara manual).

## 2. Pengaturan Cron Job cPanel
Tambahkan Cron Job baru di menu **Cron Jobs** cPanel (interval setiap 1 menit `* * * * *`):
```bash
/usr/local/bin/php /home/caspedia/app.septianfr.web.id/cron/runner.php >/dev/null 2>&1
```
Cron ini otomatis:
- Rekonsiliasi status transaksi H2H (`pending`/`processing`) ke OkeConnect & Digiflazz
- Refund otomatis saldo member jika H2H mengembalikan status gagal
- Kedaluwarsa transaksi & top up yang melewati batas waktu
- Mengirim antrean notifikasi FCM dan membersihkan sesi/rate limit kedaluwarsa

## 3. Mode Transaksi & Top Up (Default MANUAL + Opsional AUTO)
- Secara default, seluruh **Transaksi PPOB** dan **Top Up Saldo** berjalan dalam **Mode MANUAL** agar admin memegang kendali penuh verifikasi sebelum dana/produk diproses.
- Anda dapat mengaktifkan **Mode AUTO** secara global maupun spesifik per kategori, produk, provider H2H, atau metode pembayaran melalui menu **Struk & Mode Proses**, **Produk & Kategori**, **Provider H2H**, dan **Metode Pembayaran**.
- Prioritas resolusi mode:
  - Transaksi: `Produk` → `Kategori` → `Provider H2H` → `Global (manual)`.
  - Top Up: `Metode Pembayaran` → `Global (manual)`.

## 4. Pengaturan H2H Provider (OkeConnect & Digiflazz)
1. Buka **Provider H2H** di Dashboard Admin.
2. Masukkan kredensial resmi OkeConnect / Digiflazz lalu klik **Simpan Kredensial**.
3. Klik **Test Koneksi & Cek Saldo** untuk memverifikasi koneksi.
4. Klik **Sync Produk H2H** lalu buka **Bulk Add Produk API** untuk mengimpor produk ke katalog dengan markup nominal atau persen.
5. Konfigurasi URL Webhook di panel provider:
   - **Digiflazz:** `https://app.septianfr.web.id/api/v1/callbacks/digiflazz`
   - **OkeConnect:** `https://app.septianfr.web.id/api/v1/callbacks/okeconnect?secret=WEBHOOK_SECRET_ANDA`

## 5. Pengaturan Firebase Cloud Messaging (FCM HTTP v1) & Tracking Perangkat
1. Buka Firebase Console → Project Settings → **Service Accounts** → Generate New Private Key (JSON).
2. Buka **Firebase** di Dashboard Admin, aktifkan FCM, masukkan **Firebase Project ID**, tempel isi JSON Service Account, lalu simpan.
3. Setiap perangkat Android otomatis menyimpan `device_uuid`, metadata perangkat, dan token FCM (saat aplikasi dibuka, saat login, dan saat token diperbarui) melalui endpoint `POST /api/v1/device/fcm-token`.
4. Pantau seluruh perangkat terdaftar dan kirim push notifikasi melalui menu **Perangkat & FCM** dan **Notifikasi**.

## 6. Verified Android App Links & Skyzz Daget
- Server secara otomatis menyajikan **`https://app.septianfr.web.id/.well-known/assetlinks.json`** (dengan header `Content-Type: application/json`) menggunakan SHA-256 certificate fingerprint yang dapat diatur di menu **Deep Link Builder** atau **Pengaturan Keamanan**.
- Tautan yang diverifikasi langsung ke aplikasi Android:
  - **`https://app.septianfr.web.id/open/{alias}`** — Deep Link kustom dari Admin Deep Link Builder
  - **`https://app.septianfr.web.id/daget/{kode}`** — Tautan klaim saldo **SKYZZ DAGET** (dilengkapi fallback halaman web otomatis jika APK belum terpasang)
  - **`https://app.septianfr.web.id/kustom/{page_id}`** — Halaman kustom dinamis

## 7. URL Publik Kepatuhan Google Play & Diagnostik
Server otomatis menyediakan halaman web publik berikut tanpa konfigurasi tambahan:
- **Admin Control Panel:** `https://app.septianfr.web.id/admin/`
- **Verified App Links JSON:** `https://app.septianfr.web.id/.well-known/assetlinks.json`
- **API Health Check:** `https://app.septianfr.web.id/api/v1/app/health`
- **Landing Klaim Daget:** `https://app.septianfr.web.id/daget/{kode}`
- **Custom Page Web Preview:** `https://app.septianfr.web.id/kustom/{page_id}`
- **Kebijakan Privasi:** `https://app.septianfr.web.id/privacy-policy`
- **Kebijakan Layanan:** `https://app.septianfr.web.id/kebijakan-layanan`
- **Penghapusan Akun Otomatis (Play Store):** `https://app.septianfr.web.id/akun/account-deletion`
