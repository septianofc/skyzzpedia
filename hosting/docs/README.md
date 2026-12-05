# Skyzz Pedia — Panduan Instalasi Shared Hosting (cPanel / PHP 8.2+ / MySQL)

Folder `/hosting` ini 100% menggunakan **PHP, MySQL/MariaDB, HTML5, CSS3, dan ES6 JavaScript** (tanpa Node.js, tanpa `.ts`/`.tsx`). Semua komunikasi antara server hosting dan aplikasi Android **Skyzz Pedia (`com.skyzzpediapay.app.id`)** menggunakan format **JSON murni**.

## Langkah Instalasi di Shared Hosting
1. Upload seluruh isi folder `hosting/` ke `public_html/` (atau subdomain seperti `app.septianfr.web.id`).
2. Buat database MySQL/MariaDB di cPanel lalu impor file `database/schema.sql` melalui phpMyAdmin.
3. Salin `config/config.example.php` menjadi `config/config.php` dan isi:
   - `db.host`, `db.name`, `db.user`, `db.pass`
   - `security.token_secret` (buat string acak 64 karakter)
   - `security.cron_secret` (kunci rahasia untuk cron HTTP jika tidak memakai CLI)
4. Pastikan folder `uploads/` dapat ditulis (`chmod 755 uploads`).
5. Buka `https://domain-anda/admin/` di browser. Pada kunjungan pertama, buat akun **Super Admin** melalui layar instalasi pertama.
6. Pasang Cron Job di cPanel (setiap 2–5 menit):
   ```bash
   php /home/USER_CPANEL/public_html/cron/runner.php >/dev/null 2>&1
   ```
7. Untuk Android App Links, ganti `REPLACE_WITH_YOUR_PLAY_APP_SIGNING_SHA256_FINGERPRINT` di `.well-known/assetlinks.json` dengan SHA-256 Play App Signing / GitHub Release Keystore Anda.

## Halaman Legal Google Play Store (Siap Pakai)
- Privacy Policy: `https://domain-anda/privacy-policy`
- Kebijakan Layanan: `https://domain-anda/kebijakan-layanan`
- Penghapusan Akun: `https://domain-anda/akun/account-deletion`
