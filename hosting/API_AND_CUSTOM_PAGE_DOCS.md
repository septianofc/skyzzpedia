# SKYZZ PEDIA — Dokumentasi Lengkap REST API (Open API, Closed API) & Custom Page Engine

Base URL Server: `https://app.septianfr.web.id`  
Base URL REST API: `https://app.septianfr.web.id/api/v1`

Seluruh respons REST API berbentuk JSON standar:
```json
{
  "success": true,
  "message": "Pesan status",
  "data": {}
}
```

---

## 1. Perbedaan Token & Header Autentikasi

| Jenis API | Header Wajib | Sumber Token | Diperbolehkan di APK / Browser? |
| :--- | :--- | :--- | :--- |
| **Open API** | `X-App-Id`, `X-App-Package`, `X-Device-Uuid`, opsional/wajib `X-Open-Api-Token` | Panel Admin → Pengaturan API → Generate Open Token | **YA** (APK Kotlin & Custom Page via `Skyzz.api()`) |
| **Member Session** | `Authorization: Bearer <access_token>` | `POST /auth/login`, `/auth/register`, `/auth/google` | **YA** (untuk rute profil, saldo, mutasi, transaksi, topup) |
| **Closed API** | `X-Closed-Api-Token: skz_closed_...` | Panel Admin → Pengaturan API → Generate Closed Token | **TIDAK** (Hanya untuk server tepercaya, bot WA/Telegram, ERP/CRM) |
| **Admin Dashboard** | `Authorization: Bearer <admin_token>` + `X-CSRF-Token` | `POST /admin/login` | **TIDAK** (Hanya untuk Web Admin Panel) |

---

## 2. Dokumentasi OPEN API (`/api/v1/*`)

### 2.1 Konfigurasi, Halaman & Perangkat
- **`GET /api/v1/app/health`** — Cek konektivitas server & database.
- **`GET /api/v1/app/config`** — Muat konfigurasi tema, navigasi bawah, version control, risk policy, pengumuman, ringkasan user (seluruh kunci privat & Service Account JSON disensor otomatis).
- **`GET /api/v1/security/challenge`** — Mengeluarkan nonce challenge acak sekali pakai (TTL 3 menit) untuk mengikat request mutasi sensitif ke token Google Play Integrity (`X-Integrity-Challenge` & `X-Integrity-Request-Hash`).
- **`GET /api/v1/pages/{page_id}`** — Muat halaman kustom dinamis (`rendered_html`, `rendered_footer_html`, `query_params`, `version`, `cache_id`). Mendukung `{{footer_custom}}` dari editor `footer_html` halaman atau default footer di Pengaturan Aplikasi.
- **`POST /api/v1/device/fcm-token`** — Simpan `device_uuid` & `fcm_token` (jika kosong tetap tersimpan berdasarkan `device_uuid`).
  ```json
  {
    "device_uuid": "AND-123456",
    "fcm_token": "fcm_token_atau_kosong",
    "device_name": "Xiaomi 2304",
    "os_version": "Android 14"
  }
  ```
- **`GET /api/v1/notifications`** & **`GET /api/v1/notifications/pending?since_id=0`** — Ambil notifikasi aktif berdasarkan `user_id` / `membership` / `device_uuid` / `all`.

### 2.2 Autentikasi, Profil & PIN
- **`POST /api/v1/auth/register`** — Body: `{"full_name","email","phone","password","referral_code"}`
- **`POST /api/v1/auth/login`** — Body: `{"identifier":"email_atau_hp","password":"..."}`
- **`POST /api/v1/auth/google`** — Body: `{"id_token":"google_id_token"}`
- **`POST /api/v1/auth/refresh`** — Body: `{"refresh_token":"..."}` *(memvalidasi device binding & status blokir perangkat)*.
- **`GET /api/v1/auth/me`** *(Bearer)* — Profil, saldo, poin, dan tier membership.
- **`POST /api/v1/auth/profile`** *(Bearer)* — Body: `{"full_name","phone"}`
- **`POST /api/v1/auth/profile/photo`** *(Bearer Multipart)* — Upload field `photo` (JPG/PNG/WEBP max 3 MB).
- **`POST /api/v1/auth/pin`** *(Bearer)* — Body: `{"pin_type":"app|trx","pin":"123456"}`
- **`POST /api/v1/auth/verify-pin`** *(Bearer)* — Body: `{"pin_type":"app|trx","pin":"123456"}`
- **`POST /api/v1/auth/account-deletion`** *(Bearer)* — Pengajuan/eksekusi penghapusan akun mandiri.

