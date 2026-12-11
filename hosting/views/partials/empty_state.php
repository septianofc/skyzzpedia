<?php
declare(strict_types=1);
$heading = (string)($heading ?? 'Belum Ada Data');
$desc = (string)($desc ?? 'Data akan tampil di sini setelah aktivitas tercatat.');
?>
<div class="ios-card" style="text-align:center;padding:28px 18px;">
  <div style="font-size:15px;font-weight:700;margin-bottom:6px;"><?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?></div>
  <p style="margin:0;font-size:13px;color:#6E6E73;"><?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?></p>
</div>
