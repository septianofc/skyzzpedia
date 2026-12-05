<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Categories, Products, Checkout/Transactions, Wallet & Top Up Controller
 */
class TransactionController
{
    public static function getCategories(PDO $pdo): never
    {
        $rows = $pdo->query(
            'SELECT id, name, slug, icon_name, icon_url, input_type, input_label, sort_order
             FROM categories WHERE enabled = 1 ORDER BY sort_order ASC, id ASC'
        )->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['sort_order'] = (int)$r['sort_order'];
        }
        Response::ok($rows, 'Kategori berhasil dimuat');
    }

    public static function getProducts(PDO $pdo, ?int $categoryId = null): never
    {
        $search = trim((string)($_GET['q'] ?? ''));
        $popular = isset($_GET['popular']) ? (int)$_GET['popular'] : 0;

        $sql = 'SELECT p.id, p.category_id, c.name AS category_name, p.code, p.name, p.description,
                       p.image_url, p.selling_price, p.commission, p.stock, p.is_popular, p.status
                FROM products p
                INNER JOIN categories c ON c.id = p.category_id
                WHERE p.status = "active" AND c.enabled = 1';
        $params = [];

        if ($categoryId !== null && $categoryId > 0) {
            $sql .= ' AND p.category_id = :cid';
            $params[':cid'] = $categoryId;
        }
        if ($popular === 1) {
            $sql .= ' AND p.is_popular = 1';
        }
        if ($search !== '') {
            $sql .= ' AND (p.name LIKE :q1 OR p.code LIKE :q2 OR p.description LIKE :q3)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }
        $sql .= ' ORDER BY p.is_popular DESC, p.selling_price ASC LIMIT 200';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['category_id'] = (int)$r['category_id'];
            $r['selling_price'] = (int)$r['selling_price'];
            $r['commission'] = (int)$r['commission'];
            $r['stock'] = (int)$r['stock'];
            $r['is_popular'] = (int)$r['is_popular'] === 1;
        }
        Response::ok($rows, 'Daftar produk berhasil dimuat');
    }

    public static function createTransaction(PDO $pdo): never
    {
        $app = AuthMiddleware::getApplication($pdo);
        $settings = $app['settings'];
        $member = AuthMiddleware::optionalMember($pdo);
        $body = Response::jsonBody();

        $productId = (int)($body['product_id'] ?? 0);
        $destination = trim((string)($body['destination'] ?? ''));
        $paymentCode = strtoupper(trim((string)($body['payment_method_code'] ?? 'SALDO')));
        $guestToken = trim((string)($body['guest_token'] ?? ''));
        $deviceUuid = trim((string)($body['device_uuid'] ?? 'android'));
        $idempotencyKey = trim((string)($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? ($body['idempotency_key'] ?? '')));

        if ($productId <= 0 || $destination === '') {
            Response::error('Produk dan nomor tujuan wajib diisi.', 'VALIDATION_ERROR', 422);
        }

        if ($member === null && empty($settings['guest_can_transact'])) {
            Response::error('Silakan login terlebih dahulu untuk bertransaksi.', 'LOGIN_REQUIRED', 401);
        }

        if ($paymentCode === 'SALDO' && $member === null) {
            Response::error('Mode tamu tidak dapat menggunakan saldo member. Silakan login atau pilih QRIS/Transfer.', 'GUEST_WALLET_BLOCKED', 403);
        }

        if ($idempotencyKey !== '') {
            $existingStmt = $pdo->prepare('SELECT * FROM transactions WHERE idempotency_key = :ik LIMIT 1');
            $existingStmt->execute([':ik' => $idempotencyKey]);
            if ($existing = $existingStmt->fetch()) {
                Response::ok($existing, 'Transaksi idempoten ditemukan');
            }
        }

        $pStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id AND status = "active" LIMIT 1');
        $pStmt->execute([':id' => $productId]);
        $product = $pStmt->fetch();
        if (!$product) {
            Response::error('Produk tidak tersedia atau sedang gangguan.', 'PRODUCT_UNAVAILABLE', 404);
        }

        $pmStmt = $pdo->prepare('SELECT * FROM payment_methods WHERE code = :c AND enabled = 1 AND allow_checkout = 1 LIMIT 1');
        $pmStmt->execute([':c' => $paymentCode]);
        $pm = $pmStmt->fetch();
        if (!$pm) {
            Response::error('Metode pembayaran tidak tersedia.', 'PAYMENT_METHOD_INVALID', 400);
        }

        $sellingPrice = (int)$product['selling_price'];
        $discount = 0;
        if ($member !== null && (float)$member['discount_percent'] > 0) {
            $discount = (int)floor($sellingPrice * ((float)$member['discount_percent'] / 100));
        }
        $adminFee = (int)$pm['admin_fee'];
        $uniqueCode = ($paymentCode !== 'SALDO' && !empty($settings['unique_order_code'])) ? random_int(11, 299) : 0;
        $totalAmount = max(100, $sellingPrice - $discount + $adminFee + $uniqueCode);
        $refId = Security::generateRefId('TRX');

        // Wallet payment check: if insufficient balance, return structured topup prompt payload
        if ($paymentCode === 'SALDO') {
            $currentBalance = (int)$member['balance'];
            if ($currentBalance < $totalAmount) {
                $shortfall = $totalAmount - $currentBalance;
                // Create waiting_payment transaction so user can link a topup to auto-process it!
                $ins = $pdo->prepare(
                    'INSERT INTO transactions (ref_id, idempotency_key, member_id, device_uuid, product_id, product_code, product_name, destination, capital_price, selling_price, discount_amount, admin_fee, unique_code, total_amount, payment_method_code, payment_status, provider, status, customer_message, expires_at)
                     VALUES (:ref, :ik, :mid, :du, :pid, :pcode, :pname, :dest, :cap, :sell, :disc, :fee, 0, :tot, "SALDO", "unpaid", :prov, "waiting_payment", "Menunggu Top Up saldo untuk diproses otomatis.", DATE_ADD(NOW(), INTERVAL 30 MINUTE))'
                );
                $ins->execute([
                    ':ref' => $refId,
                    ':ik' => $idempotencyKey !== '' ? $idempotencyKey : null,
                    ':mid' => $member['id'],
                    ':du' => $deviceUuid,
                    ':pid' => $product['id'],
                    ':pcode' => $product['code'],
                    ':pname' => $product['name'],
                    ':dest' => $destination,
                    ':cap' => (int)$product['capital_price'],
                    ':sell' => $sellingPrice,
                    ':disc' => $discount,
                    ':fee' => $adminFee,
                    ':tot' => $totalAmount,
                    ':prov' => $product['provider'],
                ]);

                Response::ok([
                    'insufficient_balance' => true,
                    'current_balance' => $currentBalance,
                    'required_amount' => $totalAmount,
                    'shortfall' => $shortfall,
                    'linked_transaction_ref' => $refId,
                    'message' => 'Saldo tidak mencukupi. Top Up minimal Rp ' . number_format($shortfall, 0, ',', '.') . ' agar transaksi ini diproses otomatis saat ACC.',
                ], 'Saldo tidak mencukupi', 200);
            }

            // Deduct atomically and dispatch to H2H provider
            $pdo->prepare(
                'INSERT INTO transactions (ref_id, idempotency_key, member_id, device_uuid, product_id, product_code, product_name, destination, capital_price, selling_price, discount_amount, admin_fee, unique_code, total_amount, payment_method_code, payment_status, provider, status, customer_message)
                 VALUES (:ref, :ik, :mid, :du, :pid, :pcode, :pname, :dest, :cap, :sell, :disc, :fee, 0, :tot, "SALDO", "paid", :prov, "processing", "Memproses ke provider...")'
            )->execute([
                ':ref' => $refId,
                ':ik' => $idempotencyKey !== '' ? $idempotencyKey : null,
                ':mid' => $member['id'],
                ':du' => $deviceUuid,
                ':pid' => $product['id'],
                ':pcode' => $product['code'],
                ':pname' => $product['name'],
                ':dest' => $destination,
                ':cap' => (int)$product['capital_price'],
                ':sell' => $sellingPrice,
                ':disc' => $discount,
                ':fee' => $adminFee,
                ':tot' => $totalAmount,
                ':prov' => $product['provider'],
            ]);
            $trxId = (int)$pdo->lastInsertId();

            WalletService::mutate(
                $pdo,
                (int)$member['id'],
                -$totalAmount,
                'debit_trx',
                'TRX-DEBIT-' . $refId,
                "Pembelian {$product['name']} ({$destination})",
                $refId,
                'member:' . $member['id']
            );

            $finalTrx = self::dispatchToProvider($pdo, $trxId);
            Response::ok($finalTrx, 'Transaksi diproses', 201);
        }

        // Manual / QRIS / Bank Transfer checkout (also available for Guests)
        $autoCancel = max(10, (int)($settings['auto_cancel_minutes'] ?? 30));
        $pdo->prepare(
            'INSERT INTO transactions (ref_id, idempotency_key, member_id, guest_token, device_uuid, product_id, product_code, product_name, destination, capital_price, selling_price, discount_amount, admin_fee, unique_code, total_amount, payment_method_code, payment_status, provider, status, customer_message, expires_at)
             VALUES (:ref, :ik, :mid, :gt, :du, :pid, :pcode, :pname, :dest, :cap, :sell, :disc, :fee, :uc, :tot, :pm, "unpaid", :prov, "waiting_payment", "Silakan lakukan pembayaran sesuai nominal lalu unggah bukti bayar.", DATE_ADD(NOW(), INTERVAL :mins MINUTE))'
        )->execute([
            ':ref' => $refId,
            ':ik' => $idempotencyKey !== '' ? $idempotencyKey : null,
            ':mid' => $member ? $member['id'] : null,
            ':gt' => $member === null ? ($guestToken ?: Security::generateToken(16)) : null,
            ':du' => $deviceUuid,
            ':pid' => $product['id'],
            ':pcode' => $product['code'],
            ':pname' => $product['name'],
            ':dest' => $destination,
            ':cap' => (int)$product['capital_price'],
            ':sell' => $sellingPrice,
            ':disc' => $discount,
            ':fee' => $adminFee,
            ':uc' => $uniqueCode,
            ':tot' => $totalAmount,
            ':pm' => $paymentCode,
            ':prov' => $product['provider'],
            ':mins' => $autoCancel,
        ]);
        $trxId = (int)$pdo->lastInsertId();
        $stmt = $pdo->prepare('SELECT * FROM transactions WHERE id = :id');
        $stmt->execute([':id' => $trxId]);
        $trx = $stmt->fetch();
        $trx['payment_info'] = $pm;

        Response::ok($trx, 'Invoice transaksi berhasil dibuat', 201);
    }

    public static function dispatchToProvider(PDO $pdo, int $trxId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM transactions WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $trxId]);
        $trx = $stmt->fetch();
        if (!$trx) {
            throw new RuntimeException('Transaksi tidak ditemukan');
        }
        $pStmt = $pdo->prepare('SELECT * FROM products WHERE id = :pid LIMIT 1');
        $pStmt->execute([':pid' => $trx['product_id']]);
        $product = $pStmt->fetch();

        $provider = strtolower((string)$trx['provider']);
        if ($provider === 'okeconnect') {
            $res = OkeConnectService::sendTransaction($pdo, $trx, $product);
        } elseif ($provider === 'digiflazz') {
            $res = DigiflazzService::sendTransaction($pdo, $trx, $product);
        } else {
            $res = [
                'status' => 'pending',
                'provider_status' => 'manual_queue',
                'serial_number' => null,
                'customer_message' => 'Pesanan masuk antrean proses manual admin.',
                'raw' => 'manual',
            ];
        }

        $pdo->prepare(
            'UPDATE transactions
             SET status = :st, provider_status = :pst, serial_number = :sn,
                 customer_message = :cm, provider_raw_response = :raw
             WHERE id = :id'
        )->execute([
            ':st' => $res['status'],
            ':pst' => $res['provider_status'],
            ':sn' => $res['serial_number'],
            ':cm' => $res['customer_message'],
            ':raw' => mb_substr((string)$res['raw'], 0, 4000),
            ':id' => $trxId,
        ]);

        // Auto-refund ONLY on definitive FAILED status (never on pending_review!)
        if ($res['status'] === 'failed' && !empty($trx['member_id']) && $trx['payment_status'] === 'paid') {
            WalletService::mutate(
                $pdo,
                (int)$trx['member_id'],
                (int)$trx['total_amount'],
                'refund',
                'TRX-REFUND-' . $trx['ref_id'],
                "Refund otomatis transaksi gagal {$trx['ref_id']}",
                $trx['ref_id'],
                'provider_auto_refund'
            );
            $pdo->prepare("UPDATE transactions SET status = 'refunded', payment_status = 'refunded' WHERE id = :id")
                ->execute([':id' => $trxId]);
        }

        // Reward points on success
        if ($res['status'] === 'success' && !empty($trx['member_id'])) {
            $earnedPts = max(1, (int)floor((int)$trx['total_amount'] / 10000) * 5);
            WalletService::addPoints($pdo, (int)$trx['member_id'], $earnedPts, "Bonus transaksi {$trx['ref_id']}", $trx['ref_id']);
        }

        $finalStmt = $pdo->prepare('SELECT * FROM transactions WHERE id = :id LIMIT 1');
        $finalStmt->execute([':id' => $trxId]);
        return $finalStmt->fetch() ?: $trx;
    }

    public static function getHistory(PDO $pdo): never
    {
        $member = AuthMiddleware::optionalMember($pdo);
        $guestToken = trim((string)($_GET['guest_token'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));

        if ($member) {
            $sql = 'SELECT * FROM transactions WHERE member_id = :mid';
            $params = [':mid' => $member['id']];
        } elseif ($guestToken !== '') {
            $sql = 'SELECT * FROM transactions WHERE guest_token = :gt';
            $params = [':gt' => $guestToken];
        } else {
            Response::ok([], 'Riwayat transaksi kosong');
        }

        if ($status !== '' && $status !== 'all') {
            $sql .= ' AND status = :st';
            $params[':st'] = $status;
        }
        $sql .= ' ORDER BY id DESC LIMIT 100';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        Response::ok($stmt->fetchAll(), 'Riwayat transaksi berhasil dimuat');
    }

    public static function getRecap(PDO $pdo): never
    {
        $member = AuthMiddleware::requireMember($pdo);
        $period = trim((string)($_GET['period'] ?? 'month')); // today | month | all
        $dateClause = '';
        if ($period === 'today') {
            $dateClause = ' AND DATE(created_at) = CURDATE()';
        } elseif ($period === 'month') {
            $dateClause = ' AND YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())';
        }

        $stmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total_count,
                SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) AS success_count,
                SUM(CASE WHEN status IN ('pending','processing','waiting_payment','waiting_confirmation','pending_review') THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN status IN ('failed','cancelled','refunded') THEN 1 ELSE 0 END) AS failed_count,
                COALESCE(SUM(CASE WHEN status = 'success' THEN total_amount ELSE 0 END), 0) AS total_spent
             FROM transactions WHERE member_id = :mid {$dateClause}"
        );
        $stmt->execute([':mid' => $member['id']]);
        $summary = $stmt->fetch();

        Response::ok([
            'period' => $period,
            'total_count' => (int)$summary['total_count'],
            'success_count' => (int)$summary['success_count'],
            'pending_count' => (int)$summary['pending_count'],
            'failed_count' => (int)$summary['failed_count'],
            'total_spent' => (int)$summary['total_spent'],
            'current_balance' => (int)$member['balance'],
            'points' => (int)$member['points'],
        ], 'Rekap transaksi berhasil dimuat');
    }

    public static function createTopup(PDO $pdo): never
    {
        $member = AuthMiddleware::requireMember($pdo);
        $app = AuthMiddleware::getApplication($pdo);
        $settings = $app['settings'];
        $body = Response::jsonBody();

        $amount = (int)($body['amount'] ?? 0);
        $paymentCode = strtoupper(trim((string)($body['payment_method_code'] ?? 'QRIS')));
        $linkedRef = trim((string)($body['linked_transaction_ref'] ?? ''));

        $pmStmt = $pdo->prepare('SELECT * FROM payment_methods WHERE code = :c AND enabled = 1 AND allow_topup = 1 LIMIT 1');
        $pmStmt->execute([':c' => $paymentCode]);
        $pm = $pmStmt->fetch();
        if (!$pm) {
            Response::error('Metode Top Up tidak valid.', 'INVALID_TOPUP_METHOD', 400);
        }
        if ($amount < (int)$pm['min_amount'] || $amount > (int)$pm['max_amount']) {
            Response::error('Nominal top up di luar batas ketentuan (Rp ' . number_format((float)$pm['min_amount']) . ' - Rp ' . number_format((float)$pm['max_amount']) . ').', 'INVALID_AMOUNT', 422);
        }

        if (!empty($settings['prevent_double_topup'])) {
            $dup = $pdo->prepare("SELECT id FROM topups WHERE member_id = :mid AND status IN ('pending','waiting_confirmation') AND created_at > DATE_SUB(NOW(), INTERVAL 2 MINUTE) LIMIT 1");
            $dup->execute([':mid' => $member['id']]);
            if ($dup->fetch()) {
                Response::error('Anda masih memiliki permintaan top up aktif. Mohon selesaikan atau tunggu 2 menit.', 'DOUBLE_TOPUP_PREVENTED', 429);
            }
        }

        $adminFee = (int)$pm['admin_fee'];
        $uniqueCode = random_int(11, 499);
        $totalPay = $amount + $adminFee + $uniqueCode;
        $code = Security::generateRefId('TOP');

        $pdo->prepare(
            'INSERT INTO topups (topup_code, member_id, payment_method_code, amount, admin_fee, unique_code, total_pay, status, linked_transaction_ref, expires_at)
             VALUES (:code, :mid, :pm, :amt, :fee, :uc, :tot, "pending", :lref, DATE_ADD(NOW(), INTERVAL 60 MINUTE))'
        )->execute([
            ':code' => $code,
            ':mid' => $member['id'],
            ':pm' => $paymentCode,
            ':amt' => $amount,
            ':fee' => $adminFee,
            ':uc' => $uniqueCode,
            ':tot' => $totalPay,
            ':lref' => $linkedRef !== '' ? $linkedRef : null,
        ]);

        $id = (int)$pdo->lastInsertId();
        $stmt = $pdo->prepare('SELECT * FROM topups WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        $row['payment_info'] = $pm;

        Response::ok($row, 'Permintaan Top Up berhasil dibuat', 201);
    }

    public static function uploadTopupProof(PDO $pdo, int $topupId): never
    {
        $member = AuthMiddleware::requireMember($pdo);
        $stmt = $pdo->prepare('SELECT * FROM topups WHERE id = :id AND member_id = :mid LIMIT 1');
        $stmt->execute([':id' => $topupId, ':mid' => $member['id']]);
        $topup = $stmt->fetch();
        if (!$topup) {
            Response::error('Data Top Up tidak ditemukan.', 'TOPUP_NOT_FOUND', 404);
        }
        if (empty($_FILES['proof'])) {
            Response::error('File bukti transfer (field: proof) wajib diunggah.', 'PROOF_REQUIRED', 422);
        }

        $savedPath = Security::saveUploadedImage($_FILES['proof'], 'proofs');
        $pdo->prepare("UPDATE topups SET proof_image_url = :url, status = 'waiting_confirmation' WHERE id = :id")
            ->execute([':url' => $savedPath, ':id' => $topupId]);

        Response::ok([
            'id' => $topupId,
            'proof_image_url' => $savedPath,
            'status' => 'waiting_confirmation',
        ], 'Bukti transfer berhasil diunggah dan menunggu konfirmasi admin.');
    }

    public static function getWalletHistory(PDO $pdo): never
    {
        $member = AuthMiddleware::requireMember($pdo);
        $ledger = $pdo->prepare('SELECT * FROM wallet_transactions WHERE member_id = :mid ORDER BY id DESC LIMIT 100');
        $ledger->execute([':mid' => $member['id']]);
        $topups = $pdo->prepare('SELECT * FROM topups WHERE member_id = :mid ORDER BY id DESC LIMIT 50');
        $topups->execute([':mid' => $member['id']]);

        Response::ok([
            'balance' => (int)$member['balance'],
            'points' => (int)$member['points'],
            'ledger' => $ledger->fetchAll(),
            'topups' => $topups->fetchAll(),
        ], 'Mutasi saldo berhasil dimuat');
    }

    public static function convertPoints(PDO $pdo): never
    {
        $member = AuthMiddleware::requireMember($pdo);
        $app = AuthMiddleware::getApplication($pdo);
        $rate = max(1, (int)($app['settings']['point_to_rupiah'] ?? 10));
        $body = Response::jsonBody();
        $pointsToConvert = (int)($body['points'] ?? 0);

        if ($pointsToConvert < 10 || $pointsToConvert > (int)$member['points']) {
            Response::error('Minimal penukaran 10 poin dan tidak boleh melebihi poin Anda.', 'INVALID_POINTS', 422);
        }

        $rupiah = $pointsToConvert * $rate;
        $ref = Security::generateRefId('PTS');

        $pdo->beginTransaction();
        try {
            $remaining = WalletService::addPoints($pdo, (int)$member['id'], -$pointsToConvert, "Tukar {$pointsToConvert} poin ke saldo", $ref);
            $wallet = WalletService::mutate($pdo, (int)$member['id'], $rupiah, 'point_convert', 'PTS-CVT-' . $ref, "Konversi {$pointsToConvert} poin menjadi Rp " . number_format($rupiah), $ref, 'member:' . $member['id']);
            $pdo->commit();
            Response::ok(['balance' => $wallet['balance_after'], 'points' => $remaining, 'converted_rupiah' => $rupiah], 'Poin berhasil ditukar ke saldo!');
        } catch (Throwable $e) {
            $pdo->rollBack();
            Response::error('Gagal menukar poin: ' . $e->getMessage(), 'POINT_CONVERT_FAILED', 500);
        }
    }
}
