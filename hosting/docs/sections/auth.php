<section class="docs-card">
  <h1>Autentikasi, OTP Email &amp; Banding Keamanan</h1>
  <table class="docs-table">
    <thead><tr><th>Method</th><th>Endpoint</th><th>Keterangan</th></tr></thead>
    <tbody>
      <tr><td><span class="method m-post">POST</span></td><td><code>/auth/register</code></td><td>Pendaftaran member baru dengan validasi keamanan &amp; verifikasi perangkat</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/auth/login</code></td><td>Login akun member (email/HP + password + device binding)</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/auth/otp/send</code></td><td>Kirim kode OTP 6-digit ke email terdaftar (<code>purpose: login|register</code>)</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/auth/otp/verify</code></td><td>Verifikasi kode OTP email dan dapatkan token sesi</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/auth/google</code></td><td>Masuk dengan Google Sign-In ID Token</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/auth/refresh</code></td><td>Perbarui access token menggunakan refresh token</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/auth/appeal</code></td><td>Ajukan banding pembukaan akun tersuspend sementara</td></tr>
      <tr><td><span class="method m-post">POST</span></td><td><code>/auth/device-appeal</code></td><td>Ajukan banding pembukaan blokir perangkat (<code>DEVICE_BLOCKED</code>)</td></tr>
      <tr><td><span class="method m-get">GET</span></td><td><code>/auth/me</code></td><td>Ambil profil member, saldo, poin, dan status membership aktif</td></tr>
    </tbody>
  </table>
</section>
