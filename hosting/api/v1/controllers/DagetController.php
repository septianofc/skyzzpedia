<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — SKYZZ DAGET Controller (Atomic Claimable Balance Links)
 * Uses MySQL InnoDB row locking (SELECT ... FOR UPDATE), idempotency keys,
 * rate limiting, and double-entry wallet ledger to guarantee zero double-claims
 * and zero overspend.
 */
class DagetController
{
    /** GET /api/v1/daget/public */
    public static function publicFeed(PDO $pdo): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        $hasVis = self::hasVisibilityColumn($pdo);
        $visWhere = $hasVis ? 'd.visibility = "public" AND ' : '';
        $rows = $pdo->query(
            "SELECT d.id, d.code, d.creator_type, d.title, d.description, d.total_amount, d.remaining_amount,
                    d.max_recipients, d.claimed_count, d.split_mode, (d.pin_hash IS NOT NULL) AS requires_pin,
                    d.expires_at, d.created_at, COALESCE(d.custom_style, 'ocean') AS custom_style,
                    COALESCE(u.full_name, 'Skyzz Pedia Official') AS creator_name
             FROM dagets d
             LEFT JOIN users u ON u.id = d.creator_user_id
             WHERE {$visWhere}d.is_active = 1 AND d.remaining_amount > 0 AND d.claimed_count < d.max_recipients
               AND (d.expires_at IS NULL OR d.expires_at > NOW())
             ORDER BY d.id DESC LIMIT 40"
        )->fetchAll();

        $claimedIds = [];
        if ($user && !empty($rows)) {
            $ids = array_map(static fn(array $r): int => (int)$r['id'], $rows);
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $cStmt = $pdo->prepare("SELECT daget_id FROM daget_claims WHERE user_id = ? AND daget_id IN ({$ph})");
            $cStmt->execute(array_merge([(int)$user['id']], $ids));
            $claimedIds = array_map('intval', $cStmt->fetchAll(PDO::FETCH_COLUMN));
        }

        $baseUrl = rtrim((string)Database::config()['base_url'], '/');
        $items = array_map(static function (array $d) use ($claimedIds, $baseUrl): array {
            $id = (int)$d['id'];
            return [
                'id' => $id,
                'code' => (string)$d['code'],
                'share_url' => $baseUrl . '/daget/' . $d['code'],
                'title' => (string)$d['title'],
                'description' => (string)($d['description'] ?? ''),
                'creator_name' => (string)$d['creator_name'],
                'custom_style' => (string)($d['custom_style'] ?? 'ocean'),
                'total_amount' => (int)$d['total_amount'],
                'remaining_amount' => (int)$d['remaining_amount'],
                'max_recipients' => (int)$d['max_recipients'],
                'claimed_count' => (int)$d['claimed_count'],
                'remaining_slots' => max(0, (int)$d['max_recipients'] - (int)$d['claimed_count']),
                'split_mode' => (string)$d['split_mode'],
                'requires_pin' => (bool)$d['requires_pin'],
                'claimed_by_me' => in_array($id, $claimedIds, true),
                'expires_at' => $d['expires_at'],
                'created_at' => $d['created_at'],
            ];
        }, $rows);

