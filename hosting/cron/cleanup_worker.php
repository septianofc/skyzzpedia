<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Cleanup Worker (Expired Sessions, Rate Limits, Used/Expired Email OTPs)
 */
$isCliDirect = (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__);
if (!$isCliDirect && !defined('SKYZZ_CRON_INCLUDED')) {
    http_response_code(403);
    exit('Forbidden: CLI only');
}

require_once __DIR__ . '/../core/Database.php';

if (!function_exists('skyzzRunCleanupWorker')) {
    function skyzzRunCleanupWorker(PDO $pdo): array
    {
        $sessions = (int)$pdo->exec(
            'DELETE FROM user_sessions WHERE refresh_expires_at < NOW() OR (revoked = 1 AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY))'
        );
        $rates = (int)$pdo->exec('DELETE FROM rate_limits WHERE window_start < DATE_SUB(NOW(), INTERVAL 2 HOUR)');
        $otps = 0;
        try {
            $otps = (int)$pdo->exec(
                'DELETE FROM email_otps WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY) OR (verified_at IS NOT NULL AND verified_at < DATE_SUB(NOW(), INTERVAL 1 DAY))'
            );
        } catch (Throwable) {
        }
        return [
            'cleaned_sessions' => $sessions,
            'cleaned_rate_limits' => $rates,
            'cleaned_otps' => $otps,
        ];
    }
}

if ($isCliDirect) {
    $pdo = Database::pdo();
    echo json_encode(['ok' => true, 'cleanup_worker' => skyzzRunCleanupWorker($pdo)]) . PHP_EOL;
}
