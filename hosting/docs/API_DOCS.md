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
    "timestamp": "2026-12-05T12:00:00Z"
  }
}
```

## HTTP Headers Wajib dari APK Android
| Header | Contoh | Keterangan |
|---|---|---|
| `X-App-Name` | `Skyzz Pedia` | Nama aplikasi |
| `X-App-Id` | `APP-SKYZZ-001` | ID aplikasi di `app_configs` |
| `X-App-Package` | `com.skyzzpediapay.app.id` | Package name Android |
| `X-App-Version` | `v1.0.0.0` | Version name |
| `X-App-Version-Code` | `1` | Version code integer |
| `X-App-Cache-Id` | `skyzzpedia-v1` | Cache ID terakhir |
| `X-Device-Uuid` | `AND-XXXXXXXX` | UUID unik perangkat |
| `Authorization` | `Bearer <token>` | Opsional (wajib untuk endpoint member/admin) |
| `X-CSRF-Token` | `<csrf_token>` | Wajib untuk semua mutasi (`POST/PUT/DELETE`) pada `/admin/*` |

---

## 1. Dynamic App, Custom Pages & Notifikasi
- `GET /app/health` — Pemeriksaan kesehatan server & database (online gate)
- `GET /app/config` — Ambil konfigurasi aplikasi, tema dinamis, version control, feature flags, navigasi kustom, pengumuman, dan profil sesi
- `GET /pages/{page_id}` — Render halaman kustom HTML/CSS/JS + Shortcode (`{{...}}`) sesuai status login
- `GET /payment-methods?mode=checkout|topup` — Daftar metode pembayaran & QRIS aktif
- `GET /notifications` — Daftar notifikasi pengguna / broadcast
- `POST /notifications/{id}/read` — Tandai notifikasi telah dibaca (Auth)
- `POST /device/fcm-token` — Simpan token FCM perangkat

## 2. Autentikasi, Profil, PIN, Membership & Referral
- `POST /auth/register` — Registrasi akun baru (`full_name`, `email`, `phone`, `password`, `referral_code`)
- `POST /auth/login` — Login member (`identifier` / `email`, `password`)
- `POST /auth/google` — Verifikasi Google ID Token (`id_token`)
- `POST /auth/refresh` — Rotasi Access Token & Refresh Token (`refresh_token`)
- `POST /auth/logout` — Cabut sesi aktif
- `GET /auth/me` — Detail profil, saldo, poin & daftar perangkat aktif
- `POST /auth/profile` — Perbarui profil, nomor HP, biometrik, atau password
- `POST /auth/profile/photo` — Upload foto profil multipart (`photo`) via Android Photo Picker
- `POST /auth/pin` — Atur/hapus PIN Aplikasi (`type: "app"`) atau PIN Transaksi (`type: "trx"`)
- `POST /auth/verify-pin` — Verifikasi PIN 6 digit
- `POST /auth/account-deletion` — Ajukan penghapusan akun
- `GET /membership` — Informasi tier membership saat ini & daftar semua tier
- `GET /referral` — Kode referral & riwayat undangan member

## 3. Katalog, Transaksi PPOB, Dompet, Top Up & Rekap
- `GET /categories` — Daftar kategori aktif
- `GET /categories/{id}/products` — Produk berdasarkan kategori
- `GET /products?category_id=&popular=1&q=` — Daftar produk + harga diskon member
- `GET /products/{id}` — Detail produk
- `POST /transactions` — Buat transaksi (server-side pricing, atomic wallet debit, idempotency via `X-Idempotency-Key`, dan dispatch H2H)
- `POST /transactions/{ref_id}/proof` — Upload bukti bayar transaksi non-saldo (`proof`)
- `GET /transactions?status=&category_id=&date_from=&date_to=&guest_token=` — Riwayat transaksi
- `GET /transactions/{ref_id}` — Detail transaksi & Serial Number
- `GET /transactions/recap?period=today|month|all` (alias `GET /recap`) — Rekap pengeluaran & statistik kategori
- `GET /wallet/history` — Mutasi saldo double-entry & riwayat top up
- `POST /wallet/topup` — Buat permintaan top up saldo
- `POST /wallet/topup/{idOrCode}/proof` — Upload bukti transfer top up (`proof`)
- `POST /points/convert` — Tukar poin menjadi saldo

## 4. H2H Callbacks
- `POST /callbacks/digiflazz` — Webhook Digiflazz (verifikasi HMAC `X-Hub-Signature`)
- `GET|POST /callbacks/okeconnect` — Callback OkeConnect (verifikasi `secret`)

## 5. Admin Control Panel API (RBAC + CSRF)
- `POST /admin/login` | `POST /admin/logout` | `GET /admin/bootstrap` | `GET /admin/system-diagnostics`
- `POST /admin/cache/bump` | `POST /admin/logs/clear`
- `POST /admin/users/save` | `DELETE /admin/users/{id}` | `POST /admin/wallets/adjust`
- `POST /admin/memberships/save` | `DELETE /admin/memberships/{id}`
- `POST /admin/categories/save` | `DELETE /admin/categories/{id}`
- `POST /admin/products/save` | `DELETE /admin/products/{id}` | `POST /admin/products/bulk-add`
- `POST /admin/providers/save` | `POST /admin/providers/{code}/test` | `POST /admin/providers/{code}/sync`
- `POST /admin/transactions/{id}/status` | `POST /admin/transactions/{id}/check-h2h` | `POST /admin/topups/{id}/process`
- `POST /admin/payment-methods/save` | `POST /admin/payment-methods/upload-qris` | `DELETE /admin/payment-methods/{id}`
- `POST /admin/pages/save` | `GET /admin/pages/{page_id}/versions` | `POST /admin/pages/{page_id}/rollback` | `DELETE /admin/pages/{id}`
- `POST /admin/navigation/save` | `DELETE /admin/navigation/{id}`
- `POST /admin/settings/save` | `POST /admin/versions/save`
- `POST /admin/announcements/save` | `DELETE /admin/announcements/{id}`
- `POST /admin/notifications/send` | `POST /admin/account-deletions/{id}/process`
- `POST /admin/admins/save` | `DELETE /admin/admins/{id}`
