<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — MotaZR Direct Payment & Active Pending Payment Guard Controller
 */
class PaymentController
{
    /**
     * Auto-expires stale pending invoices/topups, then enforces rule:
     * "Dilarang membuat ulang pembayaran jika ada pembayaran yang masih pending kecuali dibatalkan atau berhasil."
     */
    public static function assertNoPendingPayment(PDO $pdo, int $userId): void
    {
        self::expireStalePendingForUser($pdo, $userId);

        $invStmt = $pdo->prepare(
            'SELECT pi.*, t.topup_code
             FROM payment_invoices pi
             LEFT JOIN topups t ON t.id = pi.topup_id
             WHERE pi.user_id = :uid AND pi.status = "pending"
             ORDER BY pi.id DESC LIMIT 1'
        );
        $invStmt->execute([':uid' => $userId]);
        $pendingInvoice = $invStmt->fetch();

        $topStmt = $pdo->prepare(
            'SELECT t.*, pm.name AS payment_method_name
             FROM topups t
             LEFT JOIN payment_methods pm ON pm.code = t.payment_method_code
             WHERE t.user_id = :uid AND t.status IN ("pending", "waiting_confirmation", "processing")
             ORDER BY t.id DESC LIMIT 1'
        );
        $topStmt->execute([':uid' => $userId]);
        $pendingTopup = $topStmt->fetch();

        if ($pendingInvoice || $pendingTopup) {
            Response::error(
                'Anda masih memiliki pembayaran top up yang berstatus pending. Selesaikan pembayaran, periksa status, atau batalkan terlebih dahulu sebelum membuat pembayaran baru.',
                'PENDING_PAYMENT_EXISTS',
                409,
                [
                    'active_invoice' => $pendingInvoice ?: null,
                    'active_topup' => $pendingTopup ?: null,
                ]
            );
        }
    }

