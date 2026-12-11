<?php
declare(strict_types=1);
/**
 * Reusable Status Badge Component
 * Usage: $badgeStatus, $badgeText
 */
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$st = strtolower(trim((string)($badgeStatus ?? 'pending')));
$label = (string)($badgeText ?? strtoupper($st));
[$bg, $fg] = match ($st) {
    'success', 'approved', 'paid', 'active', 'ok' => ['#E8FAEF', '#178A43'],
    'failed', 'rejected', 'expired', 'cancelled', 'suspended', 'blocked', 'error' => ['#FFF0EF', '#D92D20'],
    default => ['#EEF5FF', '#0066CC'],
};
?>
<span style="display:inline-flex;align-items:center;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;background:<?= $bg ?>;color:<?= $fg ?>;">
  <?= $e($label) ?>
</span>
