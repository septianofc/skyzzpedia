<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - cPanel Subdomain Cron Job Runner
 * Schedule in cPanel: * * * * * /usr/local/bin/php /home/caspedia/app.septianfr.web.id/cron/runner.php >/dev/null 2>&1
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only');
}

define('SKYZZ_CRON_INCLUDED', true);

require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/AuthMiddleware.php';
require_once __DIR__ . '/../core/Security.php';
require_once __DIR__ . '/../core/WalletService.php';
require_once __DIR__ . '/../core/OkeConnectService.php';
require_once __DIR__ . '/../core/DigiflazzService.php';
require_once __DIR__ . '/../core/FcmService.php';
require_once __DIR__ . '/../core/OneSignalService.php';
require_once __DIR__ . '/../core/NotificationDispatcher.php';
require_once __DIR__ . '/../core/MembershipService.php';
require_once __DIR__ . '/fcm_worker.php';
require_once __DIR__ . '/expire_worker.php';
require_once __DIR__ . '/cleanup_worker.php';

$start = microtime(true);
$pdo = Database::pdo();
$summary = [];

try {
    // 1. Expiration checks (Transactions, Topups, Invoices, Membership Tiers)
    $summary = array_merge($summary, skyzzRunExpireWorker($pdo));

    // 2. Reconcile pending/processing H2H transactions (live providers only)
    $pendingRows = $pdo->query(
        'SELECT t.*, p.provider_sku
         FROM transactions t
         INNER JOIN products p ON p.id = t.product_id
         WHERE t.status IN ("pending","processing")
           AND t.payment_status = "paid"
         ORDER BY t.created_at ASC
         LIMIT 25'
    )->fetchAll();

    $reconciled = 0;
    foreach ($pendingRows as $trx) {
        $provCode = $trx['provider_code'] ?? 'okeconnect';
        $cfg = $provCode === 'digiflazz' ? DigiflazzService::getConfig($pdo) : OkeConnectService::getConfig($pdo);
        if (!$cfg || (int)$cfg['sandbox_mode'] === 1) {
            continue;
        }
        $check = $provCode === 'digiflazz'
            ? DigiflazzService::checkStatus($pdo, $cfg, $trx['ref_id'], $trx['provider_sku'], $trx['destination'])
            : OkeConnectService::checkStatus($pdo, $cfg, $trx['ref_id'], $trx['provider_sku'], $trx['destination']);

        if (in_array($check['status'], ['success', 'failed'], true)) {
            $pdo->prepare(
                'UPDATE transactions SET status = :st, provider_status = :pst, serial_number = COALESCE(:sn, serial_number),
                 customer_message = :msg, provider_raw_response = :raw WHERE id = :id'
            )->execute([
                ':st' => $check['status'],
                ':pst' => $check['status'],
                ':sn' => $check['serial_number'],
                ':msg' => $check['message'],
                ':raw' => $check['raw'],
                ':id' => $trx['id'],
            ]);
            $pdo->prepare(
                'INSERT INTO transaction_logs (transaction_id, status_from, status_to, note, actor) VALUES (:tid, :sf, :st, :n, "cron")'
            )->execute([':tid' => $trx['id'], ':sf' => $trx['status'], ':st' => $check['status'], ':n' => $check['message']]);

            // Auto-refund member wallet if H2H failed
            if ($check['status'] === 'failed' && !empty($trx['user_id']) && strtolower((string)$trx['payment_method_code']) === 'saldo') {
                WalletService::mutate(
                    $pdo,
                    (int)$trx['user_id'],
                    (int)$trx['total_amount'],
                    'refund',
                    'REFUND-' . $trx['ref_id'],
                    'Refund otomatis transaksi gagal ' . $trx['ref_id'],
                    $trx['ref_id'],
                    'cron'
                );
                $pdo->prepare('UPDATE transactions SET status = "refunded", payment_status = "refunded" WHERE id = :id')
                    ->execute([':id' => $trx['id']]);
            }
            if (!empty($trx['user_id'])) {
                NotificationDispatcher::dispatch(
                    $pdo,
                    $check['status'] === 'success' ? 'trx_success' : 'trx_failed',
                    [
                        'title' => $check['status'] === 'success' ? 'Transaksi Berhasil' : 'Transaksi Gagal',
                        'body' => 'Pesanan ' . $trx['ref_id'] . ' tujuan ' . $trx['destination'] . ' berstatus ' . strtoupper($check['status']) . '.',
                        'target_type' => 'user',
                        'target_id' => (int)$trx['user_id'],
                        'target_page_id' => 'riwayat',
                        'channel_id' => 'transactions',
                    ]
                );
            }
            $reconciled++;
        }
    }
    $summary['reconciled_h2h'] = $reconciled;

    // 3. Process queued FCM notifications + legacy queued notifications
    $summary['fcm_queue'] = skyzzRunFcmWorker($pdo, 50);

    $queuedNotifs = $pdo->query('SELECT * FROM notifications WHERE fcm_status = "queued" ORDER BY id ASC LIMIT 20')->fetchAll();
    $dispatched = 0;
    foreach ($queuedNotifs as $n) {
        FcmService::sendNotification($pdo, $n);
        $dispatched++;
    }
    $summary['dispatched_notifications'] = $dispatched;

    // 4. Clean up expired sessions, rate limits, & OTPs
    $summary = array_merge($summary, skyzzRunCleanupWorker($pdo));

    $ms = (int)round((microtime(true) - $start) * 1000);
    $pdo->prepare('INSERT INTO cron_job_logs (job_name, status, summary, duration_ms) VALUES ("runner", "ok", :s, :ms)')
        ->execute([':s' => json_encode($summary), ':ms' => $ms]);

    echo json_encode(['ok' => true, 'duration_ms' => $ms, 'summary' => $summary]) . PHP_EOL;
} catch (Throwable $e) {
    Security::logError($pdo, 'cron_runner', $e->getMessage());
    $ms = (int)round((microtime(true) - $start) * 1000);
    $pdo->prepare('INSERT INTO cron_job_logs (job_name, status, summary, duration_ms) VALUES ("runner", "error", :s, :ms)')
        ->execute([':s' => mb_substr($e->getMessage(), 0, 500), ':ms' => $ms]);
    fwrite(STDERR, 'Cron Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
