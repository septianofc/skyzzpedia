<?php
/** @var array $vars */
/** @var callable $e */
$fullName = (string)($vars['full_name'] ?? 'Member');
$code = (string)($vars['topup_code'] ?? '-');
$amount = number_format((int)($vars['amount'] ?? 0), 0, ',', '.');
$balanceAfter = number_format((int)($vars['balance_after'] ?? 0), 0, ',', '.');
$method = (string)($vars['method_name'] ?? 'Pembayaran Otomatis');
?>
<h2 style="margin:0 0 10px;font-size:18px;font-weight:700;color:#1C1C1E;">Top Up Saldo Berhasil</h2>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#3A3A3C;">
  Halo <strong><?= $e($fullName) ?></strong>, pengisian saldo Anda telah terkonfirmasi masuk ke dompet.
</p>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F9F9FB;border:1px solid #E5E5EA;border-radius:14px;padding:12px 16px;font-size:13px;">
  <tr><td style="padding:6px 0;color:#8E8E93;">Kode Referensi</td><td align="right" style="padding:6px 0;font-weight:700;color:#1C1C1E;"><?= $e($code) ?></td></tr>
  <tr><td style="padding:6px 0;color:#8E8E93;">Metode</td><td align="right" style="padding:6px 0;font-weight:600;color:#1C1C1E;"><?= $e($method) ?></td></tr>
  <tr><td style="padding:6px 0;color:#8E8E93;">Nominal Masuk</td><td align="right" style="padding:6px 0;font-weight:700;color:#34C759;">+ Rp <?= $e($amount) ?></td></tr>
  <tr><td style="padding:6px 0;color:#8E8E93;">Saldo Sekarang</td><td align="right" style="padding:6px 0;font-weight:700;color:#007AFF;">Rp <?= $e($balanceAfter) ?></td></tr>
</table>
