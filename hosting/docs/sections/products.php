<section class="docs-card">
  <h1>Katalog Kategori &amp; Produk PPOB</h1>
  <table class="docs-table">
    <thead><tr><th>Method</th><th>Endpoint</th><th>Keterangan</th></tr></thead>
    <tbody>
      <tr><td><span class="method m-get">GET</span></td><td><code>/categories</code></td><td>Daftar kategori layanan aktif beserta status blokir (<code>is_blocked</code>, <code>block_reason</code>)</td></tr>
      <tr><td><span class="method m-get">GET</span></td><td><code>/categories/{id}/products</code></td><td>Daftar produk dalam kategori tertentu</td></tr>
      <tr><td><span class="method m-get">GET</span></td><td><code>/products?category_id=&amp;q=&amp;popular=1</code></td><td>Cari produk berdasarkan kata kunci, kategori, atau flag populer</td></tr>
      <tr><td><span class="method m-get">GET</span></td><td><code>/products/{id}</code></td><td>Detail lengkap produk termasuk harga modal/jual, stok, dan status ketersediaan</td></tr>
    </tbody>
  </table>
</section>
