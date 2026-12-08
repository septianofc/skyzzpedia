# Skyzz Pedia — Dokumentasi REST API v1 (JSON Strict)

Base URL: `https://app.septianfr.web.id/api/v1`

Semua respons menggunakan format amplop JSON standar:
```json
{
  "success": true,
  "message": "Berhasil",
  "data": {},
  "meta": {
    "request_id": "REQ-XXXXXXXXXXXX",
    "timestamp": "2026-12-08T00:00:00Z"
  }
}
```

---

## Cara Hit REST API & Header Wajib APK

Setiap permintaan dari aplikasi Android APK maupun JS Custom Page (`Skyzz.api(...)`) wajib menyertakan HTTP header identifikasi aplikasi dan perangkat:

| Header | Contoh | Keterangan |
|---|---|---|
| `X-App-Name` | `Skyzz Pedia` | Nama aplikasi |
| `X-App-Id` | `APP-SKYZZ-001` | ID aplikasi pada tabel `app_configs` |
| `X-App-Package` | `com.skyzzpediapay.app.id` | Package name Android |
| `X-App-Version` | `v1.0.0.0` | Version name aplikasi |
| `X-App-Version-Code` | `1` | Version code integer |
| `X-App-Cache-Id` | `skyzzpedia-v1` | Cache ID konfigurasi terakhir |
| `X-Device-Uuid` | `AND-XXXXXXXX` | UUID unik perangkat untuk keamanan & FCM |
| `X-Security-Flags` | `root,dev_mode,hooking_mod` | Sinyal keamanan perangkat (Root, Dev Mode/ADB, Modifikasi HP/Tamper, Play Integrity) |
| `X-Installer-Package` | `com.android.vending` | Sumber paket instalasi aplikasi |
| `X-Play-Integrity-Token` | `<integrity_token>` | Token Google Play Integrity API dari perangkat |
| `X-App-Signature` | `<sha256_hex>` | Hash sertifikat penandatangan APK (anti-repackage) |
| `Authorization` | `Bearer <access_token>` | Wajib untuk endpoint member/admin terproteksi |
| `X-Idempotency-Key` | `TRX-UUID-001` | Wajib/disarankan untuk `POST /transactions`, `POST /wallet/topup`, `POST /daget/{code}/claim` |
| `X-CSRF-Token` | `<csrf_token>` | Wajib untuk seluruh mutasi (`POST`/`DELETE`) pada `/admin/*` |

### Contoh cURL (APK / Client Public & Member)
```bash
curl -sS -X GET "https://app.septianfr.web.id/api/v1/app/config" \
  -H "Accept: application/json" \
  -H "X-App-Name: Skyzz Pedia" \
  -H "X-App-Id: APP-SKYZZ-001" \
  -H "X-App-Package: com.skyzzpediapay.app.id" \
  -H "X-App-Version: v1.0.0.0" \
  -H "X-App-Version-Code: 1" \
  -H "X-App-Cache-Id: skyzzpedia-v1" \
  -H "X-Device-Uuid: AND-DEVICE-001" \
  -H "Authorization: Bearer <ACCESS_TOKEN>"
```

### Contoh di Custom Page JS (`Skyzz.api`)
```javascript
const res = await Skyzz.api('/products?popular=1', { method: 'GET' });
if (res.success) {
  console.log(res.data);
}
```

---

## OPEN API (Boleh Dipanggil APK & Custom Pages)

Endpoint di bawah ini bersifat terbuka untuk aplikasi Android dan halaman kustom. Endpoint dengan tanda `(Auth)` wajib menyertakan `Authorization: Bearer <access_token>` dan tetap tunduk pada validasi kepemilikan data serta Zero-Client-Trust. Apabila perangkat melanggar kebijakan keamanan (Mode Pengembangan/ADB aktif, Root, Modifikasi sistem/hooking, atau gagal Google Play Integrity), endpoint auth/transaksi mengembalikan HTTP `403` (`SECURITY_POLICY_BLOCKED`) dan APK menampilkan layar penolakan akses.

