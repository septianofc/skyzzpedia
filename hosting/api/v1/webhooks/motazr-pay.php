<?php
declare(strict_types=1);

/**
 * Direct webhook entrypoint for MotaZR Pay & QRIS Disbursement callbacks.
 * Routes cleanly into /api/v1/index.php -> WebhookController::motazrPay().
 */
$_GET['route'] = 'webhooks/motazr-pay';
require dirname(__DIR__) . '/index.php';
