# Skyzz Pedia — Panduan Instalasi & Operasional cPanel Subdomain

**Identitas Aplikasi & Subdomain:**
- **Nama Aplikasi:** Skyzz Pedia
- **Package Name:** `com.skyzzpediapay.app.id`
- **App ID:** `APP-SKYZZ-001`
- **Versi:** `v1.0.0.0` (`versionCode: 1`)
- **Subdomain URL:** `https://app.septianfr.web.id`
- **API Base URL:** `https://app.septianfr.web.id/api/v1`
- **Document Root cPanel:** `/home/caspedia/app.septianfr.web.id/` *(bukan `/home/caspedia/public_html/`)*
- **Arsitektur:** PHP 8.2+ Native + MySQL/MariaDB + REST API JSON (100% Kompatibel cPanel Shared Hosting, tanpa Node.js/Docker/VPS, tanpa Deep Link / App Link)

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
5. *(Opsional keamanan tambahan)* Hapus file `install.php` setelah selesai.
6. Login ke Admin Panel di **`https://app.septianfr.web.id/admin/`**.
   - Jika memakai import manual `schema.sql` tanpa installer, kredensial default adalah username `admin` dan password `SkyzzAdmin2026!` *(segera ganti melalui menu 31. Admin & Hak Akses)*.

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

## 3. Pengaturan H2H Provider (OkeConnect & Digiflazz)
1. Buka **9. Provider H2H** di Dashboard Admin.
2. Masukkan kredensial resmi OkeConnect / Digiflazz lalu klik **Simpan Kredensial**.
3. Klik **Test Koneksi & Cek Saldo** untuk memverifikasi koneksi.
4. Klik **Sync Produk H2H** lalu buka **8. Bulk Add Produk API** untuk mengimpor produk ke katalog dengan markup nominal atau persen.
5. Konfigurasi URL Webhook di panel provider:
   - **Digiflazz:** `https://app.septianfr.web.id/api/v1/callbacks/digiflazz`
   - **OkeConnect:** `https://app.septianfr.web.id/api/v1/callbacks/okeconnect?secret=WEBHOOK_SECRET_ANDA`

## 4. Pengaturan Firebase Cloud Messaging (FCM HTTP v1)
1. Buka Firebase Console → Project Settings → **Service Accounts** → Generate New Private Key (JSON).
2. Buka **24. Firebase** di Dashboard Admin.
3. Aktifkan FCM, masukkan **Firebase Project ID**, tempel isi JSON Service Account, lalu simpan.
4. Uji pengiriman notifikasi melalui menu **26. Notifikasi**.

## 5. URL Publik Kepatuhan Google Play & Diagnostik
Server otomatis menyediakan halaman web publik berikut tanpa konfigurasi tambahan:
- **Admin Control Panel:** `https://app.septianfr.web.id/admin/`
- **API Health Check:** `https://app.septianfr.web.id/api/v1/app/health`
- **Custom Page Web Preview:** `https://app.septianfr.web.id/kustom/{page_id}`
- **Kebijakan Privasi:** `https://app.septianfr.web.id/privacy-policy`
- **Kebijakan Layanan:** `https://app.septianfr.web.id/kebijakan-layanan`
- **Penghapusan Akun (Play Store):** `https://app.septianfr.web.id/akun/account-deletion`
