<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — MotaZR Pay (Tagihan WebView) & Disbursement (Cek & Bayar QRIS dari Saldo) Controller
 * Isolated cleanly from MotaZR Direct Payment (/api/payment), while sharing only
 * pending-topup protection and atomic ledger credit/debit guarantees.
 */
class MotazrPayController
{
    /** GET /api/v1/payments/gateways */
    public static function gateways(PDO $pdo): never
    {
        MotazrPayService::ensureSchema($pdo);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::optionalUser($pdo);
        $cfg = MotazrPayService::getConfig($pdo);
        $directCfg = MotazrService::getConfig($pdo);

        $gateways = [];
        if ($directCfg['enabled'] && $directCfg['api_key'] !== '') {
            $gateways[] = [
                'code' => 'motazr',
                'name' => 'Transfer Kode Unik Otomatis',
                'subtitle' => 'Verifikasi mutasi otomatis dengan kode unik',
                'min_amount' => (int)$directCfg['min_amount'],
                'max_amount' => (int)$directCfg['max_amount'],
                'expiry_minutes' => (int)$directCfg['expiry_minutes'],
                'flow' => 'direct_code',
                'allowed_methods' => ['bank_transfer'],
                'allowed_channels' => [],
            ];
        }
        if ($cfg['motazr_pay_enabled'] && $cfg['api_key'] !== '') {
            $gateways[] = [
                'code' => 'motazr_pay',
                'name' => 'Pembayaran QRIS, VA & E-Wallet',
                'subtitle' => 'Bayar instan langsung di halaman pembayaran aplikasi',
                'min_amount' => (int)$cfg['min_amount'],
                'max_amount' => (int)$cfg['max_amount'],
                'expiry_minutes' => (int)$cfg['expiry_minutes'],
                'flow' => 'webview',
                'allowed_methods' => $cfg['allowed_methods'],
                'allowed_channels' => $cfg['allowed_channels'],
            ];
        }

        $qrisTodaySpent = 0;
        if ($user) {
            try {
                $st = $pdo->prepare(
                    'SELECT COALESCE(SUM(amount), 0)
                     FROM qris_disbursements
                     WHERE user_id = :uid AND status IN ("processing", "success") AND DATE(created_at) = CURDATE()'
                );
                $st->execute([':uid' => $user['id']]);
                $qrisTodaySpent = (int)$st->fetchColumn();
            } catch (Throwable) {
            }
        }

        Response::ok([
            'gateways' => $gateways,
            'default_gateway' => $cfg['default_gateway'],
            'detail_mode' => $cfg['detail_mode'],
            'custom_template_id' => $cfg['custom_template_id'],
            'qris_disbursement' => [
                'enabled' => $cfg['qris_enabled'] && $cfg['disbursement_api_key'] !== '',
                'min_amount' => (int)$cfg['qris_min_amount'],
                'max_amount' => (int)$cfg['qris_max_amount'],
                'daily_limit' => (int)$cfg['qris_daily_limit'],
                'today_spent' => $qrisTodaySpent,
                'remaining_daily_limit' => max(0, (int)$cfg['qris_daily_limit'] - $qrisTodaySpent),
            ],
        ]);
    }

    /** POST /api/v1/payments/motazr-pay */
    public static function createBill(PDO $pdo): never
    {
        MotazrPayService::ensureSchema($pdo);
        Security::enforceRateLimit($pdo, 'create_motazr_pay', 20, true);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'topup', (int)$user['session_id']);

        $cfg = MotazrPayService::getConfig($pdo);
        if (!$cfg['motazr_pay_enabled'] || $cfg['api_key'] === '') {
            Response::error('Metode pembayaran otomatis sedang nonaktif atau belum dikonfigurasi.', 'MOTAZR_PAY_DISABLED', 503);
        }

        $lockName = 'mtzpay_create_' . (int)$user['id'];
        $lockStmt = $pdo->prepare('SELECT GET_LOCK(:lk, 5)');
        $lockStmt->execute([':lk' => $lockName]);
        if ((int)$lockStmt->fetchColumn() !== 1) {
            Response::error('Permintaan pembayaran sedang diproses. Mohon tunggu sebentar.', 'PAYMENT_LOCK_BUSY', 429);
        }

        try {
            $b = Response::jsonBody();
            $idempotencyKey = trim((string)(AuthMiddleware::getHeader('X-Idempotency-Key') ?: ($b['idempotency_key'] ?? '')));
            $amount = (int)($b['amount'] ?? 0);
            $description = trim((string)($b['description'] ?? ''));
            $reqMethod = strtolower(trim((string)($b['method'] ?? $b['payment_method'] ?? '')));
            $reqChannel = strtoupper(trim((string)($b['channel'] ?? $b['payment_channel'] ?? '')));
            $linkedRef = trim((string)($b['linked_transaction_ref'] ?? ''));

            if ($idempotencyKey !== '') {
                $idemRef = 'MPY' . strtoupper(substr(hash('sha256', $user['id'] . '|' . $idempotencyKey), 0, 18));
                $exInv = self::fetchBillRow($pdo, $idemRef, (int)$user['id']);
                if ($exInv) {
                    Response::ok([
                        'invoice' => $exInv,
                        'topup_code' => $exInv['topup_code'] ?? '',
                        'payment_url' => $exInv['payment_url'] ?? '',
                        'gateway_fee' => (int)($exInv['gateway_fee'] ?? 0),
                        'total' => (int)($exInv['total'] ?? 0),
                        'idempotent' => true,
                    ], 'Tagihan pembayaran yang sama dikembalikan.');
                }
            }

            // Guard: disallow creating another pending payment while an active pending invoice/topup exists
            PaymentController::assertNoPendingPayment($pdo, (int)$user['id']);

            if ($amount < $cfg['min_amount'] || $amount > $cfg['max_amount']) {
                Response::error(
                    'Nominal top up pembayaran otomatis harus antara Rp ' . number_format($cfg['min_amount'], 0, ',', '.') .
                    ' sampai Rp ' . number_format($cfg['max_amount'], 0, ',', '.'),
                    'INVALID_TOPUP_AMOUNT',
                    422
                );
            }

            // Enforce admin-configured method & channel scope
            $allowedMethods = $cfg['allowed_methods'];
            if (!in_array('all', $allowedMethods, true)) {
                if ($reqMethod === '') {
                    $reqMethod = $allowedMethods[0];
                } elseif (!in_array($reqMethod, $allowedMethods, true)) {
                    Response::error('Metode pembayaran tersebut tidak diaktifkan oleh admin.', 'METHOD_NOT_ALLOWED', 422);
                }
            }
            if (!empty($cfg['allowed_channels'])) {
                if ($reqChannel !== '' && !in_array($reqChannel, $cfg['allowed_channels'], true)) {
                    Response::error('Channel pembayaran tersebut tidak tersedia.', 'CHANNEL_NOT_ALLOWED', 422);
                }
            }

            $clientRef = isset($idemRef) ? $idemRef : Security::generateRefId('MPY');
            $topupCode = Security::generateRefId('TOP');
            $expiryMin = max(5, (int)$cfg['expiry_minutes']);
            $finalDesc = $description !== ''
                ? mb_substr($description, 0, 180)
                : ('Top Up Saldo ' . ($app['app_name'] ?? 'Skyzz Pedia') . ' #' . $clientRef);

            $returnUrl = $cfg['return_url'] . '?client_ref=' . rawurlencode($clientRef);
            $payload = [
                'client_ref' => $clientRef,
                'amount' => $amount,
                'description' => $finalDesc,
                'expires_in' => $expiryMin * 60,
                'return_url' => $returnUrl,
                'callback_url' => $cfg['callback_url'],
                'customer_ref' => 'USR-' . $user['id'],
                'customer_email' => (string)$user['email'],
                'customer_phone' => trim((string)($user['phone'] ?? '')) ?: '08000000000',
            ];
            if ($reqMethod !== '' && $reqMethod !== 'all') {
                $payload['method'] = $reqMethod;
            }
            if ($reqChannel !== '') {
                $payload['channel'] = $reqChannel;
            }

            $res = MotazrPayService::createBill($cfg, $payload, $idempotencyKey ?: $clientRef);
            if (!$res['ok']) {
                Security::logError($pdo, 'motazr_pay_create', (string)($res['message'] ?? 'Gateway error'), [
                    'user_id' => (int)$user['id'],
                    'client_ref' => $clientRef,
                    'http_code' => $res['http_code'] ?? 0,
                ]);
                Response::error($res['message'] ?: 'Gagal membuat tagihan pembayaran otomatis.', 'MOTAZR_PAY_CREATE_FAILED', 502);
            }

            $p = $res['payment'];
            $uuid = $p['uuid'] !== '' ? $p['uuid'] : $clientRef;
            $fee = max(0, (int)($p['gateway_fee'] ?? 0));
            $uniqueCode = max(0, (int)($p['unique_code'] ?? 0));
            $totalPay = (int)($p['total'] ?? 0);
            if ($totalPay <= 0) {
                $totalPay = $amount + $fee + $uniqueCode;
            }
            $payUrl = MotazrPayService::resolvePaymentUrl((string)($p['url'] ?? ''), $uuid);
            $expiresAtSql = self::parseIsoToMysqlDatetime((string)($p['expired_at'] ?? ''))
                ?: date('Y-m-d H:i:s', time() + ($expiryMin * 60));

            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    'INSERT INTO topups (topup_code, user_id, payment_method_code, processing_mode, amount, admin_fee, unique_code, total_pay, linked_transaction_ref, payment_reference, status, expires_at)
                     VALUES (:tc, :uid, "motazr_pay", "auto", :amt, :fee, :uc, :tot, :lref, :pref, "pending", :exp)'
                )->execute([
                    ':tc' => $topupCode,
                    ':uid' => $user['id'],
                    ':amt' => $amount,
                    ':fee' => $fee,
                    ':uc' => $uniqueCode,
                    ':tot' => $totalPay,
                    ':lref' => $linkedRef !== '' ? $linkedRef : null,
                    ':pref' => mb_substr($uuid, 0, 100),
                    ':exp' => $expiresAtSql,
                ]);
                $topupId = (int)$pdo->lastInsertId();

