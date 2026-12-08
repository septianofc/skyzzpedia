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
- **`GET /api/v1/app/config`** — Muat konfigurasi tema, navigasi bawah, version control, risk policy, pengumuman, ringkasan user.
- **`GET /api/v1/pages/{page_id}`** — Muat halaman kustom dinamis (`rendered_html`, `query_params`, `version`, `cache_id`).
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
- **`POST /api/v1/auth/refresh`** — Body: `{"refresh_token":"..."}`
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
- **`GET /api/v1/wallet/topups/{idOrCode}`** & **`/receipt`** *(Bearer)* — Detail & struk top up.
- **`POST /api/v1/wallet/topup/{idOrCode}/proof`** *(Bearer Multipart)* — Upload bukti transfer top up.
- **`POST /api/v1/points/convert`** *(Bearer)* — Body: `{"points":100}` (konversi poin ke saldo).
- **`GET /api/v1/daget/{code}`**, **`POST /api/v1/daget/{code}/claim`** *(Bearer)*, **`POST /api/v1/daget/create`** *(Bearer)*.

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
