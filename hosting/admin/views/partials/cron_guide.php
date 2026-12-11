<?php
declare(strict_types=1);
?>
<div class="ios-card" style="padding:14px 16px;">
  <h3 style="margin:0 0 8px;font-size:14px;font-weight:700;">Jadwal Cron Worker</h3>
  <p style="margin:0 0 8px;font-size:12.5px;color:#6E6E73;">Jalankan runner setiap 1 menit agar notifikasi FCM, kedaluwarsa top up, dan pembersihan tiket keamanan berjalan otomatis:</p>
  <pre style="margin:0;padding:10px;border-radius:10px;background:#F2F2F7;font-size:11.5px;overflow-x:auto;">* * * * * php /path/to/hosting/cron/runner.php >/dev/null 2>&1</pre>
</div>