### 2.3 Katalog & Transaksi PPOB
- **`GET /api/v1/categories`** — Daftar kategori produk.
- **`GET /api/v1/categories/{id}/products?q=`** — Produk pada kategori tertentu.
- **`GET /api/v1/products?popular=1&q=`** — Semua produk atau produk populer.
- **`GET /api/v1/payment-methods?mode=checkout|topup|all`** — Metode pembayaran & QRIS aktif.
- **`POST /api/v1/transactions`** *(Bearer + `X-Idempotency-Key`)*:
  ```json
  {
    "product_id": 1,
    "destination": "081234567890",
    "payment_method_code": "SALDO"
  }
  ```
- **`GET /api/v1/transactions?status=all|success|pending|failed`** *(Bearer)* — Riwayat transaksi member.
- **`GET /api/v1/transactions/{refId}`** *(Bearer)* — Detail lengkap transaksi + log status.
- **`GET /api/v1/transactions/{refId}/receipt`** *(Bearer)* — Data struk resmi untuk cetak/reseller.
- **`GET /api/v1/transactions/recap?period=today|month|all`** *(Bearer)* — Rekap belanja & status.
- **`POST /api/v1/transactions/{refId}/proof`** *(Bearer Multipart)* — Upload bukti transfer manual.
- **`POST /api/v1/transactions/{refId}/cancel`** *(Bearer)* — Batalkan transaksi yang belum dibayar.

### 2.4 Dompet, Mutasi Saldo, Top Up, Poin & Daget
- **`GET /api/v1/wallet/history?type=all|credit|debit|topup|debit_trx|refund&q=&limit=100`** *(Bearer)*  
  Mengembalikan `balance`, `points`, daftar `ledgers` (`balance_before`, `balance_after`, `amount`, `reference_id`, `description`), dan `topups`.
- **`POST /api/v1/wallet/topup`** *(Bearer)* — Body: `{"amount":50000,"payment_method_code":"QRIS","linked_transaction_ref":""}`
- **`GET /api/v1/wallet/topups?status=all`** *(Bearer)* — Riwayat pengajuan top up.
- **`GET /api/v1/wallet/topups/{idOrCode}`** & **`/receipt`** *(Bearer)* — Detail & struk top up (`actions.can_cancel` bernilai `true` selama status `pending`).
- **`POST /api/v1/wallet/topup/{idOrCode}/cancel`** *(Bearer + Anti-Replay)* — Membatalkan permintaan top up berstatus `pending` agar member dapat membuat top up baru.
- **`POST /api/v1/wallet/topup/{idOrCode}/proof`** *(Bearer Multipart)* — Upload bukti transfer top up.
- **`POST /api/v1/points/convert`** *(Bearer)* — Body: `{"points":100}` (konversi poin ke saldo).
- **`GET /api/v1/daget/{code}`**, **`POST /api/v1/daget/{code}/claim`** *(Bearer)*, **`POST /api/v1/daget/create`** *(Bearer, mendukung `"custom_style": "ocean|sunset|emerald|royal|gold"`)* .

### 2.5 Pembayaran Otomatis MotaZR Direct Payment & Active Pending Guard
> **Aturan Keras Pending Payment:** Sistem **melarang** pembuatan invoice/top-up baru apabila member masih memiliki pembayaran atau top up berstatus `pending` (`HTTP 409`, `error_code: "PENDING_PAYMENT_EXISTS"`), kecuali pembayaran tersebut telah lunas (`paid`/`approved`), kedaluwarsa (`expired`), atau dibatalkan (`cancelled`/`rejected`).

- **`POST /api/v1/payments/motazr`** *(Bearer + Anti-Replay + Idempotency)* — Membuat invoice baru ke MotaZR Direct Payment melalui backend PHP (`POST {motazr_api_url}/payment`).
  - Request Body: `{"amount": 50000, "linked_transaction_ref": ""}`
  - Response `201`: mengembalikan `invoice` (`uuid`, `client_ref`, `topup_code`, `amount`, `unique_code`, `total`, `payment_url`, `status`, `expires_at`). Member wajib membayar nominal **persis** sesuai `total` (nominal + kode unik).
  - Response `409`: jika masih ada pending payment, mengembalikan `active_invoice` dan/atau `active_topup`.