        Response::ok(['dagets' => $items]);
    }

    /** GET /api/v1/daget/{code} */
    public static function detail(PDO $pdo, string $code): never
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        if ($clean === '') {
            Response::error('Kode Skyzz Daget tidak valid', 'INVALID_DAGET_CODE', 400);
        }
        $user = AuthMiddleware::optionalUser($pdo);
        $h = AuthMiddleware::getAppHeaders();
        if (trim((string)($h['device_uuid'] ?? '')) !== '') {
            $app = AuthMiddleware::getAppConfig($pdo);
            Security::evaluateDeviceRisk($pdo, $app, $h, $user ? (int)$user['id'] : null, 'history', $user ? (int)$user['session_id'] : null);
        }
        $hasCustomStyle = self::hasCustomStyleColumn($pdo);
        $hasVis = self::hasVisibilityColumn($pdo);
        $extraSelect = ($hasCustomStyle ? ', d.custom_style' : '') . ($hasVis ? ', d.visibility' : '');
        $stmt = $pdo->prepare(
            'SELECT d.id, d.code, d.creator_type, d.title, d.description, d.total_amount, d.remaining_amount,
                    d.max_recipients, d.claimed_count, d.split_mode, (d.pin_hash IS NOT NULL) AS requires_pin,
                    d.min_membership_id, d.expires_at, d.is_active, d.created_at' . $extraSelect . ',
                    COALESCE(u.full_name, "Skyzz Pedia Official") AS creator_name
             FROM dagets d
             LEFT JOIN users u ON u.id = d.creator_user_id
             WHERE d.code = :c LIMIT 1'
        );
        $stmt->execute([':c' => $clean]);
        $d = $stmt->fetch();
        if (!$d) {
            Response::error('Skyzz Daget tidak ditemukan', 'DAGET_NOT_FOUND', 404);
        }

        $myClaim = null;
        if ($user) {
            $mc = $pdo->prepare('SELECT amount, claimed_at FROM daget_claims WHERE daget_id = :did AND user_id = :uid LIMIT 1');
            $mc->execute([':did' => $d['id'], ':uid' => $user['id']]);
            $myClaim = $mc->fetch() ?: null;
        }

        $isExpired = !empty($d['expires_at']) && strtotime((string)$d['expires_at']) < time();
        $remainingSlots = max(0, (int)$d['max_recipients'] - (int)$d['claimed_count']);
        $canClaim = (bool)$d['is_active'] && !$isExpired && $remainingSlots > 0 && (int)$d['remaining_amount'] > 0 && $myClaim === null;

        $recent = $pdo->prepare(
            'SELECT dc.amount, dc.claimed_at,
                    CONCAT(LEFT(u.full_name, 2), "***") AS masked_name
             FROM daget_claims dc
             INNER JOIN users u ON u.id = dc.user_id
             WHERE dc.daget_id = :did
             ORDER BY dc.id DESC LIMIT 20'
        );
        $recent->execute([':did' => $d['id']]);

        $baseUrl = rtrim((string)Database::config()['base_url'], '/');
        Response::ok([
            'daget' => [
                'id' => (int)$d['id'],
                'code' => $d['code'],
                'share_url' => $baseUrl . '/daget/' . $d['code'],
                'title' => $d['title'],
                'description' => $d['description'],
                'custom_style' => (string)($d['custom_style'] ?? 'ocean'),
                'visibility' => (string)($d['visibility'] ?? 'private'),
                'creator_name' => $d['creator_name'],
                'total_amount' => (int)$d['total_amount'],
                'remaining_amount' => (int)$d['remaining_amount'],
                'max_recipients' => (int)$d['max_recipients'],
                'claimed_count' => (int)$d['claimed_count'],
                'remaining_slots' => $remainingSlots,
                'split_mode' => $d['split_mode'],
                'requires_pin' => (bool)$d['requires_pin'],
                'is_expired' => $isExpired,
                'is_active' => (bool)$d['is_active'],
                'expires_at' => $d['expires_at'],
                'can_claim' => $canClaim,
                'my_claim' => $myClaim,
            ],
            'recent_claims' => $recent->fetchAll(),
        ]);
    }

    /** POST /api/v1/daget/create — Member creates a Daget funded from their real wallet */
    public static function createByMember(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'daget_create', 10, true);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'daget', (int)$user['session_id']);

        $b = Response::jsonBody();
        $title = trim((string)($b['title'] ?? 'Skyzz Daget dari ' . $user['full_name']));
        $desc = trim((string)($b['description'] ?? $b['note'] ?? ''));
        $totalAmount = (int)($b['total_amount'] ?? 0);
        $maxRecipients = (int)($b['max_recipients'] ?? $b['max_claims'] ?? 0);
        $splitMode = ($b['split_mode'] ?? $b['split_type'] ?? 'random') === 'equal' ? 'equal' : 'random';
        $pin = trim((string)($b['pin'] ?? ''));
        $trxPin = trim((string)($b['trx_pin'] ?? ''));
        $customStyle = preg_replace('/[^a-zA-Z0-9_#-]/', '', trim((string)($b['custom_style'] ?? 'ocean'))) ?: 'ocean';
        $visibility = ($b['visibility'] ?? 'private') === 'public' ? 'public' : 'private';
        $expiresHours = max(1, min(720, (int)($b['expires_hours'] ?? 24)));

        if ($totalAmount < 1000 || $totalAmount > 50000000) {
            Response::error('Nominal total Daget minimal Rp 1.000 dan maksimal Rp 50.000.000', 'INVALID_DAGET_AMOUNT', 422);
        }
        if ($maxRecipients < 1 || $maxRecipients > 500) {
            Response::error('Jumlah penerima antara 1 hingga 500 orang', 'INVALID_RECIPIENTS', 422);
        }
        if ($totalAmount < $maxRecipients * 100) {
            Response::error('Nominal per penerima minimal Rp 100', 'AMOUNT_TOO_SMALL_PER_USER', 422);
        }
        if ($pin !== '' && !preg_match('/^\d{4,6}$/', $pin)) {
            Response::error('PIN Daget harus 4-6 digit angka', 'INVALID_DAGET_PIN', 422);
        }

        // Verify Transaction PIN if user enabled it
        if ((bool)$user['has_trx_pin'] && ($app['settings']['pin_trx_enabled'] ?? '1') === '1') {
            $pinStmt = $pdo->prepare('SELECT trx_pin_hash FROM users WHERE id = :id LIMIT 1');
            $pinStmt->execute([':id' => $user['id']]);
            if ($trxPin === '' || !Security::verifyPassword($trxPin, (string)$pinStmt->fetchColumn())) {
                Response::error('PIN Transaksi salah atau belum diisi', 'INVALID_TRX_PIN', 403);
            }
        }

        $code = Security::generateCryptoCode(10);
        $hasStyle = self::hasCustomStyleColumn($pdo);
        $hasVis = self::hasVisibilityColumn($pdo);
        $pdo->beginTransaction();
        try {
            WalletService::mutate(
                $pdo,
                (int)$user['id'],
                -$totalAmount,
                'daget_create',
                'DAGET-CREATE-' . $code,
                'Buat Skyzz Daget ' . $code . ' (' . $title . ')',
                $code,
                'user:' . $user['id']
            );

            $cols = 'code, creator_type, creator_user_id, title, description, total_amount, remaining_amount, max_recipients, split_mode, pin_hash, expires_at, is_active';
            $vals = ':c, "user", :uid, :t, :d, :ta, :ra, :mr, :sm, :ph, DATE_ADD(NOW(), INTERVAL :eh HOUR), 1';
            $execParams = [
                ':c' => $code,
                ':uid' => $user['id'],
                ':t' => mb_substr($title, 0, 140),
                ':d' => mb_substr($desc, 0, 500),
                ':ta' => $totalAmount,
                ':ra' => $totalAmount,
                ':mr' => $maxRecipients,
                ':sm' => $splitMode,
                ':ph' => $pin !== '' ? Security::hashPassword($pin) : null,
                ':eh' => $expiresHours,
            ];
            if ($hasStyle) {
                $cols .= ', custom_style';
                $vals .= ', :cs';
                $execParams[':cs'] = mb_substr($customStyle, 0, 60);
            }
            if ($hasVis) {
                $cols .= ', visibility';
                $vals .= ', :vis';
                $execParams[':vis'] = $visibility;
            }
            $pdo->prepare("INSERT INTO dagets ({$cols}) VALUES ({$vals})")->execute($execParams);
            $pdo->commit();
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            if ($e->getMessage() === 'SALDO_TIDAK_CUKUP') {
                Response::error('Saldo dompet Anda tidak mencukupi untuk membuat Skyzz Daget ini', 'INSUFFICIENT_BALANCE', 400);
            }
            Response::error('Gagal membuat Skyzz Daget', 'DAGET_CREATE_FAILED', 500);
        } catch (Throwable $e) {
            $pdo->rollBack();
            Security::logError($pdo, 'daget_create', $e->getMessage());
            Response::error('Terjadi gangguan saat membuat Skyzz Daget', 'DAGET_ERROR', 500);
        }

        if ($visibility === 'public' && class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, 'daget', [
                'title' => 'Skyzz Daget Publik Baru!',
                'body' => $user['full_name'] . ' membagikan Daget Rp ' . number_format((float)$totalAmount, 0, ',', '.') . ' (' . $title . '). Segera klaim!',
                'target_type' => 'all',
                'target_page_id' => 'daget',
                'channel_id' => 'promos',
            ]);
        }

        $baseUrl = rtrim((string)Database::config()['base_url'], '/');
        Response::ok([
            'code' => $code,
            'visibility' => $visibility,
            'share_url' => $baseUrl . '/daget/' . $code,
            'total_amount' => $totalAmount,
            'max_recipients' => $maxRecipients,
        ], 'Skyzz Daget berhasil dibuat!', 201);
    }

    /** POST /api/v1/daget/{code}/claim — Atomic row-locked Daget claim */
    public static function claim(PDO $pdo, string $code): never
    {
        Security::enforceRateLimit($pdo, 'daget_claim', 15, true);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'daget', (int)$user['session_id']);

        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        $b = Response::jsonBody();
        $pin = trim((string)($b['pin'] ?? ''));
        $ikey = trim((string)($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? ($b['idempotency_key'] ?? ('DAGET-' . $clean . '-U' . $user['id']))));

        $pdo->beginTransaction();
        try {
            // Lock Daget row atomically to eliminate race conditions & overspend
            $stmt = $pdo->prepare('SELECT * FROM dagets WHERE code = :c FOR UPDATE');
            $stmt->execute([':c' => $clean]);
            $daget = $stmt->fetch();
            if (!$daget) {
                $pdo->rollBack();
                Response::error('Kode Skyzz Daget tidak ditemukan', 'DAGET_NOT_FOUND', 404);
            }
            if ((int)$daget['is_active'] !== 1) {
                $pdo->rollBack();
                Response::error('Skyzz Daget ini sudah dinonaktifkan', 'DAGET_INACTIVE', 410);
            }
            if (!empty($daget['expires_at']) && strtotime((string)$daget['expires_at']) < time()) {
                $pdo->rollBack();
                Response::error('Skyzz Daget ini telah kedaluwarsa', 'DAGET_EXPIRED', 410);
            }
            if (!empty($daget['min_membership_id'])) {
                $reqMid = (int)$daget['min_membership_id'];
                $userMid = (int)$user['membership_id'];
                if ($userMid !== $reqMid) {
                    $mRankStmt = $pdo->prepare('SELECT id, min_spend FROM memberships WHERE id IN (:umid, :dmid)');
                    $mRankStmt->execute([':umid' => $userMid, ':dmid' => $reqMid]);
                    $ranks = [];
                    foreach ($mRankStmt->fetchAll() as $mr) {
                        $ranks[(int)$mr['id']] = (int)$mr['min_spend'];
                    }
                    $uSpend = $ranks[$userMid] ?? -1;
                    $dSpend = $ranks[$reqMid] ?? PHP_INT_MAX;
                    if ($uSpend < $dSpend) {
                        $pdo->rollBack();
                        Response::error('Tier membership Anda belum memenuhi syarat klaim Daget ini', 'DAGET_TIER_REQUIRED', 403);
                    }
                }
            }
            if (!empty($daget['pin_hash']) && !Security::verifyPassword($pin, (string)$daget['pin_hash'])) {
                $pdo->rollBack();
                Response::error('PIN Skyzz Daget salah', 'INVALID_DAGET_PIN', 403);
            }

            // Anti-double-claim check (also enforced by UNIQUE(daget_id, user_id))
            $dup = $pdo->prepare('SELECT amount, claimed_at FROM daget_claims WHERE daget_id = :did AND user_id = :uid LIMIT 1');
            $dup->execute([':did' => $daget['id'], ':uid' => $user['id']]);
            if ($existing = $dup->fetch()) {
                $pdo->rollBack();
                Response::error(
                    'Anda sudah mengklaim Skyzz Daget ini sebesar Rp ' . number_format((float)$existing['amount'], 0, ',', '.'),
                    'DAGET_ALREADY_CLAIMED',
                    409,
                    ['claimed_amount' => (int)$existing['amount']]
                );
            }

            $remainingAmt = (int)$daget['remaining_amount'];
            $remainingSlots = (int)$daget['max_recipients'] - (int)$daget['claimed_count'];
            if ($remainingSlots <= 0 || $remainingAmt <= 0) {
                $pdo->rollBack();
                Response::error('Kuota Skyzz Daget sudah habis!', 'DAGET_EXHAUSTED', 410);
            }

            // Compute atomic payout guaranteed <= remaining_amount and leaving >= 1 for each remaining slot
            if ($remainingSlots === 1) {
                $payout = $remainingAmt;
            } elseif ($daget['split_mode'] === 'equal') {
                $payout = (int)floor($remainingAmt / $remainingSlots);
            } else {
                $minEach = min(100, (int)floor($remainingAmt / $remainingSlots));
                $maxAllowed = max($minEach, min(
                    $remainingAmt - (($remainingSlots - 1) * max(1, $minEach)),
                    (int)floor(($remainingAmt / $remainingSlots) * 2)
                ));
                $payout = random_int(max(1, $minEach), max(1, $maxAllowed));
            }

            if ($payout <= 0 || $payout > $remainingAmt) {
                $pdo->rollBack();
                Response::error('Saldo Daget tidak mencukupi', 'DAGET_EXHAUSTED', 410);
            }

            $newRemaining = $remainingAmt - $payout;
            $newClaimedCount = (int)$daget['claimed_count'] + 1;

            $pdo->prepare(
                'UPDATE dagets SET remaining_amount = :rem, claimed_count = :cc,
                                   is_active = IF(:rem2 <= 0 OR :cc2 >= max_recipients, 0, is_active)
                 WHERE id = :id'
            )->execute([
                ':rem' => $newRemaining,
                ':cc' => $newClaimedCount,
                ':rem2' => $newRemaining,
                ':cc2' => $newClaimedCount,
                ':id' => $daget['id'],
            ]);

            $pdo->prepare(
                'INSERT INTO daget_claims (daget_id, user_id, idempotency_key, amount, ip_address)
                 VALUES (:did, :uid, :ikey, :amt, :ip)'
            )->execute([
                ':did' => $daget['id'],
                ':uid' => $user['id'],
                ':ikey' => mb_substr($ikey, 0, 120),
                ':amt' => $payout,
                ':ip' => Security::clientIp(),
            ]);

            $ledger = WalletService::mutate(
                $pdo,
                (int)$user['id'],
                $payout,
                'daget_claim',
                'DAGET-CLAIM-' . $daget['id'] . '-U' . $user['id'],
                'Klaim Skyzz Daget ' . $daget['code'] . ' (' . $daget['title'] . ')',
                $daget['code'],
                'system'
            );

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Security::logError($pdo, 'daget_claim', $e->getMessage(), ['code' => $clean]);
            Response::error('Gagal mengklaim Skyzz Daget. Coba sesaat lagi.', 'DAGET_CLAIM_FAILED', 500);
        }

        if (class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, 'daget', [
                'title' => 'Klaim Skyzz Daget Berhasil!',
                'body' => 'Selamat! Anda menerima Rp ' . number_format((float)$payout, 0, ',', '.') . ' dari ' . $daget['title'] . '.',
                'target_type' => 'user',
                'target_id' => (int)$user['id'],
                'target_page_id' => 'mutasi',
                'channel_id' => 'promos',
            ]);
        }

        Response::ok([
            'code' => $clean,
            'claimed_amount' => $payout,
            'new_balance' => $ledger['balance_after'],
            'remaining_slots' => max(0, $remainingSlots - 1),
        ], 'Selamat! Anda berhasil klaim Rp ' . number_format((float)$payout, 0, ',', '.') . ' dari Skyzz Daget!');
    }

    /** GET /api/v1/daget/history/mine */
    public static function myHistory(PDO $pdo): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'history', (int)$user['session_id']);
        $claimed = $pdo->prepare(
            'SELECT dc.amount, dc.claimed_at, d.code, d.title
             FROM daget_claims dc INNER JOIN dagets d ON d.id = dc.daget_id
             WHERE dc.user_id = :uid ORDER BY dc.id DESC LIMIT 50'
        );
        $claimed->execute([':uid' => $user['id']]);

        $created = $pdo->prepare(
            'SELECT code, title, total_amount, remaining_amount, max_recipients, claimed_count, split_mode, is_active, expires_at, created_at
             FROM dagets WHERE creator_user_id = :uid ORDER BY id DESC LIMIT 50'
        );
        $created->execute([':uid' => $user['id']]);

        Response::ok([
            'claimed' => $claimed->fetchAll(),
            'created' => $created->fetchAll(),
        ]);
    }

    private static function hasCustomStyleColumn(PDO $pdo): bool
    {
        try {
            return (bool)$pdo->query("SHOW COLUMNS FROM dagets LIKE 'custom_style'")->fetch();
        } catch (Throwable) {
            return false;
        }
    }

    private static function hasVisibilityColumn(PDO $pdo): bool
    {
        try {
            return (bool)$pdo->query("SHOW COLUMNS FROM dagets LIKE 'visibility'")->fetch();
        } catch (Throwable) {
            return false;
        }
    }
}
