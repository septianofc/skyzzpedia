<section class="docs-card">
  <h1>Shortcode Custom Page &amp; JS Bridge (v1.1)</h1>
  <table class="docs-table">
    <thead><tr><th>Shortcode / Fungsi Bridge</th><th>Output / Kegunaan</th></tr></thead>
    <tbody>
      <tr><td><code>{{nama_user}}</code> / <code>{{user.name}}</code></td><td>Nama lengkap member yang sedang login</td></tr>
      <tr><td><code>{{saldo_user}}</code> / <code>{{user.balance}}</code></td><td>Saldo dompet member terformat Rupiah</td></tr>
      <tr><td><code>{{poin_member}}</code> / <code>{{user.points}}</code></td><td>Jumlah poin loyalitas member</td></tr>
      <tr><td><code>{{nama_membership}}</code> / <code>{{user.membership}}</code></td><td>Nama tier membership aktif member</td></tr>
      <tr><td><code>{{footer_custom}}</code></td><td>Menampilkan footer HTML khusus halaman atau default footer global</td></tr>
      <tr><td><code>Skyzz.api(method, path, body, cb)</code></td><td>Eksekusi endpoint Open API aman langsung dari Custom Page</td></tr>
      <tr><td><code>Skyzz.openPage(pageId, paramsJson)</code></td><td>Navigasi ke Custom Page lain di dalam aplikasi</td></tr>
      <tr><td><code>Skyzz.openNative(target, param)</code></td><td>Membuka layar native (<code>trx_detail</code>, <code>topup</code>, <code>daget</code>, <code>membership</code>)</td></tr>
      <tr><td><code>Skyzz.openReceipt(refId)</code></td><td>Membuka pratinjau &amp; cetak struk transaksi reseller</td></tr>
      <tr><td><code>skyzz_user</code> &amp; <code>skyzz_sig</code></td><td>Parameter URL eksternal tertanda HMAC-SHA256 berisi profil, saldo, poin, tier, dan tema user</td></tr>
    </tbody>
  </table>
</section>