- **`GET /api/v1/payments`** *(Bearer)* — Daftar riwayat invoice member beserta `active_pending_invoice` dan `active_pending_topup`.
- **`GET /api/v1/payments/{uuid}/status`** *(Bearer)* — Memeriksa status pembayaran ke gateway MotaZR secara live dan langsung mengkreditkan saldo dompet secara idempoten apabila status menjadi `paid`.
- **`POST /api/v1/payments/{uuid}/cancel`** *(Bearer + Anti-Replay)* — Membatalkan invoice `pending` agar member dapat membuat pembayaran baru.
- **`POST /api/v1/callbacks/motazr`** *(Webhook Server-to-Server)* — Callback otomatis dari MotaZR (`X-Motazr-Event`, `X-Motazr-Delivery`, `X-Motazr-Signature`, `X-Motazr-Timestamp`). Memverifikasi signature HMAC, mencatat ke `payment_webhook_logs`, dan mengkreditkan saldo atomik (`WalletService::mutate`).

**Konfirmasi Teknis Dokumentasi Privat MotaZR (`https://app.motazr.com/dokumentasi`):**
1. Formula input HMAC (`rawBody` vs `timestamp + "." + rawBody`), format prefix `sha256=`, serta apakah Webhook Secret terpisah dari API Key MotaZR.
2. Nama header timestamp resmi (`X-Motazr-Timestamp`).
3. Struktur JSON wrapper `GET /api/payment/{uuid}` serta variasi string status (`paid`/`settled`/`expired`/`cancelled`).
4. Dukungan parameter batas waktu kadaluarsa (`expired_minutes`/`expired_at`) pada payload `POST /api/payment`.

---

## 3. Dokumentasi CLOSED API (`/api/v1/closed/*`)

Semua endpoint Closed API **WAJIB** menyertakan header:
```
X-Closed-Api-Token: skz_closed_TOKEN_DARI_PANEL_ADMIN
Content-Type: application/json
```

### 3.1 Cek Koneksi Closed API
- **`GET /api/v1/closed/ping`**
  ```bash
  curl -s "https://app.septianfr.web.id/api/v1/closed/ping" \
    -H "X-Closed-Api-Token: skz_closed_xxxx"
  ```

### 3.2 Manajemen User (List, Nonaktifkan/Suspend, Hapus User)
- **`GET /api/v1/closed/users?status=active|suspended|deleted&q=&limit=100`**
- **`GET /api/v1/closed/users/{id}`**
- **`POST /api/v1/closed/users/{id}/status`** *(Nonaktifkan / Suspend / Aktifkan)*:
  ```bash
  curl -X POST "https://app.septianfr.web.id/api/v1/closed/users/12/status" \
    -H "Content-Type: application/json" \
    -H "X-Closed-Api-Token: skz_closed_xxxx" \
    -d '{"status":"suspended","suspension_type":"temporary","suspension_reason":"Aktivitas mencurigakan"}'
  ```
- **`DELETE /api/v1/closed/users/{id}`** *(Hapus User + Anonimasi PII + Cabut Sesi & FCM)*:
  ```bash
  curl -X DELETE "https://app.septianfr.web.id/api/v1/closed/users/12" \
    -H "Content-Type: application/json" \
    -H "X-Closed-Api-Token: skz_closed_xxxx" \
    -d '{"reason":"Dihapus melalui integrasi server"}'
  ```

### 3.3 Tambah / Kurang Saldo & Poin + Mutasi Saldo
- **`POST /api/v1/closed/wallets/adjust`** *(Tambah / Kurangi Saldo)*:
  ```bash
  curl -X POST "https://app.septianfr.web.id/api/v1/closed/wallets/adjust" \
    -H "Content-Type: application/json" \
    -H "X-Closed-Api-Token: skz_closed_xxxx" \
    -d '{"user_id":12,"direction":"credit","amount":50000,"note":"Deposit via Bot","idempotency_key":"BOT-1001"}'
  ```
  *(Gunakan `"direction":"debit"` untuk mengurangi saldo; server menolak jika saldo kurang.)*
- **`POST /api/v1/closed/points/adjust`** *(Tambah / Kurangi Poin)*:
  ```bash
  curl -X POST "https://app.septianfr.web.id/api/v1/closed/points/adjust" \
    -H "Content-Type: application/json" \
    -H "X-Closed-Api-Token: skz_closed_xxxx" \
    -d '{"user_id":12,"direction":"credit","points":250,"reason":"Reward Event Desember"}'
  ```
