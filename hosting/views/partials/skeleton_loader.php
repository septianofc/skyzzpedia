<?php
declare(strict_types=1);
$rows = max(1, min(8, (int)($rows ?? 3)));
?>
<div class="ios-card" aria-hidden="true">
  <?php for ($i = 0; $i < $rows; $i++): ?>
    <div style="height:14px;border-radius:8px;background:rgba(142,142,147,.16);margin-bottom:<?= $i + 1 < $rows ? '10px' : '0' ?>;width:<?= $i % 2 === 0 ? '88%' : '64%' ?>;"></div>
  <?php endfor; ?>
</div>
