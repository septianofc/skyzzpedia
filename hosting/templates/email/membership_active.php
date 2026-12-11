<?php
/** @var array $vars */
/** @var callable $e */
$fullName = (string)($vars['full_name'] ?? 'Member');
$tier = (string)($vars['membership_name'] ?? 'Gold');
$discount = (string)($vars['discount_percent'] ?? '0');
$cashback = (string)($vars['cashback_percent'] ?? '0');
$expiresAt = (string)($vars['expires_at'] ?? '-');
?>
<h2 style="margin:0 0 10px;font-size:18px;font-weight:700;color:#1C1C1E;">Langganan Membership Aktif</h2>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#3A3A3C;">
  Selamat <strong><?= $e($fullName) ?></strong>! Paket tier <strong><?= $e($tier) ?></strong> Anda telah aktif.
</p>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F2F7FF;border:1px solid #CFE3FF;border-radius:14px;padding:12px 16px;font-size:13px;">
  <tr><td style="padding:6px 0;color:#636366;">Tier Aktif</td><td align="right" style="padding:6px 0;font-weight:700;color:#007AFF;"><?= $e($tier) ?></td></tr>
  <tr><td style="padding:6px 0;color:#636366;">Diskon Produk</td><td align="right" style="padding:6px 0;font-weight:700;color:#1C1C1E;"><?= $e($discount) ?>%</td></tr>
  <tr><td style="padding:6px 0;color:#636366;">Cashback Poin</td><td align="right" style="padding:6px 0;font-weight:700;color:#1C1C1E;"><?= $e($cashback) ?>%</td></tr>
  <tr><td style="padding:6px 0;color:#636366;">Berlaku Hingga</td><td align="right" style="padding:6px 0;font-weight:600;color:#1C1C1E;"><?= $e($expiresAt) ?></td></tr>
</table>