### 1. Dynamic App, Custom Pages, Notifikasi & Device FCM
- `GET /` atau `GET /index.php` — Ping status layanan & koneksi database API v1
- `GET /app/health` — Pemeriksaan kesehatan server & database (online gate)
- `GET /app/config` — Ambil konfigurasi aplikasi, tema dinamis, version control, feature flags, navigasi kustom, pengumuman, status `security_risk` (termasuk `play_integrity_project_number`), dan profil sesi
- `GET /pages/{page_id}` — Render halaman kustom HTML/CSS/JS + Shortcode (`{{...}}`) atau JSON terstruktur; menerima query parameters dari tautan `/kustom/{page_id}?...` (`query_params`, `page_link`, `rendered_html`)
- `GET /payment-methods?mode=checkout|topup` — Daftar metode pembayaran & QRIS aktif
- `GET /notifications` — Daftar notifikasi pengguna / broadcast
- `POST /notifications/{id}/read` — Tandai notifikasi telah dibaca `(Auth)`
- `POST /device/fcm-token` (alias `POST /device/register`) — Simpan & perbarui token FCM serta metadata perangkat di `firebase_devices`

### 2. Autentikasi, Banding, Penghapusan Akun, Profil, PIN, Membership & Referral
- `POST /auth/register` — Registrasi akun baru (`full_name`, `email`, `phone`, `password`, `referral_code`)
- `POST /auth/login` — Login member (`identifier` / `email`, `password`)
- `POST /auth/google` — Verifikasi Google ID Token (`id_token`)
- `POST /auth/refresh` — Rotasi Access Token & Refresh Token (`refresh_token`)
- `POST /auth/logout` — Cabut sesi aktif
- `POST /auth/appeal` — Kirim permohonan banding akun tersuspensi
- `GET /auth/me` — Detail profil, saldo, poin & daftar perangkat aktif `(Auth)`
- `POST /auth/profile` — Perbarui profil, nomor HP, biometrik, atau password `(Auth)`
- `POST /auth/profile/photo` — Upload foto profil multipart (`photo`) via Android Photo Picker `(Auth)`
- `POST /auth/pin` — Atur/hapus PIN Aplikasi (`type: "app"`) atau PIN Transaksi (`type: "trx"`) `(Auth)`
- `POST /auth/verify-pin` — Verifikasi PIN 6 digit `(Auth)`
- `POST /auth/account-deletion` — Ajukan / eksekusi penghapusan akun `(Auth)`
- `GET /membership` — Informasi tier membership saat ini & daftar semua tier `(Auth)`
- `GET /referral` — Kode referral & riwayat undangan member `(Auth)`

### 3. Katalog, Transaksi PPOB, Dompet, Top Up, Struk & Rekap
- `GET /categories` — Daftar kategori aktif
- `GET /categories/{id}/products` — Produk berdasarkan kategori
- `GET /products?category_id=&popular=1&q=` — Daftar produk + harga diskon tier member
- `GET /products/{id}` — Detail produk
- `POST /transactions` — Buat transaksi (harga dihitung 100% di server, atomic wallet debit, idempotency `X-Idempotency-Key`, dan dispatch H2H bila mode `auto`) `(Auth)`
- `GET /transactions?status=&category_id=&date_from=&date_to=` — Riwayat transaksi `(Auth)`
- `GET /transactions/recap?period=today|month|all` (alias `GET /recap`) — Rekap pengeluaran & statistik kategori `(Auth)`
- `POST /transactions/{ref_id}/proof` — Upload bukti bayar transaksi non-saldo (`proof`) `(Auth)`
- `POST /transactions/{ref_id}/cancel` — Batalkan transaksi yang belum diproses/dibayar `(Auth)`
- `GET /transactions/{ref_id}/receipt` — Data struk resmi transaksi + format cetak 58mm/80mm `(Auth)`
- `GET /transactions/{ref_id}` — Detail transaksi & Serial Number `(Auth)`
- `GET /wallet/history` — Mutasi saldo double-entry & riwayat top up `(Auth)`
- `GET /wallet/topups` — Daftar riwayat top up member `(Auth)`
- `GET /wallet/topups/{idOrCode}/receipt` — Struk top up resmi `(Auth)`
- `GET /wallet/topups/{idOrCode}` — Detail permintaan top up `(Auth)`
- `POST /wallet/topup` — Buat permintaan top up saldo (`amount`, `payment_method_code`) `(Auth)`
- `POST /wallet/topup/{idOrCode}/proof` — Upload bukti transfer top up (`proof`) `(Auth)`
- `POST /points/convert` — Tukar poin menjadi saldo `(Auth)`

