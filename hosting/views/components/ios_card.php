<?php
declare(strict_types=1);
/**
 * Reusable iPhone-style Card Component
 * Usage: $cardTitle, $cardSubtitle, $cardBodyHtml, $cardClass
 */
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$title = (string)($cardTitle ?? '');
$subtitle = (string)($cardSubtitle ?? '');
$extraClass = (string)($cardClass ?? '');
?>
<section class="ios-card <?= $e($extraClass) ?>">
  <?php if ($title !== ''): ?>
    <div style="margin-bottom:10px;">
      <h2 style="margin:0;font-size:18px;font-weight:700;color:var(--ios-text,#1C1C1E);"><?= $e($title) ?></h2>
      <?php if ($subtitle !== ''): ?>
        <p style="margin:4px 0 0;font-size:13px;color:var(--ios-muted,#636366);"><?= $e($subtitle) ?></p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <?= $cardBodyHtml ?? '' ?>
</section>
