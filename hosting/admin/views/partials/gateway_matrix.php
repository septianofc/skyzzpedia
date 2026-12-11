<?php
declare(strict_types=1);
$gateways = [
    ['name' => 'MotaZR Direct', 'endpoint' => '/api/v1/payments/motazr', 'webhook' => '/api/v1/webhooks/motazr'],
    ['name' => 'MotaZR Pay', 'endpoint' => '/api/v1/payments/motazr-pay', 'webhook' => '/api/v1/webhooks/motazr-pay'],
    ['name' => 'QRIS Disbursement', 'endpoint' => '/api/v1/qris/pay', 'webhook' => '/api/v1/webhooks/motazr-pay'],
];
?>
<div class="ios-card" style="padding:14px 16px;">
  <h3 style="margin:0 0 10px;font-size:14px;font-weight:700;">Matriks Gateway & Webhook</h3>
  <?php foreach ($gateways as $gw): ?>
    <div style="padding:8px 0;border-bottom:0.5px solid rgba(0,0,0,.08);font-size:12px;">
      <div style="font-weight:700;"><?= htmlspecialchars($gw['name'], ENT_QUOTES, 'UTF-8') ?></div>
      <div style="color:#6E6E73;">API: <code><?= htmlspecialchars($gw['endpoint'], ENT_QUOTES, 'UTF-8') ?></code> • Callback: <code><?= htmlspecialchars($gw['webhook'], ENT_QUOTES, 'UTF-8') ?></code></div>
    </div>
  <?php endforeach; ?>
</div>