- **`GET /api/v1/closed/wallet/history?user_id=12&type=all&q=&limit=100`** — Audit mutasi saldo per member atau global.

### 3.4 Transaksi, Top Up & Notifikasi via Closed API
- **`GET /api/v1/closed/transactions?status=&user_id=&q=&limit=100`**
- **`POST /api/v1/closed/transactions/{id}/status`**  
  Body: `{"status":"success|failed|refunded|processing","serial_number":"SN12345","note":"Diproses server eksternal"}`
- **`POST /api/v1/closed/topups/{id}/process`**  
  Body: `{"action":"approve|reject","admin_note":"Mutasi bank valid"}`
- **`POST /api/v1/closed/notifications/send`**  
  Body: `{"target_type":"all|user|membership|device","target_id":12,"target_device_uuid":"","title":"Info Penting","body":"Pesan notifikasi"}`

---

## 4. Panduan Pembuatan Custom Page Bebas (HTML + CSS + JS Bridge)

Setiap halaman di menu **Halaman Kustom** panel admin mendukung HTML5, CSS3, ES6 JavaScript, variabel tema & member (**Shortcode**), serta jembatan native **`window.Skyzz`**.

### 4.1 Daftar Method `window.Skyzz`
| Method JS | Kegunaan |
| :--- | :--- |
| `Skyzz.api(method, path, bodyJson, callbackName)` | Memanggil endpoint Open API `/api/v1 + path` dengan token sesi & validasi anti-VPN/MITM APK. Respons dikirim ke `window[callbackName](rawJsonString)`. |
| `Skyzz.openPage(pageId, paramsJson)` | Navigasi ke Custom Page lain sambil mengirim parameter JSON (diakses lewat `window.SKYZZ_PARAMS`). |
| `Skyzz.openLink(url)` | Membuka tautan `/kustom/{pageId}?k=v` di dalam APK. |
| `Skyzz.switchTab(tabKey)` | Berpindah tab navigasi bawah (`beranda`, `riwayat`, `qris`, `rekap`, `profil`). |
| `Skyzz.openNative(target, param)` | Membuka layar native: `"trx_detail"` (`param = refId`), `"trx_history"`, `"wallet_history"`, `"topup"`, `"daget"`, `"pin_setup"`, `"notif"`. |
| `Skyzz.openReceipt(refId)` | Membuka Pratinjau Struk & Editor Harga/Logo/Nama Reseller. |
| `Skyzz.verifyTrxPinAndRun(callbackName)` | Meminta PIN Transaksi / Biometrik native lalu menjalankan `window[callbackName]()`. |
| `Skyzz.pickProof(id, callbackName)` | Membuka Android Photo Picker untuk upload bukti bayar ke server. |
| `Skyzz.pickProfilePhoto(callbackName)` | Membuka Photo Picker untuk foto profil member. |
| `Skyzz.openPinSetup()` / `Skyzz.openAccountDeletion()` / `Skyzz.logout()` | Pengaturan PIN, hapus akun, atau keluar akun. |
| `Skyzz.showToast(text)` / `Skyzz.copy(text)` / `Skyzz.share(title, text)` | Toast, salin teks, atau Share Sheet Android. |

### 4.2 Contoh Custom Page Lengkap: Mutasi & Detail Struk Reseller
```html
<style>
  :root{--p:{{warna_utama}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
  @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
  body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
  .card{background:var(--card);border:1px solid var(--bd);border-radius:14px;padding:14px;margin-bottom:10px}
</style>
<div class="card">
  <b>{{nama_user}}</b> — Saldo: Rp {{saldo_user}}<br>
  <button onclick="Skyzz.openNative('wallet_history','')">Buka Mutasi Native</button>
</div>
<div id="box"></div>
<script>
  window.onList = function(raw) {
    var r = JSON.parse(raw);
    var items = (r.success && r.data) ? r.data : [];
    box.innerHTML = items.map(function(t) {
      return "<div class=card onclick=\"Skyzz.openNative('trx_detail','" + t.ref_id + "')\">" +
             "<b>" + t.product_name + "</b> • Rp " + Number(t.total_amount).toLocaleString("id-ID") +
             "</div>";
    }).join("");
  };
  Skyzz.api("GET", "/transactions?status=all", "", "onList");
</script>
```

