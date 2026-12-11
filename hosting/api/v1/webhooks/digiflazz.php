<?php
declare(strict_types=1);

/**
 * Direct webhook entrypoint for Digiflazz PPOB callbacks.
 * Routes cleanly into /api/v1/index.php -> WebhookController::digiflazz().
 */
$_GET['route'] = 'webhooks/digiflazz';
require dirname(__DIR__) . '/index.php';
