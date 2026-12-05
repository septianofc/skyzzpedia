# Skyzz Pedia — Panduan Instalasi & Operasional cPanel Shared Hosting

**Identitas Aplikasi:**
- **Nama Aplikasi:** Skyzz Pedia
- **Package Name:** `com.skyzzpediapay.app.id`
- **App ID:** `APP-SKYZZ-001`
- **Versi:** `v1.0.0.0` (`versionCode: 1`)
- **Domain API Default:** `https://app.septianfr.web.id/api/v1`
- **Arsitektur:** PHP 8.2+ Native + MySQL/MariaDB + REST API JSON (100% Kompatibel cPanel Shared Hosting, tanpa Node.js/Docker/VPS, tanpa Deep Link / App Link)

---

## 1. Instalasi di cPanel Shared Hosting
1. Upload seluruh isi folder `/hosting/` ke direktori root domain Anda (misalnya `/home/USER/public_html/` atau subdomain `app.septianfr.web.id`).
2. Pastikan PHP aktif versi **8.2 atau lebih baru** dengan ekstensi `pdo_mysql`, `curl`, `fileinfo`, `openssl`, dan `mbstring`.
3. Buat database MySQL/MariaDB dan user database di menu **MySQL Databases** cPanel, lalu berikan **ALL PRIVILEGES**.
4. Import berkas `/hosting/database/schema.sql` melalui **phpMyAdmin**.
5. Salin `/hosting/config/config.example.php` menjadi `/hosting/config/config.php` dan sesuaikan:
   - `db.host`, `db.name`, `db.user`, `db.pass`
   - `base_url` (contoh: `https://app.septianfr.web.id`)
   - `security.token_secret` (buat string acak 64 karakter)
   - `security.cors_origins` (daftar origin domain admin panel Anda)
6. Pastikan folder `/hosting/uploads/` memiliki izin tulis (`chmod 755`).
7. Buka dashboard admin di `https://DOMAIN-ANDA/admin/` dan login dengan akun default:
   - **Username:** `admin`
   - **Password:** `SkyzzAdmin2026!` *(wajib segera diganti melalui menu 31. Admin & Hak Akses)*.

## 2. Pengaturan Cron Job cPanel
Tambahkan Cron Job baru di menu **Cron Jobs** cPanel (interval setiap 1 menit `* * * * *`):
```bash
/usr/local/bin/php /home/USER_CPANEL/public_html/cron/runner.php >/dev/null 2>&1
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
   - **Digiflazz:** `https://DOMAIN-ANDA/api/v1/callbacks/digiflazz`
   - **OkeConnect:** `https://DOMAIN-ANDA/api/v1/callbacks/okeconnect?secret=WEBHOOK_SECRET_ANDA`

## 4. Pengaturan Firebase Cloud Messaging (FCM HTTP v1)
1. Buka Firebase Console → Project Settings → **Service Accounts** → Generate New Private Key (JSON).
2. Buka **24. Firebase** di Dashboard Admin.
3. Aktifkan FCM, masukkan **Firebase Project ID**, tempel isi JSON Service Account, lalu simpan.
4. Uji pengiriman notifikasi melalui menu **26. Notifikasi**.

## 5. URL Publik Kepatuhan Google Play
Server otomatis menyediakan halaman web publik berikut tanpa konfigurasi tambahan:
- **Custom Page Web Preview:** `https://DOMAIN-ANDA/kustom/{page_id}`
- **Kebijakan Privasi:** `https://DOMAIN-ANDA/privacy-policy`
- **Kebijakan Layanan:** `https://DOMAIN-ANDA/kebijakan-layanan`
- **Penghapusan Akun (Play Store):** `https://DOMAIN-ANDA/akun/account-deletion`