    public static function expireStalePendingForUser(PDO $pdo, int $userId): void
    {
        try {
            $staleInv = $pdo->prepare(
                'SELECT id, topup_id FROM payment_invoices
                 WHERE user_id = :uid AND status = "pending" AND expires_at IS NOT NULL AND expires_at < NOW()'
            );
            $staleInv->execute([':uid' => $userId]);
            foreach ($staleInv->fetchAll() as $row) {
                $pdo->prepare('UPDATE payment_invoices SET status = "expired" WHERE id = :id AND status = "pending"')
                    ->execute([':id' => $row['id']]);
                if (!empty($row['topup_id'])) {
                    $pdo->prepare('UPDATE topups SET status = "expired" WHERE id = :tid AND status = "pending"')
                        ->execute([':tid' => $row['topup_id']]);
                    $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, "pending", "expired", "Waktu pembayaran otomatis berakhir", "system")')
                        ->execute([':tid' => $row['topup_id']]);
                }
            }

            $staleTop = $pdo->prepare(
                'SELECT id FROM topups
                 WHERE user_id = :uid AND status = "pending" AND expires_at IS NOT NULL AND expires_at < NOW()'
            );
            $staleTop->execute([':uid' => $userId]);
            foreach ($staleTop->fetchAll() as $row) {
                $pdo->prepare('UPDATE topups SET status = "expired" WHERE id = :tid AND status = "pending"')
                    ->execute([':tid' => $row['id']]);
                $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, "pending", "expired", "Batas waktu top up berakhir", "system")')
                    ->execute([':tid' => $row['id']]);
            }
        } catch (Throwable) {
        }
    }

    /** POST /api/v1/payments/motazr */
    public static function createMotazrPayment(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'create_motazr_payment', 20);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'topup', (int)$user['session_id']);

        $cfg = MotazrService::getConfig($pdo);
        if (!$cfg['enabled'] || $cfg['api_key'] === '') {
            Response::error('Pembayaran Otomatis MotaZR Direct Payment sedang nonaktif atau belum dikonfigurasi.', 'MOTAZR_DISABLED', 503);
        }

        // Guard: Forbid creating another payment if a pending payment/topup exists
        self::assertNoPendingPayment($pdo, (int)$user['id']);

        $b = Response::jsonBody();
        $amount = (int)($b['amount'] ?? 0);
        if ($amount < $cfg['min_amount'] || $amount > $cfg['max_amount']) {
            Response::error(
                'Nominal top up MotaZR harus antara Rp ' . number_format($cfg['min_amount'], 0, ',', '.') .
                ' sampai Rp ' . number_format($cfg['max_amount'], 0, ',', '.'),
                'INVALID_TOPUP_AMOUNT',
                422
            );
        }

        $clientRef = Security::generateRefId('MTZ');
        $topupCode = Security::generateRefId('TOP');
        $expiryMin = max(5, (int)$cfg['expiry_minutes']);
        $linkedRef = trim((string)($b['linked_transaction_ref'] ?? ''));

        // Reserve topup row first (processing_mode = 'auto')
        $pdo->prepare(
            'INSERT INTO topups (topup_code, user_id, payment_method_code, processing_mode, amount, admin_fee, unique_code, total_pay, linked_transaction_ref, status, expires_at)
             VALUES (:tc, :uid, "motazr", "auto", :amt, 0, 0, :tot, :lref, "pending", DATE_ADD(NOW(), INTERVAL :emin MINUTE))'
        )->execute([
            ':tc' => $topupCode,
            ':uid' => $user['id'],
            ':amt' => $amount,
            ':tot' => $amount,
            ':lref' => $linkedRef !== '' ? $linkedRef : null,
            ':emin' => $expiryMin,
        ]);
        $topupId = (int)$pdo->lastInsertId();

        $payload = [
            'client_ref' => $clientRef,
            'amount' => $amount,
            'customer_ref' => 'USR-' . $user['id'],
            'customer_email' => (string)$user['email'],
            'customer_phone' => trim((string)($user['phone'] ?? '')) ?: '08000000000',
        ];
        $res = MotazrService::createPayment($cfg, $payload);

        if (!$res['ok']) {
            // Do not leave a blocked pending topup if gateway call failed
            $pdo->prepare('UPDATE topups SET status = "rejected", admin_note = :note WHERE id = :tid')
                ->execute([':note' => mb_substr((string)$res['message'], 0, 240), ':tid' => $topupId]);
            $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, "pending", "rejected", :n, "motazr")')
                ->execute([':tid' => $topupId, ':n' => 'Gagal buat invoice MotaZR: ' . mb_substr((string)$res['message'], 0, 180)]);
            Response::error($res['message'] ?: 'Gagal membuat pembayaran di gateway MotaZR.', 'MOTAZR_CREATE_FAILED', 502);
        }

        $p = $res['payment'];
        $uuid = $p['uuid'] !== '' ? $p['uuid'] : $clientRef;
        $uniqueCode = max(0, (int)$p['unique_code']);
        $totalPay = (int)$p['total'] > 0 ? (int)$p['total'] : ($amount + $uniqueCode);
        $expiresAtSql = self::parseIsoToMysqlDatetime($p['expired_at']) ?: date('Y-m-d H:i:s', time() + ($expiryMin * 60));

        $pdo->prepare(
            'INSERT INTO payment_invoices
                (uuid, client_ref, topup_id, user_id, gateway, amount, unique_code, total, duplicate_flag, payment_url, status, expires_at, raw_response)
             VALUES
                (:uuid, :cref, :tid, :uid, "motazr", :amt, :uc, :tot, :dup, :url, "pending", :exp, :raw)'
        )->execute([
            ':uuid' => mb_substr($uuid, 0, 100),
            ':cref' => $clientRef,
            ':tid' => $topupId,
            ':uid' => $user['id'],
            ':amt' => $amount,
            ':uc' => $uniqueCode,
            ':tot' => $totalPay,
            ':dup' => !empty($p['duplicate']) ? 1 : 0,
            ':url' => $p['url'],
            ':exp' => $expiresAtSql,
            ':raw' => mb_substr((string)$res['raw'], 0, 12000),
        ]);
        $invId = (int)$pdo->lastInsertId();

        $pdo->prepare(
            'UPDATE topups SET unique_code = :uc, total_pay = :tot, payment_reference = :pref, expires_at = :exp WHERE id = :tid'
        )->execute([
            ':uc' => $uniqueCode,
            ':tot' => $totalPay,
            ':pref' => mb_substr($uuid, 0, 100),
            ':exp' => $expiresAtSql,
            ':tid' => $topupId,
        ]);
        $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, NULL, "pending", :n, :a)')
            ->execute([
                ':tid' => $topupId,
                ':n' => 'Invoice MotaZR dibuat (' . $uuid . ') • Total bayar Rp ' . number_format($totalPay, 0, ',', '.'),
                ':a' => 'user:' . $user['id'],
            ]);

        $created = self::fetchInvoiceRowByUuid($pdo, $uuid);
        Response::ok([
            'invoice' => $created,
            'topup_code' => $topupCode,
            'payment_url' => $p['url'],
            'unique_code' => $uniqueCode,
            'total' => $totalPay,
        ], 'Invoice MotaZR berhasil dibuat. Bayar sesuai total hingga digit kode unik.', 201);
    }

    /** GET /api/v1/payments */
    public static function listPayments(PDO $pdo): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'wallet', (int)$user['session_id']);
        self::expireStalePendingForUser($pdo, (int)$user['id']);

        $stmt = $pdo->prepare(
            'SELECT pi.*, t.topup_code
             FROM payment_invoices pi
             LEFT JOIN topups t ON t.id = pi.topup_id
             WHERE pi.user_id = :uid
             ORDER BY pi.id DESC LIMIT 60'
        );
        $stmt->execute([':uid' => $user['id']]);
        $rows = $stmt->fetchAll();

        $activePending = null;
        foreach ($rows as $r) {
            if (($r['status'] ?? '') === 'pending') {
                $activePending = $r;
                break;
            }
        }

        $topPendingStmt = $pdo->prepare(
            'SELECT t.*, pm.name AS payment_method_name
             FROM topups t
             LEFT JOIN payment_methods pm ON pm.code = t.payment_method_code
             WHERE t.user_id = :uid AND t.status IN ("pending","waiting_confirmation","processing")
             ORDER BY t.id DESC LIMIT 1'
        );
        $topPendingStmt->execute([':uid' => $user['id']]);
        $pendingTopup = $topPendingStmt->fetch() ?: null;

        Response::ok([
            'invoices' => $rows,
            'active_pending_invoice' => $activePending,
            'active_pending_topup' => $pendingTopup,
        ]);
    }

    /** GET /api/v1/payments/{uuid} or /api/v1/payments/{uuid}/status */
    public static function getPaymentStatus(PDO $pdo, string $uuid, bool $forcePoll = true): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'wallet', (int)$user['session_id']);
        self::expireStalePendingForUser($pdo, (int)$user['id']);

        $inv = self::fetchInvoiceRowByUuid($pdo, $uuid, (int)$user['id']);
        if (!$inv) {
            Response::error('Invoice pembayaran tidak ditemukan.', 'PAYMENT_INVOICE_NOT_FOUND', 404);
        }

        $gatewaySyncError = null;
        if ($forcePoll && ($inv['status'] ?? '') === 'pending') {
            $cfg = MotazrService::getConfig($pdo);
            if ($cfg['api_key'] !== '') {
                $res = MotazrService::getPaymentStatus($cfg, (string)$inv['uuid']);
                if ($res['ok'] && !empty($res['payment'])) {
                    self::reconcileMotazrInvoice($pdo, (string)$inv['uuid'], (string)$inv['client_ref'], $res['payment'], (string)$res['raw'], 'status_poll');
                    $inv = self::fetchInvoiceRowByUuid($pdo, $uuid, (int)$user['id']) ?: $inv;
                } else {
                    $gatewaySyncError = (string)($res['message'] ?? 'Status dari gateway belum dapat dimuat.');
                }
            }
        }

        $logs = [];
        if (!empty($inv['topup_id'])) {
            $ls = $pdo->prepare('SELECT status_from, status_to, note, actor, created_at FROM topup_logs WHERE topup_id = :tid ORDER BY id ASC');
            $ls->execute([':tid' => $inv['topup_id']]);
            $logs = $ls->fetchAll();
        }

        Response::ok([
            'invoice' => $inv,
            'logs' => $logs,
            'gateway_sync_error' => $gatewaySyncError,
        ]);
    }

    /** POST /api/v1/payments/{uuid}/cancel */
    public static function cancelPayment(PDO $pdo, string $uuid): never
    {
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'topup', (int)$user['session_id']);

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM payment_invoices WHERE (uuid = :u1 OR client_ref = :u2) AND user_id = :uid FOR UPDATE');
            $stmt->execute([':u1' => $uuid, ':u2' => $uuid, ':uid' => $user['id']]);
            $inv = $stmt->fetch();
            if (!$inv) {
                $pdo->rollBack();
                Response::error('Invoice pembayaran tidak ditemukan.', 'PAYMENT_INVOICE_NOT_FOUND', 404);
            }
            if (($inv['status'] ?? '') !== 'pending') {
                $pdo->rollBack();
                Response::error('Hanya pembayaran berstatus pending yang dapat dibatalkan.', 'INVALID_PAYMENT_STATE', 409);
            }

            $pdo->prepare('UPDATE payment_invoices SET status = "cancelled", cancelled_at = NOW() WHERE id = :id')
                ->execute([':id' => $inv['id']]);

            if (!empty($inv['topup_id'])) {
                $pdo->prepare('UPDATE topups SET status = "rejected", admin_note = "Dibatalkan oleh pengguna" WHERE id = :tid AND status IN ("pending","waiting_confirmation","processing")')
                    ->execute([':tid' => $inv['topup_id']]);
                $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, "pending", "rejected", "Pembayaran MotaZR dibatalkan oleh pengguna", :a)')
                    ->execute([':tid' => $inv['topup_id'], ':a' => 'user:' . $user['id']]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $updated = self::fetchInvoiceRowByUuid($pdo, $uuid, (int)$user['id']);
        Response::ok(['invoice' => $updated], 'Pembayaran dibatalkan. Anda kini dapat membuat top up baru.');
    }

    /** POST /api/v1/callbacks/motazr */
    public static function handleWebhook(PDO $pdo): never
    {
        $rawBody = file_get_contents('php://input') ?: '';
        $event = AuthMiddleware::getHeader('X-Motazr-Event');
        $delivery = AuthMiddleware::getHeader('X-Motazr-Delivery');
        $signature = AuthMiddleware::getHeader('X-Motazr-Signature');
        $timestamp = AuthMiddleware::getHeader('X-Motazr-Timestamp');

        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            $decoded = [];
        }
        $normalized = MotazrService::normalizePaymentData($decoded);
        if ($event === '' && !empty($decoded['event'])) {
            $event = trim((string)$decoded['event']);
        }

        $cfg = MotazrService::getConfig($pdo);
        $secret = $cfg['webhook_secret'] !== '' ? $cfg['webhook_secret'] : $cfg['api_key'];
        $sigCheck = MotazrService::verifyWebhookSignature($rawBody, $signature, $secret, $timestamp);

        $safeHeaders = MotazrService::sanitizeForLog([
            'X-Motazr-Event' => $event,
            'X-Motazr-Delivery' => $delivery,
            'X-Motazr-Signature' => $signature !== '' ? ('present:' . substr($signature, 0, 12) . '...') : '',
            'X-Motazr-Timestamp' => $timestamp,
            'ip' => Security::clientIp(),
        ]);
        $safeBodyJson = json_encode(MotazrService::sanitizeForLog($decoded), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $logId = 0;
        try {
            $pdo->prepare(
                'INSERT INTO payment_webhook_logs (gateway, event_name, delivery_id, uuid, client_ref, signature_valid, process_status, headers_json, payload_json, error_message)
                 VALUES ("motazr", :ev, :del, :uuid, :cref, :sv, :ps, :hdr, :pay, :err)'
            )->execute([
                ':ev' => mb_substr($event ?: 'unknown', 0, 64),
                ':del' => mb_substr($delivery, 0, 120),
                ':uuid' => mb_substr($normalized['uuid'], 0, 100),
                ':cref' => mb_substr($normalized['client_ref'], 0, 100),
                ':sv' => $sigCheck['valid'] ? 1 : 0,
                ':ps' => $sigCheck['valid'] ? 'received' : 'invalid_signature',
                ':hdr' => json_encode($safeHeaders),
                ':pay' => mb_substr((string)$safeBodyJson, 0, 16000),
                ':err' => $sigCheck['valid'] ? null : mb_substr((string)$sigCheck['reason'], 0, 250),
            ]);
            $logId = (int)$pdo->lastInsertId();
        } catch (Throwable) {
        }

        if (!$sigCheck['valid']) {
            Security::logSecurityEvent($pdo, null, 'webhook', 'motazr_invalid_webhook_signature', 'block', [
                'event' => $event,
                'reason' => $sigCheck['reason'],
            ]);
            Response::error('Signature webhook MotaZR tidak valid.', 'INVALID_WEBHOOK_SIGNATURE', 401);
        }

        if (strtolower($event) === 'test') {
            self::updateWebhookLogStatus($pdo, $logId, 'processed_test', null);
            Response::ok(['event' => 'test', 'delivery_id' => $delivery], 'Webhook test MotaZR diterima & terverifikasi');
        }

        if ($normalized['uuid'] === '' && $normalized['client_ref'] === '') {
            self::updateWebhookLogStatus($pdo, $logId, 'ignored_missing_ref', 'Payload tidak menyertakan uuid maupun client_ref');
            Response::error('Payload webhook tidak menyertakan uuid atau client_ref', 'MISSING_PAYMENT_REF', 400);
        }

        // Map event explicitly if status not set
        $evLower = strtolower($event);
        if ($evLower === 'payment.paid') {
            $normalized['status'] = 'paid';
        } elseif ($evLower === 'payment.expired') {
            $normalized['status'] = 'expired';
        }

        $outcome = self::reconcileMotazrInvoice(
            $pdo,
            $normalized['uuid'],
            $normalized['client_ref'],
            $normalized,
            (string)$safeBodyJson,
            'webhook:' . ($event ?: 'motazr')
        );

        self::updateWebhookLogStatus($pdo, $logId, $outcome['status'], $outcome['error']);
        if (!$outcome['ok']) {
            Response::error($outcome['error'] ?: 'Gagal memproses callback MotaZR', 'WEBHOOK_PROCESS_FAILED', $outcome['http_code']);
        }
        Response::ok(['status' => $outcome['status'], 'uuid' => $normalized['uuid']], 'Webhook MotaZR berhasil diproses');
    }

    public static function reconcileMotazrInvoice(
        PDO $pdo,
        string $uuid,
        string $clientRef,
        array $remotePayment,
        string $rawResponse,
        string $sourceActor
    ): array {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT * FROM payment_invoices
                 WHERE (:u <> "" AND uuid = :u2) OR (:c <> "" AND client_ref = :c2)
                 ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([
                ':u' => $uuid,
                ':u2' => $uuid,
                ':c' => $clientRef,
                ':c2' => $clientRef,
            ]);
            $inv = $stmt->fetch();
            if (!$inv) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'status' => 'invoice_not_found', 'error' => 'Invoice tidak ditemukan di database'];
            }

            if ($clientRef !== '' && !hash_equals((string)$inv['client_ref'], $clientRef)) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 409, 'status' => 'client_ref_mismatch', 'error' => 'client_ref tidak sesuai dengan invoice'];
            }

            $currentStatus = (string)$inv['status'];
            $remoteStatus = (string)($remotePayment['status'] ?? 'pending');

            if ($currentStatus === 'paid') {
                $pdo->commit();
                return ['ok' => true, 'http_code' => 200, 'status' => 'already_paid', 'error' => null];
            }

            if ($remoteStatus === 'paid') {
                // Verify paid amount covers base deposit amount
                $remoteTotal = (int)($remotePayment['total'] ?? 0);
                if ($remoteTotal > 0 && $remoteTotal < (int)$inv['amount']) {
                    $pdo->rollBack();
                    return ['ok' => false, 'http_code' => 422, 'status' => 'amount_mismatch', 'error' => 'Nominal bayar kurang dari nilai tagihan'];
                }
                if ($currentStatus === 'cancelled') {
                    // Reject late credit automatically? No: if gateway accepted payment cleanly, flag manual review OR credit cleanly.
                    // Never auto-credit silently if user already cancelled unless verified — log warning for admin.
                    $pdo->rollBack();
                    return ['ok' => false, 'http_code' => 409, 'status' => 'cancelled_invoice_paid', 'error' => 'Invoice telah dibatalkan sebelumnya; butuh rekonsiliasi admin'];
                }

                $topupId = !empty($inv['topup_id']) ? (int)$inv['topup_id'] : 0;
                $creditAmount = (int)$inv['amount'];
                $walletRes = WalletService::mutate(
                    $pdo,
                    (int)$inv['user_id'],
                    $creditAmount,
                    'topup',
                    'MOTAZR-' . $inv['uuid'],
                    'Top Up Otomatis MotaZR #' . $inv['client_ref'],
                    (string)$inv['uuid'],
                    $sourceActor
                );

                $paidAtSql = self::parseIsoToMysqlDatetime((string)($remotePayment['paid_at'] ?? '')) ?: date('Y-m-d H:i:s');
                $pdo->prepare(
                    'UPDATE payment_invoices SET status = "paid", paid_at = :pa, raw_response = :raw WHERE id = :id'
                )->execute([
                    ':pa' => $paidAtSql,
                    ':raw' => mb_substr($rawResponse, 0, 12000),
                    ':id' => $inv['id'],
                ]);

                if ($topupId > 0) {
                    $pdo->prepare('UPDATE topups SET status = "approved", approved_at = :pa, admin_note = :note WHERE id = :tid')
                        ->execute([
                            ':pa' => $paidAtSql,
                            ':note' => 'Lunas otomatis via MotaZR (' . $sourceActor . ')',
                            ':tid' => $topupId,
                        ]);
                    $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, :sf, "approved", :n, :a)')
                        ->execute([
                            ':tid' => $topupId,
                            ':sf' => $currentStatus,
                            ':n' => 'Pembayaran MotaZR berhasil. Saldo +Rp ' . number_format($creditAmount, 0, ',', '.'),
                            ':a' => $sourceActor,
                        ]);
                }

                $pdo->commit();

                if (empty($walletRes['idempotent'])) {
                    self::sendTopupPaidNotification($pdo, (int)$inv['user_id'], $creditAmount, (string)$inv['uuid']);
                }
                return ['ok' => true, 'http_code' => 200, 'status' => 'paid_credited', 'error' => null];
            }

            if ($remoteStatus === 'expired' && $currentStatus === 'pending') {
                $pdo->prepare('UPDATE payment_invoices SET status = "expired", raw_response = :raw WHERE id = :id')
                    ->execute([':raw' => mb_substr($rawResponse, 0, 12000), ':id' => $inv['id']]);
                if (!empty($inv['topup_id'])) {
                    $pdo->prepare('UPDATE topups SET status = "expired" WHERE id = :tid AND status = "pending"')
                        ->execute([':tid' => $inv['topup_id']]);
                    $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, "pending", "expired", :n, :a)')
                        ->execute([':tid' => $inv['topup_id'], ':n' => 'Invoice MotaZR kedaluwarsa', ':a' => $sourceActor]);
                }
                $pdo->commit();
                return ['ok' => true, 'http_code' => 200, 'status' => 'expired', 'error' => null];
            }

            if ($remoteStatus === 'cancelled' && $currentStatus === 'pending') {
                $pdo->prepare('UPDATE payment_invoices SET status = "cancelled", cancelled_at = NOW(), raw_response = :raw WHERE id = :id')
                    ->execute([':raw' => mb_substr($rawResponse, 0, 12000), ':id' => $inv['id']]);
                if (!empty($inv['topup_id'])) {
                    $pdo->prepare('UPDATE topups SET status = "rejected", admin_note = "Dibatalkan gateway" WHERE id = :tid AND status = "pending"')
                        ->execute([':tid' => $inv['topup_id']]);
                    $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, "pending", "rejected", :n, :a)')
                        ->execute([':tid' => $inv['topup_id'], ':n' => 'Dibatalkan oleh gateway MotaZR', ':a' => $sourceActor]);
                }
                $pdo->commit();
                return ['ok' => true, 'http_code' => 200, 'status' => 'cancelled', 'error' => null];
            }

            $pdo->commit();
            return ['ok' => true, 'http_code' => 200, 'status' => 'unchanged_' . $currentStatus, 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'http_code' => 500, 'status' => 'exception', 'error' => $e->getMessage()];
        }
    }

    private static function sendTopupPaidNotification(PDO $pdo, int $userId, int $amount, string $uuid): void
    {
        try {
            $title = 'Top Up Saldo Berhasil';
            $body = 'Top Up Rp ' . number_format($amount, 0, ',', '.') . ' melalui MotaZR berhasil masuk ke saldo Anda (' . $uuid . ').';
            $pdo->prepare(
                'INSERT INTO notifications (target_type, target_id, title, body, channel_id, importance, target_page_id)
                 VALUES ("user", :uid, :t, :b, "transactions", "high", "mutasi")'
            )->execute([':uid' => $userId, ':t' => $title, ':b' => $body]);
            $nid = (int)$pdo->lastInsertId();
            if ($nid > 0 && class_exists('FcmService')) {
                $row = $pdo->query('SELECT * FROM notifications WHERE id = ' . $nid)->fetch();
                if ($row) {
                    FcmService::sendNotification($pdo, $row);
                }
            }
        } catch (Throwable) {
        }
    }

    private static function fetchInvoiceRowByUuid(PDO $pdo, string $uuid, ?int $userId = null): ?array
    {
        $sql = 'SELECT pi.*, t.topup_code
                FROM payment_invoices pi
                LEFT JOIN topups t ON t.id = pi.topup_id
                WHERE (pi.uuid = :u1 OR pi.client_ref = :u2)';
        $params = [':u1' => $uuid, ':u2' => $uuid];
        if ($userId !== null) {
            $sql .= ' AND pi.user_id = :uid';
            $params[':uid'] = $userId;
        }
        $sql .= ' ORDER BY pi.id DESC LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch() ?: null;
    }

    private static function updateWebhookLogStatus(PDO $pdo, int $logId, string $status, ?string $err): void
    {
        if ($logId <= 0) {
            return;
        }
        try {
            $pdo->prepare('UPDATE payment_webhook_logs SET process_status = :ps, error_message = :em WHERE id = :id')
                ->execute([
                    ':ps' => mb_substr($status, 0, 40),
                    ':em' => $err !== null ? mb_substr($err, 0, 250) : null,
                    ':id' => $logId,
                ]);
        } catch (Throwable) {
        }
    }

    private static function parseIsoToMysqlDatetime(string $iso): ?string
    {
        $t = trim($iso);
        if ($t === '') {
            return null;
        }
        $ts = strtotime($t);
        if ($ts === false || $ts <= 0) {
            return null;
        }
        return date('Y-m-d H:i:s', $ts);
    }
}
