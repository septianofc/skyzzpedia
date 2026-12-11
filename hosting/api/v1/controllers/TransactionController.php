<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Catalog, Checkout, H2H Dispatch, Wallet Ledger, Topup, Points & Callbacks Controller
 * Zero client-trusted pricing or balances. Strict server-side calculation & idempotency.
 */
class TransactionController
{
    /** GET /api/v1/categories */
    public static function categories(PDO $pdo): never
    {
        $rows = $pdo->query(
            'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.status = "active") AS product_count
             FROM categories c WHERE c.enabled = 1 ORDER BY c.sort_order ASC, c.id ASC'
        )->fetchAll();
        Response::ok($rows);
    }

    /** GET /api/v1/products & GET /api/v1/categories/{id}/products */
    public static function products(PDO $pdo, ?int $categoryId = null): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        $discountPct = $user ? (float)$user['discount_percent'] : 0.0;

        $catId = $categoryId ?? (isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0);
        $search = trim((string)($_GET['q'] ?? ''));
        $popular = isset($_GET['popular']) && $_GET['popular'] === '1';

        $sql = 'SELECT p.id, p.category_id, c.name AS category_name, c.slug AS category_slug, c.input_type, c.input_label,
                       c.is_blocked AS category_is_blocked, c.block_reason AS category_block_reason,
                       p.code, p.name, p.description, p.image_url, p.selling_price, p.stock, p.is_popular, p.status,
                       p.is_blocked, p.block_reason
                FROM products p
                INNER JOIN categories c ON c.id = p.category_id
                WHERE p.status = "active" AND c.enabled = 1';
        $params = [];
        if ($catId > 0) {
            $sql .= ' AND p.category_id = :cid';
            $params[':cid'] = $catId;
        }
        if ($popular) {
            $sql .= ' AND p.is_popular = 1';
        }
        if ($search !== '') {
            $sql .= ' AND (p.name LIKE :q OR p.code LIKE :q2)';
            $params[':q'] = '%' . $search . '%';
            $params[':q2'] = '%' . $search . '%';
        }
        $sql .= ' ORDER BY p.is_popular DESC, p.selling_price ASC LIMIT 200';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $items = [];
        foreach ($stmt->fetchAll() as $p) {
            $price = (int)$p['selling_price'];
            $disc = (int)floor($price * ($discountPct / 100));
            $p['selling_price'] = $price;
            $p['member_discount'] = $disc;
            $p['final_price'] = max(1, $price - $disc);
            $items[] = $p;
        }
        Response::ok($items);
    }

    /** GET /api/v1/products/{id} */
    public static function productDetail(PDO $pdo, int $id): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        $stmt = $pdo->prepare(
            'SELECT p.*, c.name AS category_name, c.input_type, c.input_label,
                    c.is_blocked AS category_is_blocked, c.block_reason AS category_block_reason
             FROM products p INNER JOIN categories c ON c.id = p.category_id
             WHERE p.id = :id AND p.status = "active" LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $p = $stmt->fetch();
        if (!$p) {
            Response::error('Produk tidak ditemukan', 'PRODUCT_NOT_FOUND', 404);
        }
        $disc = $user ? (int)floor((int)$p['selling_price'] * ((float)$user['discount_percent'] / 100)) : 0;
        unset($p['capital_price'], $p['provider_sku']);
        $p['member_discount'] = $disc;
        $p['final_price'] = max(1, (int)$p['selling_price'] - $disc);
        Response::ok(['product' => $p]);
    }

    /**
     * Resolve effective PPOB processing mode using strict admin priority:
     * 1. Product override -> 2. Category override -> 3. Provider override -> 4. Global default (MANUAL)
     */
    public static function resolveTransactionMode(PDO $pdo, array $product, array $app): string
    {
        $prodMode = (string)($product['processing_mode'] ?? 'inherit');
        if ($prodMode === 'manual' || $prodMode === 'auto') {
            return $prodMode;
        }
        $catStmt = $pdo->prepare('SELECT processing_mode FROM categories WHERE id = :id LIMIT 1');
        $catStmt->execute([':id' => $product['category_id']]);
        $catMode = (string)($catStmt->fetchColumn() ?: 'inherit');
        if ($catMode === 'manual' || $catMode === 'auto') {
            return $catMode;
        }
        $provStmt = $pdo->prepare('SELECT processing_mode, maintenance_mode FROM providers WHERE provider_code = :pc LIMIT 1');
        $provStmt->execute([':pc' => $product['provider_code']]);
        $provRow = $provStmt->fetch();
        if ($provRow && (int)($provRow['maintenance_mode'] ?? 0) === 1) {
            return 'manual';
        }
        $provMode = (string)($provRow['processing_mode'] ?? 'inherit');
        if ($provMode === 'manual' || $provMode === 'auto') {
            return $provMode;
        }
        return (($app['settings']['default_transaction_mode'] ?? 'manual') === 'auto') ? 'auto' : 'manual';
    }

    /** POST /api/v1/transactions — Strict member auth, server-side pricing, atomic ledger, Manual/Auto mode */
    public static function createTransaction(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'create_trx', 30, true);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        $h = AuthMiddleware::getAppHeaders();
        Security::evaluateDeviceRisk($pdo, $app, $h, (int)$user['id'], 'transaction', (int)$user['session_id']);
        $b = Response::jsonBody();

        $productId = (int)($b['product_id'] ?? 0);
        $destination = trim((string)($b['destination'] ?? ''));
        $payCode = trim((string)($b['payment_method_code'] ?? 'SALDO'));
        $trxPin = trim((string)($b['trx_pin'] ?? ''));
        $idempotencyKey = trim((string)($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? ($b['idempotency_key'] ?? '')));

        if ($productId <= 0 || mb_strlen($destination) < 4 || mb_strlen($destination) > 80) {
            Response::error('Produk dan nomor tujuan wajib diisi dengan benar', 'INVALID_ORDER_INPUT', 422);
        }

        // Validate & honor idempotency key for same user
        if ($idempotencyKey !== '') {
            if (!PaymentValidator::validateIdempotencyKey($idempotencyKey)) {
                Response::error('Format X-Idempotency-Key tidak valid', 'INVALID_IDEMPOTENCY_KEY', 422);
            }
            $ex = $pdo->prepare('SELECT * FROM transactions WHERE idempotency_key = :k AND user_id = :uid LIMIT 1');
            $ex->execute([':k' => $idempotencyKey, ':uid' => $user['id']]);
            if ($row = $ex->fetch()) {
                unset($row['capital_price'], $row['provider_raw_response']);
                Response::ok(['transaction' => $row, 'idempotent' => true], 'Transaksi sudah diproses sebelumnya');
            }
        }

        $pmStmt = $pdo->prepare('SELECT * FROM payment_methods WHERE LOWER(code) = LOWER(:c) AND enabled = 1 AND allow_checkout = 1 LIMIT 1');
        $pmStmt->execute([':c' => $payCode]);
        $pm = $pmStmt->fetch();
        if (!$pm) {
            Response::error('Metode pembayaran tidak tersedia', 'INVALID_PAYMENT_METHOD', 400);
        }

        if ($pm['method_type'] === 'wallet' && (bool)$user['has_trx_pin'] && ($app['settings']['pin_trx_enabled'] ?? '1') === '1') {
            $pinStmt = $pdo->prepare('SELECT trx_pin_hash FROM users WHERE id = :id LIMIT 1');
            $pinStmt->execute([':id' => $user['id']]);
            if ($trxPin === '' || !Security::verifyPassword($trxPin, (string)$pinStmt->fetchColumn())) {
                Response::error('PIN Transaksi wajib diisi dengan benar', 'INVALID_TRX_PIN', 403);
            }
        }

        $pStmt = $pdo->prepare(
            'SELECT p.*, c.is_blocked AS category_is_blocked, c.block_reason AS category_block_reason
             FROM products p INNER JOIN categories c ON c.id = p.category_id
             WHERE p.id = :id AND p.status = "active" AND p.stock > 0 LIMIT 1'
        );
        $pStmt->execute([':id' => $productId]);
        $product = $pStmt->fetch();
        if (!$product) {
            Response::error('Produk tidak tersedia atau stok habis', 'PRODUCT_UNAVAILABLE', 404);
        }
        if ((int)($product['category_is_blocked'] ?? 0) === 1) {
            $reason = trim((string)($product['category_block_reason'] ?? '')) ?: 'Kategori produk ini sedang dinonaktifkan sementara oleh admin.';
            Response::error($reason, 'CATEGORY_BLOCKED', 403);
        }
        if ((int)($product['is_blocked'] ?? 0) === 1) {
            $reason = trim((string)($product['block_reason'] ?? '')) ?: 'Produk ini sedang diblokir sementara oleh admin.';
            Response::error($reason, 'PRODUCT_BLOCKED', 403);
        }

        $processingMode = self::resolveTransactionMode($pdo, $product, $app);

        $selling = (int)$product['selling_price'];
        $discount = (int)floor($selling * ((float)$user['discount_percent'] / 100));
        $adminFee = (int)$pm['admin_fee'];
        $uniqueCode = in_array($pm['method_type'], ['qris_static', 'bank_transfer', 'ewallet'], true) ? random_int(11, 499) : 0;
        $totalAmount = max(1, $selling - $discount + $adminFee + $uniqueCode);
        $refId = Security::generateRefId('TRX');

        $isWallet = $pm['method_type'] === 'wallet';
        $initialStatus = $isWallet ? ($processingMode === 'auto' ? 'processing' : 'pending') : 'waiting_payment';
        $payStatus = $isWallet ? 'paid' : 'unpaid';

        $pdo->beginTransaction();
        try {
            if ($isWallet) {
                WalletService::mutate(
                    $pdo,
                    (int)$user['id'],
                    -$totalAmount,
                    'debit_trx',
                    'DEBIT-' . $refId,
                    'Pembelian ' . $product['name'] . ' (' . $destination . ')',
                    $refId,
                    'user:' . $user['id']
                );
            }

            $pdo->prepare(
                'INSERT INTO transactions (
                    ref_id, idempotency_key, user_id, device_uuid, category_id, product_id, product_code,
                    product_name, destination, capital_price, selling_price, discount_amount, admin_fee, unique_code,
                    total_amount, payment_method_code, payment_status, processing_mode, provider_code, status, customer_message, expires_at
                 ) VALUES (
                    :ref, :ikey, :uid, :dev, :cid, :pid, :pcode,
                    :pname, :dest, :cap, :sell, :disc, :fee, :uniq,
                    :tot, :pm, :pst, :pmode, :prov, :st, :cmsg, DATE_ADD(NOW(), INTERVAL 30 MINUTE)
                 )'
            )->execute([
                ':ref' => $refId,
                ':ikey' => $idempotencyKey !== '' ? $idempotencyKey : null,
                ':uid' => $user['id'],
                ':dev' => $h['device_uuid'] ?: null,
                ':cid' => $product['category_id'],
                ':pid' => $product['id'],
                ':pcode' => $product['code'],
                ':pname' => $product['name'],
                ':dest' => $destination,
                ':cap' => (int)$product['capital_price'],
                ':sell' => $selling,
                ':disc' => $discount,
                ':fee' => $adminFee,
                ':uniq' => $uniqueCode,
                ':tot' => $totalAmount,
                ':pm' => $pm['code'],
                ':pst' => $payStatus,
                ':pmode' => $processingMode,
                ':prov' => $product['provider_code'],
                ':st' => $initialStatus,
                ':cmsg' => $isWallet
                    ? ($processingMode === 'manual' ? 'Pesanan masuk antrean proses manual operator.' : 'Sedang dikirim ke provider H2H.')
                    : 'Silakan selesaikan pembayaran sesuai nominal.',
            ]);
            $trxId = (int)$pdo->lastInsertId();

            $pdo->prepare('INSERT INTO transaction_logs (transaction_id, status_from, status_to, note, actor) VALUES (:tid, NULL, :st, :n, :a)')
                ->execute([
                    ':tid' => $trxId,
                    ':st' => $initialStatus,
                    ':n' => 'Transaksi dibuat via ' . $pm['name'] . ' (Mode: ' . strtoupper($processingMode) . ')',
                    ':a' => 'user:' . $user['id'],
                ]);

            $pdo->commit();
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            if ($e->getMessage() === 'SALDO_TIDAK_CUKUP') {
                $shortfall = max(1000, $totalAmount - (int)($user['balance'] ?? 0));
                Response::ok([
                    'insufficient_balance' => true,
                    'shortfall' => $shortfall,
                    'linked_transaction_ref' => $refId,
                ], 'Saldo tidak mencukupi. Silakan Top Up kekurangan Rp ' . number_format((float)$shortfall, 0, ',', '.'));
            }
            Response::error('Gagal memproses transaksi', 'TRX_FAILED', 500);
        } catch (Throwable $e) {
            $pdo->rollBack();
            $isDup = ($e instanceof PDOException)
                && ($e->getCode() === '23000' || (int)($e->errorInfo[1] ?? 0) === 1062);
            if ($isDup && $idempotencyKey !== '') {
                $ex = $pdo->prepare('SELECT * FROM transactions WHERE idempotency_key = :k AND user_id = :uid LIMIT 1');
                $ex->execute([':k' => $idempotencyKey, ':uid' => $user['id']]);
                if ($row = $ex->fetch()) {
                    unset($row['capital_price'], $row['provider_raw_response']);
                    Response::ok(['transaction' => $row, 'idempotent' => true], 'Transaksi sudah diproses sebelumnya');
                }
            }
            Security::logError($pdo, 'create_trx', $e->getMessage());
            Response::error('Terjadi kesalahan sistem saat membuat transaksi', 'TRX_ERROR', 500);
        }

        // CRITICAL: Only dispatch to H2H automatically when resolved mode is AUTO (never when MANUAL!)
        if ($isWallet && $processingMode === 'auto') {
            self::dispatchToProvider($pdo, $trxId, $product, $refId, $destination, $user);
        } elseif (class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, 'trx_pending', [
                'title' => 'Transaksi Dalam Antrean',
                'body' => $product['name'] . ' (' . $refId . ') menunggu proses.',
                'target_type' => 'user',
                'target_id' => (int)$user['id'],
                'target_page_id' => 'riwayat',
                'channel_id' => 'transactions',
            ]);
        }

        $tStmt = $pdo->prepare('SELECT * FROM transactions WHERE id = :id LIMIT 1');
        $tStmt->execute([':id' => $trxId]);
        $trx = $tStmt->fetch();
        unset($trx['capital_price'], $trx['provider_raw_response']);

        Response::ok(array_merge($trx ?: [], [
            'transaction' => $trx,
            'payment_method' => $pm,
            'processing_mode' => $processingMode,
        ]), $isWallet
            ? ($processingMode === 'manual' ? 'Transaksi masuk antrean proses manual' : 'Transaksi sedang diproses otomatis')
            : 'Silakan selesaikan pembayaran', 201);
    }

    /** POST /api/v1/transactions/{ref_id}/proof — Upload manual payment proof */
    public static function uploadTransactionProof(PDO $pdo, string $refId): never
    {
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'proof', (int)$user['session_id']);
        $stmt = $pdo->prepare('SELECT * FROM transactions WHERE ref_id = :r AND user_id = :uid LIMIT 1');
        $stmt->execute([':r' => $refId, ':uid' => $user['id']]);
        $trx = $stmt->fetch();
        if (!$trx) {
            Response::error('Transaksi tidak ditemukan', 'TRX_NOT_FOUND', 404);
        }
        if (empty($_FILES['proof'])) {
            Response::error('Foto bukti pembayaran wajib dipilih', 'MISSING_PROOF', 400);
        }

        $path = Security::saveUploadedImage($_FILES['proof'], 'trx_proofs');
        $pdo->prepare('UPDATE transactions SET proof_image_url = :p, status = "waiting_confirmation", payment_status = "waiting_confirmation" WHERE id = :id')
            ->execute([':p' => $path, ':id' => $trx['id']]);
        $pdo->prepare('INSERT INTO transaction_logs (transaction_id, status_from, status_to, note, actor) VALUES (:tid, :sf, "waiting_confirmation", "Bukti bayar diunggah member", :a)')
            ->execute([':tid' => $trx['id'], ':sf' => $trx['status'], ':a' => 'user:' . $user['id']]);

        Response::ok(['proof_image_url' => $path, 'status' => 'waiting_confirmation'], 'Bukti pembayaran berhasil diunggah. Menunggu verifikasi admin.');
    }

    /** GET /api/v1/transactions — Member full history with status/mode/category/date/search/pagination */
    public static function transactions(PDO $pdo): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'history', (int)$user['session_id']);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));
        $offset = ($page - 1) * $limit;

        $sql = 'SELECT t.id, t.ref_id, t.category_id, c.name AS category_name, t.product_id, t.product_code, t.product_name,
                       t.destination, t.selling_price, t.discount_amount, t.admin_fee, t.unique_code, t.total_amount,
                       t.payment_method_code, t.payment_status, t.processing_mode, t.provider_code, t.status,
                       t.serial_number, t.customer_message, t.admin_note, t.proof_image_url, t.refunded_at, t.created_at
                FROM transactions t
                LEFT JOIN categories c ON c.id = t.category_id
                WHERE t.user_id = :uid';
        $params = [':uid' => $user['id']];

        $st = trim((string)($_GET['status'] ?? ''));
        if ($st !== '' && $st !== 'all') {
            $sql .= ' AND t.status = :st';
            $params[':st'] = $st;
        }
        $mode = trim((string)($_GET['mode'] ?? ''));
        if ($mode === 'manual' || $mode === 'auto') {
            $sql .= ' AND t.processing_mode = :mode';
            $params[':mode'] = $mode;
        }
        if (!empty($_GET['category_id'])) {
            $sql .= ' AND t.category_id = :cid';
            $params[':cid'] = (int)$_GET['category_id'];
        }
        if (!empty($_GET['date_from'])) {
            $sql .= ' AND DATE(t.created_at) >= :df';
            $params[':df'] = trim((string)$_GET['date_from']);
        }
        if (!empty($_GET['date_to'])) {
            $sql .= ' AND DATE(t.created_at) <= :dt';
            $params[':dt'] = trim((string)$_GET['date_to']);
        }
        $q = trim((string)($_GET['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' AND (t.ref_id LIKE :q1 OR t.destination LIKE :q2 OR t.product_name LIKE :q3)';
            $params[':q1'] = '%' . $q . '%';
            $params[':q2'] = '%' . $q . '%';
            $params[':q3'] = '%' . $q . '%';
        }
        $sql .= " ORDER BY t.id DESC LIMIT {$limit} OFFSET {$offset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        Response::ok($stmt->fetchAll());
    }

    /** GET /api/v1/transactions/{ref_id} — Full transaction detail + status timeline + conditional actions */
    public static function transactionDetail(PDO $pdo, string $refId): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'history', (int)$user['session_id']);
        $stmt = $pdo->prepare(
            'SELECT t.*, c.name AS category_name, p.status AS product_current_status
             FROM transactions t
             LEFT JOIN categories c ON c.id = t.category_id
             LEFT JOIN products p ON p.id = t.product_id
             WHERE t.ref_id = :r AND t.user_id = :uid LIMIT 1'
        );
        $stmt->execute([':r' => $refId, ':uid' => $user['id']]);
        $trx = $stmt->fetch();
        if (!$trx) {
            Response::error('Transaksi tidak ditemukan', 'TRX_NOT_FOUND', 404);
        }
        unset($trx['capital_price'], $trx['provider_raw_response']);

        $logsStmt = $pdo->prepare('SELECT status_from, status_to, note, actor, created_at FROM transaction_logs WHERE transaction_id = :tid ORDER BY id ASC');
        $logsStmt->execute([':tid' => $trx['id']]);

        $status = (string)$trx['status'];
        $actions = [
            'can_cancel' => in_array($status, ['waiting_payment'], true),
            'can_upload_proof' => in_array($status, ['waiting_payment'], true) && strtolower((string)$trx['payment_method_code']) !== 'saldo',
            'can_print_receipt' => $status === 'success',
            'can_buy_again' => in_array($status, ['success', 'failed', 'refunded', 'cancelled'], true) && ($trx['product_current_status'] ?? '') === 'active',
        ];

        Response::ok([
            'transaction' => $trx,
            'logs' => $logsStmt->fetchAll(),
            'actions' => $actions,
        ]);
    }

    /** POST /api/v1/transactions/{ref_id}/cancel — Cancel unpaid waiting_payment transaction */
    public static function cancelTransaction(PDO $pdo, string $refId): never
    {
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'history', (int)$user['session_id']);

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM transactions WHERE ref_id = :r AND user_id = :uid LIMIT 1 FOR UPDATE');
            $stmt->execute([':r' => $refId, ':uid' => $user['id']]);
            $trx = $stmt->fetch();
            if (!$trx) {
                $pdo->rollBack();
                Response::error('Transaksi tidak ditemukan', 'TRX_NOT_FOUND', 404);
            }
            if ($trx['status'] !== 'waiting_payment') {
                $pdo->rollBack();
                Response::error('Hanya transaksi menunggu pembayaran yang dapat dibatalkan', 'CANNOT_CANCEL', 409);
            }
            $upd = $pdo->prepare('UPDATE transactions SET status = "cancelled", payment_status = "expired" WHERE id = :id AND status = "waiting_payment"');
            $upd->execute([':id' => $trx['id']]);
            if ($upd->rowCount() !== 1) {
                $pdo->rollBack();
                Response::error('Transaksi sudah berubah status', 'CANNOT_CANCEL', 409);
            }
            $pdo->prepare('INSERT INTO transaction_logs (transaction_id, status_from, status_to, note, actor) VALUES (:tid, "waiting_payment", "cancelled", "Dibatalkan oleh pengguna", :a)')
                ->execute([':tid' => $trx['id'], ':a' => 'user:' . $user['id']]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Security::logError($pdo, 'cancel_trx', $e->getMessage());
            Response::error('Gagal membatalkan transaksi', 'CANCEL_FAILED', 500);
        }
        Response::ok(['status' => 'cancelled'], 'Transaksi berhasil dibatalkan');
    }

    /** GET /api/v1/transactions/{ref_id}/receipt — Server-verified receipt ONLY for SUCCESS transactions */
    public static function transactionReceipt(PDO $pdo, string $refId): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'receipt', (int)$user['session_id']);
        $settings = $app['settings'] ?? [];
        $stmt = $pdo->prepare(
            'SELECT t.*, c.name AS category_name
             FROM transactions t LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.ref_id = :r AND t.user_id = :uid LIMIT 1'
        );
        $stmt->execute([':r' => $refId, ':uid' => $user['id']]);
        $trx = $stmt->fetch();
        if (!$trx) {
            Response::error('Transaksi tidak ditemukan', 'TRX_NOT_FOUND', 404);
        }
        if ($trx['status'] !== 'success') {
            Response::error('Struk resmi hanya tersedia untuk transaksi berstatus SUKSES', 'RECEIPT_NOT_AVAILABLE', 409);
        }

        Response::ok([
            'receipt_type' => 'transaction',
            'ref_id' => $trx['ref_id'],
            'app_name' => $app['app_name'],
            'header' => $settings['receipt_header'] ?? 'SKYZZ PEDIA — STRUK RESMI',
            'footer' => $settings['receipt_footer'] ?? 'Terima kasih telah bertransaksi di Skyzz Pedia.',
            'support_text' => $settings['receipt_support_text'] ?? ('CS: ' . ($app['admin_whatsapp'] ?? '')),
            'paper_size' => $settings['receipt_paper_size'] ?? '58mm',
            'show_qr' => ($settings['receipt_show_qr'] ?? '1') === '1',
            'customer_name' => $user['full_name'],
            'product_name' => $trx['product_name'],
            'category_name' => $trx['category_name'] ?? '-',
            'destination' => $trx['destination'],
            'amount' => (int)$trx['selling_price'],
            'discount' => (int)$trx['discount_amount'],
            'admin_fee' => (int)$trx['admin_fee'],
            'total' => (int)$trx['total_amount'],
            'status' => 'BERHASIL',
            'processing_mode' => strtoupper((string)$trx['processing_mode']),
            'serial_number' => $trx['serial_number'] ?: '-',
            'payment_method' => $trx['payment_method_code'],
            'created_at' => $trx['created_at'],
            'verify_qr_data' => rtrim((string)$app['website_url'], '/') . '/open/transaction/' . $trx['ref_id'],
        ]);
    }

    /** GET /api/v1/recap */
    public static function recap(PDO $pdo): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'history', (int)$user['session_id']);
        $period = $_GET['period'] ?? 'month';
        $dateFilter = match ($period) {
            'today' => 'AND DATE(created_at) = CURDATE()',
            'all' => '',
            default => 'AND YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())',
        };

        $stmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total_count,
                SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) AS success_count,
                SUM(CASE WHEN status IN ('pending','processing','pending_review','waiting_payment','waiting_confirmation') THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN status IN ('failed','cancelled','refunded') THEN 1 ELSE 0 END) AS failed_count,
                COALESCE(SUM(CASE WHEN status = 'success' THEN total_amount ELSE 0 END), 0) AS total_spend,
                COALESCE(SUM(CASE WHEN status = 'success' THEN discount_amount ELSE 0 END), 0) AS total_savings
             FROM transactions
             WHERE user_id = :uid {$dateFilter}"
        );
        $stmt->execute([':uid' => $user['id']]);
        $summary = $stmt->fetch();

        $catStmt = $pdo->prepare(
            "SELECT c.name AS category_name, COUNT(*) AS count, COALESCE(SUM(t.total_amount),0) AS amount
             FROM transactions t INNER JOIN categories c ON c.id = t.category_id
             WHERE t.user_id = :uid AND t.status = 'success' {$dateFilter}
             GROUP BY t.category_id, c.name ORDER BY amount DESC"
        );
        $catStmt->execute([':uid' => $user['id']]);

        Response::ok([
            'period' => $period,
            'total_count' => (int)$summary['total_count'],
            'success_count' => (int)$summary['success_count'],
            'pending_count' => (int)$summary['pending_count'],
            'failed_count' => (int)$summary['failed_count'],
            'total_spent' => (int)$summary['total_spend'],
            'total_savings' => (int)$summary['total_savings'],
            'summary' => [
                'total_count' => (int)$summary['total_count'],
                'success_count' => (int)$summary['success_count'],
                'pending_count' => (int)$summary['pending_count'],
                'failed_count' => (int)$summary['failed_count'],
                'total_spend' => (int)$summary['total_spend'],
                'total_savings' => (int)$summary['total_savings'],
            ],
            'by_category' => $catStmt->fetchAll(),
            'wallet' => [
                'balance' => (int)$user['balance'],
                'points' => (int)$user['points'],
            ],
        ]);
    }

    /** GET /api/v1/wallet/history?type=all&q=&date_from=&date_to=&page=1&limit=30 */
    public static function walletHistory(PDO $pdo): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'wallet', (int)$user['session_id']);
        $type = strtolower(trim((string)($_GET['type'] ?? 'all')));
        $q = trim((string)($_GET['q'] ?? ''));
        $dateFrom = trim((string)($_GET['date_from'] ?? ''));
        $dateTo = trim((string)($_GET['date_to'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
        $offset = ($page - 1) * $limit;

        $where = ['user_id = :uid'];
        $params = [':uid' => $user['id']];

        if ($type === 'credit') {
            $where[] = 'amount > 0';
        } elseif ($type === 'debit') {
            $where[] = 'amount < 0';
        } elseif ($type !== '' && $type !== 'all') {
            $where[] = 'type = :tp';
            $params[':tp'] = $type;
        }

        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $where[] = 'DATE(created_at) >= :df';
            $params[':df'] = $dateFrom;
        }
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $where[] = 'DATE(created_at) <= :dt';
            $params[':dt'] = $dateTo;
        }

        if ($q !== '') {
            $where[] = '(COALESCE(reference_id, "") LIKE :q OR COALESCE(description, "") LIKE :q2 OR type LIKE :q3)';
            $like = '%' . $q . '%';
            $params[':q'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $cntStmt = $pdo->prepare(
            "SELECT COUNT(*) AS cnt,
                    COALESCE(SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END), 0) AS total_credit,
                    COALESCE(SUM(CASE WHEN amount < 0 THEN ABS(amount) ELSE 0 END), 0) AS total_debit
             FROM wallet_ledgers
             WHERE {$whereSql}"
        );
        $cntStmt->execute($params);
        $agg = $cntStmt->fetch() ?: ['cnt' => 0, 'total_credit' => 0, 'total_debit' => 0];
        $total = (int)$agg['cnt'];
        $totalPages = max(1, (int)ceil($total / $limit));

        $sql = "SELECT id, type, amount, balance_before, balance_after, reference_id, description, created_at
                FROM wallet_ledgers
                WHERE {$whereSql}
                ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $topups = $pdo->prepare('SELECT id, topup_code, payment_method_code, amount, admin_fee, unique_code, total_pay, status, proof_image_url, created_at FROM topups WHERE user_id = :uid ORDER BY id DESC LIMIT 30');
        $topups->execute([':uid' => $user['id']]);

        Response::ok([
            'balance' => (int)$user['balance'],
            'points' => (int)$user['points'],
            'ledgers' => $stmt->fetchAll(),
            'topups' => $topups->fetchAll(),
            'summary' => [
                'total_credit' => (int)$agg['total_credit'],
                'total_debit' => (int)$agg['total_debit'],
                'count' => $total,
            ],
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_pages' => $totalPages,
                'has_more' => $page < $totalPages,
            ],
        ]);
    }

    /** GET /api/v1/wallet/topups — Member full top up history with status/mode filters */
    public static function topupHistory(PDO $pdo): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'wallet', (int)$user['session_id']);
        $sql = 'SELECT t.*, pm.name AS payment_method_name, pm.account_number, pm.account_name, pm.qris_image_url, pm.requires_proof
                FROM topups t
                LEFT JOIN payment_methods pm ON pm.code = t.payment_method_code
                WHERE t.user_id = :uid';
        $params = [':uid' => $user['id']];
        $st = trim((string)($_GET['status'] ?? ''));
        if ($st !== '' && $st !== 'all') {
            $sql .= ' AND t.status = :st';
            $params[':st'] = $st;
        }
        $sql .= ' ORDER BY t.id DESC LIMIT 100';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        Response::ok($stmt->fetchAll());
    }

    /** GET /api/v1/wallet/topups/{idOrCode} — Full member top up detail + timeline + conditional actions */
    public static function topupDetail(PDO $pdo, string $idOrCode): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'wallet', (int)$user['session_id']);
        $stmt = ctype_digit($idOrCode)
            ? $pdo->prepare('SELECT t.*, pm.name AS payment_method_name, pm.account_number, pm.account_name, pm.qris_image_url, pm.instructions, pm.requires_proof FROM topups t LEFT JOIN payment_methods pm ON pm.code = t.payment_method_code WHERE t.id = :c AND t.user_id = :uid LIMIT 1')
            : $pdo->prepare('SELECT t.*, pm.name AS payment_method_name, pm.account_number, pm.account_name, pm.qris_image_url, pm.instructions, pm.requires_proof FROM topups t LEFT JOIN payment_methods pm ON pm.code = t.payment_method_code WHERE t.topup_code = :c AND t.user_id = :uid LIMIT 1');
        $stmt->execute([':c' => ctype_digit($idOrCode) ? (int)$idOrCode : $idOrCode, ':uid' => $user['id']]);
        $t = $stmt->fetch();
        if (!$t) {
            Response::error('Data top up tidak ditemukan', 'TOPUP_NOT_FOUND', 404);
        }
        $logs = $pdo->prepare('SELECT status_from, status_to, note, actor, created_at FROM topup_logs WHERE topup_id = :tid ORDER BY id ASC');
        $logs->execute([':tid' => $t['id']]);

        $st = (string)$t['status'];
        Response::ok([
            'topup' => $t,
            'logs' => $logs->fetchAll(),
            'actions' => [
                'can_upload_proof' => $st === 'pending' && (int)($t['requires_proof'] ?? 1) === 1,
                'can_print_receipt' => $st === 'approved',
                'can_cancel' => $st === 'pending',
                'can_create_new' => in_array($st, ['rejected', 'expired'], true),
            ],
        ]);
    }

    /** GET /api/v1/wallet/topups/{idOrCode}/receipt — Verified receipt ONLY for APPROVED top ups */
    public static function topupReceipt(PDO $pdo, string $idOrCode): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'receipt', (int)$user['session_id']);
        $settings = $app['settings'] ?? [];
        $stmt = ctype_digit($idOrCode)
            ? $pdo->prepare('SELECT t.*, pm.name AS payment_method_name FROM topups t LEFT JOIN payment_methods pm ON pm.code = t.payment_method_code WHERE t.id = :c AND t.user_id = :uid LIMIT 1')
            : $pdo->prepare('SELECT t.*, pm.name AS payment_method_name FROM topups t LEFT JOIN payment_methods pm ON pm.code = t.payment_method_code WHERE t.topup_code = :c AND t.user_id = :uid LIMIT 1');
        $stmt->execute([':c' => ctype_digit($idOrCode) ? (int)$idOrCode : $idOrCode, ':uid' => $user['id']]);
        $t = $stmt->fetch();
        if (!$t) {
            Response::error('Data top up tidak ditemukan', 'TOPUP_NOT_FOUND', 404);
        }
        if ($t['status'] !== 'approved') {
            Response::error('Struk top up hanya tersedia untuk top up berstatus BERHASIL', 'RECEIPT_NOT_AVAILABLE', 409);
        }
        Response::ok([
            'receipt_type' => 'topup',
            'ref_id' => $t['topup_code'],
            'app_name' => $app['app_name'],
            'header' => $settings['receipt_header'] ?? 'SKYZZ PEDIA — STRUK RESMI',
            'footer' => $settings['receipt_footer'] ?? 'Terima kasih telah melakukan Top Up di Skyzz Pedia.',
            'support_text' => $settings['receipt_support_text'] ?? ('CS: ' . ($app['admin_whatsapp'] ?? '')),
            'paper_size' => $settings['receipt_paper_size'] ?? '58mm',
            'show_qr' => ($settings['receipt_show_qr'] ?? '1') === '1',
            'customer_name' => $user['full_name'],
            'product_name' => 'Top Up Saldo Dompet',
            'category_name' => 'Top Up (' . strtoupper((string)$t['processing_mode']) . ')',
            'destination' => $user['email'],
            'amount' => (int)$t['amount'],
            'discount' => 0,
            'admin_fee' => (int)$t['admin_fee'],
            'total' => (int)$t['total_pay'],
            'status' => 'BERHASIL',
            'processing_mode' => strtoupper((string)$t['processing_mode']),
            'serial_number' => $t['payment_reference'] ?: $t['topup_code'],
            'payment_method' => $t['payment_method_name'] ?: $t['payment_method_code'],
            'created_at' => $t['approved_at'] ?: $t['created_at'],
            'verify_qr_data' => rtrim((string)$app['website_url'], '/') . '/open/topup',
        ]);
    }

    /** POST /api/v1/wallet/topup — Default MANUAL (or AUTO if configured by admin) */
    public static function createTopup(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'create_topup', 20, true);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'topup', (int)$user['session_id']);
        if (class_exists('PaymentController')) {
            PaymentController::assertNoPendingPayment($pdo, (int)$user['id']);
        }
        $b = Response::jsonBody();

        $amount = (int)($b['amount'] ?? 0);
        $payCode = trim((string)($b['payment_method_code'] ?? 'QRIS'));
        if (strtolower($payCode) === 'motazr') {
            Response::error('Metode pembayaran transfer otomatis harus dibuat melalui menu Pembayaran Otomatis.', 'USE_MOTAZR_ENDPOINT', 400);
        }
        $pmStmt = $pdo->prepare('SELECT * FROM payment_methods WHERE LOWER(code) = LOWER(:c) AND enabled = 1 LIMIT 1');
        $pmStmt->execute([':c' => $payCode]);
        $pm = $pmStmt->fetch();
        if (!$pm) {
            Response::error('Metode top up tidak tersedia', 'INVALID_TOPUP_METHOD', 400);
        }
        if ((int)($pm['allow_topup'] ?? 0) !== 1) {
            $blkReason = trim((string)($pm['topup_block_reason'] ?? '')) ?: 'Metode pembayaran ini sedang diblokir untuk Top Up oleh admin.';
            Response::error($blkReason, 'TOPUP_METHOD_BLOCKED', 403);
        }
        if ($amount < (int)$pm['min_amount'] || $amount > (int)$pm['max_amount']) {
            Response::error('Nominal top up di luar batas yang diizinkan (Rp ' . number_format((float)$pm['min_amount'], 0, ',', '.') . ' - Rp ' . number_format((float)$pm['max_amount'], 0, ',', '.') . ')', 'INVALID_TOPUP_AMOUNT', 422);
        }

        // Resolve Top Up Mode: Payment Method override -> Global default (MANUAL)
        $pmMode = (string)($pm['topup_mode'] ?? 'inherit');
        $topupMode = ($pmMode === 'manual' || $pmMode === 'auto')
            ? $pmMode
            : ((($app['settings']['default_topup_mode'] ?? 'manual') === 'auto') ? 'auto' : 'manual');

        $fee = (int)$pm['admin_fee'];
        $unique = $topupMode === 'manual' ? random_int(11, 499) : 0;
        $totalPay = $amount + $fee + $unique;
        $code = Security::generateRefId('TOP');

        $linkedRef = trim((string)($b['linked_transaction_ref'] ?? ''));
        $pdo->prepare(
            'INSERT INTO topups (topup_code, user_id, payment_method_code, processing_mode, amount, admin_fee, unique_code, total_pay, linked_transaction_ref, status, expires_at)
             VALUES (:c, :uid, :pm, :mode, :amt, :fee, :uniq, :tot, :lref, "pending", DATE_ADD(NOW(), INTERVAL 2 HOUR))'
        )->execute([
            ':c' => $code,
            ':uid' => $user['id'],
            ':pm' => $pm['code'],
            ':mode' => $topupMode,
            ':amt' => $amount,
            ':fee' => $fee,
            ':uniq' => $unique,
            ':tot' => $totalPay,
            ':lref' => $linkedRef !== '' ? $linkedRef : null,
        ]);
        $topupId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, NULL, "pending", :n, :a)')
            ->execute([':tid' => $topupId, ':n' => 'Invoice Top Up dibuat (Mode: ' . strtoupper($topupMode) . ')', ':a' => 'user:' . $user['id']]);

        if (class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, 'topup_created', [
                'title' => 'Permintaan Top Up Dibuat',
                'body' => 'Top Up ' . $code . ' sebesar Rp ' . number_format($totalPay, 0, ',', '.') . ' menunggu pembayaran.',
                'target_type' => 'user',
                'target_id' => (int)$user['id'],
                'target_page_id' => 'topup',
                'channel_id' => 'transactions',
            ]);
        }

        Response::ok([
            'id' => $topupId,
            'topup_code' => $code,
            'processing_mode' => $topupMode,
            'amount' => $amount,
            'admin_fee' => $fee,
            'unique_code' => $unique,
            'total_pay' => $totalPay,
            'status' => 'pending',
            'payment_method' => $pm,
        ], 'Permintaan top up (' . strtoupper($topupMode) . ') berhasil dibuat', 201);
    }

    /** POST /api/v1/wallet/topup/{idOrCode}/proof */
    public static function uploadTopupProof(PDO $pdo, string $topupCode): never
    {
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'proof', (int)$user['session_id']);
        $stmt = ctype_digit($topupCode)
            ? $pdo->prepare('SELECT * FROM topups WHERE id = :c AND user_id = :uid LIMIT 1')
            : $pdo->prepare('SELECT * FROM topups WHERE topup_code = :c AND user_id = :uid LIMIT 1');
        $stmt->execute([':c' => ctype_digit($topupCode) ? (int)$topupCode : $topupCode, ':uid' => $user['id']]);
        $topup = $stmt->fetch();
        if (!$topup) {
            Response::error('Data top up tidak ditemukan', 'TOPUP_NOT_FOUND', 404);
        }
        if ($topup['status'] !== 'pending') {
            Response::error('Bukti hanya dapat diunggah saat status Menunggu Pembayaran', 'INVALID_TOPUP_STATE', 409);
        }
        if (empty($_FILES['proof'])) {
            Response::error('Foto bukti transfer wajib dipilih', 'MISSING_PROOF', 400);
        }
        $path = Security::saveUploadedImage($_FILES['proof'], 'topups');
        $pdo->prepare('UPDATE topups SET proof_image_url = :p, status = "waiting_confirmation" WHERE id = :id')
            ->execute([':p' => $path, ':id' => $topup['id']]);
        $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, "pending", "waiting_confirmation", "Member mengunggah bukti transfer", :a)')
            ->execute([':tid' => $topup['id'], ':a' => 'user:' . $user['id']]);

        Response::ok(['proof_image_url' => $path, 'status' => 'waiting_confirmation'], 'Bukti top up berhasil diunggah. Menunggu verifikasi admin.');
    }

    /** POST /api/v1/wallet/topup/{idOrCode}/cancel */
    public static function cancelTopup(PDO $pdo, string $topupCode): never
    {
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'topup', (int)$user['session_id']);

        $pdo->beginTransaction();
        try {
            $stmt = ctype_digit($topupCode)
                ? $pdo->prepare('SELECT * FROM topups WHERE id = :c AND user_id = :uid LIMIT 1 FOR UPDATE')
                : $pdo->prepare('SELECT * FROM topups WHERE topup_code = :c AND user_id = :uid LIMIT 1 FOR UPDATE');
            $stmt->execute([':c' => ctype_digit($topupCode) ? (int)$topupCode : $topupCode, ':uid' => $user['id']]);
            $topup = $stmt->fetch();
            if (!$topup) {
                $pdo->rollBack();
                Response::error('Data top up tidak ditemukan', 'TOPUP_NOT_FOUND', 404);
            }
            if (($topup['status'] ?? '') !== 'pending') {
                $pdo->rollBack();
                Response::error('Hanya top up berstatus pending yang dapat dibatalkan.', 'INVALID_TOPUP_STATE', 409);
            }
            $pdo->prepare('UPDATE topups SET status = "rejected", admin_note = "Dibatalkan oleh pengguna" WHERE id = :id')
                ->execute([':id' => $topup['id']]);
            $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, "pending", "rejected", "Dibatalkan oleh pengguna", :a)')
                ->execute([':tid' => $topup['id'], ':a' => 'user:' . $user['id']]);

            try {
                $pdo->prepare('UPDATE payment_invoices SET status = "cancelled", cancelled_at = NOW() WHERE topup_id = :tid AND status = "pending"')
                    ->execute([':tid' => $topup['id']]);
            } catch (Throwable) {
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        Response::ok(['status' => 'rejected', 'topup_code' => $topup['topup_code']], 'Permintaan top up berhasil dibatalkan.');
    }

    /** POST /api/v1/points/convert */
    public static function convertPoints(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'points_convert', 15, true);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'points', (int)$user['session_id']);
        $rate = max(1, (int)($app['settings']['point_to_idr_rate'] ?? 10));
        $b = Response::jsonBody();
        $pts = (int)($b['points'] ?? 0);
        $idempotencyKey = trim((string)($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? ($b['idempotency_key'] ?? '')));

        if ($pts < 100 || $pts > 1000000) {
            Response::error('Jumlah penukaran poin harus antara 100 hingga 1.000.000 poin', 'INVALID_POINTS_AMOUNT', 422);
        }
        if ($idempotencyKey !== '' && !PaymentValidator::validateIdempotencyKey($idempotencyKey)) {
            Response::error('Format X-Idempotency-Key tidak valid', 'INVALID_IDEMPOTENCY_KEY', 422);
        }

        $idrValue = $pts * $rate;
        $ref = Security::generateRefId('PTS');
        $ledgerKey = $idempotencyKey !== '' ? ('PTSCONV-' . $idempotencyKey) : ('PTSCONV-' . $ref);

        $pdo->beginTransaction();
        try {
            $chk = $pdo->prepare('SELECT amount, balance_after FROM wallet_ledgers WHERE idempotency_key = :k AND user_id = :uid LIMIT 1 FOR UPDATE');
            $chk->execute([':k' => $ledgerKey, ':uid' => (int)$user['id']]);
            if ($existing = $chk->fetch()) {
                $pdo->commit();
                Response::ok([
                    'idempotent' => true,
                    'converted_idr' => (int)$existing['amount'],
                    'balance_after' => (int)$existing['balance_after'],
                ], 'Penukaran poin sudah diproses sebelumnya');
            }

            WalletService::addPoints($pdo, (int)$user['id'], -$pts, 'Tukar poin ke saldo Rp ' . number_format((float)$idrValue, 0, ',', '.'), $ref);
            $res = WalletService::mutate($pdo, (int)$user['id'], $idrValue, 'point_convert', $ledgerKey, "Konversi {$pts} poin ke saldo", $ref, 'user:' . $user['id']);
            $pdo->commit();
            Response::ok(['converted_idr' => $idrValue, 'balance_after' => $res['balance_after']], 'Poin berhasil ditukar menjadi saldo');
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getMessage() === 'POIN_TIDAK_CUKUP') {
                Response::error('Jumlah poin tidak mencukupi', 'INSUFFICIENT_POINTS', 400);
            }
            Response::error('Gagal menukar poin', 'POINT_CONVERT_FAILED', 500);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Security::logError($pdo, 'points_convert', $e->getMessage());
            Response::error('Gagal menukar poin', 'POINT_CONVERT_FAILED', 500);
        }
    }

    /** Dispatch a paid transaction to OkeConnect or Digiflazz H2H */
    public static function dispatchToProvider(PDO $pdo, int $trxId, array $product, string $refId, string $destination, ?array $user): void
    {
        $provCode = $product['provider_code'] ?? 'okeconnect';
        $cfg = $provCode === 'digiflazz' ? DigiflazzService::getConfig($pdo) : OkeConnectService::getConfig($pdo);
        if (!$cfg) {
            return;
        }
        $res = $provCode === 'digiflazz'
            ? DigiflazzService::createOrder($pdo, $cfg, $refId, (string)$product['provider_sku'], $destination)
            : OkeConnectService::createOrder($pdo, $cfg, $refId, (string)$product['provider_sku'], $destination);

        $pdo->prepare(
            'UPDATE transactions SET status = :st, provider_trx_id = :ptid, provider_status = :pst,
             serial_number = :sn, customer_message = :msg, provider_raw_response = :raw WHERE id = :id'
        )->execute([
            ':st' => $res['status'],
            ':ptid' => $res['provider_trx_id'],
            ':pst' => $res['status'],
            ':sn' => $res['serial_number'],
            ':msg' => $res['message'],
            ':raw' => $res['raw'],
            ':id' => $trxId,
        ]);
        $pdo->prepare('INSERT INTO transaction_logs (transaction_id, status_from, status_to, note, actor) VALUES (:tid, "processing", :st, :n, "h2h")')
            ->execute([':tid' => $trxId, ':st' => $res['status'], ':n' => $res['message']]);

        // If H2H failed immediately, auto-refund member wallet
        if ($res['status'] === 'failed' && $user) {
            $tStmt = $pdo->prepare('SELECT total_amount, payment_method_code FROM transactions WHERE id = :id');
            $tStmt->execute([':id' => $trxId]);
            $tRow = $tStmt->fetch();
            if ($tRow && strtolower((string)$tRow['payment_method_code']) === 'saldo') {
                WalletService::mutate($pdo, (int)$user['id'], (int)$tRow['total_amount'], 'refund', 'REFUND-' . $refId, 'Refund otomatis transaksi gagal ' . $refId, $refId, 'system');
                $pdo->prepare('UPDATE transactions SET status = "refunded", payment_status = "refunded" WHERE id = :id')->execute([':id' => $trxId]);
            }
            if (class_exists('NotificationDispatcher')) {
                NotificationDispatcher::dispatch($pdo, 'trx_failed', [
                    'title' => 'Transaksi Gagal',
                    'body' => $product['name'] . ' (' . $refId . ') gagal diproses dan saldo telah dikembalikan.',
                    'target_type' => 'user',
                    'target_id' => (int)$user['id'],
                    'target_page_id' => 'riwayat',
                    'channel_id' => 'transactions',
                ]);
            }
        } elseif ($res['status'] === 'success' && $user) {
            $pChk = $pdo->prepare('SELECT COUNT(*) FROM points WHERE user_id = :uid AND reference_id = :ref AND delta > 0');
            $pChk->execute([':uid' => (int)$user['id'], ':ref' => $refId]);
            if ((int)$pChk->fetchColumn() === 0) {
                $pts = max(1, (int)floor((int)$product['selling_price'] / 5000) * (int)round((float)($user['points_multiplier'] ?? 1)));
                $pdo->beginTransaction();
                try {
                    WalletService::addPoints($pdo, (int)$user['id'], $pts, 'Reward transaksi ' . $refId, $refId);
                    $pdo->commit();
                } catch (Throwable) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                }
            }
            if (class_exists('NotificationDispatcher')) {
                NotificationDispatcher::dispatch($pdo, 'trx_success', [
                    'title' => 'Transaksi Berhasil',
                    'body' => $product['name'] . ' (' . $refId . ') berhasil.' . (!empty($res['serial_number']) ? ' SN: ' . $res['serial_number'] : ''),
                    'target_type' => 'user',
                    'target_id' => (int)$user['id'],
                    'target_page_id' => 'riwayat',
                    'channel_id' => 'transactions',
                ]);
            }
        } elseif ($user && class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, 'trx_pending', [
                'title' => 'Transaksi Diproses',
                'body' => $product['name'] . ' (' . $refId . ') sedang diproses.',
                'target_type' => 'user',
                'target_id' => (int)$user['id'],
                'target_page_id' => 'riwayat',
                'channel_id' => 'transactions',
            ]);
        }
    }

    /** POST /api/v1/callbacks/digiflazz */
    public static function digiflazzCallback(PDO $pdo): never
    {
        $raw = file_get_contents('php://input') ?: '';
        $cfg = DigiflazzService::getConfig($pdo);
        $sig = $_SERVER['HTTP_X_HUB_SIGNATURE'] ?? '';
        if (!$cfg || !DigiflazzService::verifyWebhookSignature($raw, (string)$cfg['webhook_secret'], $sig)) {
            Response::error('Invalid webhook signature', 'INVALID_SIGNATURE', 401);
        }
        $decoded = json_decode($raw, true);
        $data = $decoded['data'] ?? [];
        $refId = trim((string)($data['ref_id'] ?? ''));
        if ($refId !== '') {
            self::applyProviderCallback($pdo, $refId, strtolower((string)($data['status'] ?? '')), (string)($data['sn'] ?? ''), (string)($data['message'] ?? ''), $raw);
        }
        Response::ok(['received' => true]);
    }

    /** GET/POST /api/v1/callbacks/okeconnect */
    public static function okeconnectCallback(PDO $pdo): never
    {
        $cfg = OkeConnectService::getConfig($pdo);
        $secret = trim((string)($_GET['secret'] ?? $_POST['secret'] ?? ''));
        if (!$cfg || trim((string)$cfg['webhook_secret']) === '' || !hash_equals((string)$cfg['webhook_secret'], $secret)) {
            Response::error('Invalid callback secret', 'INVALID_SECRET', 401);
        }
        $msg = trim((string)($_GET['message'] ?? $_POST['message'] ?? ''));
        $refId = trim((string)($_GET['refid'] ?? $_POST['refid'] ?? ''));
        if ($refId !== '') {
            $lower = strtolower($msg);
            if (
                str_contains($lower, 'gagal')
                || str_contains($lower, 'salah')
                || str_contains($lower, 'saldo tidak cukup')
                || str_contains($lower, 'dibatalkan')
                || str_contains($lower, 'failed')
            ) {
                $st = 'gagal';
            } elseif (str_contains($lower, 'sukses') || str_contains($lower, 'berhasil') || str_contains($lower, 'success')) {
                $st = 'sukses';
            } else {
                $st = 'pending';
            }
            $sn = preg_match('/SN[:\s]*([^\s,.;]+)/i', $msg, $m) ? $m[1] : '';
            self::applyProviderCallback($pdo, $refId, $st, $sn, $msg, $msg);
        }
        Response::ok(['received' => true]);
    }

    private static function applyProviderCallback(PDO $pdo, string $refId, string $rawStatus, string $sn, string $msg, string $rawBody): void
    {
        $notifyPayload = null;
        $notifyType = null;
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM transactions WHERE ref_id = :r LIMIT 1 FOR UPDATE');
            $stmt->execute([':r' => $refId]);
            $trx = $stmt->fetch();
            if (!$trx || in_array($trx['status'], ['success', 'failed', 'refunded', 'cancelled', 'expired'], true)) {
                $pdo->commit();
                return;
            }
            $norm = strtolower(trim($rawStatus));
            $newStatus = in_array($norm, ['sukses', 'success'], true)
                ? 'success'
                : (in_array($norm, ['gagal', 'failed'], true) ? 'failed' : 'pending');

            $pdo->prepare('UPDATE transactions SET status = :st, provider_status = :pst, serial_number = COALESCE(NULLIF(:sn,""), serial_number), customer_message = :msg, provider_raw_response = :raw WHERE id = :id')
                ->execute([':st' => $newStatus, ':pst' => $rawStatus, ':sn' => $sn, ':msg' => mb_substr($msg, 0, 240), ':raw' => mb_substr($rawBody, 0, 1000), ':id' => $trx['id']]);
            $pdo->prepare('INSERT INTO transaction_logs (transaction_id, status_from, status_to, note, actor) VALUES (:tid, :sf, :st, :n, "webhook")')
                ->execute([':tid' => $trx['id'], ':sf' => $trx['status'], ':st' => $newStatus, ':n' => $msg]);

            if ($newStatus === 'failed' && !empty($trx['user_id']) && strtolower((string)$trx['payment_method_code']) === 'saldo') {
                WalletService::mutate($pdo, (int)$trx['user_id'], (int)$trx['total_amount'], 'refund', 'REFUND-' . $refId, 'Refund webhook gagal ' . $refId, $refId, 'webhook');
                $pdo->prepare('UPDATE transactions SET status = "refunded", payment_status = "refunded", refunded_at = COALESCE(refunded_at, NOW()) WHERE id = :id')
                    ->execute([':id' => $trx['id']]);
                $notifyType = 'trx_failed';
                $notifyPayload = [
                    'title' => 'Transaksi Gagal (Saldo Kembali)',
                    'body' => $trx['product_name'] . ' (' . $refId . ') gagal. Saldo Rp ' . number_format((float)$trx['total_amount'], 0, ',', '.') . ' dikembalikan.',
                    'target_type' => 'user',
                    'target_id' => (int)$trx['user_id'],
                    'target_page_id' => 'riwayat',
                    'channel_id' => 'transactions',
                ];
            } elseif ($newStatus === 'success' && !empty($trx['user_id'])) {
                $pChk = $pdo->prepare('SELECT COUNT(*) FROM points WHERE user_id = :uid AND reference_id = :ref AND delta > 0');
                $pChk->execute([':uid' => (int)$trx['user_id'], ':ref' => $refId]);
                if ((int)$pChk->fetchColumn() === 0) {
                    $mStmt = $pdo->prepare('SELECT COALESCE(m.points_multiplier, 1) FROM users u LEFT JOIN memberships m ON m.id = u.membership_id WHERE u.id = :uid LIMIT 1');
                    $mStmt->execute([':uid' => (int)$trx['user_id']]);
                    $mult = max(1, (int)round((float)($mStmt->fetchColumn() ?: 1)));
                    $pts = max(1, (int)floor((int)$trx['selling_price'] / 5000) * $mult);
                    WalletService::addPoints($pdo, (int)$trx['user_id'], $pts, 'Reward transaksi ' . $refId, $refId);
                }
                $notifyType = 'trx_success';
                $notifyPayload = [
                    'title' => 'Transaksi Berhasil',
                    'body' => $trx['product_name'] . ' (' . $refId . ') berhasil.' . ($sn !== '' ? ' SN: ' . $sn : ''),
                    'target_type' => 'user',
                    'target_id' => (int)$trx['user_id'],
                    'target_page_id' => 'riwayat',
                    'channel_id' => 'transactions',
                ];
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Security::logError($pdo, 'provider_callback', $e->getMessage(), ['ref_id' => $refId]);
            return;
        }

        if ($notifyType !== null && $notifyPayload !== null && class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, $notifyType, $notifyPayload);
        }
    }

    /** POST /api/v1/callbacks/payment-gateway — Automated Top Up & VA/QRIS Payment Webhook */
    public static function paymentGatewayCallback(PDO $pdo): never
    {
        $raw = file_get_contents('php://input') ?: '';
        $secret = AuthMiddleware::getSettingRaw($pdo, 'payment_gateway_webhook_secret');
        if ($secret === '') {
            Response::error('Webhook Payment Gateway belum dikonfigurasi oleh admin', 'WEBHOOK_NOT_CONFIGURED', 503);
        }

        $sigHeader = trim((string)($_SERVER['HTTP_X_SIGNATURE'] ?? $_SERVER['HTTP_X_CALLBACK_SIGNATURE'] ?? ''));
        $sigClean = preg_replace('/^sha256=/i', '', $sigHeader);
        $expectedHmac = hash_hmac('sha256', $raw, $secret);

        if ($sigClean === '' || !hash_equals($expectedHmac, strtolower($sigClean))) {
            Response::error('Tanda tangan webhook payment gateway tidak valid', 'INVALID_GATEWAY_SIGNATURE', 401);
        }

        $b = json_decode($raw, true);
        if (!is_array($b)) {
            Response::error('Payload JSON webhook tidak valid', 'INVALID_WEBHOOK_JSON', 400);
        }

        $topupCode = trim((string)($b['topup_code'] ?? $b['merchant_ref'] ?? $b['reference_id'] ?? ''));
        $gwStatus = strtolower(trim((string)($b['status'] ?? '')));
        $payRef = trim((string)($b['payment_reference'] ?? $b['trx_id'] ?? $b['reference'] ?? ''));
        $paidAmt = isset($b['paid_amount']) ? (int)$b['paid_amount'] : null;

        if ($topupCode === '') {
            Response::error('topup_code wajib disertakan', 'MISSING_TOPUP_CODE', 422);
        }

        $pdo->beginTransaction();
        $notifId = null;
        $walletRes = null;
        $finalStatus = '';
        try {
            $stmt = $pdo->prepare('SELECT * FROM topups WHERE topup_code = :c FOR UPDATE');
            $stmt->execute([':c' => $topupCode]);
            $topup = $stmt->fetch();
            if (!$topup) {
                $pdo->rollBack();
                Response::error('Invoice top up tidak ditemukan', 'TOPUP_NOT_FOUND', 404);
            }
            if ($topup['status'] === 'approved') {
                $pdo->commit();
                Response::ok(['idempotent' => true, 'topup_code' => $topupCode, 'status' => 'approved'], 'Top up sudah diproses sebelumnya');
            }
            if (!in_array($topup['status'], ['pending', 'waiting_confirmation', 'processing'], true)) {
                $pdo->rollBack();
                Response::error('Top up sudah berstatus ' . $topup['status'], 'INVALID_TOPUP_STATE', 409);
            }

            if (in_array($gwStatus, ['paid', 'settled', 'success'], true)) {
                if ($paidAmt !== null && $paidAmt < (int)$topup['amount']) {
                    $pdo->rollBack();
                    Response::error('Nominal pembayaran gateway lebih kecil dari nominal top up', 'AMOUNT_MISMATCH', 422);
                }
                $finalStatus = 'approved';
                $pdo->prepare(
                    'UPDATE topups SET status = "approved", payment_reference = COALESCE(NULLIF(:pr, ""), payment_reference),
                     admin_note = "Konfirmasi otomatis Payment Gateway", approved_at = NOW() WHERE id = :id'
                )->execute([':pr' => mb_substr($payRef, 0, 120), ':id' => $topup['id']]);

                try {
                    $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, :sf, "approved", :n, "gateway")')
                        ->execute([':tid' => $topup['id'], ':sf' => $topup['status'], ':n' => 'Lunas otomatis via Payment Gateway (' . ($payRef ?: $topupCode) . ')']);
                } catch (Throwable) {
                }

                $walletRes = WalletService::mutate(
                    $pdo,
                    (int)$topup['user_id'],
                    (int)$topup['amount'],
                    'topup',
                    'TOPUP-' . $topup['topup_code'],
                    'Top Up Auto ' . $topup['topup_code'],
                    $topup['topup_code'],
                    'gateway'
                );

                $pdo->prepare(
                    'INSERT INTO notifications (target_type, target_id, title, body, channel_id, target_page_id, fcm_status)
                     VALUES ("user", :uid, "Top Up Otomatis Berhasil", :body, "transactions", "beranda", "queued")'
                )->execute([
                    ':uid' => $topup['user_id'],
                    ':body' => 'Top Up ' . $topup['topup_code'] . ' sebesar Rp ' . number_format((float)$topup['amount'], 0, ',', '.') . ' telah masuk otomatis ke dompet Anda.',
                ]);
                $notifId = (int)$pdo->lastInsertId();
            } elseif (in_array($gwStatus, ['expired', 'failed', 'cancelled'], true)) {
                $finalStatus = $gwStatus === 'expired' ? 'expired' : 'rejected';
                $pdo->prepare('UPDATE topups SET status = :st, admin_note = "Ditutup oleh webhook payment gateway" WHERE id = :id')
                    ->execute([':st' => $finalStatus, ':id' => $topup['id']]);
            } else {
                $pdo->rollBack();
                Response::error('Status webhook gateway tidak dikenal: ' . $gwStatus, 'UNKNOWN_GATEWAY_STATUS', 422);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Security::logError($pdo, 'gateway_callback', $e->getMessage(), ['topup_code' => $topupCode]);
            Response::error('Gagal memproses callback payment gateway', 'GATEWAY_CALLBACK_FAILED', 500);
        }

        if ($notifId !== null) {
            $nStmt = $pdo->prepare('SELECT * FROM notifications WHERE id = :id LIMIT 1');
            $nStmt->execute([':id' => $notifId]);
            if ($nRow = $nStmt->fetch()) {
                FcmService::sendNotification($pdo, $nRow);
            }
        }

        Response::ok([
            'topup_code' => $topupCode,
            'status' => $finalStatus,
            'balance_after' => $walletRes['balance_after'] ?? null,
        ], 'Webhook payment gateway berhasil diproses');
    }
}
