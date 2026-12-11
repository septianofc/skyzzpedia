<?php
declare(strict_types=1);

/**
 * Direct webhook entrypoint for MotaZR Direct Payment callbacks.
 * Routes cleanly into /api/v1/index.php -> WebhookController::motazr().
 */
$_GET['route'] = 'webhooks/motazr';
require dirname(__DIR__) . '/index.php';
