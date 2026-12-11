<section class="docs-card">
  <h1>Dompet Saldo, Mutasi, Top Up &amp; Bayar QRIS</h1>
  <table class="docs-table">
    <thead><tr><th>Method</th><th>Endpoint</th><th>Keterangan</th></tr></thead>
    <tbody>
      <tr><td><span class="method m-get">GET</span></td><td><code>/wallet/history?type=all|credit|debit|topup|refund</code></td><td>Riwayat mutasi saldo double-entry terpisah dari transaksi</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/wallet/topup</code></td><td>Buat pengajuan isi saldo manual</td></tr>
      <tr><td><span class="method m-get">GET</span></td><td><code>/payment-methods</code></td><td>Daftar metode pembayaran aktif beserta aturan <code>allow_topup</code> &amp; <code>topup_block_reason</code></td></tr>
      <tr><td><span class="method m-get">GET</span></td><td><code>/payments</code></td><td>Daftar seluruh tagihan top up otomatis (Pending, Paid, Expired, Cancelled)</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/payments/motazr</code></td><td>Buat tagihan pembayaran kode unik otomatis</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/payments/motazr-pay</code></td><td>Buat tagihan saluran QRIS / VA / E-Wallet</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/payments/{uuid}/cancel</code></td><td>Batalkan tagihan pembayaran pending (idempoten)</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/qris/inquiry</code></td><td>Cek detail merchant dari payload QRIS</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/qris/pay</code></td><td>Bayar merchant QRIS langsung menggunakan saldo akun</td></tr>
    </tbody>
  </table>
</section>