### 4. Skyzz Daget & App Link Resolver
- `GET /daget/history/mine` — Riwayat buat & klaim Daget milik user `(Auth)`
- `POST /daget/create` — Buat Dana Kaget baru dari saldo user (`total_amount`, `max_recipients`, `split_mode`, `description`) `(Auth)`
- `POST /daget/{code}/claim` — Klaim amplop Dana Kaget (idempoten & atomic lock) `(Auth)`
- `GET /daget/{code}` — Detail publik amplop Daget & status klaim
- `GET /deeplinks/resolve/{alias}` — Resolve App Link terverifikasi ke rute internal aplikasi

---

## CLOSED / TERLARANG API (Dilarang dari Client APK & JS Custom Page)

Seluruh endpoint di bawah ini **DILARANG keras** dipanggil dari kode APK Android maupun JavaScript Custom Page karena berisiko tinggi (mutasi saldo, persetujuan top up/transaksi, webhook pihak ketiga, konfigurasi sistem).

### 1. H2H & Payment Gateway Webhooks (Server-to-Server Only)
- `POST /callbacks/digiflazz` — Webhook Digiflazz (wajib signature HMAC `X-Hub-Signature`)
- `GET|POST /callbacks/okeconnect` — Callback OkeConnect (wajib kecocokan `secret`)
- `POST /callbacks/payment-gateway` — Webhook konfirmasi otomatis top up dari Payment Gateway / QRIS (wajib HMAC SHA-256 `X-Signature` / `X-Callback-Signature` atau `X-Webhook-Secret` sesuai `app_settings.payment_gateway_webhook_secret`). Menolak nominal tidak cocok, mencatat `topup_logs`, mengkreditkan saldo secara atomik (`TOPUP-...`), dan mengirim notifikasi FCM instan.

### 2. Admin Control Panel API (RBAC + Sesi Admin + `X-CSRF-Token`)
- `POST /admin/login` | `POST /admin/logout` | `GET /admin/bootstrap` | `GET /admin/system-diagnostics` | `GET /admin/backup/export`
- `POST /admin/cache/bump` | `POST /admin/logs/clear`
- `POST /admin/users/save` | `DELETE /admin/users/{id}` | `POST /admin/appeals/{id}/process` | `POST /admin/devices/{id}/toggle` | `POST /admin/account-deletions/{id}/process`
- `POST /admin/wallets/adjust` (Tambah/Kurangi saldo & poin member secara atomik + double-entry ledger + FCM)
- `POST /admin/memberships/save` | `DELETE /admin/memberships/{id}`
- `POST /admin/categories/save` | `DELETE /admin/categories/{id}`
- `POST /admin/products/save` | `DELETE /admin/products/{id}` | `POST /admin/products/bulk-add`
- `POST /admin/providers/save` | `POST /admin/providers/{code}/test` | `POST /admin/providers/{code}/sync`
- `POST /admin/transactions/{id}/status` | `POST /admin/transactions/{id}/check-h2h` | `POST /admin/topups/{id}/process`
- `POST /admin/payment-methods/save` | `POST /admin/payment-methods/upload-qris` | `DELETE /admin/payment-methods/{id}`
- `POST /admin/dagets/save` | `DELETE /admin/dagets/{id}`
- `POST /admin/deeplinks/save` | `DELETE /admin/deeplinks/{id}`
- `POST /admin/pages/save` | `GET /admin/pages/{page_id}/versions` | `POST /admin/pages/{page_id}/rollback` | `DELETE /admin/pages/{id}`
- `POST /admin/navigation/save` | `DELETE /admin/navigation/{id}`
- `POST /admin/settings/save` | `POST /admin/versions/save`
- `POST /admin/announcements/save` | `DELETE /admin/announcements/{id}`
- `POST /admin/notifications/send`
- `POST /admin/admins/save` | `DELETE /admin/admins/{id}`

**Kebijakan Zero-Client-Trust**: Client APK tidak pernah diperbolehkan mengirim nominal harga produk, perubahan saldo langsung, atau status `approved`/`success` dari sisi client. Semua keputusan finansial hanya terjadi di server setelah verifikasi token, HMAC/secret gateway, atau otorisasi admin.
