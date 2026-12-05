<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Shared Hosting Cron Job Runner
 * Run via cPanel Cron (every 1-5 minutes):
 *   php /home/USER/public_html/cron/runner.php
 * Or via secured HTTPS trigger:
 *   GET /cron/runner.php?key=YOUR_CRON_SECRET
 */

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/core/Response.php';
require_once dirname(__DIR__) . '/core/Security.php';
require_once dirname(__DIR__) . '/core/WalletService.php';
require_once dirname(__DIR__) . '/core/OkeConnectService.php';
require_once dirname(__DIR__) . '/core/DigiflazzService.php';
require_once dirname(__DIR__) . '/core/FcmService.php';

if (PHP_SAPI !== 'cli') {
    $expectedKey = (string)(Database::config()['security']['cron_secret'] ?? '');
    $providedKey = (string)($_GET['key'] ?? '');
    if ($expectedKey === '' || !hash_equals($expectedKey, $providedKey)) {
        Response::error('Kunci cron tidak valid.', 'CRON_UNAUTHORIZED', 403);
    }
}

$lockFile = sys_get_temp_dir() . '/skyzzpedia_cron.lock';
$fp = fopen($lockFile, 'c');
if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
    $msg = 'Cron job sedang berjalan di proses lain.';
    if (PHP_SAPI === 'cli') {
        echo $msg . PHP_EOL;
        exit(0);
    }
    Response::ok(['skipped' => true], $msg);
}

$start = microtime(true);
$pdo = Database::pdo();
$results = [];

try {
    // 1. Expire unpaid transactions past expires_at
    $expiredTrx = $pdo->exec(
        "UPDATE transactions
         SET status = 'cancelled', payment_status = 'expired',
             customer_message = 'Transaksi kedaluwarsa otomatis karena melewati batas waktu pembayaran.'
         WHERE status = 'waiting_payment' AND payment_status = 'unpaid'
           AND expires_at IS NOT NULL AND expires_at < NOW()"
    );
    $results['expired_transactions'] = (int)$expiredTrx;

    // 2. Expire pending topups past expires_at
    $expiredTopups = $pdo->exec(
        "UPDATE topups
         SET status = 'expired', admin_note = 'Kedaluwarsa otomatis oleh cron'
         WHERE status = 'pending' AND expires_at IS NOT NULL AND expires_at < NOW()"
    );
    $results['expired_topups'] = (int)$expiredTopups;

    // 3. Cleanup expired member sessions
    $cleanedSessions = $pdo->exec(
        'DELETE FROM member_sessions WHERE refresh_expires_at < NOW() OR revoked = 1'
    );
    $results['cleaned_sessions'] = (int)$cleanedSessions;

    // 4. Process queued FCM notifications (up to 10 per tick)
    $stmt = $pdo->query("SELECT * FROM notifications WHERE fcm_status = 'queued' ORDER BY id ASC LIMIT 10");
    $sentNotifs = 0;
    foreach ($stmt->fetchAll() as $notif) {
        $fcmRes = FcmService::sendNotification($pdo, $notif);
        $pdo->prepare('UPDATE notifications SET fcm_status = :st WHERE id = :id')
            ->execute([':st' => $fcmRes['status'], ':id' => $notif['id']]);
        $sentNotifs++;
    }
    $results['processed_notifications'] = $sentNotifs;

    $durationMs = (int)round((microtime(true) - $start) * 1000);
    $pdo->prepare('INSERT INTO cron_job_logs (job_name, status, summary, duration_ms) VALUES (:j, :s, :sum, :d)')
        ->execute([
            ':j' => 'shared_hosting_tick',
            ':s' => 'success',
            ':sum' => json_encode($results),
            ':d' => $durationMs,
        ]);

    flock($fp, LOCK_UN);
    fclose($fp);

    if (PHP_SAPI === 'cli') {
        echo json_encode(['success' => true, 'duration_ms' => $durationMs, 'results' => $results]) . PHP_EOL;
        exit(0);
    }
    Response::ok(['duration_ms' => $durationMs, 'results' => $results], 'Cron job selesai dijalankan.');
} catch (Throwable $e) {
    flock($fp, LOCK_UN);
    fclose($fp);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'CRON ERROR: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    Response::error('Cron gagal: ' . $e->getMessage(), 'CRON_FAILED', 500);
}
