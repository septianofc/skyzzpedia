<section class="docs-card">
  <h1>Skyzz Daget (Bagi-Bagi Saldo)</h1>
  <table class="docs-table">
    <thead><tr><th>Method</th><th>Endpoint</th><th>Keterangan</th></tr></thead>
    <tbody>
      <tr><td><span class="method m-get">GET</span></td><td><code>/daget/public</code></td><td>Daftar amplop Skyzz Daget berstatus publik yang masih memiliki kuota</td></tr>
      <tr><td><span class="method m-get">GET</span></td><td><code>/daget/history/mine</code></td><td>Riwayat Daget yang dibuat maupun diklaim oleh member</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/daget/create</code></td><td>Buat tautan Daget baru dengan pilihan visibilitas <code>public</code> atau <code>private</code></td></tr>
      <tr><td><span class="method m-get">GET</span></td><td><code>/daget/{code}</code></td><td>Detail amplop Skyzz Daget sebelum klaim</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/daget/{code}/claim</code></td><td>Klaim saldo dari amplop Daget (wajib <code>X-Idempotency-Key</code>)</td></tr>
    </tbody>
  </table>
</section>
