<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Expiration Worker (Transactions, Topups, Invoices, Membership Subscriptions)
 */
$isCliDirect = (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__);
if (!$isCliDirect && !defined('SKYZZ_CRON_INCLUDED')) {
    http_response_code(403);
    exit('Forbidden: CLI only');
}

require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/AuthMiddleware.php';
require_once __DIR__ . '/../core/Security.php';
require_once __DIR__ . '/../core/FcmService.php';
require_once __DIR__ . '/../core/OneSignalService.php';
require_once __DIR__ . '/../core/NotificationDispatcher.php';
require_once __DIR__ . '/../core/MembershipService.php';

if (!function_exists('skyzzRunExpireWorker')) {
    function skyzzRunExpireWorker(PDO $pdo): array
    {
        $expTrx = $pdo->exec(
            'UPDATE transactions SET status = "cancelled", payment_status = "expired"
             WHERE status = "waiting_payment" AND expires_at IS NOT NULL AND expires_at < NOW()'
        );
        $expTopup = $pdo->exec(
            'UPDATE topups SET status = "expired"
             WHERE status = "pending" AND expires_at IS NOT NULL AND expires_at < NOW()'
        );
        $expInv = 0;
        try {
            $expInv = (int)$pdo->exec(
                'UPDATE payment_invoices SET status = "expired"
                 WHERE status = "pending" AND expires_at IS NOT NULL AND expires_at < NOW()'
            );
        } catch (Throwable) {
        }
        $expMemberships = MembershipService::expireOverdueSubscriptions($pdo);

        return [
            'expired_transactions' => (int)$expTrx,
            'expired_topups' => (int)$expTopup,
            'expired_payment_invoices' => $expInv,
            'expired_memberships' => $expMemberships,
        ];
    }
}

if ($isCliDirect) {
    $pdo = Database::pdo();
    echo json_encode(['ok' => true, 'expire_worker' => skyzzRunExpireWorker($pdo)]) . PHP_EOL;
}
