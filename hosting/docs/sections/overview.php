<section class="docs-card">
  <h1>Dokumentasi API BukaOlshop v1.1 — Skyzz Pedia</h1>
  <p>Spesifikasi resmi endpoint Open API &amp; Closed API Skyzz Pedia untuk aplikasi Android, halaman kustom dinamis, serta integrasi server-to-server.</p>
  <h3>Header Standar Request</h3>
  <table class="docs-table">
    <thead><tr><th>Header</th><th>Contoh Nilai</th><th>Keterangan</th></tr></thead>
    <tbody>
      <tr><td><code>Content-Type</code></td><td><code>application/json</code></td><td>Format payload body JSON standar</td></tr>
      <tr><td><code>X-App-Id</code></td><td><code>APP-SKYZZ-001</code></td><td>Identitas aplikasi klien</td></tr>
      <tr><td><code>X-App-Package</code></td><td><code>com.skyzzpediapay.app.id</code></td><td>Package ID aplikasi Android resmi</td></tr>
      <tr><td><code>X-Device-Uuid</code></td><td><code>AND-XXXXXXXX</code></td><td>Identifier perangkat unik untuk session binding &amp; notifikasi</td></tr>
      <tr><td><code>Authorization</code></td><td><code>Bearer &lt;token&gt;</code></td><td>Token akses JWT/session member aktif</td></tr>
      <tr><td><code>X-Open-Api-Token</code></td><td><code>skz_open_...</code></td><td>Token akses klien eksternal Open API (jika diwajibkan)</td></tr>
      <tr><td><code>X-Closed-Api-Token</code></td><td><code>skz_closed_...</code></td><td>Wajib untuk seluruh endpoint <code>/api/v1/closed/*</code></td></tr>
    </tbody>
  </table>
  <h3>Format Respons Standar</h3>
  <pre class="docs-pre"><code>{
  "success": true,
  "message": "Berhasil",
  "data": { ... },
  "meta": { "request_id": "req_...", "timestamp": "2026-12-10T12:00:00+07:00" }
}</code></pre>
</section>
