<section class="docs-card">
  <h1>Transaksi PPOB, Detail &amp; Cetak Struk</h1>
  <table class="docs-table">
    <thead><tr><th>Method</th><th>Endpoint</th><th>Keterangan</th></tr></thead>
    <tbody>
      <tr><td><span class="method m-post">POST</span></td><td><code>/transactions</code></td><td>Buat order produk PPOB baru (wajib header <code>X-Idempotency-Key</code>)</td></tr>
      <tr><td><span class="method m-get">GET</span></td><td><code>/transactions?status=all|success|pending|failed</code></td><td>Daftar riwayat transaksi milik member</td></tr>
      <tr><td><span class="method m-get">GET</span></td><td><code>/transactions/{refId}</code></td><td>Detail lengkap 1 transaksi beserta SN/Token &amp; status pembayaran</td></tr>
      <tr><td><span class="method m-get">GET</span></td><td><code>/transactions/{refId}/receipt</code></td><td>Data struk resmi untuk dicetak ulang atau diubah harga jual reseller</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/transactions/{refId}/proof</code></td><td>Upload bukti bayar transaksi manual (multipart image)</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/transactions/{refId}/cancel</code></td><td>Batalkan transaksi yang masih berstatus menunggu pembayaran</td></tr>
      <tr><td><span class="method m-get">GET</span></td><td><code>/transactions/recap?period=today|month|all</code></td><td>Rekap ringkasan belanja &amp; penghematan transaksi</td></tr>
    </tbody>
  </table>
</section>
