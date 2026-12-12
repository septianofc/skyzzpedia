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
        MotazrService::ensureSchema($pdo);
        Security::enforceRateLimit($pdo, 'create_motazr_payment', 20, true);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'topup', (int)$user['session_id']);

        $cfg = MotazrService::getConfig($pdo);
        if (!$cfg['enabled'] || $cfg['api_key'] === '') {
            Response::error('Pembayaran transfer kode unik otomatis sedang nonaktif atau belum dikonfigurasi.', 'MOTAZR_DISABLED', 503);
        }

        // Lock per user to eliminate concurrent pending-payment race conditions
        $lockName = 'mtz_create_' . (int)$user['id'];
        $lockStmt = $pdo->prepare('SELECT GET_LOCK(:lk, 5)');
        $lockStmt->execute([':lk' => $lockName]);
        if ((int)$lockStmt->fetchColumn() !== 1) {
            Response::error('Permintaan pembayaran sedang diproses. Silakan tunggu beberapa detik.', 'PAYMENT_LOCK_BUSY', 429);
        }

        try {
            $b = Response::jsonBody();
            $idempotencyKey = trim((string)(AuthMiddleware::getHeader('X-Idempotency-Key') ?: ($b['idempotency_key'] ?? '')));
            $amount = (int)($b['amount'] ?? 0);

            if ($idempotencyKey !== '') {
                $idemRef = 'MTZ' . strtoupper(substr(hash('sha256', $user['id'] . '|' . $idempotencyKey), 0, 18));
                $exInv = self::fetchInvoiceRowByUuid($pdo, $idemRef, (int)$user['id']);
                if ($exInv) {
                    Response::ok([
                        'invoice' => $exInv,
                        'topup_code' => $exInv['topup_code'] ?? '',
                        'payment_url' => $exInv['payment_url'] ?? '',
                        'unique_code' => (int)($exInv['unique_code'] ?? 0),
                        'total' => (int)($exInv['total'] ?? 0),
                        'idempotent' => true,
                    ], 'Tagihan pembayaran yang sama dikembalikan.');
                }
            }

            // Guard: Forbid creating another payment if a pending payment/topup exists
            self::assertNoPendingPayment($pdo, (int)$user['id']);

            if ($amount < $cfg['min_amount'] || $amount > $cfg['max_amount']) {
                Response::error(
                    'Nominal top up transfer otomatis harus antara Rp ' . number_format($cfg['min_amount'], 0, ',', '.') .
                    ' sampai Rp ' . number_format($cfg['max_amount'], 0, ',', '.'),
                    'INVALID_TOPUP_AMOUNT',
                    422
                );
            }

            $clientRef = isset($idemRef) ? $idemRef : Security::generateRefId('MTZ');
            $topupCode = Security::generateRefId('TOP');
            $expiryMin = max(5, (int)$cfg['expiry_minutes']);
            $linkedRef = trim((string)($b['linked_transaction_ref'] ?? ''));

            $payload = [
                'client_ref' => $clientRef,
                'amount' => $amount,
                'customer_ref' => 'USR-' . $user['id'],
                'customer_email' => (string)$user['email'],
                'customer_phone' => trim((string)($user['phone'] ?? '')) ?: '08000000000',
            ];
            $res = MotazrService::createPayment($cfg, $payload, $idempotencyKey ?: $clientRef);

            if (!$res['ok']) {
                Security::logError($pdo, 'motazr_create', (string)($res['message'] ?? 'Gateway error'), [
                    'user_id' => (int)$user['id'],
                    'client_ref' => $clientRef,
                    'http_code' => $res['http_code'] ?? 0,
                ]);
                Response::error($res['message'] ?: 'Gagal membuat tagihan pembayaran otomatis.', 'MOTAZR_CREATE_FAILED', 502);
            }

            $p = $res['payment'];
            $uuid = $p['uuid'] !== '' ? $p['uuid'] : $clientRef;
            $uniqueCode = max(0, (int)$p['unique_code']);
            $totalPay = (int)$p['total'] > 0 ? (int)$p['total'] : ($amount + $uniqueCode);
            $expiresAtSql = self::parseIsoToMysqlDatetime($p['expired_at']) ?: date('Y-m-d H:i:s', time() + ($expiryMin * 60));

            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    'INSERT INTO topups (topup_code, user_id, payment_method_code, processing_mode, amount, admin_fee, unique_code, total_pay, linked_transaction_ref, payment_reference, status, expires_at)
                     VALUES (:tc, :uid, "motazr", "auto", :amt, 0, :uc, :tot, :lref, :pref, "pending", :exp)'
                )->execute([
                    ':tc' => $topupCode,
                    ':uid' => $user['id'],
                    ':amt' => $amount,
                    ':uc' => $uniqueCode,
                    ':tot' => $totalPay,
                    ':lref' => $linkedRef !== '' ? $linkedRef : null,
                    ':pref' => mb_substr($uuid, 0, 100),
                    ':exp' => $expiresAtSql,
                ]);
                $topupId = (int)$pdo->lastInsertId();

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

                $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, NULL, "pending", :n, :a)')
                    ->execute([
                        ':tid' => $topupId,
                        ':n' => 'Tagihan Transfer Otomatis dibuat (' . $uuid . ') • Total bayar Rp ' . number_format($totalPay, 0, ',', '.'),
                        ':a' => 'user:' . $user['id'],
                    ]);
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            $created = self::fetchInvoiceRowByUuid($pdo, $uuid, (int)$user['id']);
            if (class_exists('NotificationDispatcher')) {
                NotificationDispatcher::dispatch($pdo, 'topup_created', [
                    'title' => 'Tagihan Top Up Dibuat',
                    'body' => 'Transfer tepat Rp ' . number_format($totalPay, 0, ',', '.') . ' sebelum batas waktu (' . $topupCode . ').',
                    'target_type' => 'user',
                    'target_id' => (int)$user['id'],
                    'target_page_id' => 'topup',
                    'channel_id' => 'transactions',
                ]);
            }

            Response::ok([
                'invoice' => $created,
                'topup_code' => $topupCode,
                'payment_url' => $p['url'],
                'unique_code' => $uniqueCode,
                'total' => $totalPay,
            ], 'Tagihan pembayaran otomatis berhasil dibuat. Bayar sesuai total hingga digit kode unik.', 201);
        } finally {
            try {
                $pdo->prepare('SELECT RELEASE_LOCK(:lk)')->execute([':lk' => $lockName]);
            } catch (Throwable) {
            }
        }
    }

    /** GET /api/v1/payments */
    public static function listPayments(PDO $pdo): never
    {
        MotazrService::ensureSchema($pdo);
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

        // Also fetch standalone manual/other topups not bound to a payment_invoice so UI shows unified payments across all statuses
        $standaloneStmt = $pdo->prepare(
            'SELECT t.*, pm.name AS payment_method_name
             FROM topups t
             LEFT JOIN payment_methods pm ON pm.code = t.payment_method_code
             WHERE t.user_id = :uid
               AND t.id NOT IN (SELECT topup_id FROM payment_invoices WHERE topup_id IS NOT NULL)
             ORDER BY t.id DESC LIMIT 40'
        );
        $standaloneStmt->execute([':uid' => $user['id']]);
        $standaloneTopups = $standaloneStmt->fetchAll();

        $payments = [];
        foreach ($rows as $inv) {
            $payments[] = [
                'id' => (int)$inv['id'],
                'kind' => 'invoice',
                'uuid' => (string)$inv['uuid'],
                'client_ref' => (string)$inv['client_ref'],
                'topup_code' => $inv['topup_code'] ?? '',
                'gateway' => (string)$inv['gateway'],
                'payment_method_name' => ($inv['gateway'] === 'motazr_pay') ? 'Pembayaran QRIS / VA / E-Wallet' : 'Transfer Kode Unik Otomatis',
                'amount' => (int)$inv['amount'],
                'unique_code' => (int)$inv['unique_code'],
                'gateway_fee' => (int)($inv['gateway_fee'] ?? 0),
                'total' => (int)$inv['total'],
                'payment_url' => (string)($inv['payment_url'] ?? ''),
                'description' => (string)($inv['description'] ?? ''),
                'status' => (string)$inv['status'],
                'expires_at' => $inv['expires_at'] ?? null,
                'paid_at' => $inv['paid_at'] ?? null,
                'created_at' => $inv['created_at'],
            ];
        }
        foreach ($standaloneTopups as $tp) {
            $stRaw = (string)($tp['status'] ?? 'pending');
            $normSt = match ($stRaw) {
                'approved' => 'paid',
                'rejected' => 'cancelled',
                'expired' => 'expired',
                default => 'pending',
            };
            $payments[] = [
                'id' => (int)$tp['id'],
                'kind' => 'topup',
                'uuid' => (string)$tp['topup_code'],
                'client_ref' => (string)$tp['topup_code'],
                'topup_code' => (string)$tp['topup_code'],
                'gateway' => 'manual',
                'payment_method_name' => (string)($tp['payment_method_name'] ?: $tp['payment_method_code']),
                'amount' => (int)$tp['amount'],
                'unique_code' => (int)$tp['unique_code'],
                'gateway_fee' => (int)$tp['admin_fee'],
                'total' => (int)$tp['total_pay'],
                'payment_url' => '',
                'description' => 'Top Up Saldo (' . strtoupper((string)($tp['processing_mode'] ?? 'manual')) . ')',
                'status' => $normSt,
                'raw_status' => $stRaw,
                'expires_at' => $tp['expires_at'] ?? null,
                'paid_at' => $tp['approved_at'] ?? null,
                'created_at' => $tp['created_at'],
            ];
        }
        usort($payments, static fn(array $a, array $b): int => strcmp((string)$b['created_at'], (string)$a['created_at']));

        Response::ok([
            'invoices' => $rows,
            'payments' => $payments,
            'active_pending_invoice' => $activePending,
            'active_pending_topup' => $pendingTopup,
        ]);
    }

    /** GET /api/v1/payments/{uuid} or /api/v1/payments/{uuid}/status */
    public static function getPaymentStatus(PDO $pdo, string $uuid, bool $forcePoll = true): never
    {
        MotazrService::ensureSchema($pdo);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'wallet', (int)$user['session_id']);
        self::expireStalePendingForUser($pdo, (int)$user['id']);

        $inv = self::fetchInvoiceRowByUuid($pdo, $uuid, (int)$user['id']);
        if (!$inv) {
            Response::error('Invoice pembayaran tidak ditemukan.', 'PAYMENT_INVOICE_NOT_FOUND', 404);
        }

        if (($inv['gateway'] ?? 'motazr') === 'motazr_pay') {
            MotazrPayController::getBillStatus($pdo, $uuid, $forcePoll);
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
        MotazrService::ensureSchema($pdo);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'topup', (int)$user['session_id']);

        $invPre = self::fetchInvoiceRowByUuid($pdo, $uuid, (int)$user['id']);
        if (!$invPre) {
            Response::error('Tagihan pembayaran tidak ditemukan.', 'PAYMENT_INVOICE_NOT_FOUND', 404);
        }
        if (($invPre['status'] ?? '') === 'cancelled') {
            Response::ok(['invoice' => $invPre, 'already_cancelled' => true], 'Pembayaran sudah dibatalkan sebelumnya.');
        }
        if (($invPre['gateway'] ?? 'motazr') === 'motazr_pay') {
            MotazrPayController::cancelBill($pdo, $uuid);
        }
        if (($invPre['status'] ?? '') !== 'pending') {
            Response::error('Hanya pembayaran berstatus pending yang dapat dibatalkan.', 'INVALID_PAYMENT_STATE', 409);
        }

        // Verify remote status & attempt gateway cancellation BEFORE modifying local pending record
        $cfg = MotazrService::getConfig($pdo);
        if ($cfg['api_key'] !== '' && !empty($invPre['uuid'])) {
            $statusRes = MotazrService::getPaymentStatus($cfg, (string)$invPre['uuid']);
            if ($statusRes['ok'] && !empty($statusRes['payment']) && ($statusRes['payment']['status'] ?? '') === 'paid') {
                self::reconcileMotazrInvoice($pdo, (string)$invPre['uuid'], (string)$invPre['client_ref'], $statusRes['payment'], (string)$statusRes['raw'], 'cancel_precheck_paid');
                $paidInv = self::fetchInvoiceRowByUuid($pdo, $uuid, (int)$user['id']);
                Response::error(
                    'Pembayaran sudah diterima oleh gateway dan saldo telah dikreditkan secara otomatis.',
                    'PAYMENT_ALREADY_PAID',
                    409,
                    ['invoice' => $paidInv]
                );
            }
            $cancelRes = MotazrService::cancelPayment($cfg, (string)$invPre['uuid']);
            if (!$cancelRes['ok'] && empty($cancelRes['not_supported_remotely'])) {
                Response::error(
                    $cancelRes['message'] ?: 'Gagal membatalkan tagihan di gateway pembayaran. Coba periksa status atau ulangi sesaat lagi.',
                    'MOTAZR_CANCEL_FAILED',
                    502
                );
            }
        }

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
                $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, "pending", "rejected", "Pembayaran otomatis dibatalkan oleh pengguna", :a)')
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

    /** POST /api/v1/callbacks/motazr (Unified Webhook Router: Direct Payment, Bill, & QRIS Transfer) */
    public static function handleWebhook(PDO $pdo): never
    {
        MotazrService::ensureSchema($pdo);
        $rawBody = file_get_contents('php://input') ?: '';
        $hdrEvent = trim(AuthMiddleware::getHeader('X-Motazr-Event'));
        $delivery = trim(AuthMiddleware::getHeader('X-Motazr-Delivery'));
        $signature = AuthMiddleware::getHeader('X-Motazr-Signature');
        $timestamp = AuthMiddleware::getHeader('X-Motazr-Timestamp');

        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            $decoded = [];
        }
        $bodyEvent = trim((string)($decoded['event'] ?? ''));
        $event = $bodyEvent !== '' ? $bodyEvent : $hdrEvent;
        $evLower = strtolower($event);
        $src = (isset($decoded['data']) && is_array($decoded['data'])) ? $decoded['data'] : $decoded;
        $probeUuid = trim((string)($src['uuid'] ?? $src['id'] ?? $src['payment_id'] ?? $src['transfer_id'] ?? ''));
        $probeCref = trim((string)($src['client_ref'] ?? $src['reference'] ?? ''));

        // Auto-route QRIS disbursement & Bill webhooks arriving at unified /api/v1/callbacks/motazr
        if (class_exists('MotazrPayController')) {
            $isTransfer = str_starts_with($evLower, 'transfer.')
                || isset($src['rrn'])
                || isset($src['qr_string'])
                || isset($src['transfer_status'])
                || isset($src['reference_number'])
                || str_starts_with(strtoupper($probeCref), 'QRS');
            if (!$isTransfer && ($probeUuid !== '' || $probeCref !== '')) {
                try {
                    $qChk = $pdo->prepare(
                        'SELECT id FROM qris_disbursements WHERE (:c <> "" AND client_ref = :c2) OR (:u <> "" AND uuid = :u2) LIMIT 1'
                    );
                    $qChk->execute([':c' => $probeCref, ':c2' => $probeCref, ':u' => $probeUuid, ':u2' => $probeUuid]);
                    if ($qChk->fetchColumn()) {
                        $isTransfer = true;
                    }
                } catch (Throwable) {
                }
            }
            if ($isTransfer) {
                MotazrPayController::handleTransferWebhook($pdo);
            }

            $isBill = str_starts_with($evLower, 'bill.')
                || isset($src['payment_method'])
                || isset($src['payment_channel'])
                || isset($src['method'])
                || isset($src['channel'])
                || isset($src['gateway_fee'])
                || isset($src['fee'])
                || str_starts_with(strtoupper($probeCref), 'MPY');
            if (!$isBill && ($probeUuid !== '' || $probeCref !== '')) {
                try {
                    $bChk = $pdo->prepare(
                        'SELECT gateway FROM payment_invoices WHERE (:u <> "" AND uuid = :u2) OR (:c <> "" AND client_ref = :c2) ORDER BY id DESC LIMIT 1'
                    );
                    $bChk->execute([':u' => $probeUuid, ':u2' => $probeUuid, ':c' => $probeCref, ':c2' => $probeCref]);
                    if ($bChk->fetchColumn() === 'motazr_pay') {
                        $isBill = true;
                    }
                } catch (Throwable) {
                }
            }
            if ($isBill) {
                MotazrPayController::handleBillWebhook($pdo);
            }
        }

        $normalized = MotazrService::normalizePaymentData($decoded);
        $cfg = MotazrService::getConfig($pdo);
        $mpCfg = class_exists('MotazrPayService') ? MotazrPayService::getConfig($pdo) : [];
        if (class_exists('IpAccessControl')) {
            IpAccessControl::assertMotazrWebhookIpAllowed($pdo, $cfg, $event, $delivery);
        }
        $candidateSecrets = array_filter([
            (string)($cfg['webhook_secret'] ?? ''),
            (string)($mpCfg['webhook_secret'] ?? ''),
            (string)($cfg['api_key'] ?? ''),
        ], static fn(string $s): bool => trim($s) !== '');
        $sigCheck = class_exists('MotazrPayService')
            ? MotazrPayService::verifyWebhookSignature($rawBody, $signature, $candidateSecrets, $timestamp)
            : MotazrService::verifyWebhookSignature($rawBody, $signature, (string)($cfg['webhook_secret'] ?: $cfg['api_key']), $timestamp);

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
                ':del' => $delivery !== '' ? mb_substr($delivery, 0, 120) : null,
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
            Response::error('Signature webhook pembayaran tidak valid.', 'INVALID_WEBHOOK_SIGNATURE', 401);
        }

        if ($delivery !== '') {
            try {
                $dupStmt = $pdo->prepare(
                    'SELECT id FROM payment_webhook_logs
                     WHERE gateway = "motazr" AND delivery_id = :del AND signature_valid = 1
                       AND process_status IN ("paid_credited", "already_paid", "expired", "cancelled", "processed_test")
                       AND id <> :cur
                     LIMIT 1'
                );
                $dupStmt->execute([':del' => mb_substr($delivery, 0, 120), ':cur' => $logId]);
                if ($dupStmt->fetchColumn()) {
                    self::updateWebhookLogStatus($pdo, $logId, 'duplicate_delivery', null);
                    Response::ok(['duplicate_delivery' => true, 'delivery_id' => $delivery], 'Webhook delivery sudah diproses sebelumnya');
                }
            } catch (Throwable) {
            }
        }

        if (strtolower($event) === 'test') {
            self::updateWebhookLogStatus($pdo, $logId, 'processed_test', null);
            Response::ok(['event' => 'test', 'delivery_id' => $delivery], 'Webhook test berhasil diterima & terverifikasi');
        }

        if ($normalized['uuid'] === '' && $normalized['client_ref'] === '') {
            self::updateWebhookLogStatus($pdo, $logId, 'ignored_missing_ref', 'Payload tidak menyertakan uuid maupun client_ref');
            Response::error('Payload webhook tidak menyertakan uuid atau client_ref', 'MISSING_PAYMENT_REF', 400);
        }

        if ($hdrEvent !== '' && $bodyEvent !== '' && strtolower($hdrEvent) !== strtolower($bodyEvent)) {
            self::updateWebhookLogStatus($pdo, $logId, 'event_mismatch', 'Header event tidak sesuai payload bertanda tangan');
            Response::error('Event header webhook tidak cocok dengan payload bertanda tangan.', 'WEBHOOK_EVENT_MISMATCH', 409);
        }

        // Map signed JSON event only when body omitted explicit status
        if (($normalized['status'] ?? 'pending') === 'pending') {
            if ($evLower === 'payment.paid') {
                $normalized['status'] = 'paid';
            } elseif ($evLower === 'payment.expired') {
                $normalized['status'] = 'expired';
            }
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
            Response::error($outcome['error'] ?: 'Gagal memproses callback pembayaran', 'WEBHOOK_PROCESS_FAILED', $outcome['http_code']);
        }
        Response::ok(['status' => $outcome['status'], 'uuid' => $normalized['uuid']], 'Webhook pembayaran berhasil diproses');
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

            if ($uuid !== '' && !hash_equals((string)$inv['uuid'], $uuid)) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 409, 'status' => 'uuid_mismatch', 'error' => 'uuid tidak sesuai dengan invoice'];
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
                $remoteAmount = (int)($remotePayment['amount'] ?? 0);
                $remoteTotal = (int)($remotePayment['total'] ?? 0);
                if ($remoteAmount > 0 && $remoteAmount !== (int)$inv['amount']) {
                    $pdo->rollBack();
                    return ['ok' => false, 'http_code' => 422, 'status' => 'amount_mismatch', 'error' => 'Nominal pokok amount gateway tidak sesuai invoice'];
                }
                if ($remoteTotal > 0 && $remoteTotal < (int)$inv['amount']) {
                    $pdo->rollBack();
                    return ['ok' => false, 'http_code' => 422, 'status' => 'total_mismatch', 'error' => 'Nominal total bayar kurang dari nilai tagihan'];
                }
                if ((int)$inv['total'] > 0 && $remoteTotal > 0 && $remoteTotal < (int)$inv['total']) {
                    $pdo->rollBack();
                    return ['ok' => false, 'http_code' => 422, 'status' => 'total_underpaid', 'error' => 'Total bayar tidak sesuai total invoice termasuk kode unik'];
                }
                if ($currentStatus === 'cancelled') {
                    $pdo->rollBack();
                    return ['ok' => false, 'http_code' => 409, 'status' => 'cancelled_invoice_paid', 'error' => 'Invoice telah dibatalkan sebelumnya; butuh rekonsiliasi admin'];
                }

                $gwLabel = (($inv['gateway'] ?? 'motazr') === 'motazr_pay') ? 'Pembayaran Otomatis' : 'Transfer Otomatis';
                $topupId = !empty($inv['topup_id']) ? (int)$inv['topup_id'] : 0;
                $creditAmount = (int)$inv['amount'];
                $isMembershipInvoice = str_starts_with((string)($inv['client_ref'] ?? ''), 'SUB');
                $walletRes = ['idempotent' => true];
                if (!$isMembershipInvoice) {
                    $walletRes = WalletService::mutate(
                        $pdo,
                        (int)$inv['user_id'],
                        $creditAmount,
                        'topup',
                        'MOTAZR-' . $inv['uuid'],
                        'Top Up Otomatis #' . $inv['client_ref'],
                        (string)$inv['uuid'],
                        $sourceActor
                    );
                }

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
                            ':note' => 'Lunas otomatis (' . $sourceActor . ')',
                            ':tid' => $topupId,
                        ]);
                    $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, :sf, "approved", :n, :a)')
                        ->execute([
                            ':tid' => $topupId,
                            ':sf' => $currentStatus,
                            ':n' => 'Pembayaran berhasil. Saldo +Rp ' . number_format($creditAmount, 0, ',', '.'),
                            ':a' => $sourceActor,
                        ]);
                }

                $pdo->commit();

                if ($isMembershipInvoice && class_exists('MembershipService')) {
                    MembershipService::activateFromInvoiceIfLinked($pdo, $inv);
                } elseif (empty($walletRes['idempotent'])) {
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
                        ->execute([':tid' => $inv['topup_id'], ':n' => 'Batas waktu tagihan berakhir', ':a' => $sourceActor]);
                }
                $pdo->commit();
                if (class_exists('NotificationDispatcher')) {
                    NotificationDispatcher::dispatch($pdo, 'topup_failed', [
                        'title' => 'Tagihan Top Up Kedaluwarsa',
                        'body' => 'Tagihan #' . $inv['client_ref'] . ' telah melewati batas waktu pembayaran.',
                        'target_type' => 'user',
                        'target_id' => (int)$inv['user_id'],
                        'target_page_id' => 'topup',
                        'channel_id' => 'transactions',
                    ]);
                }
                return ['ok' => true, 'http_code' => 200, 'status' => 'expired', 'error' => null];
            }

            if ($remoteStatus === 'cancelled' && $currentStatus === 'pending') {
                $pdo->prepare('UPDATE payment_invoices SET status = "cancelled", cancelled_at = NOW(), raw_response = :raw WHERE id = :id')
                    ->execute([':raw' => mb_substr($rawResponse, 0, 12000), ':id' => $inv['id']]);
                if (!empty($inv['topup_id'])) {
                    $pdo->prepare('UPDATE topups SET status = "rejected", admin_note = "Dibatalkan gateway" WHERE id = :tid AND status = "pending"')
                        ->execute([':tid' => $inv['topup_id']]);
                    $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, "pending", "rejected", :n, :a)')
                        ->execute([':tid' => $inv['topup_id'], ':n' => 'Tagihan dibatalkan sistem pembayaran', ':a' => $sourceActor]);
                }
                $pdo->commit();
                return ['ok' => true, 'http_code' => 200, 'status' => 'cancelled', 'error' => null];
            }

            if ($remoteStatus === 'pending' && $currentStatus === 'pending' && !empty($remotePayment['expired_at'])) {
                $remoteExpSql = self::parseIsoToMysqlDatetime((string)$remotePayment['expired_at']);
                if ($remoteExpSql !== null) {
                    $pdo->prepare('UPDATE payment_invoices SET expires_at = :exp, raw_response = :raw WHERE id = :id')
                        ->execute([':exp' => $remoteExpSql, ':raw' => mb_substr($rawResponse, 0, 12000), ':id' => $inv['id']]);
                    if (!empty($inv['topup_id'])) {
                        $pdo->prepare('UPDATE topups SET expires_at = :exp WHERE id = :tid AND status = "pending"')
                            ->execute([':exp' => $remoteExpSql, ':tid' => $inv['topup_id']]);
                    }
                }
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
            $body = 'Top Up Rp ' . number_format($amount, 0, ',', '.') . ' berhasil masuk ke saldo Anda (' . $uuid . ').';
            if (class_exists('NotificationDispatcher')) {
                NotificationDispatcher::dispatch($pdo, 'topup_success', [
                    'title' => $title,
                    'body' => $body,
                    'target_type' => 'user',
                    'target_id' => $userId,
                    'target_page_id' => 'mutasi',
                    'channel_id' => 'transactions',
                ]);
                return;
            }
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