                $pdo->prepare(
                    'INSERT INTO payment_invoices
                        (uuid, client_ref, topup_id, user_id, gateway, payment_method, payment_channel, amount, unique_code, total, gateway_fee, duplicate_flag, payment_url, description, status, expires_at, raw_response)
                     VALUES
                        (:uuid, :cref, :tid, :uid, "motazr_pay", :pm, :pc, :amt, :uc, :tot, :fee, 0, :url, :dsc, "pending", :exp, :raw)'
                )->execute([
                    ':uuid' => mb_substr($uuid, 0, 100),
                    ':cref' => $clientRef,
                    ':tid' => $topupId,
                    ':uid' => $user['id'],
                    ':pm' => ($p['payment_method'] ?: $reqMethod) ?: null,
                    ':pc' => ($p['payment_channel'] ?: $reqChannel) ?: null,
                    ':amt' => $amount,
                    ':uc' => $uniqueCode,
                    ':tot' => $totalPay,
                    ':fee' => $fee,
                    ':url' => $payUrl,
                    ':dsc' => $finalDesc,
                    ':exp' => $expiresAtSql,
                    ':raw' => mb_substr((string)$res['raw'], 0, 12000),
                ]);

                $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, NULL, "pending", :n, :a)')
                    ->execute([
                        ':tid' => $topupId,
                        ':n' => 'Tagihan pembayaran dibuat (' . $uuid . ') • Total Rp ' . number_format($totalPay, 0, ',', '.'),
                        ':a' => 'user:' . $user['id'],
                    ]);
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            $created = self::fetchBillRow($pdo, $uuid, (int)$user['id']);
            if (class_exists('NotificationDispatcher')) {
                NotificationDispatcher::dispatch($pdo, 'topup_created', [
                    'title' => 'Tagihan Pembayaran Dibuat',
                    'body' => 'Selesaikan pembayaran Rp ' . number_format($totalPay, 0, ',', '.') . ' (' . $topupCode . ').',
                    'target_type' => 'user',
                    'target_id' => (int)$user['id'],
                    'target_page_id' => 'topup',
                    'channel_id' => 'transactions',
                ]);
            }
            Response::ok([
                'invoice' => $created,
                'topup_code' => $topupCode,
                'payment_url' => $payUrl,
                'gateway_fee' => $fee,
                'total' => $totalPay,
            ], 'Tagihan pembayaran berhasil dibuat. Selesaikan pembayaran di halaman aplikasi.', 201);
        } finally {
            try {
                $pdo->prepare('SELECT RELEASE_LOCK(:lk)')->execute([':lk' => $lockName]);
            } catch (Throwable) {
            }
        }
    }

    /** GET /api/v1/payments/motazr-pay/{uuid} or /status */
    public static function getBillStatus(PDO $pdo, string $uuid, bool $forcePoll = true): never
    {
        MotazrPayService::ensureSchema($pdo);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'wallet', (int)$user['session_id']);
        PaymentController::expireStalePendingForUser($pdo, (int)$user['id']);

        $inv = self::fetchBillRow($pdo, $uuid, (int)$user['id']);
        if (!$inv) {
            Response::error('Tagihan pembayaran tidak ditemukan.', 'PAYMENT_INVOICE_NOT_FOUND', 404);
        }

        $syncErr = null;
        if ($forcePoll && ($inv['status'] ?? '') === 'pending') {
            $cfg = MotazrPayService::getConfig($pdo);
            if ($cfg['api_key'] !== '') {
                $res = MotazrPayService::getBillStatus($cfg, (string)$inv['uuid']);
                if ($res['ok'] && !empty($res['payment'])) {
                    PaymentController::reconcileMotazrInvoice($pdo, (string)$inv['uuid'], (string)$inv['client_ref'], $res['payment'], (string)$res['raw'], 'motazr_pay_poll');
                    $inv = self::fetchBillRow($pdo, $uuid, (int)$user['id']) ?: $inv;
                } else {
                    $syncErr = (string)($res['message'] ?? 'Status pembayaran belum dapat diperiksa.');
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
            'gateway_sync_error' => $syncErr,
        ]);
    }

    /** POST /api/v1/payments/motazr-pay/{uuid}/cancel */
    public static function cancelBill(PDO $pdo, string $uuid): never
    {
        MotazrPayService::ensureSchema($pdo);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'topup', (int)$user['session_id']);

        $invPre = self::fetchBillRow($pdo, $uuid, (int)$user['id']);
        if (!$invPre) {
            Response::error('Tagihan pembayaran tidak ditemukan.', 'PAYMENT_INVOICE_NOT_FOUND', 404);
        }
        if (($invPre['status'] ?? '') === 'cancelled') {
            Response::ok(['invoice' => $invPre, 'already_cancelled' => true], 'Tagihan sudah dibatalkan sebelumnya.');
        }
        if (($invPre['status'] ?? '') !== 'pending') {
            Response::error('Hanya tagihan berstatus pending yang dapat dibatalkan.', 'INVALID_PAYMENT_STATE', 409);
        }

        $cfg = MotazrPayService::getConfig($pdo);
        if ($cfg['api_key'] !== '' && !empty($invPre['uuid'])) {
            $statusRes = MotazrPayService::getBillStatus($cfg, (string)$invPre['uuid']);
            if ($statusRes['ok'] && !empty($statusRes['payment']) && ($statusRes['payment']['status'] ?? '') === 'paid') {
                PaymentController::reconcileMotazrInvoice($pdo, (string)$invPre['uuid'], (string)$invPre['client_ref'], $statusRes['payment'], (string)$statusRes['raw'], 'motazr_pay_cancel_precheck_paid');
                $paidInv = self::fetchBillRow($pdo, $uuid, (int)$user['id']);
                Response::error('Tagihan sudah terbayar lunas dan saldo telah ditambahkan.', 'PAYMENT_ALREADY_PAID', 409, ['invoice' => $paidInv]);
            }
            $cancelRes = MotazrPayService::cancelBill($cfg, (string)$invPre['uuid']);
            if (!$cancelRes['ok'] && empty($cancelRes['not_supported_remotely'])) {
                Response::error($cancelRes['message'] ?: 'Gagal membatalkan tagihan pembayaran.', 'MOTAZR_PAY_CANCEL_FAILED', 502);
            }
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM payment_invoices WHERE (uuid = :u1 OR client_ref = :u2) AND user_id = :uid AND gateway = "motazr_pay" FOR UPDATE');
            $stmt->execute([':u1' => $uuid, ':u2' => $uuid, ':uid' => $user['id']]);
            $inv = $stmt->fetch();
            if (!$inv || ($inv['status'] ?? '') !== 'pending') {
                $pdo->rollBack();
                Response::error('Tagihan sudah tidak berstatus pending.', 'INVALID_PAYMENT_STATE', 409);
            }
            $pdo->prepare('UPDATE payment_invoices SET status = "cancelled", cancelled_at = NOW() WHERE id = :id')
                ->execute([':id' => $inv['id']]);
            if (!empty($inv['topup_id'])) {
                $pdo->prepare('UPDATE topups SET status = "rejected", admin_note = "Dibatalkan oleh pengguna" WHERE id = :tid AND status IN ("pending","waiting_confirmation","processing")')
                    ->execute([':tid' => $inv['topup_id']]);
                $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, "pending", "rejected", "Tagihan pembayaran dibatalkan pengguna", :a)')
                    ->execute([':tid' => $inv['topup_id'], ':a' => 'user:' . $user['id']]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $updated = self::fetchBillRow($pdo, $uuid, (int)$user['id']);
        Response::ok(['invoice' => $updated], 'Tagihan pembayaran dibatalkan.');
    }

    /** POST /api/v1/qris/inquiry */
    public static function qrisInquiry(PDO $pdo): never
    {
        MotazrPayService::ensureSchema($pdo);
        Security::enforceRateLimit($pdo, 'qris_inquiry', 30, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'qris', (int)$user['session_id']);

        $cfg = MotazrPayService::getConfig($pdo);
        if (!$cfg['qris_enabled'] || $cfg['disbursement_api_key'] === '') {
            Response::error('Fitur Bayar QRIS Saldo sedang nonaktif atau API Key Disbursement belum dikonfigurasi.', 'QRIS_DISBURSEMENT_DISABLED', 503);
        }

        $b = Response::jsonBody();
        // Preserve EMV QRIS payload verbatim (only trim outer line breaks)
        $qrString = trim((string)($b['qr_string'] ?? ''), "\r\n");
        $amountOpt = isset($b['amount']) && (int)$b['amount'] > 0 ? (int)$b['amount'] : null;

        if (!self::isLikelyValidEmvQris($qrString)) {
            Response::error('Format kode QRIS tidak valid. Pastikan Anda memindai QRIS standar Indonesia (EMVCo).', 'INVALID_QRIS_FORMAT', 422);
        }

        $res = MotazrPayService::qrisInquiry($cfg, $qrString, $amountOpt);
        if (!$res['ok']) {
            Security::logError($pdo, 'qris_inquiry', (string)($res['message'] ?? 'Inquiry gagal'), [
                'user_id' => (int)$user['id'],
                'http_code' => $res['http_code'] ?? 0,
            ]);
            Response::error($res['message'] ?: 'Gagal memeriksa data merchant QRIS.', 'QRIS_INQUIRY_FAILED', 502);
        }

        $inq = $res['inquiry'];
        if (empty($inq['valid'])) {
            Response::error('QRIS tidak valid atau merchant tidak didukung.', 'QRIS_INVALID_MERCHANT', 422);
        }

        $effectiveMin = max((int)$cfg['qris_min_amount'], (int)($inq['min_amount'] ?? 1000));
        $effectiveMax = min((int)$cfg['qris_max_amount'], (int)($inq['max_amount'] ?: $cfg['qris_max_amount']));

        Response::ok([
            'qr_string' => $qrString,
            'merchant_name' => $inq['merchant_name'],
            'merchant_nmid' => $inq['merchant_nmid'],
            'merchant_city' => $inq['merchant_city'],
            'qris_type' => $inq['qris_type'],
            'is_amount_editable' => $inq['is_amount_editable'],
            'amount' => $inq['amount'],
            'fee' => $inq['fee'],
            'total' => $inq['total'],
            'min_amount' => $effectiveMin,
            'max_amount' => $effectiveMax,
            'user_balance' => (int)$user['balance'],
            'has_trx_pin' => (bool)$user['has_trx_pin'],
        ], 'Merchant QRIS ditemukan');
    }

    /** POST /api/v1/qris/pay */
    public static function qrisPay(PDO $pdo): never
    {
        MotazrPayService::ensureSchema($pdo);
        Security::enforceRateLimit($pdo, 'qris_pay', 15, true);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'qris_pay', (int)$user['session_id']);

        $cfg = MotazrPayService::getConfig($pdo);
        if (!$cfg['qris_enabled'] || $cfg['disbursement_api_key'] === '') {
            Response::error('Pembayaran QRIS dari saldo sedang tidak tersedia.', 'QRIS_DISBURSEMENT_DISABLED', 503);
        }

        $b = Response::jsonBody();
        $qrString = trim((string)($b['qr_string'] ?? ''), "\r\n");
        $amount = (int)($b['amount'] ?? 0);
        $trxPin = trim((string)($b['trx_pin'] ?? ($b['pin'] ?? '')));
        $idempotencyKey = trim((string)(AuthMiddleware::getHeader('X-Idempotency-Key') ?: ($b['idempotency_key'] ?? '')));

        if (!self::isLikelyValidEmvQris($qrString)) {
            Response::error('Format kode QRIS tidak valid.', 'INVALID_QRIS_FORMAT', 422);
        }

        // Verify Transaction PIN if configured
        if ((bool)$user['has_trx_pin'] && ($app['settings']['pin_trx_enabled'] ?? '1') === '1') {
            $pinStmt = $pdo->prepare('SELECT trx_pin_hash FROM users WHERE id = :id LIMIT 1');
            $pinStmt->execute([':id' => $user['id']]);
            if ($trxPin === '' || !Security::verifyPassword($trxPin, (string)$pinStmt->fetchColumn())) {
                Response::error('PIN Transaksi salah atau belum diisi.', 'INVALID_TRX_PIN', 403);
            }
        }

        $lockName = 'qris_pay_' . (int)$user['id'];
        $lockStmt = $pdo->prepare('SELECT GET_LOCK(:lk, 6)');
        $lockStmt->execute([':lk' => $lockName]);
        if ((int)$lockStmt->fetchColumn() !== 1) {
            Response::error('Pembayaran QRIS Anda sebelumnya sedang diproses. Mohon tunggu sebentar.', 'QRIS_LOCK_BUSY', 429);
        }

        try {
            // Check exact idempotency key first (keeps client_ref invariant)
            if ($idempotencyKey !== '') {
                $idemRef = 'QRS' . strtoupper(substr(hash('sha256', $user['id'] . '|' . $idempotencyKey), 0, 18));
                $ex = self::fetchDisbursement($pdo, $idemRef, (int)$user['id']);
                if ($ex) {
                    Response::ok(['transfer' => $ex, 'idempotent' => true], 'Status pembayaran QRIS sebelumnya dikembalikan.');
                }
            }

            // Guard: disallow starting a new attempt while this user has a processing QRIS transfer for the same QR
            $qrHash = hash('sha256', $qrString);
            $procStmt = $pdo->prepare(
                'SELECT * FROM qris_disbursements
                 WHERE user_id = :uid AND status = "processing"
                 ORDER BY id DESC LIMIT 1'
            );
            $procStmt->execute([':uid' => $user['id']]);
            if ($activeProc = $procStmt->fetch()) {
                Response::error(
                    'Pembayaran QRIS Anda (' . $activeProc['client_ref'] . ') masih berstatus PROSES. Periksa statusnya terlebih dahulu dan jangan membuat pembayaran ganda.',
                    'QRIS_TRANSFER_IN_PROGRESS',
                    409,
                    ['transfer' => $activeProc]
                );
            }

            // Re-run server-side Inquiry to validate dynamic QR amount & fetch authoritative fee
            $inqRes = MotazrPayService::qrisInquiry($cfg, $qrString, $amount > 0 ? $amount : null);
            if (!$inqRes['ok']) {
                Response::error($inqRes['message'] ?: 'Gagal memverifikasi merchant QRIS sebelum bayar.', 'QRIS_INQUIRY_FAILED', 502);
            }
            $inq = $inqRes['inquiry'];
            $finalAmount = ($inq['qris_type'] === 'dynamic' && (int)$inq['amount'] > 0)
                ? (int)$inq['amount']
                : $amount;

            if ($finalAmount < $cfg['qris_min_amount'] || $finalAmount > $cfg['qris_max_amount']) {
                Response::error(
                    'Nominal bayar QRIS harus antara Rp ' . number_format($cfg['qris_min_amount'], 0, ',', '.') .
                    ' sampai Rp ' . number_format($cfg['qris_max_amount'], 0, ',', '.'),
                    'INVALID_QRIS_AMOUNT',
                    422
                );
            }

            // Enforce per-user daily limit
            $dailyStmt = $pdo->prepare(
                'SELECT COALESCE(SUM(amount), 0)
                 FROM qris_disbursements
                 WHERE user_id = :uid AND status IN ("processing", "success") AND DATE(created_at) = CURDATE()'
            );
            $dailyStmt->execute([':uid' => $user['id']]);
            $spentToday = (int)$dailyStmt->fetchColumn();
            if (($spentToday + $finalAmount) > (int)$cfg['qris_daily_limit']) {
                Response::error(
                    'Batas harian Bayar QRIS Rp ' . number_format($cfg['qris_daily_limit'], 0, ',', '.') . ' terlampaui.',
                    'QRIS_DAILY_LIMIT_EXCEEDED',
                    422
                );
            }

            $fee = max(0, (int)($inq['fee'] ?? 0));
            $holdAmount = $finalAmount + $fee;
            $clientRef = isset($idemRef) ? $idemRef : Security::generateRefId('QRS');

            // Step 1: Atomically hold wallet balance & create qris_disbursements row BEFORE network call
            $pdo->beginTransaction();
            $walletLedgerId = null;
            try {
                $wRes = WalletService::mutate(
                    $pdo,
                    (int)$user['id'],
                    -$holdAmount,
                    'qris_disbursement',
                    'QRIS-HOLD-' . $clientRef,
                    'Bayar QRIS ' . $inq['merchant_name'] . ' (' . $clientRef . ')',
                    $clientRef,
                    'user:' . $user['id']
                );
                $walletLedgerId = (int)($wRes['ledger_id'] ?? 0);

                $pdo->prepare(
                    'INSERT INTO qris_disbursements
                        (client_ref, user_id, qr_string, qr_string_hash, merchant_name, merchant_nmid, merchant_city, qris_type, amount, fee, total_deducted, status, wallet_ledger_id, raw_inquiry)
                     VALUES
                        (:cref, :uid, :qrs, :qrh, :mn, :nmid, :mcity, :qt, :amt, :fee, :tot, "processing", :wlid, :rinq)'
                )->execute([
                    ':cref' => $clientRef,
                    ':uid' => $user['id'],
                    ':qrs' => $qrString,
                    ':qrh' => $qrHash,
                    ':mn' => mb_substr((string)$inq['merchant_name'], 0, 160),
                    ':nmid' => mb_substr((string)$inq['merchant_nmid'], 0, 80),
                    ':mcity' => mb_substr((string)$inq['merchant_city'], 0, 100),
                    ':qt' => $inq['qris_type'],
                    ':amt' => $finalAmount,
                    ':fee' => $fee,
                    ':tot' => $holdAmount,
                    ':wlid' => $walletLedgerId ?: null,
                    ':rinq' => mb_substr((string)$inqRes['raw'], 0, 12000),
                ]);
                $pdo->commit();
            } catch (RuntimeException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e->getMessage() === 'SALDO_TIDAK_CUKUP') {
                    Response::error(
                        'Saldo Anda tidak mencukupi untuk membayar Rp ' . number_format($holdAmount, 0, ',', '.'),
                        'INSUFFICIENT_BALANCE',
                        402
                    );
                }
                throw $e;
            }

            // Step 2: Call MotaZR Pay Disbursement API (outside DB lock)
            $payRes = MotazrPayService::qrisPay($cfg, $clientRef, $qrString, $finalAmount);

            // Step 3: Reconcile HTTP result atomically with row lock (guarding against earlier webhook arrival!)
            if (!empty($payRes['ok']) && !empty($payRes['transfer'])) {
                self::reconcileDisbursement($pdo, $clientRef, $payRes['transfer'], (string)$payRes['raw'], 'qris_pay_sync');
            } elseif (empty($payRes['is_ambiguous'])) {
                // Synchronous business/4xx rejection -> definitely failed -> refund hold immediately
                self::reconcileDisbursement($pdo, $clientRef, [
                    'status' => 'failed',
                    'client_ref' => $clientRef,
                    'uuid' => '',
                    'amount' => $finalAmount,
                    'fee' => $fee,
                    'total' => $holdAmount,
                    'failure_reason' => (string)($payRes['message'] ?? 'Pembayaran QRIS ditolak gateway.'),
                ], (string)($payRes['raw'] ?? ''), 'qris_pay_rejected');
            }
            // If is_ambiguous (5xx / timeout), keep status = 'processing' with immutable client_ref so status polling/webhook resolves it safely.

            $row = self::fetchDisbursement($pdo, $clientRef, (int)$user['id']);
            $status = (string)($row['status'] ?? 'processing');
            $msg = match ($status) {
                'success' => 'Pembayaran QRIS ke ' . ($row['merchant_name'] ?: 'Merchant') . ' berhasil.',
                'failed' => 'Pembayaran QRIS gagal: ' . ($row['failure_reason'] ?: 'Saldo telah dikembalikan ke dompet Anda.'),
                default => 'Pembayaran QRIS sedang diproses. Cek status berkala tanpa mengulang transaksi.',
            };
            Response::ok(['transfer' => $row], $msg, 200);
        } finally {
            try {
                $pdo->prepare('SELECT RELEASE_LOCK(:lk)')->execute([':lk' => $lockName]);
            } catch (Throwable) {
            }
        }
    }

    /** GET /api/v1/qris/transfers */
    public static function listTransfers(PDO $pdo): never
    {
        MotazrPayService::ensureSchema($pdo);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'qris', (int)$user['session_id']);

        $status = strtolower(trim((string)($_GET['status'] ?? 'all')));
        $sql = 'SELECT * FROM qris_disbursements WHERE user_id = :uid';
        $params = [':uid' => $user['id']];
        if (in_array($status, ['processing', 'success', 'failed'], true)) {
            $sql .= ' AND status = :st';
            $params[':st'] = $status;
        }
        $sql .= ' ORDER BY id DESC LIMIT 60';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        Response::ok(['transfers' => $stmt->fetchAll()]);
    }

    /** GET /api/v1/qris/transfers/{ref} */
    public static function getTransferDetail(PDO $pdo, string $ref): never
    {
        MotazrPayService::ensureSchema($pdo);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'qris', (int)$user['session_id']);

        $row = self::fetchDisbursement($pdo, $ref, (int)$user['id']);
        if (!$row) {
            Response::error('Transaksi bayar QRIS tidak ditemukan.', 'QRIS_TRANSFER_NOT_FOUND', 404);
        }

        $syncErr = null;
        if (($row['status'] ?? '') === 'processing' && !empty($row['uuid'])) {
            $cfg = MotazrPayService::getConfig($pdo);
            if ($cfg['disbursement_api_key'] !== '') {
                $remote = MotazrPayService::getTransferStatus($cfg, (string)$row['uuid']);
                if ($remote['ok'] && !empty($remote['transfer'])) {
                    self::reconcileDisbursement($pdo, (string)$row['client_ref'], $remote['transfer'], (string)$remote['raw'], 'qris_status_poll');
                    $row = self::fetchDisbursement($pdo, $ref, (int)$user['id']) ?: $row;
                } else {
                    $syncErr = (string)($remote['message'] ?? 'Status transfer belum diperbarui.');
                }
            }
        }

        Response::ok(['transfer' => $row, 'gateway_sync_error' => $syncErr]);
    }

    /** GET /api/v1/qris/transfers/{ref}/receipt */
    public static function transferReceipt(PDO $pdo, string $ref): never
    {
        MotazrPayService::ensureSchema($pdo);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        $row = self::fetchDisbursement($pdo, $ref, (int)$user['id']);
        if (!$row) {
            Response::error('Transaksi bayar QRIS tidak ditemukan.', 'QRIS_TRANSFER_NOT_FOUND', 404);
        }
        $st = $app['settings'] ?? [];
        Response::ok([
            'receipt_id' => $row['client_ref'],
            'type' => 'qris_disbursement',
            'title' => 'Struk Pembayaran QRIS',
            'store_name' => $app['store_name'] ?? 'Skyzz Pedia',
            'header' => $st['receipt_header'] ?? 'SKYZZ PEDIA — STRUK RESMI',
            'footer' => $st['receipt_footer'] ?? 'Terima kasih telah bertransaksi.',
            'support_text' => $st['receipt_support_text'] ?? '',
            'paper_size' => $st['receipt_paper_size'] ?? '58mm',
            'show_qr' => ($st['receipt_show_qr'] ?? '1') === '1',
            'qr_payload' => rtrim((string)$app['website_url'], '/') . '/open/qris/' . $row['client_ref'],
            'status' => strtoupper((string)$row['status']),
            'amount_formatted' => 'Rp ' . number_format((float)$row['total_deducted'], 0, ',', '.'),
            'base_amount' => (int)$row['total_deducted'],
            'created_at' => (string)$row['created_at'],
            'rows' => [
                ['label' => 'Referensi', 'value' => (string)$row['client_ref']],
                ['label' => 'Merchant', 'value' => (string)($row['merchant_name'] ?: 'Merchant QRIS')],
                ['label' => 'NMID', 'value' => (string)($row['merchant_nmid'] ?: '-')],
                ['label' => 'Kota', 'value' => (string)($row['merchant_city'] ?: '-')],
                ['label' => 'Nominal Bayar', 'value' => 'Rp ' . number_format((float)$row['amount'], 0, ',', '.')],
                ['label' => 'Biaya Admin', 'value' => 'Rp ' . number_format((float)$row['fee'], 0, ',', '.')],
                ['label' => 'Total Potong Saldo', 'value' => 'Rp ' . number_format((float)$row['total_deducted'], 0, ',', '.')],
                ['label' => 'RRN / Ref Bank', 'value' => (string)($row['rrn'] ?: ($row['reference_number'] ?: '-'))],
            ],
        ]);
    }

    /** POST /api/v1/callbacks/motazr-pay — Webhook for Tagihan */
    public static function handleBillWebhook(PDO $pdo): never
    {
        MotazrPayService::ensureSchema($pdo);
        $rawBody = file_get_contents('php://input') ?: '';
        $hdrEvent = trim(AuthMiddleware::getHeader('X-Motazr-Event'));
        $delivery = trim(AuthMiddleware::getHeader('X-Motazr-Delivery'));
        $signature = AuthMiddleware::getHeader('X-Motazr-Signature');
        $timestamp = AuthMiddleware::getHeader('X-Motazr-Timestamp');

        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            $decoded = [];
        }
        $norm = MotazrPayService::normalizeBillData($decoded);
        $bodyEvent = trim((string)($decoded['event'] ?? ''));
        $event = $bodyEvent !== '' ? $bodyEvent : $hdrEvent;

        $cfg = MotazrPayService::getConfig($pdo);
        $directCfg = MotazrService::getConfig($pdo);
        if (class_exists('IpAccessControl')) {
            IpAccessControl::assertMotazrWebhookIpAllowed($pdo, $cfg, $event, $delivery, 'motazr_pay');
        }

        $sigCheck = MotazrPayService::verifyWebhookSignature(
            $rawBody,
            $signature,
            [$cfg['webhook_secret'], $directCfg['webhook_secret'], $cfg['api_key']],
            $timestamp
        );
        $logId = self::insertWebhookLog($pdo, 'motazr_pay', $event, $delivery, $norm['uuid'], $norm['client_ref'], $sigCheck, $decoded);

        if (!$sigCheck['valid']) {
            Security::logSecurityEvent($pdo, null, 'webhook', 'motazr_pay_invalid_sig', 'block', ['event' => $event, 'reason' => $sigCheck['reason']]);
            Response::error('Signature webhook pembayaran tidak valid.', 'INVALID_WEBHOOK_SIGNATURE', 401);
        }

        if ($delivery !== '' && self::isDuplicateDelivery($pdo, 'motazr_pay', $delivery, $logId)) {
            self::updateWebhookLog($pdo, $logId, 'duplicate_delivery', null);
            Response::ok(['duplicate_delivery' => true], 'Webhook delivery sudah diproses.');
        }

        if (strtolower($event) === 'test') {
            self::updateWebhookLog($pdo, $logId, 'processed_test', null);
            Response::ok(['event' => 'test'], 'Webhook test berhasil diverifikasi.');
        }

        if ($hdrEvent !== '' && $bodyEvent !== '' && strtolower($hdrEvent) !== strtolower($bodyEvent)) {
            self::updateWebhookLog($pdo, $logId, 'event_mismatch', 'Header event tidak sesuai payload bertanda tangan');
            Response::error('Event header webhook tidak sesuai payload bertanda tangan.', 'WEBHOOK_EVENT_MISMATCH', 409);
        }

        $evLower = strtolower($bodyEvent);
        if (($norm['status'] ?? 'pending') === 'pending') {
            if (in_array($evLower, ['payment.paid', 'bill.paid'], true)) {
                $norm['status'] = 'paid';
            } elseif (in_array($evLower, ['payment.expired', 'bill.expired'], true)) {
                $norm['status'] = 'expired';
            } elseif (in_array($evLower, ['payment.cancelled', 'bill.cancelled'], true)) {
                $norm['status'] = 'cancelled';
            }
        }

        $safePayload = json_encode(MotazrService::sanitizeForLog($decoded), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $outcome = PaymentController::reconcileMotazrInvoice($pdo, $norm['uuid'], $norm['client_ref'], $norm, (string)$safePayload, 'webhook:' . ($event ?: 'motazr_pay'));
        self::updateWebhookLog($pdo, $logId, $outcome['status'], $outcome['error']);

        if (!$outcome['ok']) {
            Response::error($outcome['error'] ?: 'Gagal memproses webhook pembayaran.', 'WEBHOOK_PROCESS_FAILED', $outcome['http_code']);
        }
        Response::ok(['status' => $outcome['status'], 'uuid' => $norm['uuid']], 'Webhook pembayaran diproses.');
    }

    /** POST /api/v1/callbacks/motazr-pay-transfer — Webhook for Disbursement (transfer.success / transfer.failed) */
    public static function handleTransferWebhook(PDO $pdo): never
    {
        MotazrPayService::ensureSchema($pdo);
        $rawBody = file_get_contents('php://input') ?: '';
        $hdrEvent = trim(AuthMiddleware::getHeader('X-Motazr-Event'));
        $delivery = trim(AuthMiddleware::getHeader('X-Motazr-Delivery'));
        $signature = AuthMiddleware::getHeader('X-Motazr-Signature');
        $timestamp = AuthMiddleware::getHeader('X-Motazr-Timestamp');

        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            $decoded = [];
        }
        $norm = MotazrPayService::normalizeTransferData($decoded);
        $bodyEvent = trim((string)($decoded['event'] ?? ''));
        $event = $bodyEvent !== '' ? $bodyEvent : $hdrEvent;

        $cfg = MotazrPayService::getConfig($pdo);
        $directCfg = MotazrService::getConfig($pdo);
        if (class_exists('IpAccessControl')) {
            IpAccessControl::assertMotazrWebhookIpAllowed($pdo, $cfg, $event, $delivery, 'motazr_pay_transfer');
        }

        $sigCheck = MotazrPayService::verifyWebhookSignature(
            $rawBody,
            $signature,
            [$cfg['webhook_secret'], $directCfg['webhook_secret'], $cfg['disbursement_api_key']],
            $timestamp
        );
        $logId = self::insertWebhookLog($pdo, 'motazr_pay_transfer', $event, $delivery, $norm['uuid'], $norm['client_ref'], $sigCheck, $decoded);

        if (!$sigCheck['valid']) {
            Security::logSecurityEvent($pdo, null, 'webhook', 'motazr_transfer_invalid_sig', 'block', ['event' => $event, 'reason' => $sigCheck['reason']]);
            Response::error('Signature webhook transfer QRIS tidak valid.', 'INVALID_WEBHOOK_SIGNATURE', 401);
        }

        if ($delivery !== '' && self::isDuplicateDelivery($pdo, 'motazr_pay_transfer', $delivery, $logId)) {
            self::updateWebhookLog($pdo, $logId, 'duplicate_delivery', null);
            Response::ok(['duplicate_delivery' => true], 'Webhook delivery sudah diproses.');
        }

        if (strtolower($event) === 'test') {
            self::updateWebhookLog($pdo, $logId, 'processed_test', null);
            Response::ok(['event' => 'test'], 'Webhook test disbursement diterima.');
        }

        if ($hdrEvent !== '' && $bodyEvent !== '' && strtolower($hdrEvent) !== strtolower($bodyEvent)) {
            self::updateWebhookLog($pdo, $logId, 'event_mismatch', 'Header event tidak sesuai payload bertanda tangan');
            Response::error('Event header webhook tidak sesuai payload bertanda tangan.', 'WEBHOOK_EVENT_MISMATCH', 409);
        }

        $evLower = strtolower($bodyEvent);
        if (($norm['status'] ?? 'processing') === 'processing') {
            if ($evLower === 'transfer.success') {
                $norm['status'] = 'success';
            } elseif ($evLower === 'transfer.failed') {
                $norm['status'] = 'failed';
            }
        }

        if ($norm['client_ref'] === '' && $norm['uuid'] === '') {
            self::updateWebhookLog($pdo, $logId, 'ignored_missing_ref', 'client_ref dan uuid kosong');
            Response::error('Payload webhook tidak menyertakan client_ref atau uuid.', 'MISSING_TRANSFER_REF', 400);
        }

        $safePayload = json_encode(MotazrService::sanitizeForLog($decoded), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $outcome = self::reconcileDisbursement($pdo, $norm['client_ref'], $norm, (string)$safePayload, 'webhook:' . ($event ?: 'motazr_pay_transfer'));
        self::updateWebhookLog($pdo, $logId, $outcome['status'], $outcome['error']);

        if (!$outcome['ok']) {
            Response::error($outcome['error'] ?: 'Gagal memproses webhook transfer.', 'WEBHOOK_PROCESS_FAILED', $outcome['http_code']);
        }
        Response::ok(['status' => $outcome['status'], 'client_ref' => $norm['client_ref']], 'Webhook transfer QRIS diproses.');
    }

    /** POST /api/v1/admin/motazr-pay/test */
    public static function adminTestInvoice(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['finance', 'admin'], true);
        MotazrPayService::ensureSchema($pdo);
        $cfg = MotazrPayService::getConfig($pdo);
        $res = MotazrPayService::testInvoiceConnection($cfg);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'motazr_pay_test', ($res['ok'] ? 'OK: ' : 'FAIL: ') . $res['message']);
        if (!$res['ok']) {
            Response::error($res['message'], 'MOTAZR_PAY_TEST_FAILED', 422, ['http_code' => $res['http_code']]);
        }
        Response::ok(['http_code' => $res['http_code'], 'callback_url' => $cfg['callback_url']], $res['message']);
    }

    /** POST /api/v1/admin/motazr-pay/test-disbursement */
    public static function adminTestDisbursement(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['finance', 'admin'], true);
        MotazrPayService::ensureSchema($pdo);
        $cfg = MotazrPayService::getConfig($pdo);
        $res = MotazrPayService::testDisbursementConnection($cfg);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'motazr_pay_disb_test', ($res['ok'] ? 'OK: ' : 'FAIL: ') . $res['message']);
        if (!$res['ok']) {
            Response::error($res['message'], 'MOTAZR_PAY_DISB_TEST_FAILED', 422, ['http_code' => $res['http_code']]);
        }
        Response::ok(['http_code' => $res['http_code'], 'transfer_callback_url' => $cfg['transfer_callback_url']], $res['message']);
    }

    /** GET /api/v1/admin/motazr-pay/config-check */
    public static function adminConfigCheck(PDO $pdo): never
    {
        AuthMiddleware::requireAdmin($pdo, ['finance', 'admin']);
        MotazrPayService::ensureSchema($pdo);
        Response::ok(MotazrPayService::inspectConfiguration($pdo), 'Pemeriksaan konfigurasi MotaZR Pay selesai');
    }

    /**
     * Thread-safe, idempotent state machine for QRIS Disbursement settlement & automatic refund on failure.
     * Keyed primarily by client_ref so callbacks arriving BEFORE HTTP response finishes settle cleanly without double refund/deduct.
     */
    public static function reconcileDisbursement(
        PDO $pdo,
        string $clientRef,
        array $remote,
        string $rawResponse,
        string $sourceActor
    ): array {
        $uuid = trim((string)($remote['uuid'] ?? ''));
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT * FROM qris_disbursements
                 WHERE (:cref <> "" AND client_ref = :cref2) OR (:u <> "" AND uuid = :u2)
                 ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([
                ':cref' => $clientRef,
                ':cref2' => $clientRef,
                ':u' => $uuid,
                ':u2' => $uuid,
            ]);
            $row = $stmt->fetch();
            if (!$row) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'status' => 'transfer_not_found', 'error' => 'Transaksi QRIS tidak ditemukan di database'];
            }

            $curStatus = (string)$row['status'];
            $remoteStatus = (string)($remote['status'] ?? 'processing');
            $actualUuid = $uuid !== '' ? $uuid : (string)($row['uuid'] ?? '');
            $rrn = trim((string)($remote['rrn'] ?? '')) ?: (string)($row['rrn'] ?? '');
            $refNo = trim((string)($remote['reference_number'] ?? '')) ?: (string)($row['reference_number'] ?? '');

            // Always merge missing remote UUID/RRN if webhook settled before HTTP response returned
            if ($curStatus === 'success') {
                if ($actualUuid !== '' && empty($row['uuid'])) {
                    $pdo->prepare('UPDATE qris_disbursements SET uuid = :u, rrn = COALESCE(NULLIF(:rrn,""), rrn), reference_number = COALESCE(NULLIF(:rn,""), reference_number) WHERE id = :id')
                        ->execute([':u' => $actualUuid, ':rrn' => $rrn, ':rn' => $refNo, ':id' => $row['id']]);
                }
                $pdo->commit();
                return ['ok' => true, 'http_code' => 200, 'status' => 'already_success', 'error' => null];
            }

            if ($curStatus === 'failed') {
                if ($actualUuid !== '' && empty($row['uuid'])) {
                    $pdo->prepare('UPDATE qris_disbursements SET uuid = :u WHERE id = :id')
                        ->execute([':u' => $actualUuid, ':id' => $row['id']]);
                }
                $pdo->commit();
                return ['ok' => true, 'http_code' => 200, 'status' => 'already_failed', 'error' => null];
            }

            // Still processing -> handle transition to success or failed
            if ($remoteStatus === 'success') {
                $remoteFee = isset($remote['fee']) ? max(0, (int)$remote['fee']) : (int)$row['fee'];
                $targetDeduct = (int)$row['amount'] + $remoteFee;
                $held = (int)$row['total_deducted'];

                if ($targetDeduct < $held) {
                    $diff = $held - $targetDeduct;
                    WalletService::mutate(
                        $pdo,
                        (int)$row['user_id'],
                        $diff,
                        'qris_refund',
                        'QRIS-FEEDIFF-' . $row['client_ref'],
                        'Penyesuaian selisih biaya QRIS ' . $row['client_ref'],
                        (string)$row['client_ref'],
                        $sourceActor
                    );
                } elseif ($targetDeduct > $held) {
                    $extra = $targetDeduct - $held;
                    try {
                        WalletService::mutate(
                            $pdo,
                            (int)$row['user_id'],
                            -$extra,
                            'qris_disbursement',
                            'QRIS-FEEADJ-' . $row['client_ref'],
                            'Penyesuaian biaya admin QRIS ' . $row['client_ref'],
                            (string)$row['client_ref'],
                            $sourceActor
                        );
                    } catch (Throwable) {
                        $targetDeduct = $held;
                    }
                }

                $paidAt = self::parseIsoToMysqlDatetime((string)($remote['paid_at'] ?? '')) ?: date('Y-m-d H:i:s');
                $pdo->prepare(
                    'UPDATE qris_disbursements
                     SET status = "success",
                         uuid = COALESCE(NULLIF(:u, ""), uuid),
                         fee = :fee,
                         total_deducted = :tot,
                         rrn = COALESCE(NULLIF(:rrn, ""), rrn),
                         reference_number = COALESCE(NULLIF(:rn, ""), reference_number),
                         paid_at = :pa,
                         raw_response = :raw
                     WHERE id = :id'
                )->execute([
                    ':u' => $actualUuid,
                    ':fee' => $remoteFee,
                    ':tot' => $targetDeduct,
                    ':rrn' => $rrn,
                    ':rn' => $refNo,
                    ':pa' => $paidAt,
                    ':raw' => mb_substr($rawResponse, 0, 12000),
                    ':id' => $row['id'],
                ]);
                $pdo->commit();
                self::sendQrisNotification($pdo, (int)$row['user_id'], true, (int)$row['amount'], (string)$row['merchant_name'], (string)$row['client_ref']);
                return ['ok' => true, 'http_code' => 200, 'status' => 'qris_success', 'error' => null];
            }

            if ($remoteStatus === 'failed') {
                $refundLedgerId = null;
                if ((int)$row['hold_released'] === 0 && (int)$row['total_deducted'] > 0) {
                    $rRes = WalletService::mutate(
                        $pdo,
                        (int)$row['user_id'],
                        (int)$row['total_deducted'],
                        'qris_refund',
                        'QRIS-REFUND-' . $row['client_ref'],
                        'Pengembalian saldo gagal Bayar QRIS ' . $row['client_ref'],
                        (string)$row['client_ref'],
                        $sourceActor
                    );
                    $refundLedgerId = (int)($rRes['ledger_id'] ?? 0);
                }

                $reason = mb_substr(trim((string)($remote['failure_reason'] ?? 'Pembayaran QRIS gagal di gateway.')), 0, 250);
                $pdo->prepare(
                    'UPDATE qris_disbursements
                     SET status = "failed",
                         uuid = COALESCE(NULLIF(:u, ""), uuid),
                         failure_reason = :fr,
                         hold_released = 1,
                         refund_ledger_id = COALESCE(:rlid, refund_ledger_id),
                         failed_at = NOW(),
                         raw_response = :raw
                     WHERE id = :id'
                )->execute([
                    ':u' => $actualUuid,
                    ':fr' => $reason,
                    ':rlid' => $refundLedgerId ?: null,
                    ':raw' => mb_substr($rawResponse, 0, 12000),
                    ':id' => $row['id'],
                ]);
                $pdo->commit();
                self::sendQrisNotification($pdo, (int)$row['user_id'], false, (int)$row['total_deducted'], (string)$row['merchant_name'], (string)$row['client_ref']);
                return ['ok' => true, 'http_code' => 200, 'status' => 'qris_failed_refunded', 'error' => null];
            }

            // Still processing -> save uuid if discovered
            if ($actualUuid !== '' || $rawResponse !== '') {
                $pdo->prepare(
                    'UPDATE qris_disbursements
                     SET uuid = COALESCE(NULLIF(:u, ""), uuid),
                         raw_response = CASE WHEN :hasraw = 1 THEN :raw ELSE raw_response END
                     WHERE id = :id'
                )->execute([
                    ':u' => $actualUuid,
                    ':hasraw' => $rawResponse !== '' ? 1 : 0,
                    ':raw' => mb_substr($rawResponse, 0, 12000),
                    ':id' => $row['id'],
                ]);
            }
            $pdo->commit();
            return ['ok' => true, 'http_code' => 200, 'status' => 'qris_processing', 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'http_code' => 500, 'status' => 'exception', 'error' => $e->getMessage()];
        }
    }

    private static function isLikelyValidEmvQris(string $qr): bool
    {
        if (strlen($qr) < 28 || strlen($qr) > 1500) {
            return false;
        }
        return str_starts_with($qr, '000201') || str_starts_with($qr, '000202');
    }

    private static function fetchBillRow(PDO $pdo, string $uuidOrRef, ?int $userId = null): ?array
    {
        $sql = 'SELECT pi.*, t.topup_code
                FROM payment_invoices pi
                LEFT JOIN topups t ON t.id = pi.topup_id
                WHERE pi.gateway = "motazr_pay" AND (pi.uuid = :u1 OR pi.client_ref = :u2)';
        $params = [':u1' => $uuidOrRef, ':u2' => $uuidOrRef];
        if ($userId !== null) {
            $sql .= ' AND pi.user_id = :uid';
            $params[':uid'] = $userId;
        }
        $sql .= ' ORDER BY pi.id DESC LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch() ?: null;
    }

    private static function fetchDisbursement(PDO $pdo, string $refOrUuid, ?int $userId = null): ?array
    {
        $sql = 'SELECT * FROM qris_disbursements WHERE (client_ref = :r1 OR uuid = :r2)';
        $params = [':r1' => $refOrUuid, ':r2' => $refOrUuid];
        if ($userId !== null) {
            $sql .= ' AND user_id = :uid';
            $params[':uid'] = $userId;
        }
        $sql .= ' ORDER BY id DESC LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch() ?: null;
    }

    private static function insertWebhookLog(PDO $pdo, string $gateway, string $event, string $delivery, string $uuid, string $clientRef, array $sigCheck, array $decoded): int
    {
        try {
            $safeHeaders = MotazrService::sanitizeForLog([
                'X-Motazr-Event' => $event,
                'X-Motazr-Delivery' => $delivery,
                'ip' => Security::clientIp(),
            ]);
            $safeBodyJson = json_encode(MotazrService::sanitizeForLog($decoded), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $delTrim = trim($delivery);
            $pdo->prepare(
                'INSERT INTO payment_webhook_logs (gateway, event_name, delivery_id, uuid, client_ref, signature_valid, process_status, headers_json, payload_json, error_message)
                 VALUES (:gw, :ev, :del, :uuid, :cref, :sv, :ps, :hdr, :pay, :err)'
            )->execute([
                ':gw' => $gateway,
                ':ev' => mb_substr($event ?: 'unknown', 0, 64),
                ':del' => $delTrim !== '' ? mb_substr($delTrim, 0, 120) : null,
                ':uuid' => mb_substr($uuid, 0, 100),
                ':cref' => mb_substr($clientRef, 0, 100),
                ':sv' => !empty($sigCheck['valid']) ? 1 : 0,
                ':ps' => !empty($sigCheck['valid']) ? 'received' : 'invalid_signature',
                ':hdr' => json_encode($safeHeaders),
                ':pay' => mb_substr((string)$safeBodyJson, 0, 16000),
                ':err' => !empty($sigCheck['valid']) ? null : mb_substr((string)($sigCheck['reason'] ?? 'Invalid signature'), 0, 250),
            ]);
            return (int)$pdo->lastInsertId();
        } catch (Throwable) {
            return 0;
        }
    }

    private static function isDuplicateDelivery(PDO $pdo, string $gateway, string $delivery, int $curId): bool
    {
        try {
            $stmt = $pdo->prepare(
                'SELECT id FROM payment_webhook_logs
                 WHERE gateway = :gw AND delivery_id = :del AND signature_valid = 1
                   AND process_status IN ("paid_credited", "already_paid", "qris_success", "qris_failed_refunded", "already_success", "already_failed", "expired", "cancelled", "processed_test")
                   AND id <> :cur
                 LIMIT 1'
            );
            $stmt->execute([':gw' => $gateway, ':del' => mb_substr($delivery, 0, 120), ':cur' => $curId]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    private static function updateWebhookLog(PDO $pdo, int $logId, string $status, ?string $err): void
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

    private static function sendQrisNotification(PDO $pdo, int $userId, bool $success, int $amount, string $merchant, string $ref): void
    {
        try {
            $title = $success ? 'Pembayaran QRIS Berhasil' : 'Pembayaran QRIS Gagal (Saldo Kembali)';
            $body = class_exists('NotificationDispatcher')
                ? NotificationDispatcher::formatQrisMessage($merchant, $amount, $success ? 'BERHASIL' : 'GAGAL (Saldo Dikembalikan)')
                : ('Pembayaran QRIS ke ' . ($merchant ?: 'Merchant QRIS') . ' sebesar Rp ' . number_format($amount, 0, ',', '.') . ($success ? ' telah BERHASIL' : ' telah GAGAL (Saldo Dikembalikan)'));
            if (class_exists('NotificationDispatcher')) {
                NotificationDispatcher::dispatch($pdo, 'qris_transfer', [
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
