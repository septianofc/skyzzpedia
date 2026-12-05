# Skyzz Pedia — Dokumentasi JSON REST API v1

Seluruh endpoint berada di bawah `/api/v1/` dan selalu mengembalikan JSON standar:
```json
{
  "success": true,
  "message": "Berhasil",
  "data": {},
  "meta": { "request_id": "REQ-...", "timestamp": "2026-12-05T07:00:00Z" }
}
```

## Header Wajib dari APK Android
- `X-App-Id: APP-SKYZZ-001`
- `X-App-Package: com.skyzzpediapay.app.id`
- `X-App-Version: v1.0.0.0`
- `X-App-Version-Code: 1`
- `X-App-Cache-Id: <cache_id_tersimpan>`
- `Authorization: Bearer <access_token>` (dikirim pada setiap request member & custom halaman berproteksi)

## Daftar Endpoint Utama
| Method | Endpoint | Keterangan |
|---|---|---|
| GET | `/api/v1/app/config` | Konfigurasi dinamis, tema, navigasi, deeplink, update APK, Cache-ID |
| GET | `/api/v1/pages/{page_id}` | Custom halaman terpadu 1 field `code` (HTML+CSS+JS) + Shortcode ter-render |
| POST | `/api/v1/auth/register` | Daftar member baru + kode referral |
| POST | `/api/v1/auth/login` | Login email/HP + password → Access & Refresh Token |
| POST | `/api/v1/auth/refresh` | Rotasi Refresh Token |
| GET | `/api/v1/auth/me` | Profil member, saldo, poin, membership |
| POST | `/api/v1/auth/set-pin` | Simpan App PIN / Transaction PIN (6 digit) |
| POST | `/api/v1/auth/verify-pin` | Verifikasi App PIN / Transaction PIN |
| POST | `/api/v1/auth/delete-account` | Pengajuan hapus akun dari aplikasi |
| GET | `/api/v1/categories` | Daftar kategori PPOB & Pulsa |
| GET | `/api/v1/categories/{id}/products` | Daftar produk berdasarkan kategori |
| GET | `/api/v1/products?q=...&popular=1` | Cari / filter produk |
| GET | `/api/v1/payment-methods?mode=checkout\|topup` | Metode pembayaran & QRIS |
| POST | `/api/v1/transactions` | Buat transaksi (Saldo otomatis, Guest non-saldo, atau Auto-TopUp jika saldo kurang) |
| GET | `/api/v1/transactions` | Riwayat transaksi member / tamu (`guest_token`) |
| GET | `/api/v1/transactions/recap?period=today\|month\|all` | Rekap transaksi |
| GET | `/api/v1/wallet/history` | Saldo, poin, ledger mutasi & riwayat top up |
| POST | `/api/v1/wallet/topup` | Buat permintaan top up (mendukung `linked_transaction_ref`) |
| POST | `/api/v1/wallet/topup/{id}/proof` | Upload bukti transfer (multipart field `proof`) |
| POST | `/api/v1/wallet/convert-points` | Tukar poin menjadi saldo |
| GET | `/api/v1/notifications` | Inbox notifikasi |
| GET/POST | `/api/v1/admin/*` | Seluruh kontroler Web Admin (Bearer Admin Token) |
