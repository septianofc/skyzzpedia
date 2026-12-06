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
                       p.code, p.name, p.description, p.image_url, p.selling_price, p.stock, p.is_popular, p.status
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
            'SELECT p.*, c.name AS category_name, c.input_type, c.input_label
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

    /** POST /api/v1/transactions */
    public static function createTransaction(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'create_trx', 30);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::optionalUser($pdo);
        $h = AuthMiddleware::getAppHeaders();
        $b = Response::jsonBody();

        $productId = (int)($b['product_id'] ?? 0);
        $destination = trim((string)($b['destination'] ?? ''));
        $payCode = trim((string)($b['payment_method_code'] ?? 'saldo'));
        $trxPin = trim((string)($b['trx_pin'] ?? ''));
        $guestToken = trim((string)($b['guest_token'] ?? ''));
        $idempotencyKey = trim((string)($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? ($b['idempotency_key'] ?? '')));

        if ($productId <= 0 || mb_strlen($destination) < 4 || mb_strlen($destination) > 80) {
            Response::error('Produk dan nomor tujuan wajib diisi dengan benar', 'INVALID_ORDER_INPUT', 422);
        }

        // Idempotency return if already created
        if ($idempotencyKey !== '') {
            $ex = $pdo->prepare('SELECT * FROM transactions WHERE idempotency_key = :k LIMIT 1');
            $ex->execute([':k' => $idempotencyKey]);
            if ($row = $ex->fetch()) {
                Response::ok(['transaction' => $row, 'idempotent' => true], 'Transaksi sudah diproses');
            }
        }

        // Load payment method
        $pmStmt = $pdo->prepare('SELECT * FROM payment_methods WHERE code = :c AND enabled = 1 AND allow_checkout = 1 LIMIT 1');
        $pmStmt->execute([':c' => $payCode]);
        $pm = $pmStmt->fetch();
        if (!$pm) {
            Response::error('Metode pembayaran tidak tersedia', 'INVALID_PAYMENT_METHOD', 400);
        }

        if ($user === null) {
            if (($app['settings']['guest_checkout_enabled'] ?? '1') !== '1') {
                Response::error('Silakan login terlebih dahulu untuk bertransaksi', 'LOGIN_REQUIRED', 401);
            }
            if ((int)$pm['requires_login'] === 1 || $pm['method_type'] === 'wallet') {
                Response::error('Pembayaran dengan Saldo wajib login akun', 'WALLET_REQUIRES_LOGIN', 401);
            }
            if ($guestToken === '') {
                $guestToken = 'GST-' . bin2hex(random_bytes(8));
            }
        } elseif ($pm['method_type'] === 'wallet' && (bool)$user['has_trx_pin'] && ($app['settings']['pin_trx_enabled'] ?? '1') === '1') {
            $pinStmt = $pdo->prepare('SELECT trx_pin_hash FROM users WHERE id = :id LIMIT 1');
            $pinStmt->execute([':id' => $user['id']]);
            if ($trxPin === '' || !Security::verifyPassword($trxPin, (string)$pinStmt->fetchColumn())) {
                Response::error('PIN Transaksi wajib diisi dengan benar', 'INVALID_TRX_PIN', 403);
            }
        }

        // Load product strictly from DB (never trust client price)
        $pStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id AND status = "active" AND stock > 0 LIMIT 1');
        $pStmt->execute([':id' => $productId]);
        $product = $pStmt->fetch();
        if (!$product) {
            Response::error('Produk tidak tersedia atau stok habis', 'PRODUCT_UNAVAILABLE', 404);
        }

        $selling = (int)$product['selling_price'];
        $discount = $user ? (int)floor($selling * ((float)$user['discount_percent'] / 100)) : 0;
        $adminFee = (int)$pm['admin_fee'];
        $uniqueCode = in_array($pm['method_type'], ['qris_static', 'bank_transfer', 'ewallet'], true) ? random_int(11, 499) : 0;
        $totalAmount = max(1, $selling - $discount + $adminFee + $uniqueCode);
        $refId = Security::generateRefId('TRX');

        $isWallet = $pm['method_type'] === 'wallet';
        $initialStatus = $isWallet ? 'processing' : 'waiting_payment';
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
                    ref_id, idempotency_key, user_id, guest_token, device_uuid, category_id, product_id, product_code,
                    product_name, destination, capital_price, selling_price, discount_amount, admin_fee, unique_code,
                    total_amount, payment_method_code, payment_status, provider_code, status, expires_at
                 ) VALUES (
                    :ref, :ikey, :uid, :gtok, :dev, :cid, :pid, :pcode,
                    :pname, :dest, :cap, :sell, :disc, :fee, :uniq,
                    :tot, :pm, :pst, :prov, :st, DATE_ADD(NOW(), INTERVAL 30 MINUTE)
                 )'
            )->execute([
                ':ref' => $refId,
                ':ikey' => $idempotencyKey !== '' ? $idempotencyKey : null,
                ':uid' => $user ? $user['id'] : null,
                ':gtok' => $user ? null : $guestToken,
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
                ':prov' => $product['provider_code'],
                ':st' => $initialStatus,
            ]);
            $trxId = (int)$pdo->lastInsertId();

            $pdo->prepare('INSERT INTO transaction_logs (transaction_id, status_from, status_to, note, actor) VALUES (:tid, NULL, :st, :n, :a)')
                ->execute([':tid' => $trxId, ':st' => $initialStatus, ':n' => 'Transaksi dibuat via ' . $pm['name'], ':a' => $user ? ('user:' . $user['id']) : 'guest']);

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
            Security::logError($pdo, 'create_trx', $e->getMessage());
            Response::error('Terjadi kesalahan sistem saat membuat transaksi', 'TRX_ERROR', 500);
        }

        // If paid immediately with wallet, dispatch to H2H provider right away
        if ($isWallet) {
            self::dispatchToProvider($pdo, $trxId, $product, $refId, $destination, $user);
        }

        $tStmt = $pdo->prepare('SELECT * FROM transactions WHERE id = :id LIMIT 1');
        $tStmt->execute([':id' => $trxId]);
        $trx = $tStmt->fetch();

        Response::ok(array_merge($trx ?: [], [
            'transaction' => $trx,
            'payment_method' => $pm,
            'guest_token' => $user ? null : $guestToken,
        ]), $isWallet ? 'Transaksi sedang diproses' : 'Silakan selesaikan pembayaran', 201);
    }

    /** POST /api/v1/transactions/{ref_id}/proof — Upload manual payment proof for non-wallet checkout */
    public static function uploadTransactionProof(PDO $pdo, string $refId): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        $guestToken = trim((string)($_POST['guest_token'] ?? $_GET['guest_token'] ?? ''));

        $stmt = $pdo->prepare('SELECT * FROM transactions WHERE ref_id = :r LIMIT 1');
        $stmt->execute([':r' => $refId]);
        $trx = $stmt->fetch();
        if (!$trx) {
            Response::error('Transaksi tidak ditemukan', 'TRX_NOT_FOUND', 404);
        }
        $authorized = ($user && (int)$trx['user_id'] === (int)$user['id'])
            || ($guestToken !== '' && $trx['guest_token'] === $guestToken);
        if (!$authorized) {
            Response::error('Akses transaksi ditolak', 'FORBIDDEN', 403);
        }
        if (empty($_FILES['proof'])) {
            Response::error('Foto bukti pembayaran wajib dipilih', 'MISSING_PROOF', 400);
        }

        $path = Security::saveUploadedImage($_FILES['proof'], 'trx_proofs');
        $pdo->prepare('UPDATE transactions SET proof_image_url = :p, status = "waiting_confirmation", payment_status = "waiting_confirmation" WHERE id = :id')
            ->execute([':p' => $path, ':id' => $trx['id']]);
        $pdo->prepare('INSERT INTO transaction_logs (transaction_id, status_from, status_to, note, actor) VALUES (:tid, :sf, "waiting_confirmation", "Bukti bayar diunggah", :a)')
            ->execute([':tid' => $trx['id'], ':sf' => $trx['status'], ':a' => $user ? ('user:' . $user['id']) : 'guest']);

        Response::ok(['proof_image_url' => $path, 'status' => 'waiting_confirmation'], 'Bukti pembayaran berhasil diunggah. Menunggu verifikasi admin.');
    }

    /** GET /api/v1/transactions (supports ?status=&category_id=&date_from=&date_to=&guest_token=) */
    public static function transactions(PDO $pdo): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        $guestToken = trim((string)($_GET['guest_token'] ?? ''));
        if (!$user && $guestToken === '') {
            Response::ok([]);
        }

        $sql = 'SELECT t.id, t.ref_id, t.category_id, c.name AS category_name, t.product_name, t.destination,
                       t.total_amount, t.payment_method_code, t.payment_status, t.status, t.serial_number,
                       t.customer_message, t.proof_image_url, t.created_at
                FROM transactions t
                LEFT JOIN categories c ON c.id = t.category_id
                WHERE ' . ($user ? 't.user_id = :owner' : 't.guest_token = :owner');
        $params = [':owner' => $user ? $user['id'] : $guestToken];

        if (!empty($_GET['status'])) {
            $sql .= ' AND t.status = :st';
            $params[':st'] = trim((string)$_GET['status']);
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
        $sql .= ' ORDER BY t.id DESC LIMIT 100';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        Response::ok($stmt->fetchAll());
    }

    /** GET /api/v1/transactions/{ref_id} */
    public static function transactionDetail(PDO $pdo, string $refId): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        $guestToken = trim((string)($_GET['guest_token'] ?? ''));
        $stmt = $pdo->prepare('SELECT * FROM transactions WHERE ref_id = :r LIMIT 1');
        $stmt->execute([':r' => $refId]);
        $trx = $stmt->fetch();
        if (!$trx) {
            Response::error('Transaksi tidak ditemukan', 'TRX_NOT_FOUND', 404);
        }
        $ok = ($user && (int)$trx['user_id'] === (int)$user['id'])
            || ($guestToken !== '' && $trx['guest_token'] === $guestToken);
        if (!$ok) {
            Response::error('Anda tidak memiliki akses ke transaksi ini', 'FORBIDDEN', 403);
        }
        unset($trx['capital_price'], $trx['provider_raw_response']);
        Response::ok(['transaction' => $trx]);
    }

    /** GET /api/v1/recap */
    public static function recap(PDO $pdo): never
    {
        $user = AuthMiddleware::requireUser($pdo);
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

    /** GET /api/v1/wallet/history */
    public static function walletHistory(PDO $pdo): never
    {
        $user = AuthMiddleware::requireUser($pdo);
        $stmt = $pdo->prepare('SELECT id, type, amount, balance_before, balance_after, reference_id, description, created_at FROM wallet_ledgers WHERE user_id = :uid ORDER BY id DESC LIMIT 100');
        $stmt->execute([':uid' => $user['id']]);
        $topups = $pdo->prepare('SELECT id, topup_code, payment_method_code, amount, admin_fee, unique_code, total_pay, status, proof_image_url, created_at FROM topups WHERE user_id = :uid ORDER BY id DESC LIMIT 30');
        $topups->execute([':uid' => $user['id']]);

        Response::ok([
            'balance' => (int)$user['balance'],
            'points' => (int)$user['points'],
            'ledgers' => $stmt->fetchAll(),
            'topups' => $topups->fetchAll(),
        ]);
    }

    /** POST /api/v1/wallet/topup */
    public static function createTopup(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'create_topup', 20);
        $user = AuthMiddleware::requireUser($pdo);
        $b = Response::jsonBody();

        $amount = (int)($b['amount'] ?? 0);
        $payCode = trim((string)($b['payment_method_code'] ?? 'QRIS'));
        $pmStmt = $pdo->prepare('SELECT * FROM payment_methods WHERE code = :c AND enabled = 1 AND allow_topup = 1 LIMIT 1');
        $pmStmt->execute([':c' => $payCode]);
        $pm = $pmStmt->fetch();
        if (!$pm) {
            Response::error('Metode top up tidak tersedia', 'INVALID_TOPUP_METHOD', 400);
        }
        if ($amount < (int)$pm['min_amount'] || $amount > (int)$pm['max_amount']) {
            Response::error('Nominal top up di luar batas yang diizinkan (Rp ' . number_format((float)$pm['min_amount'], 0, ',', '.') . ' - Rp ' . number_format((float)$pm['max_amount'], 0, ',', '.') . ')', 'INVALID_TOPUP_AMOUNT', 422);
        }

        $fee = (int)$pm['admin_fee'];
        $unique = random_int(11, 499);
        $totalPay = $amount + $fee + $unique;
        $code = Security::generateRefId('TOP');

        $linkedRef = trim((string)($b['linked_transaction_ref'] ?? ''));
        $pdo->prepare(
            'INSERT INTO topups (topup_code, user_id, payment_method_code, amount, admin_fee, unique_code, total_pay, linked_transaction_ref, status, expires_at)
             VALUES (:c, :uid, :pm, :amt, :fee, :uniq, :tot, :lref, "pending", DATE_ADD(NOW(), INTERVAL 2 HOUR))'
        )->execute([
            ':c' => $code,
            ':uid' => $user['id'],
            ':pm' => $pm['code'],
            ':amt' => $amount,
            ':fee' => $fee,
            ':uniq' => $unique,
            ':tot' => $totalPay,
            ':lref' => $linkedRef !== '' ? $linkedRef : null,
        ]);
        $topupId = (int)$pdo->lastInsertId();

        Response::ok([
            'id' => $topupId,
            'topup_code' => $code,
            'amount' => $amount,
            'admin_fee' => $fee,
            'unique_code' => $unique,
            'total_pay' => $totalPay,
            'status' => 'pending',
            'payment_method' => $pm,
        ], 'Permintaan top up berhasil dibuat', 201);
    }

    /** POST /api/v1/wallet/topup/{idOrCode}/proof */
    public static function uploadTopupProof(PDO $pdo, string $topupCode): never
    {
        $user = AuthMiddleware::requireUser($pdo);
        $stmt = ctype_digit($topupCode)
            ? $pdo->prepare('SELECT * FROM topups WHERE id = :c AND user_id = :uid LIMIT 1')
            : $pdo->prepare('SELECT * FROM topups WHERE topup_code = :c AND user_id = :uid LIMIT 1');
        $stmt->execute([':c' => ctype_digit($topupCode) ? (int)$topupCode : $topupCode, ':uid' => $user['id']]);
        $topup = $stmt->fetch();
        if (!$topup) {
            Response::error('Data top up tidak ditemukan', 'TOPUP_NOT_FOUND', 404);
        }
        if (empty($_FILES['proof'])) {
            Response::error('Foto bukti transfer wajib dipilih', 'MISSING_PROOF', 400);
        }
        $path = Security::saveUploadedImage($_FILES['proof'], 'topups');
        $pdo->prepare('UPDATE topups SET proof_image_url = :p, status = "waiting_confirmation" WHERE id = :id')
            ->execute([':p' => $path, ':id' => $topup['id']]);

        Response::ok(['proof_image_url' => $path, 'status' => 'waiting_confirmation'], 'Bukti top up berhasil diunggah');
    }

    /** POST /api/v1/points/convert */
    public static function convertPoints(PDO $pdo): never
    {
        $user = AuthMiddleware::requireUser($pdo);
        $app = AuthMiddleware::getAppConfig($pdo);
        $rate = max(1, (int)($app['settings']['point_to_idr_rate'] ?? 10));
        $b = Response::jsonBody();
        $pts = (int)($b['points'] ?? 0);

        if ($pts < 100) {
            Response::error('Minimal penukaran 100 poin', 'MIN_POINTS', 422);
        }
        if ($pts > (int)$user['points']) {
            Response::error('Jumlah poin tidak mencukupi', 'INSUFFICIENT_POINTS', 400);
        }

        $idrValue = $pts * $rate;
        $ref = Security::generateRefId('PTS');
        $pdo->beginTransaction();
        try {
            WalletService::addPoints($pdo, (int)$user['id'], -$pts, 'Tukar poin ke saldo Rp ' . number_format((float)$idrValue, 0, ',', '.'), $ref);
            $res = WalletService::mutate($pdo, (int)$user['id'], $idrValue, 'point_convert', 'PTSCONV-' . $ref, "Konversi {$pts} poin ke saldo", $ref, 'user:' . $user['id']);
            $pdo->commit();
            Response::ok(['converted_idr' => $idrValue, 'balance_after' => $res['balance_after']], 'Poin berhasil ditukar menjadi saldo');
        } catch (Throwable $e) {
            $pdo->rollBack();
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
        } elseif ($res['status'] === 'success' && $user) {
            $pts = max(1, (int)floor((int)$product['selling_price'] / 5000) * (int)round((float)($user['points_multiplier'] ?? 1)));
            WalletService::addPoints($pdo, (int)$user['id'], $pts, 'Reward transaksi ' . $refId, $refId);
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
            $st = str_contains($lower, 'sukses') ? 'sukses' : (str_contains($lower, 'gagal') ? 'gagal' : 'pending');
            $sn = preg_match('/SN[:\s]*([^\s,.;]+)/i', $msg, $m) ? $m[1] : '';
            self::applyProviderCallback($pdo, $refId, $st, $sn, $msg, $msg);
        }
        Response::ok(['received' => true]);
    }

    private static function applyProviderCallback(PDO $pdo, string $refId, string $rawStatus, string $sn, string $msg, string $rawBody): void
    {
        $stmt = $pdo->prepare('SELECT * FROM transactions WHERE ref_id = :r LIMIT 1');
        $stmt->execute([':r' => $refId]);
        $trx = $stmt->fetch();
        if (!$trx || in_array($trx['status'], ['success', 'refunded'], true)) {
            return;
        }
        $newStatus = $rawStatus === 'sukses' ? 'success' : ($rawStatus === 'gagal' ? 'failed' : 'pending');
        $pdo->prepare('UPDATE transactions SET status = :st, provider_status = :pst, serial_number = COALESCE(NULLIF(:sn,""), serial_number), customer_message = :msg, provider_raw_response = :raw WHERE id = :id')
            ->execute([':st' => $newStatus, ':pst' => $rawStatus, ':sn' => $sn, ':msg' => mb_substr($msg, 0, 240), ':raw' => mb_substr($rawBody, 0, 1000), ':id' => $trx['id']]);
        $pdo->prepare('INSERT INTO transaction_logs (transaction_id, status_from, status_to, note, actor) VALUES (:tid, :sf, :st, :n, "webhook")')
            ->execute([':tid' => $trx['id'], ':sf' => $trx['status'], ':st' => $newStatus, ':n' => $msg]);

        if ($newStatus === 'failed' && !empty($trx['user_id']) && strtolower((string)$trx['payment_method_code']) === 'saldo') {
            WalletService::mutate($pdo, (int)$trx['user_id'], (int)$trx['total_amount'], 'refund', 'REFUND-' . $refId, 'Refund webhook gagal ' . $refId, $refId, 'webhook');
            $pdo->prepare('UPDATE transactions SET status = "refunded", payment_status = "refunded" WHERE id = :id')->execute([':id' => $trx['id']]);
        }
    }
}
