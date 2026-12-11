<?php
declare(strict_types=1);
/** @var string $title */
/** @var string|null $subtitle */
$title = (string)($title ?? 'Skyzz Pedia');
$subtitle = isset($subtitle) ? (string)$subtitle : '';
?>
<header class="ios-bar" style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;">
  <div>
    <h1 style="margin:0;font-size:20px;font-weight:800;letter-spacing:-0.02em;"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
    <?php if ($subtitle !== ''): ?>
      <p style="margin:2px 0 0;font-size:12.5px;color:#6E6E73;"><?= htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
  </div>
</header>
