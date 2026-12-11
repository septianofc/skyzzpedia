<?php
/** @var array $vars */
/** @var callable $e */
$fullName = (string)($vars['full_name'] ?? 'Member');
$ip = (string)($vars['ip_address'] ?? '-');
$time = (string)($vars['requested_at'] ?? date('d M Y H:i'));
?>
<h2 style="margin:0 0 10px;font-size:18px;font-weight:700;color:#1C1C1E;">Pemberitahuan Keamanan Kata Sandi</h2>
<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#3A3A3C;">
  Halo <strong><?= $e($fullName) ?></strong>, permintaan pembaruan kata sandi akun Anda tercatat dari IP <code><?= $e($ip) ?></code> pada <?= $e($time) ?>.
</p>
<p style="margin:0;font-size:13px;line-height:1.6;color:#6E6E73;">
  Pastikan Anda tidak pernah membagikan kode OTP atau kata sandi Anda kepada siapa pun.
</p>