---

## 5. Arsitektur Keamanan Finansial (Anti-HMA-OSS, Anti-Clone, Risk Engine & Play Integrity)

### 5.1 Header Keamanan & Anti-Replay Wajib
Setiap request dari APK menyertakan header berikut ke backend:
- `X-App-Id`, `X-App-Package` — Diverifikasi terhadap konfigurasi server (`com.skyzzpediapay.app.id`).
- `X-App-Signature-Sha256` & `X-Cert-Zip-Sha256` — Hash SHA-256 sertifikat dari `PackageManager` dan pembacaan langsung file APK (`JarFile`), mendeteksi pemalsuan sertifikat / HMA-OSS hook.
- `X-App-Source-Path` & `X-Tracer-Pid` — Mendeteksi cloning (`user != 0`, path container virtual/sandbox) dan ptrace/debugger (`TracerPid > 0`).
- `X-Play-Integrity-Token`, `X-Integrity-Challenge`, `X-Integrity-Request-Hash` — Token Google Play Integrity yang didecode secara server-side memakai Service Account OAuth2 (`playintegrity.googleapis.com/v1/{package}:decodeIntegrityToken`) dan terikat ke challenge satu kali pakai + SHA-256 (`METHOD|PATH|DEVICE_UUID|CHALLENGE`).
- `X-Request-Timestamp` & `X-Request-Nonce` — Anti-replay dengan jendela waktu 300 detik (`strict_anti_replay` menolak request mutasi tanpa nonce/timestamp).
- `X-Security-Flags` — Sinyal hasil inspeksi lokal (`root`, `dev_mode`, `adb_enabled`, `hooking_mod`, `tamper`, `cloned_app`, `identity_mismatch`, `signature_spoofed`, `vpn`, `proxy`, `mitm_cert`, `sniffer`, `emulator`, `non_play_store`, `play_integrity_fail`).

### 5.2 Multi-Signal Risk Scoring Engine & Session Binding
- **`RiskScoringEngine`** menghitung skor risiko `0..100` dari sinyal server + perangkat, mencocokkan threshold `risk_score_limit_threshold` dan `risk_score_block_threshold`, lalu menghasilkan keputusan: `allow`, `warn`, `extra_verify`, `limit_sensitive`, atau `block`.
- **`enforce_device_session_binding`**: Setiap token sesi user terikat ke `device_uuid`. Jika sesi dipakai dari perangkat lain atau perangkat diblokir di tabel `user_devices`, backend langsung menolak dengan `401 SESSION_DEVICE_MISMATCH` atau `403 DEVICE_BLOCKED`.
- **`enforce_cloudflare`**: Opsional via Panel Admin → **Keamanan & Risk Policy** (`35. Keamanan & Risk Policy`). Jika aktif (`1`), `Security::clientIp()` mempercayai `CF-Connecting-IP` hanya ketika request menyertakan header `CF-Ray` dan menolak koneksi langsung tanpa proxy Cloudflare (`403 CLOUDFLARE_REQUIRED`). Matikan (`0`) apabila domain tidak melewati Cloudflare Proxy.
- Admin dapat mencabut sesi aktif kapan saja lewat Panel Admin → **Perangkat & Sesi** (`POST /api/v1/admin/sessions/{id}/revoke`).

### 5.3 Langkah Aktivasi Google Play Integrity di Google Cloud & Play Console
1. Aktifkan **Play Integrity API** di Google Cloud Console pada project yang sama dengan aplikasi Android Anda.
2. Buat **Service Account** di Google Cloud Console → IAM & Admin → Service Accounts, beri peran minimal untuk Play Integrity, lalu unduh kunci JSON-nya.
3. Di **Google Play Console** → App Integrity → hubungkan Google Cloud Project Number Anda dan aktifkan link API Access untuk Service Account tersebut.
4. Salin **Cloud Project Number**, daftar **SHA-256 Fingerprint** sertifikat rilis resmi (termasuk Google Play App Signing SHA-256), serta isi **Service Account JSON** ke Panel Admin → **Keamanan & Anti-Mod**.
5. Jalankan migrasi SQL `hosting/database/migrations/2026_12_upgrade.sql` di phpMyAdmin cPanel sebelum menggunakan fitur logging keamanan terbaru.

