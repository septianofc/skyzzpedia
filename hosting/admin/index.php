<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Skyzz Pedia — Web Admin Controller</title>
  <link rel="icon" type="image/png" href="/assets/img/logo.png">
  <link rel="stylesheet" href="/admin/assets/css/admin.css">
</head>
<body>
  <!-- Auth / First-Run Super Admin Setup Screen -->
  <div id="authView" class="auth-shell">
    <div class="auth-card">
      <div class="brand-lockup">
        <img src="/assets/img/logo.png" alt="Logo Skyzz Pedia" class="brand-logo">
        <div>
          <h1>Skyzz Pedia Admin</h1>
          <p class="muted">Controller JSON API • com.skyzzpediapay.app.id</p>
        </div>
      </div>

      <div id="setupBanner" class="notice hidden">
        <strong>Instalasi Pertama:</strong> Belum ada akun Super Admin di database. Buat akun Super Admin pertama Anda sekarang.
      </div>

      <form id="bootstrapForm" class="stack hidden">
        <label>Nama Lengkap<input type="text" id="bsFullName" required placeholder="Super Admin Skyzz Pedia"></label>
        <label>Username<input type="text" id="bsUsername" required placeholder="admin"></label>
        <label>Email Admin<input type="email" id="bsEmail" required placeholder="admin@septianfr.web.id"></label>
        <label>Password (min. 8 karakter)<input type="password" id="bsPassword" required minlength="8" placeholder="Minimal 8 karakter"></label>
        <button type="submit" class="btn primary">Buat Akun Super Admin</button>
      </form>

      <form id="loginForm" class="stack hidden">
        <label>Username / Email<input type="text" id="loginUser" required placeholder="admin"></label>
        <label>Password<input type="password" id="loginPass" required placeholder="Masukkan password admin"></label>
        <button type="submit" class="btn primary">Masuk Panel Admin</button>
      </form>
      <div id="authMsg" class="error-box hidden"></div>
    </div>
  </div>

  <!-- Main Responsive Admin Shell -->
  <div id="appShell" class="admin-shell hidden">
    <aside id="sidebar" class="sidebar">
      <div class="sidebar-head">
        <img src="/assets/img/logo.png" alt="Skyzz Pedia" class="sidebar-logo">
        <div>
          <div class="sidebar-title">Skyzz Pedia</div>
          <div class="sidebar-sub">v1.0.0.0 • JSON API</div>
        </div>
      </div>
      <nav class="nav-list" id="sidebarNav">
        <button data-tab="dashboard" class="nav-btn active">Dashboard</button>
        <button data-tab="settings" class="nav-btn">Aplikasi &amp; Tema</button>
        <button data-tab="pages" class="nav-btn">Custom Halaman (1 Form)</button>
        <button data-tab="navigation" class="nav-btn">Custom Navigasi</button>
        <button data-tab="deeplinks" class="nav-btn">Custom Deeplink</button>
        <button data-tab="products" class="nav-btn">Produk &amp; Bulk Import</button>
        <button data-tab="topups" class="nav-btn">Top Up &amp; ACC QRIS</button>
        <button data-tab="transactions" class="nav-btn">Riwayat Transaksi</button>
        <button data-tab="members" class="nav-btn">Member &amp; Saldo</button>
        <button data-tab="providers" class="nav-btn">H2H OkeConnect &amp; Digiflazz</button>
        <button data-tab="notifications" class="nav-btn">Push Notifikasi FCM</button>
      </nav>
      <div class="sidebar-foot">
        <div id="adminBadge" class="muted small"></div>
        <button id="logoutBtn" class="btn outline full">Keluar</button>
      </div>
    </aside>

    <main class="main-area">
      <header class="topbar">
        <div class="row">
          <button id="menuToggle" class="btn outline mobile-only">Menu</button>
          <h2 id="pageTitle">Dashboard</h2>
        </div>
        <div class="row">
          <span class="pill-blue">JSON-Only API Active</span>
          <button id="refreshBtn" class="btn outline">Muat Ulang</button>
        </div>
      </header>

      <div id="toast" class="toast hidden"></div>

      <!-- TAB: DASHBOARD -->
      <section id="tab-dashboard" class="tab-panel">
        <div class="stats-grid" id="dashboardStats"></div>
        <div class="card">
          <h3>Status Koneksi H2H Provider</h3>
          <div id="dashboardProviders" class="grid-2"></div>
        </div>
        <div class="card">
          <h3>Transaksi Terbaru</h3>
          <div class="table-wrap"><table id="dashboardTrxTable"><thead><tr><th>Ref ID</th><th>Produk</th><th>Tujuan</th><th>Total</th><th>Metode</th><th>Status</th></tr></thead><tbody></tbody></table></div>
        </div>
      </section>

      <!-- TAB: APP SETTINGS -->
      <section id="tab-settings" class="tab-panel hidden">
        <form id="settingsForm" class="card stack">
          <h3>Pengaturan Aplikasi, Tema &amp; Fitur</h3>
          <div class="grid-2">
            <label>Nama Aplikasi<input id="setAppName" value="Skyzz Pedia"></label>
            <label>Nama Toko<input id="setStoreName" value="Skyzz Pedia"></label>
            <label>Versi Aplikasi<input id="setVersion" value="v1.0.0.0"></label>
            <label>Version Code<input id="setVersionCode" type="number" value="1"></label>
            <label>Warna Utama<input id="setPrimary" type="color" value="#1B8EF2"></label>
            <label>Warna Gelap<input id="setDark" type="color" value="#0B4D8C"></label>
            <label>Warna Terang<input id="setLight" type="color" value="#E8F4FE"></label>
            <label>Warna Aksen<input id="setAccent" type="color" value="#FF6B00"></label>
            <label>Website URL<input id="setWebsite" value="https://app.septianfr.web.id"></label>
            <label>WhatsApp Admin<input id="setWa" value="6281234567890"></label>
            <label>Email Admin<input id="setEmail" value="support@septianfr.web.id"></label>
            <label>Nama Poin<input id="setPointName" value="Skyzz Coin"></label>
          </div>
          <div class="checks-row">
            <label class="check"><input type="checkbox" id="setGuestMode" checked> Aktifkan Mode Tamu (Guest)</label>
            <label class="check"><input type="checkbox" id="setGuestTrx" checked> Tamu Boleh Transaksi Non-Saldo</label>
            <label class="check"><input type="checkbox" id="setRequireLogin"> Wajib Login Saat Buka App</label>
            <label class="check"><input type="checkbox" id="setRequireTokenPages"> Wajib Access Token di Custom Halaman</label>
            <label class="check"><input type="checkbox" id="setMaintenance"> Mode Maintenance</label>
          </div>
          <button type="submit" class="btn primary">Simpan Pengaturan &amp; Perbarui Cache-ID</button>
        </form>
      </section>

      <!-- TAB: UNIFIED CUSTOM PAGE EDITOR (1 SINGLE CODE FORM: HTML+CSS+JS) -->
      <section id="tab-pages" class="tab-panel hidden">
        <div class="grid-editor">
          <form id="pageForm" class="card stack">
            <h3>Editor Custom Halaman (1 Form Terpadu HTML + CSS + JS)</h3>
            <p class="muted small">Semua kode HTML, &lt;style&gt; CSS, dan &lt;script&gt; JS ditulis dalam satu form terpadu dan dikirim ke APK sebagai satu payload JSON <code>code</code>.</p>
            <div class="grid-2">
              <label>Page ID (slug)<input id="pgId" required placeholder="beranda"></label>
              <label>Nama Halaman<input id="pgName" required placeholder="Beranda Kustom"></label>
            </div>
            <div class="checks-row">
              <label class="check"><input type="checkbox" id="pgRequireLogin"> Wajib Login (Access Token)</label>
              <label class="check"><input type="checkbox" id="pgCache" checked> Aktifkan Cache APK</label>
              <label class="check"><input type="checkbox" id="pgEnabled" checked> Aktif</label>
            </div>
            <div>
              <div class="small muted">Klik Shortcode untuk menyisipkan ke editor:</div>
              <div id="shortcodeChips" class="chips"></div>
            </div>
            <label>Kode Terpadu (HTML + CSS + JavaScript dalam 1 blok)
              <textarea id="pgUnifiedCode" rows="16" class="code-area" required placeholder="<style>...</style><div>Halo {{nama_user}}</div><script>...</script>"></textarea>
            </label>
            <div class="row">
              <button type="submit" class="btn primary">Simpan &amp; Publikasikan ke APK</button>
              <button type="button" id="previewPageBtn" class="btn accent">Preview Live</button>
            </div>
          </form>

          <div class="stack">
            <div class="card">
              <h3>Preview Mobile Live (Sandboxed)</h3>
              <iframe id="pagePreviewFrame" class="phone-preview" sandbox="allow-scripts" title="Preview Custom Halaman"></iframe>
            </div>
            <div class="card">
              <h3>Daftar Halaman Kustom</h3>
              <div id="pagesList" class="stack-sm"></div>
            </div>
          </div>
        </div>
      </section>

      <!-- TAB: NAVIGATION -->
      <section id="tab-navigation" class="tab-panel hidden">
        <div class="grid-2">
          <form id="navForm" class="card stack">
            <h3>Tambah / Edit Menu Bottom Navigation</h3>
            <label>Nav Key<input id="navKey" required placeholder="nav_qris"></label>
            <label>Label Menu<input id="navLabel" required placeholder="QRIS"></label>
            <label>Nama Icon Material<input id="navIcon" value="qr_code_2" placeholder="home, receipt_long, qr_code_2, bar_chart, person"></label>
            <label>Posisi
              <select id="navPosition"><option value="normal">Normal</option><option value="center">Tengah (Floating)</option></select>
            </label>
            <label>Bentuk Tombol
              <select id="navShape"><option value="default">Default</option><option value="circle_elevated">Lingkaran Timbul (QRIS)</option></select>
            </label>
            <label>Tipe Target
              <select id="navType"><option value="native">Native Screen</option><option value="custom_page">Custom Halaman</option><option value="url">External URL</option></select>
            </label>
            <label>Target (contoh: home, qris, beranda)<input id="navTarget" required value="qris"></label>
            <label>Urutan<input id="navOrder" type="number" value="3"></label>
            <button type="submit" class="btn primary">Simpan Menu Navigasi</button>
          </form>
          <div class="card">
            <h3>Menu Navigasi Aktif</h3>
            <div id="navList" class="stack-sm"></div>
          </div>
        </div>
      </section>

      <!-- TAB: DEEPLINKS -->
      <section id="tab-deeplinks" class="tab-panel hidden">
        <form id="deeplinkForm" class="card stack">
          <h3>Tambah / Update Deeplink Dinamis (Tanpa Update APK)</h3>
          <div class="grid-2">
            <label>Nama Deeplink<input id="dlName" required placeholder="Promo Kilat"></label>
            <label>Path Pattern<input id="dlPattern" required placeholder="promo-kilat"></label>
            <label>Scheme URL<input id="dlScheme" required placeholder="skyzzpedia://custom/promo-kilat"></label>
            <label>Web App Link URL<input id="dlWeb" required placeholder="https://app.septianfr.web.id/kustom/promo-kilat"></label>
            <label>Target Type
              <select id="dlType"><option value="custom_page">Custom Page</option><option value="category">Kategori</option><option value="product">Produk</option><option value="topup">Top Up</option><option value="qris">QRIS</option></select>
            </label>
            <label>Target Value<input id="dlTarget" required placeholder="promo-kilat"></label>
          </div>
          <button type="submit" class="btn primary">Simpan Deeplink</button>
        </form>
      </section>

      <!-- TAB: PRODUCTS & BULK IMPORT -->
      <section id="tab-products" class="tab-panel hidden">
        <div class="grid-2">
          <form id="productForm" class="card stack">
            <h3>Tambah / Edit Produk PPOB &amp; Pulsa</h3>
            <div class="grid-2">
              <label>Kode Produk<input id="prCode" required placeholder="T15"></label>
              <label>Kategori ID<input id="prCatId" type="number" value="1"></label>
              <label>Nama Produk<input id="prName" required placeholder="Pulsa Telkomsel 15.000"></label>
              <label>Provider
                <select id="prProvider"><option value="okeconnect">OkeConnect</option><option value="digiflazz">Digiflazz</option><option value="manual">Manual</option></select>
              </label>
              <label>Kode Produk Provider<input id="prProvCode" required placeholder="T15"></label>
              <label>Harga Modal (Rp)<input id="prCapital" type="number" value="15200"></label>
              <label>Harga Jual (Rp)<input id="prSell" type="number" value="16500"></label>
              <label>Komisi (Rp)<input id="prComm" type="number" value="400"></label>
            </div>
            <label>Deskripsi<input id="prDesc" placeholder="Proses otomatis 24 jam"></label>
            <button type="submit" class="btn primary">Simpan Produk</button>
          </form>

          <form id="bulkImportForm" class="card stack">
            <h3>Bulk Import Produk (JSON Array)</h3>
            <p class="muted small">Tempel array JSON produk untuk mengimpor puluhan produk sekaligus.</p>
            <textarea id="bulkJson" rows="9" class="code-area">[{"category_id":1,"code":"ISAT10","name":"Pulsa Indosat 10.000","provider":"okeconnect","provider_product_code":"I10","capital_price":10300,"selling_price":11300,"commission":350}]</textarea>
            <button type="submit" class="btn accent">Jalankan Bulk Import</button>
          </form>
        </div>
        <div class="card">
          <h3>Katalog Produk</h3>
          <div class="table-wrap"><table id="productsTable"><thead><tr><th>Kode</th><th>Nama</th><th>Kategori</th><th>Provider</th><th>Modal</th><th>Jual</th><th>Status</th></tr></thead><tbody></tbody></table></div>
        </div>
      </section>

      <!-- TAB: TOPUPS & QRIS ACC -->
      <section id="tab-topups" class="tab-panel hidden">
        <div class="card">
          <h3>Antrean Top Up Manual &amp; QRIS</h3>
          <p class="muted small">Saat Anda menekan <strong>ACC</strong> pada Top Up yang tertaut transaksi tertunda, sistem otomatis memproses transaksi ke provider H2H.</p>
          <div class="table-wrap"><table id="topupsTable"><thead><tr><th>Kode</th><th>Member</th><th>Metode</th><th>Nominal</th><th>Total Bayar</th><th>Bukti</th><th>Status</th><th>Aksi</th></tr></thead><tbody></tbody></table></div>
        </div>
      </section>

      <!-- TAB: TRANSACTIONS -->
      <section id="tab-transactions" class="tab-panel hidden">
        <div class="card">
          <h3>Semua Transaksi Member &amp; Tamu</h3>
          <div class="table-wrap"><table id="trxTable"><thead><tr><th>Ref ID</th><th>Produk</th><th>Tujuan</th><th>Total</th><th>Metode</th><th>Provider</th><th>SN</th><th>Status</th></tr></thead><tbody></tbody></table></div>
        </div>
      </section>

      <!-- TAB: MEMBERS -->
      <section id="tab-members" class="tab-panel hidden">
        <div class="card">
          <h3>Manajemen Member &amp; Saldo</h3>
          <div class="table-wrap"><table id="membersTable"><thead><tr><th>ID</th><th>Nama</th><th>Email</th><th>Level</th><th>Saldo</th><th>Poin</th><th>Status</th><th>Aksi</th></tr></thead><tbody></tbody></table></div>
        </div>
      </section>

      <!-- TAB: H2H PROVIDERS -->
      <section id="tab-providers" class="tab-panel hidden">
        <div class="grid-2">
          <form id="okeForm" class="card stack">
            <h3>Integrasi OkeConnect H2H</h3>
            <label>Base URL<input id="okeUrl" value="https://h2h.okeconnect.com/trx"></label>
            <label>Mode Autentikasi
              <select id="okeMode"><option value="sign">SIGN Mode</option><option value="pin_password">PIN + Password</option></select>
            </label>
            <label>Member ID<input id="okeMemberId" placeholder="OK12345"></label>
            <label>SIGN Key (kosongkan jika tidak mengubah)<input id="okeSign" type="password" placeholder="••••••••"></label>
            <label>PIN (kosongkan jika tidak mengubah)<input id="okePin" type="password" placeholder="••••"></label>
            <label>Password (kosongkan jika tidak mengubah)<input id="okePass" type="password" placeholder="••••••••"></label>
            <label class="check"><input type="checkbox" id="okeSandbox" checked> Mode Sandbox (Simulasi Aman)</label>
            <div class="row">
              <button type="submit" class="btn primary">Simpan OkeConnect</button>
              <button type="button" id="testOkeBtn" class="btn accent">Tes Koneksi &amp; Cek Saldo</button>
            </div>
            <pre id="okeTestOut" class="code-out hidden"></pre>
          </form>

          <form id="digiForm" class="card stack">
            <h3>Integrasi Digiflazz H2H</h3>
            <label>Base URL<input id="digiUrl" value="https://api.digiflazz.com/v1"></label>
            <label>Username Digiflazz<input id="digiUser" placeholder="username_digiflazz"></label>
            <label>API Key (kosongkan jika tidak mengubah)<input id="digiKey" type="password" placeholder="••••••••"></label>
            <label>Webhook Secret<input id="digiWebhook" type="password" placeholder="••••••••"></label>
            <label class="check"><input type="checkbox" id="digiSandbox" checked> Mode Sandbox / Testing</label>
            <div class="row">
              <button type="submit" class="btn primary">Simpan Digiflazz</button>
              <button type="button" id="testDigiBtn" class="btn accent">Tes Koneksi &amp; Cek Saldo</button>
            </div>
            <pre id="digiTestOut" class="code-out hidden"></pre>
          </form>
        </div>
      </section>

      <!-- TAB: FCM PUSH NOTIFICATIONS -->
      <section id="tab-notifications" class="tab-panel hidden">
        <form id="notifForm" class="card stack">
          <h3>Kirim Push Notifikasi (FCM HTTP v1 + Inbox Aplikasi)</h3>
          <div class="grid-2">
            <label>Target Penerima
              <select id="ntTarget"><option value="all">Semua Member</option><option value="member">Member Tertentu (ID)</option><option value="membership">Level Membership (ID)</option></select>
            </label>
            <label>Target ID (opsional)<input id="ntTargetId" type="number" placeholder="Kosongkan jika Semua"></label>
            <label>Judul Notifikasi<input id="ntTitle" required placeholder="Promo Pulsa &amp; Token PLN!"></label>
            <label>Deeplink Tujuan<input id="ntDeeplink" value="skyzzpedia://home"></label>
            <label>URL Gambar Banner (opsional)<input id="ntImage" placeholder="https://app.septianfr.web.id/uploads/..."></label>
            <label>Prioritas
              <select id="ntImportance"><option value="high">Tinggi (Heads-up)</option><option value="default">Normal</option><option value="low">Rendah</option></select>
            </label>
          </div>
          <label>Isi Pesan<textarea id="ntBody" rows="3" required placeholder="Top Up saldo sekarang dan dapatkan cashback poin!"></textarea></label>
          <button type="submit" class="btn primary">Kirim Notifikasi Sekarang</button>
        </form>
      </section>
    </main>
  </div>

  <script src="/admin/assets/js/admin.js"></script>
</body>
</html>
