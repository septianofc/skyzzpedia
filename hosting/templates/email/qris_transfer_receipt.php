<?php
/** @var array $vars */
/** @var callable $e */
$fullName = (string)($vars['full_name'] ?? 'Member');
$merchant = (string)($vars['merchant_name'] ?? 'Merchant QRIS');
$ref = (string)($vars['client_ref'] ?? '-');
$amount = number_format((int)($vars['amount'] ?? 0), 0, ',', '.');
$rrn = (string)($vars['rrn'] ?? '-');
?>
<h2 style="margin:0 0 10px;font-size:18px;font-weight:700;color:#1C1C1E;">Pembayaran QRIS Berhasil</h2>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#3A3A3C;">
  Halo <strong><?= $e($fullName) ?></strong>, pembayaran QRIS Anda telah berhasil diteruskan ke merchant.
</p>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F9F9FB;border:1px solid #E5E5EA;border-radius:14px;padding:12px 16px;font-size:13px;">
  <tr><td style="padding:6px 0;color:#8E8E93;">Merchant</td><td align="right" style="padding:6px 0;font-weight:700;color:#1C1C1E;"><?= $e($merchant) ?></td></tr>
  <tr><td style="padding:6px 0;color:#8E8E93;">Referensi</td><td align="right" style="padding:6px 0;font-weight:600;color:#1C1C1E;"><?= $e($ref) ?></td></tr>
  <tr><td style="padding:6px 0;color:#8E8E93;">RRN</td><td align="right" style="padding:6px 0;font-weight:600;color:#1C1C1E;"><?= $e($rrn) ?></td></tr>
  <tr><td style="padding:6px 0;color:#8E8E93;">Total Bayar</td><td align="right" style="padding:6px 0;font-weight:700;color:#007AFF;">Rp <?= $e($amount) ?></td></tr>
</table>
