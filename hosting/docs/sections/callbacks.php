<section class="docs-card">
  <h1>Webhook Gateway &amp; Closed API Server-to-Server</h1>
  <p>Seluruh endpoint Closed API wajib menyertakan header <code>X-Closed-Api-Token</code> dan hanya boleh dipanggil dari server tepercaya Anda.</p>
  <table class="docs-table">
    <thead><tr><th>Method</th><th>Endpoint</th><th>Keterangan</th></tr></thead>
    <tbody>
      <tr><td><span class="method m-get">GET</span></td><td><code>/closed/ping</code></td><td>Cek keabsahan token Closed API</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/closed/wallets/adjust</code></td><td>Kredit / debit saldo member secara atomik</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/closed/transactions/{id}/status</code></td><td>Perbarui status transaksi &amp; SN dari sistem eksternal</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/closed/notifications/send</code></td><td>Kirim push notification terarah dari server eksternal</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/callbacks/digiflazz</code></td><td>Webhook update status transaksi Digiflazz (HMAC-SHA1)</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/callbacks/motazr</code></td><td>Webhook pembayaran otomatis kode unik (HMAC + IP whitelist)</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/callbacks/motazr-pay</code></td><td>Webhook pembayaran tagihan &amp; QRIS disbursement</td></tr>
    </tbody>
  </table>
</section>
