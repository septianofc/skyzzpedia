<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Server-to-Server Closed API Controller
 * Protected strictly by X-Closed-Api-Token (HMAC SHA-256 hash verified via AuthMiddleware::requireClosedApi).
 * Intended ONLY for trusted backend automation, ERP/CRM bridges, billing bots, and server integrations.
 */
class ClosedApiController
{
    /** GET /api/v1/closed/ping */
    public static function ping(PDO $pdo): never
    {
        $client = AuthMiddleware::requireClosedApi($pdo);
        Response::ok([
            'status' => 'ok',
            'actor' => $client['actor'],
            'token_prefix' => $client['prefix'],
            'server_time' => gmdate('Y-m-d\TH:i:s\Z'),
        ], 'Closed API terhubung dan terotorisasi');
    }

    /** GET /api/v1/closed/users?status=&q=&limit=100 */
    public static function listUsers(PDO $pdo): never
    {
        AuthMiddleware::requireClosedApi($pdo);
        $status = trim((string)($_GET['status'] ?? ''));
        $q = trim((string)($_GET['q'] ?? ''));
        $limit = max(1, min(300, (int)($_GET['limit'] ?? 100)));

        $where = ['1=1'];
        $params = [];
        if ($status !== '' && $status !== 'all') {
            $where[] = 'u.status = :st';
            $params[':st'] = $status;
        }
        if ($q !== '') {
            $where[] = '(u.full_name LIKE :q1 OR u.email LIKE :q2 OR COALESCE(u.phone, "") LIKE :q3)';
            $like = '%' . $q . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $sql = 'SELECT u.id, u.full_name, u.email, u.phone, u.referral_code, u.membership_id, u.status,
                       u.suspension_reason, u.suspension_type, u.suspended_at, u.created_at,
                       m.name AS membership_name, COALESCE(w.balance, 0) AS balance, COALESCE(w.points, 0) AS points
                FROM users u
                INNER JOIN memberships m ON m.id = u.membership_id
                LEFT JOIN wallets w ON w.user_id = u.id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY u.id DESC LIMIT ' . $limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        Response::ok($stmt->fetchAll());
    }

    /** GET /api/v1/closed/users/{id} */
    public static function getUser(PDO $pdo, int $id): never
    {
        AuthMiddleware::requireClosedApi($pdo);
        $stmt = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.phone, u.photo_url, u.referral_code, u.membership_id, u.status,
                    u.suspension_reason, u.suspension_type, u.suspended_at, u.created_at,
                    m.name AS membership_name, COALESCE(w.balance, 0) AS balance, COALESCE(w.points, 0) AS points
             FROM users u
             INNER JOIN memberships m ON m.id = u.membership_id
             LEFT JOIN wallets w ON w.user_id = u.id
             WHERE u.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $user = $stmt->fetch();
        if (!$user) {
            Response::error('Pengguna tidak ditemukan', 'USER_NOT_FOUND', 404);
        }
        Response::ok($user);
    }

    /** POST /api/v1/closed/users/{id}/status — Nonaktifkan, Suspend, atau Aktifkan User */
    public static function setUserStatus(PDO $pdo, int $id): never
    {
        AuthMiddleware::requireClosedApi($pdo);
        $b = Response::jsonBody();
        $status = strtolower(trim((string)($b['status'] ?? '')));
        if (!in_array($status, ['active', 'suspended', 'deleted'], true)) {
            Response::error('Status harus salah satu dari: active, suspended, deleted', 'INVALID_USER_STATUS', 422);
        }
        $reason = trim((string)($b['suspension_reason'] ?? $b['reason'] ?? ''));
        $suspType = in_array($b['suspension_type'] ?? 'temporary', ['temporary', 'permanent'], true) ? $b['suspension_type'] : 'temporary';

        $uStmt = $pdo->prepare('SELECT id, email, status FROM users WHERE id = :id LIMIT 1');
        $uStmt->execute([':id' => $id]);
        $user = $uStmt->fetch();
        if (!$user) {
            Response::error('Pengguna tidak ditemukan', 'USER_NOT_FOUND', 404);
        }

        if ($status === 'active') {
            $pdo->prepare('UPDATE users SET status = "active", suspension_reason = NULL, suspension_type = NULL, suspended_at = NULL WHERE id = :id')
                ->execute([':id' => $id]);
        } elseif ($status === 'suspended') {
            $pdo->prepare(
                'UPDATE users SET status = "suspended", suspension_reason = :sr, suspension_type = :st, suspended_at = COALESCE(suspended_at, NOW()) WHERE id = :id'
            )->execute([
                ':sr' => $reason !== '' ? mb_substr($reason, 0, 500) : 'Akun dinonaktifkan melalui Closed API.',
                ':st' => $suspType,
                ':id' => $id,
            ]);
            $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :id')->execute([':id' => $id]);
        } else {
            self::performSafeUserDelete($pdo, $user, $reason ?: 'Dihapus via Closed API');
        }

        AuthMiddleware::logAdmin($pdo, null, 'closed_api_user_status', "User #{$id} -> {$status}");
        Response::ok(['user_id' => $id, 'status' => $status], 'Status akun pengguna berhasil diperbarui');
    }

    /** DELETE /api/v1/closed/users/{id} — Hapus User & Cabut Seluruh Sesi */
    public static function deleteUser(PDO $pdo, int $id): never
    {
        AuthMiddleware::requireClosedApi($pdo);
        $b = Response::jsonBody();
        $reason = trim((string)($b['reason'] ?? 'Dihapus oleh sistem Closed API'));
        $uStmt = $pdo->prepare('SELECT id, email, status FROM users WHERE id = :id LIMIT 1');
        $uStmt->execute([':id' => $id]);
        $user = $uStmt->fetch();
        if (!$user) {
            Response::error('Pengguna tidak ditemukan', 'USER_NOT_FOUND', 404);
        }
        self::performSafeUserDelete($pdo, $user, $reason);
        AuthMiddleware::logAdmin($pdo, null, 'closed_api_user_delete', "Hapus user #{$id}");
        Response::ok(['deleted' => true, 'user_id' => $id, 'status' => 'deleted'], 'Pengguna dihapus (anonimasi PII aman) & seluruh sesi dicabut');
    }

    private static function performSafeUserDelete(PDO $pdo, array $user, string $reason): void
    {
        $uid = (int)$user['id'];
        $anonEmail = 'deleted_' . $uid . '_' . bin2hex(random_bytes(4)) . '@deleted.local';
        $pdo->prepare(
            'UPDATE users SET full_name = "Pengguna Dihapus", email = :em, phone = NULL,
             app_pin_hash = NULL, trx_pin_hash = NULL, status = "deleted",
             suspension_reason = :rs, suspended_at = COALESCE(suspended_at, NOW())
             WHERE id = :id'
        )->execute([
            ':em' => $anonEmail,
            ':rs' => mb_substr($reason, 0, 500),
            ':id' => $uid,
        ]);
        $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :id')->execute([':id' => $uid]);
        $pdo->prepare('DELETE FROM firebase_devices WHERE user_id = :id')->execute([':id' => $uid]);
    }

    /** POST /api/v1/closed/wallets/adjust — Tambah / Kurangi Saldo Member */
    public static function adjustWallet(PDO $pdo): never
    {
        AuthMiddleware::requireClosedApi($pdo);
        $b = Response::jsonBody();
        $userId = (int)($b['user_id'] ?? 0);
        $direction = strtolower(trim((string)($b['direction'] ?? 'credit')));
        if (!in_array($direction, ['credit', 'debit'], true)) {
            Response::error('direction wajib bernilai credit atau debit', 'INVALID_DIRECTION', 422);
        }
        $amount = abs((int)($b['amount'] ?? 0));
        $note = trim((string)($b['note'] ?? 'Penyesuaian saldo via Closed API'));
        $idem = trim((string)($b['idempotency_key'] ?? ''));
        if ($idem === '') {
            $idem = 'CAPI-' . Security::generateRefId('WAL');
        }
        if ($userId <= 0 || $amount <= 0) {
            Response::error('user_id dan amount > 0 wajib diisi', 'INVALID_WALLET_INPUT', 422);
        }

        $uChk = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
        $uChk->execute([':id' => $userId]);
        if (!$uChk->fetchColumn()) {
            Response::error('Pengguna tidak ditemukan', 'USER_NOT_FOUND', 404);
        }

        try {
            $signed = $direction === 'debit' ? -$amount : $amount;
            $res = WalletService::mutate(
                $pdo,
                $userId,
                $signed,
                $direction === 'credit' ? 'admin_credit' : 'admin_debit',
                mb_substr($idem, 0, 100),
                mb_substr($note, 0, 255),
                trim((string)($b['reference_id'] ?? '')) ?: null,
                'closed_api'
            );
            AuthMiddleware::logAdmin($pdo, null, 'closed_api_wallet_adjust', "User #{$userId} {$direction} Rp {$amount} ({$note})");
            Response::ok($res, 'Saldo member berhasil diperbarui via Closed API');
        } catch (RuntimeException $e) {
            Response::error(
                $e->getMessage() === 'SALDO_TIDAK_CUKUP' ? 'Saldo member tidak mencukupi untuk didebit' : $e->getMessage(),
                'WALLET_ADJUST_FAILED',
                400
            );
        }
    }

    /** POST /api/v1/closed/points/adjust — Tambah / Kurangi Poin Member */
    public static function adjustPoints(PDO $pdo): never
    {
        AuthMiddleware::requireClosedApi($pdo);
        $b = Response::jsonBody();
        $userId = (int)($b['user_id'] ?? 0);
        $direction = strtolower(trim((string)($b['direction'] ?? 'credit')));
        if (!in_array($direction, ['credit', 'debit'], true)) {
            Response::error('direction wajib bernilai credit atau debit', 'INVALID_DIRECTION', 422);
        }
        $points = abs((int)($b['points'] ?? $b['amount'] ?? 0));
        $reason = trim((string)($b['reason'] ?? $b['note'] ?? 'Penyesuaian poin via Closed API'));
        if ($userId <= 0 || $points <= 0) {
            Response::error('user_id dan points > 0 wajib diisi', 'INVALID_POINTS_INPUT', 422);
        }

        $uChk = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
        $uChk->execute([':id' => $userId]);
        if (!$uChk->fetchColumn()) {
            Response::error('Pengguna tidak ditemukan', 'USER_NOT_FOUND', 404);
        }

        $pdo->beginTransaction();
        try {
            $signed = $direction === 'debit' ? -$points : $points;
            $after = WalletService::addPoints($pdo, $userId, $signed, mb_substr($reason, 0, 200), trim((string)($b['reference_id'] ?? '')) ?: null);
            $pdo->commit();
            AuthMiddleware::logAdmin($pdo, null, 'closed_api_points_adjust', "User #{$userId} {$direction} {$points} pts ({$reason})");
            Response::ok(['user_id' => $userId, 'points_after' => $after, 'delta' => $signed], 'Poin member berhasil diperbarui via Closed API');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Response::error('Gagal memperbarui poin member', 'POINTS_ADJUST_FAILED', 500);
        }
    }

    /** GET /api/v1/closed/wallet/history?user_id=&type=&q=&limit=100 */
    public static function walletHistory(PDO $pdo): never
    {
        AuthMiddleware::requireClosedApi($pdo);
        $userId = (int)($_GET['user_id'] ?? 0);
        $type = strtolower(trim((string)($_GET['type'] ?? 'all')));
        $q = trim((string)($_GET['q'] ?? ''));
        $limit = max(1, min(300, (int)($_GET['limit'] ?? 100)));

        $where = ['1=1'];
        $params = [];
        if ($userId > 0) {
            $where[] = 'wl.user_id = :uid';
            $params[':uid'] = $userId;
        }
        if ($type === 'credit') {
            $where[] = 'wl.amount > 0';
        } elseif ($type === 'debit') {
            $where[] = 'wl.amount < 0';
        } elseif ($type !== '' && $type !== 'all') {
            $where[] = 'wl.type = :tp';
            $params[':tp'] = $type;
        }
        if ($q !== '') {
            $where[] = '(COALESCE(wl.reference_id, "") LIKE :q1 OR COALESCE(wl.description, "") LIKE :q2)';
            $like = '%' . $q . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }

        $sql = 'SELECT wl.*, u.full_name AS user_name, u.email AS user_email
                FROM wallet_ledgers wl
                INNER JOIN users u ON u.id = wl.user_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY wl.id DESC LIMIT ' . $limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        Response::ok($stmt->fetchAll());
    }

    /** GET /api/v1/closed/transactions?status=&user_id=&q=&limit=100 */
    public static function listTransactions(PDO $pdo): never
    {
        AuthMiddleware::requireClosedApi($pdo);
        $status = trim((string)($_GET['status'] ?? ''));
        $userId = (int)($_GET['user_id'] ?? 0);
        $q = trim((string)($_GET['q'] ?? ''));
        $limit = max(1, min(300, (int)($_GET['limit'] ?? 100)));

        $where = ['1=1'];
        $params = [];
        if ($status !== '' && $status !== 'all') {
            $where[] = 't.status = :st';
            $params[':st'] = $status;
        }
        if ($userId > 0) {
            $where[] = 't.user_id = :uid';
            $params[':uid'] = $userId;
        }
        if ($q !== '') {
            $where[] = '(t.ref_id LIKE :q1 OR t.destination LIKE :q2 OR t.product_name LIKE :q3)';
            $like = '%' . $q . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $sql = 'SELECT t.*, u.full_name AS user_name, u.email AS user_email
                FROM transactions t LEFT JOIN users u ON u.id = t.user_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY t.id DESC LIMIT ' . $limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        Response::ok($stmt->fetchAll());
    }

    /** POST /api/v1/closed/transactions/{id}/status */
    public static function updateTransactionStatus(PDO $pdo, int $id): never
    {
        AuthMiddleware::requireClosedApi($pdo);
        $b = Response::jsonBody();
        $newStatus = strtolower(trim((string)($b['status'] ?? '')));
        if (!in_array($newStatus, ['processing', 'success', 'failed', 'refunded'], true)) {
            Response::error('Status tidak valid (processing, success, failed, refunded)', 'INVALID_STATUS', 422);
        }
        $sn = trim((string)($b['serial_number'] ?? ''));
        $note = trim((string)($b['note'] ?? 'Update status via Closed API'));

        $pdo->beginTransaction();
        $didRefund = false;
        $pendingNotif = null;
        try {
            $stmt = $pdo->prepare('SELECT * FROM transactions WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $id]);
            $trx = $stmt->fetch();
            if (!$trx) {
                $pdo->rollBack();
                Response::error('Transaksi tidak ditemukan', 'TRX_NOT_FOUND', 404);
            }

            if (in_array($trx['status'], ['refunded', 'cancelled', 'expired'], true) && $newStatus !== $trx['status']) {
                $pdo->rollBack();
                Response::error('Transaksi yang sudah berstatus final (' . $trx['status'] . ') tidak dapat diubah kembali', 'INVALID_STATUS_TRANSITION', 409);
            }
            if ($trx['status'] === 'success' && $newStatus === 'processing') {
                $pdo->rollBack();
                Response::error('Transaksi yang sudah sukses tidak dapat dikembalikan ke status menunggu', 'INVALID_STATUS_TRANSITION', 409);
            }
            if ($newStatus === 'refunded' && $trx['payment_status'] !== 'paid') {
                $pdo->rollBack();
                Response::error('Transaksi belum berstatus dibayar sehingga tidak dapat direfund', 'CANNOT_REFUND_UNPAID', 409);
            }

            $finalStatus = $newStatus;
            $shouldRefund = !empty($trx['user_id'])
                && $trx['payment_status'] === 'paid'
                && $trx['status'] !== 'refunded'
                && (
                    $newStatus === 'refunded'
                    || ($newStatus === 'failed' && strtolower((string)$trx['payment_method_code']) === 'saldo')
                );
            if ($shouldRefund) {
                WalletService::mutate(
                    $pdo,
                    (int)$trx['user_id'],
                    (int)$trx['total_amount'],
                    'refund',
                    'REFUND-' . $trx['ref_id'],
                    'Refund otomatis ' . $trx['ref_id'] . ' (' . $note . ')',
                    $trx['ref_id'],
                    'closed_api'
                );
                $finalStatus = 'refunded';
                $didRefund = true;
            }

            $pdo->prepare(
                'UPDATE transactions SET status = :st,
                 payment_status = CASE WHEN :rf = 1 THEN "refunded" ELSE CASE WHEN :ok = 1 THEN "paid" ELSE payment_status END END,
                 refunded_at = CASE WHEN :rf2 = 1 THEN COALESCE(refunded_at, NOW()) ELSE refunded_at END,
                 serial_number = COALESCE(NULLIF(:sn, ""), serial_number),
                 customer_message = :msg
                 WHERE id = :id'
            )->execute([
                ':st' => $finalStatus,
                ':rf' => ($didRefund || $finalStatus === 'refunded') ? 1 : 0,
                ':ok' => $finalStatus === 'success' ? 1 : 0,
                ':rf2' => ($didRefund || $finalStatus === 'refunded') ? 1 : 0,
                ':sn' => $sn,
                ':msg' => $note,
                ':id' => $id,
            ]);

            $pdo->prepare('INSERT INTO transaction_logs (transaction_id, status_from, status_to, note, actor) VALUES (:tid, :sf, :st, :n, "closed_api")')
                ->execute([':tid' => $id, ':sf' => $trx['status'], ':st' => $finalStatus, ':n' => $note . ($didRefund ? ' (Saldo direfund)' : '')]);

            if ($finalStatus === 'success' && $trx['status'] !== 'success' && !empty($trx['user_id'])) {
                $ptsCheck = $pdo->prepare('SELECT COUNT(*) FROM points WHERE user_id = :uid AND reference_id = :ref AND delta > 0');
                $ptsCheck->execute([':uid' => $trx['user_id'], ':ref' => $trx['ref_id']]);
                if ((int)$ptsCheck->fetchColumn() === 0) {
                    $mStmt = $pdo->prepare('SELECT m.points_multiplier FROM users u INNER JOIN memberships m ON m.id = u.membership_id WHERE u.id = :uid LIMIT 1');
                    $mStmt->execute([':uid' => $trx['user_id']]);
                    $mult = (float)($mStmt->fetchColumn() ?: 1.0);
                    $pts = max(1, (int)floor((int)$trx['selling_price'] / 5000) * max(1, (int)round($mult)));
                    WalletService::addPoints($pdo, (int)$trx['user_id'], $pts, 'Reward transaksi ' . $trx['ref_id'], $trx['ref_id']);
                }
            }

            if (!empty($trx['user_id']) && ($finalStatus === 'success' || $didRefund)) {
                $pendingNotif = [
                    'event' => $finalStatus === 'success' ? 'trx_success' : 'trx_failed',
                    'title' => $finalStatus === 'success' ? 'Transaksi Berhasil' : 'Dana Transaksi Dikembalikan',
                    'body' => $finalStatus === 'success'
                        ? ($trx['product_name'] . ' (' . $trx['ref_id'] . ') berhasil.' . ($sn !== '' ? ' SN: ' . $sn : ''))
                        : ('Saldo Rp ' . number_format((float)$trx['total_amount'], 0, ',', '.') . ' dikembalikan dari ' . $trx['ref_id'] . '.'),
                    'user_id' => (int)$trx['user_id'],
                ];
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Response::error('Gagal memperbarui status transaksi', 'TRX_UPDATE_FAILED', 500);
        }

        if ($pendingNotif !== null && class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, $pendingNotif['event'], [
                'title' => $pendingNotif['title'],
                'body' => $pendingNotif['body'],
                'target_type' => 'user',
                'target_id' => $pendingNotif['user_id'],
                'target_page_id' => 'riwayat',
                'channel_id' => 'transactions',
            ]);
        }

        AuthMiddleware::logAdmin($pdo, null, 'closed_api_trx_status', "Trx #{$id} -> {$finalStatus}");
        Response::ok(['transaction_id' => $id, 'status' => $finalStatus, 'refunded' => $didRefund], 'Status transaksi diperbarui');
    }

    /** POST /api/v1/closed/topups/{id}/process */
    public static function processTopup(PDO $pdo, int $id): never
    {
        AuthMiddleware::requireClosedApi($pdo);
        $b = Response::jsonBody();
        $action = ($b['action'] ?? '') === 'approve' ? 'approved' : 'rejected';
        $note = trim((string)($b['admin_note'] ?? $b['note'] ?? ''));

        $pdo->beginTransaction();
        $walletRes = null;
        $topupNotif = null;
        try {
            $stmt = $pdo->prepare('SELECT * FROM topups WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $id]);
            $topup = $stmt->fetch();
            if (!$topup) {
                $pdo->rollBack();
                Response::error('Data top up tidak ditemukan', 'TOPUP_NOT_FOUND', 404);
            }
            if (!in_array($topup['status'], ['pending', 'waiting_confirmation', 'processing'], true)) {
                $pdo->rollBack();
                Response::error('Top up ini sudah berstatus ' . $topup['status'], 'INVALID_TOPUP_STATE', 409);
            }

            $pdo->prepare('UPDATE topups SET status = :st, admin_note = :n, approved_at = NOW() WHERE id = :id')
                ->execute([':st' => $action, ':n' => $note ?: ('Diproses via Closed API: ' . $action), ':id' => $id]);

            if ($action === 'approved') {
                $walletRes = WalletService::mutate(
                    $pdo,
                    (int)$topup['user_id'],
                    (int)$topup['amount'],
                    'topup',
                    'TOPUP-' . $topup['topup_code'],
                    'Top Up Saldo ' . $topup['topup_code'],
                    $topup['topup_code'],
                    'closed_api'
                );
                $topupNotif = [
                    'event' => 'topup_success',
                    'title' => 'Top Up Berhasil',
                    'body' => 'Saldo Rp ' . number_format((float)$topup['amount'], 0, ',', '.') . ' telah masuk ke dompet Anda.',
                    'user_id' => (int)$topup['user_id'],
                ];
            } else {
                $topupNotif = [
                    'event' => 'topup_failed',
                    'title' => 'Top Up Ditolak',
                    'body' => 'Permintaan Top Up ' . $topup['topup_code'] . ' ditolak' . ($note !== '' ? (': ' . $note) : '.'),
                    'user_id' => (int)$topup['user_id'],
                ];
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Response::error('Gagal memproses top up', 'TOPUP_PROCESS_FAILED', 500);
        }

        if ($topupNotif !== null && class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, $topupNotif['event'], [
                'title' => $topupNotif['title'],
                'body' => $topupNotif['body'],
                'target_type' => 'user',
                'target_id' => $topupNotif['user_id'],
                'target_page_id' => 'beranda',
                'channel_id' => 'transactions',
            ]);
        }

        AuthMiddleware::logAdmin($pdo, null, 'closed_api_topup_' . $action, "Topup #{$id} -> {$action}");
        Response::ok(['topup_id' => $id, 'status' => $action, 'balance_after' => $walletRes['balance_after'] ?? null], 'Top up diproses via Closed API');
    }

    /** POST /api/v1/closed/notifications/send */
    public static function sendNotification(PDO $pdo): never
    {
        AuthMiddleware::requireClosedApi($pdo);
        $b = Response::jsonBody();
        $title = trim((string)($b['title'] ?? ''));
        $body = trim((string)($b['body'] ?? ''));
        if ($title === '' || $body === '') {
            Response::error('title dan body notifikasi wajib diisi', 'INVALID_NOTIF', 422);
        }

        $targetType = in_array($b['target_type'] ?? 'all', ['all', 'user', 'membership', 'device'], true) ? $b['target_type'] : 'all';
        $targetId = !empty($b['target_id']) ? (int)$b['target_id'] : null;
        $targetDeviceUuid = trim((string)($b['target_device_uuid'] ?? ''));
        if ($targetType === 'device' && $targetDeviceUuid === '') {
            Response::error('target_device_uuid wajib diisi bila target_type = device', 'MISSING_TARGET_DEVICE', 422);
        }

        $dispatch = NotificationDispatcher::dispatch($pdo, 'admin', [
            'title' => $title,
            'body' => $body,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'target_device_uuid' => $targetType === 'device' ? mb_substr($targetDeviceUuid, 0, 100) : '',
            'image_url' => trim((string)($b['image_url'] ?? '')),
            'channel_id' => trim((string)($b['channel_id'] ?? 'promos')),
            'target_page_id' => trim((string)($b['target_page_id'] ?? 'beranda')),
        ]);
        $nid = (int)($dispatch['notification_id'] ?? 0);

        Response::ok(['notification_id' => $nid, 'dispatch' => $dispatch], 'Notifikasi dikirim via Closed API');
    }
}
