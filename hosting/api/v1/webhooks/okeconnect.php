<?php
declare(strict_types=1);

/**
 * Direct webhook entrypoint for OkeConnect callbacks.
 * Routes cleanly into /api/v1/index.php -> WebhookController::okeconnect().
 */
$_GET['route'] = 'webhooks/okeconnect';
require dirname(__DIR__) . '/index.php';
