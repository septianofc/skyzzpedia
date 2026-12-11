<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Dedicated FCM Queue Worker (CLI or require_once safe)
 */
$isCliDirect = (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__);
if (!$isCliDirect && !defined('SKYZZ_CRON_INCLUDED')) {
    http_response_code(403);
    exit('Forbidden: CLI only');
}

require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/FcmService.php';
require_once __DIR__ . '/../core/Security.php';

if (!function_exists('skyzzRunFcmWorker')) {
    function skyzzRunFcmWorker(PDO $pdo, int $limit = 50): array
    {
        return FcmService::processQueue($pdo, $limit);
    }
}

if ($isCliDirect) {
    $pdo = Database::pdo();
    echo json_encode(['ok' => true, 'fcm_worker' => skyzzRunFcmWorker($pdo, 50)]) . PHP_EOL;
}
