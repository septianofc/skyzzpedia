<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Admin Commerce, Users, Memberships, Catalog, H2H Providers, Transactions, Wallets & Payment Methods Controller
 * Enforces RBAC + CSRF token on all state-changing operations. Parameterized SQL only.
 */
class AdminController
{
    /** POST /api/v1/admin/login */
    public static function login(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'admin_login', 15, true);
        $b = Response::jsonBody();
        $identity = strtolower(trim((string)($b['username'] ?? $b['email'] ?? '')));
        $password = (string)($b['password'] ?? '');

        if ($identity === '' || $password === '') {
            Response::error('Username/Email dan password admin wajib diisi', 'MISSING_ADMIN_CREDS', 422);
        }

        $stmt = $pdo->prepare(
            'SELECT a.*, r.role_key AS role, r.display_name AS role_name
             FROM admins a INNER JOIN admin_roles r ON r.id = a.role_id
             WHERE (LOWER(a.username) = :u OR LOWER(a.email) = :e) AND a.is_active = 1 LIMIT 1'
        );
        $stmt->execute([':u' => $identity, ':e' => $identity]);
        $admin = $stmt->fetch();

        if (!$admin || !Security::verifyPassword($password, $admin['password_hash'])) {
            AuthMiddleware::logAdmin($pdo, null, 'admin_login_failed', 'Attempt: ' . $identity);
            Response::error('Kredensial admin salah', 'INVALID_ADMIN_CREDS', 401);
        }

        $apiToken = Security::generateToken(40);
        $csrfToken = Security::generateToken(32);
        $ttl = (int)(Database::config()['security']['admin_ttl_seconds'] ?? 43200);

        $pdo->prepare(
            'UPDATE admins SET api_token_hash = :th, csrf_token = :csrf, token_expires_at = DATE_ADD(NOW(), INTERVAL :ttl SECOND), last_login_at = NOW() WHERE id = :id'
        )->execute([
            ':th' => Security::hashToken($apiToken),
            ':csrf' => $csrfToken,
            ':ttl' => $ttl,
            ':id' => $admin['id'],
        ]);

        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'admin_login', 'Login dashboard admin berhasil');
        Response::ok([
            'token' => $apiToken,
            'csrf_token' => $csrfToken,
            'expires_in' => $ttl,
            'admin' => [
                'id' => (int)$admin['id'],
                'username' => $admin['username'],
                'email' => $admin['email'],
                'full_name' => $admin['full_name'],
                'role' => $admin['role'],
                'role_name' => $admin['role_name'],
            ],
        ], 'Login admin berhasil');
    }

    /** POST /api/v1/admin/logout */
    public static function logout(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, [], true);
        $pdo->prepare('UPDATE admins SET api_token_hash = NULL, csrf_token = NULL, token_expires_at = NULL WHERE id = :id')
            ->execute([':id' => $admin['id']]);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'admin_logout', 'Keluar dashboard admin');
        Response::ok(['logged_out' => true], 'Logout admin berhasil');
    }

    /** GET /api/v1/admin/bootstrap */
    public static function bootstrap(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo);
        MotazrService::ensureSchema($pdo);
        MotazrPayService::ensureSchema($pdo);
        $app = AuthMiddleware::getAppConfig($pdo);

        $safeAll = static function (PDO $db, string $sql): array {
            try {
                return $db->query($sql)->fetchAll();
            } catch (Throwable) {
                return [];
            }
        };
        $safeScalar = static function (PDO $db, string $sql): int {
            try {
                return (int)$db->query($sql)->fetchColumn();
            } catch (Throwable) {
                return 0;
            }
        };

        $stats = $pdo->query(
            'SELECT
                (SELECT COUNT(*) FROM users WHERE status = "active") AS active_users,
                (SELECT COUNT(*) FROM users WHERE status = "suspended") AS suspended_users,
                (SELECT COUNT(*) FROM users WHERE status = "pending_moderation") AS pending_users,
                (SELECT COUNT(*) FROM transactions) AS total_transactions,
                (SELECT COUNT(*) FROM transactions WHERE status = "success") AS success_transactions,
                (SELECT COUNT(*) FROM transactions WHERE status IN ("pending","processing","pending_review","waiting_confirmation","waiting_payment")) AS pending_transactions,
                (SELECT COALESCE(SUM(total_amount),0) FROM transactions WHERE status = "success") AS total_revenue,
                (SELECT COALESCE(SUM(selling_price - capital_price - discount_amount),0) FROM transactions WHERE status = "success") AS total_profit,
                (SELECT COALESCE(SUM(balance),0) FROM wallets) AS total_member_balance,
                (SELECT COUNT(*) FROM topups WHERE status IN ("pending","waiting_confirmation","processing")) AS pending_topups,
                (SELECT COUNT(*) FROM products WHERE status = "active") AS active_products,
                (SELECT COUNT(*) FROM account_deletion_requests WHERE status = "pending") AS pending_deletions'
        )->fetch();
        $stats['pending_appeals'] = $safeScalar($pdo, 'SELECT COUNT(*) FROM account_appeals WHERE status = "pending"');
        $stats['active_dagets'] = $safeScalar($pdo, 'SELECT COUNT(*) FROM dagets WHERE is_active = 1');
        $stats['active_deeplinks'] = $safeScalar($pdo, 'SELECT COUNT(*) FROM deeplinks WHERE is_active = 1');
        $stats['registered_devices'] = $safeScalar($pdo, 'SELECT COUNT(*) FROM firebase_devices');
        $stats['fcm_ready_devices'] = $safeScalar($pdo, 'SELECT COUNT(*) FROM firebase_devices WHERE fcm_token <> ""');

        $dailyChart = $pdo->query(
            'SELECT DATE(created_at) AS day, COUNT(*) AS trx_count,
                    COALESCE(SUM(CASE WHEN status = "success" THEN total_amount ELSE 0 END),0) AS revenue
             FROM transactions
             WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
             GROUP BY DATE(created_at) ORDER BY day ASC'
        )->fetchAll();

        $users = $safeAll($pdo,
            'SELECT u.id, u.full_name, u.email, u.phone, u.photo_url, u.referral_code, u.membership_id, u.status,
                    u.suspension_reason, u.suspension_type, u.suspended_at, u.created_at,
                    m.name AS membership_name, COALESCE(w.balance,0) AS balance, COALESCE(w.points,0) AS points
             FROM users u
             INNER JOIN memberships m ON m.id = u.membership_id
             LEFT JOIN wallets w ON w.user_id = u.id
             ORDER BY u.id DESC LIMIT 200'
        );

        $products = $pdo->query(
            'SELECT p.*, c.name AS category_name FROM products p INNER JOIN categories c ON c.id = p.category_id ORDER BY p.id DESC LIMIT 300'
        )->fetchAll();

        $providerProducts = $pdo->query(
            'SELECT pp.id, pp.provider_id, pr.provider_code, pr.display_name AS provider_name,
                    pp.provider_sku, pp.product_name, pp.category_label, pp.brand_label, pp.capital_price, pp.seller_status, pp.synced_at
             FROM provider_products pp INNER JOIN providers pr ON pr.id = pp.provider_id
             ORDER BY pp.synced_at DESC LIMIT 300'
        )->fetchAll();

        $transactions = $pdo->query(
            'SELECT t.*, u.full_name AS user_name, u.email AS user_email
             FROM transactions t LEFT JOIN users u ON u.id = t.user_id
             ORDER BY t.id DESC LIMIT 150'
        )->fetchAll();

        $topups = $pdo->query(
            'SELECT tp.*, u.full_name AS user_name, u.email AS user_email
             FROM topups tp INNER JOIN users u ON u.id = tp.user_id
             ORDER BY tp.id DESC LIMIT 120'
        )->fetchAll();

        $walletLedgers = $pdo->query(
            'SELECT wl.*, u.full_name AS user_name FROM wallet_ledgers wl INNER JOIN users u ON u.id = wl.user_id ORDER BY wl.id DESC LIMIT 100'
        )->fetchAll();

        $pointsRows = $pdo->query(
            'SELECT p.*, u.full_name AS user_name FROM points p INNER JOIN users u ON u.id = p.user_id ORDER BY p.id DESC LIMIT 100'
        )->fetchAll();

        $referrals = $pdo->query(
            'SELECT r.*, u1.full_name AS referrer_name, u2.full_name AS referred_name
             FROM referrals r
             INNER JOIN users u1 ON u1.id = r.referrer_user_id
             INNER JOIN users u2 ON u2.id = r.referred_user_id
             ORDER BY r.id DESC LIMIT 100'
        )->fetchAll();

        $adminsList = $pdo->query(
            'SELECT a.id, a.role_id, a.username, a.email, a.full_name, a.is_active, a.last_login_at, r.role_key, r.display_name AS role_name
             FROM admins a INNER JOIN admin_roles r ON r.id = a.role_id ORDER BY a.id ASC'
        )->fetchAll();

        $providers = $safeAll($pdo,
            'SELECT id, provider_code, display_name, base_url, auth_mode, member_id, username, sandbox_mode,
                    processing_mode, maintenance_mode, last_balance, connection_status, last_checked_at, enabled
             FROM providers ORDER BY id ASC'
        );
        if (empty($providers)) {
            $providers = $pdo->query(
                'SELECT id, provider_code, display_name, base_url, auth_mode, member_id, username, sandbox_mode, last_balance, connection_status, last_checked_at, enabled FROM providers ORDER BY id ASC'
            )->fetchAll();
        }

        $dagets = $safeAll($pdo,
            'SELECT dg.*, u.full_name AS creator_name
             FROM dagets dg LEFT JOIN users u ON u.id = dg.creator_user_id
             ORDER BY dg.id DESC LIMIT 120'
        );
        $dagetClaims = $safeAll($pdo,
            'SELECT dc.*, dg.code AS daget_code, dg.title AS daget_title, u.full_name AS user_name
             FROM daget_claims dc
             INNER JOIN dagets dg ON dg.id = dc.daget_id
             INNER JOIN users u ON u.id = dc.user_id
             ORDER BY dc.id DESC LIMIT 120'
        );
        $deeplinks = $safeAll($pdo, 'SELECT * FROM deeplinks ORDER BY id DESC LIMIT 120');
        $appeals = $safeAll($pdo,
            'SELECT ap.*, u.full_name AS user_name, u.status AS user_status, u.suspension_reason
             FROM account_appeals ap LEFT JOIN users u ON u.id = ap.user_id
             ORDER BY ap.id DESC LIMIT 100'
        );
        $userDevices = $safeAll($pdo,
            'SELECT d.*, u.full_name AS user_name, u.email AS user_email
             FROM user_devices d LEFT JOIN users u ON u.id = d.user_id
             ORDER BY d.last_seen_at DESC LIMIT 150'
        );
        $firebaseDevices = $safeAll($pdo,
            'SELECT fd.*, u.full_name AS user_name, u.email AS user_email
             FROM firebase_devices fd LEFT JOIN users u ON u.id = fd.user_id
             ORDER BY fd.updated_at DESC LIMIT 150'
        );
        $securityEvents = $safeAll($pdo, 'SELECT * FROM security_events ORDER BY id DESC LIMIT 120');
        $activeSessions = $safeAll($pdo,
            'SELECT s.id, s.user_id, s.device_uuid, s.access_expires_at, s.created_at,
                    u.full_name AS user_name, u.email AS user_email,
                    COALESCE(ud.device_name, "Android Device") AS device_name,
                    COALESCE(ud.os_version, "") AS os_version,
                    COALESCE(ud.last_ip, "") AS last_ip,
                    COALESCE(ud.is_blocked, 0) AS device_blocked
             FROM user_sessions s
             INNER JOIN users u ON u.id = s.user_id
             LEFT JOIN user_devices ud ON ud.user_id = s.user_id AND ud.device_uuid = s.device_uuid
             WHERE s.revoked = 0 AND s.refresh_expires_at > NOW()
             ORDER BY s.id DESC LIMIT 120'
        );
        $deletionLogs = $safeAll($pdo, 'SELECT * FROM account_deletion_logs ORDER BY id DESC LIMIT 100');
        $dbTables = $safeAll($pdo, 'SHOW TABLE STATUS');

        Response::ok([
            'admin' => $admin,
            'csrf_token' => $admin['csrf_token'],
            'stats' => $stats,
            'daily_chart' => $dailyChart,
            'app_config' => $app,
            'app_versions' => $pdo->query('SELECT * FROM app_versions ORDER BY version_code DESC LIMIT 20')->fetchAll(),
            'users' => $users,
            'memberships' => $pdo->query('SELECT * FROM memberships ORDER BY id ASC')->fetchAll(),
            'categories' => $pdo->query('SELECT * FROM categories ORDER BY sort_order ASC, id ASC')->fetchAll(),
            'products' => $products,
            'provider_products' => $providerProducts,
            'providers' => $providers,
            'transactions' => $transactions,
            'topups' => $topups,
            'payment_invoices' => $safeAll($pdo,
                'SELECT pi.*, u.full_name AS user_name, u.email AS user_email, t.topup_code
                 FROM payment_invoices pi
                 LEFT JOIN users u ON u.id = pi.user_id
                 LEFT JOIN topups t ON t.id = pi.topup_id
                 ORDER BY pi.id DESC LIMIT 120'
            ),
            'payment_webhook_logs' => $safeAll($pdo,
                'SELECT id, gateway, event_name, delivery_id, uuid, client_ref, signature_valid, process_status, headers_json, payload_json, error_message, created_at
                 FROM payment_webhook_logs ORDER BY id DESC LIMIT 120'
            ),
            'qris_disbursements' => $safeAll($pdo,
                'SELECT qd.*, u.full_name AS user_name, u.email AS user_email
                 FROM qris_disbursements qd
                 LEFT JOIN users u ON u.id = qd.user_id
                 ORDER BY qd.id DESC LIMIT 120'
            ),
            'wallet_ledgers' => $walletLedgers,
            'payment_methods' => $pdo->query('SELECT * FROM payment_methods ORDER BY sort_order ASC, id ASC')->fetchAll(),
            'points_logs' => $pointsRows,
            'referrals' => $referrals,
            'dagets' => $dagets,
            'daget_claims' => $dagetClaims,
            'deeplinks' => $deeplinks,
            'appeals' => $appeals,
            'device_appeals' => $safeAll($pdo,
                'SELECT da.*, u.full_name AS user_name, COALESCE(ud.device_name, "Android Device") AS device_name, COALESCE(ud.is_blocked, 1) AS device_is_blocked
                 FROM device_appeals da
                 LEFT JOIN users u ON u.id = da.user_id
                 LEFT JOIN user_devices ud ON ud.device_uuid = da.device_uuid
                 ORDER BY da.id DESC LIMIT 100'
            ),
            'user_devices' => $userDevices,
            'firebase_devices' => $firebaseDevices,
            'active_sessions' => $activeSessions,
            'security_events' => $securityEvents,
            'deletion_logs' => $deletionLogs,
            'database_tables' => $dbTables,
            'custom_pages' => $pdo->query('SELECT * FROM custom_pages ORDER BY id ASC')->fetchAll(),
            'custom_navigation' => $pdo->query('SELECT * FROM custom_navigation ORDER BY sort_order ASC, id ASC')->fetchAll(),
            'announcements' => $pdo->query('SELECT * FROM announcements ORDER BY id DESC LIMIT 50')->fetchAll(),
            'notifications' => $pdo->query('SELECT * FROM notifications ORDER BY id DESC LIMIT 60')->fetchAll(),
            'notification_queue' => $safeAll($pdo,
                'SELECT nq.*, n.title AS notif_title, u.full_name AS user_name
                 FROM notification_queue nq
                 LEFT JOIN notifications n ON n.id = nq.notification_id
                 LEFT JOIN users u ON u.id = nq.target_user_id
                 ORDER BY nq.id DESC LIMIT 120'
            ),
            'notification_logs' => $pdo->query('SELECT * FROM notification_logs ORDER BY id DESC LIMIT 60')->fetchAll(),
            'membership_subscriptions' => $safeAll($pdo,
                'SELECT ms.*, u.full_name AS user_name, u.email AS user_email, m.name AS membership_name
                 FROM membership_subscriptions ms
                 LEFT JOIN users u ON u.id = ms.user_id
                 LEFT JOIN memberships m ON m.id = ms.membership_id
                 ORDER BY ms.id DESC LIMIT 100'
            ),
            'account_deletions' => $pdo->query('SELECT * FROM account_deletion_requests ORDER BY id DESC LIMIT 60')->fetchAll(),
            'admins' => $adminsList,
            'admin_roles' => $pdo->query('SELECT * FROM admin_roles ORDER BY id ASC')->fetchAll(),
            'admin_logs' => $pdo->query('SELECT l.*, a.username FROM admin_logs l LEFT JOIN admins a ON a.id = l.admin_id ORDER BY l.id DESC LIMIT 100')->fetchAll(),
            'api_logs' => $pdo->query('SELECT * FROM api_logs ORDER BY id DESC LIMIT 100')->fetchAll(),
            'error_logs' => $pdo->query('SELECT * FROM error_logs ORDER BY id DESC LIMIT 100')->fetchAll(),
            'cron_logs' => $pdo->query('SELECT * FROM cron_job_logs ORDER BY id DESC LIMIT 30')->fetchAll(),
            'shortcodes' => ShortcodeEngine::availableCatalog(),
            'system_info' => [
                'php_version' => PHP_VERSION,
                'hosting_root' => Database::config()['hosting_root'],
                'base_url' => Database::config()['base_url'],
                'uploads_writable' => is_writable(Database::config()['security']['upload_dir']),
                'htaccess_exists' => file_exists(Database::config()['hosting_root'] . '/.htaccess'),
                'installer_exists' => file_exists(Database::config()['hosting_root'] . '/install.php'),
                'cron_command' => '/usr/local/bin/php ' . Database::config()['hosting_root'] . '/cron/runner.php >/dev/null 2>&1',
                'server_time' => date('Y-m-d H:i:s') . ' WIB',
            ],
        ]);
    }

    /** POST /api/v1/admin/users/save */
    public static function saveUser(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin', 'cs'], true);
        $b = Response::jsonBody();
        $id = (int)($b['id'] ?? 0);
        $fullName = trim((string)($b['full_name'] ?? ''));
        $email = strtolower(trim((string)($b['email'] ?? '')));
        $phone = preg_replace('/[^0-9]/', '', (string)($b['phone'] ?? ''));
        $membershipId = max(1, (int)($b['membership_id'] ?? 1));
        $status = in_array($b['status'] ?? 'active', ['active', 'pending_moderation', 'suspended', 'deleted'], true) ? $b['status'] : 'active';
        $suspReason = trim((string)($b['suspension_reason'] ?? ''));
        $suspType = in_array($b['suspension_type'] ?? 'temporary', ['temporary', 'permanent'], true) ? $b['suspension_type'] : 'temporary';

        if ($id > 0) {
            if ($status === 'suspended') {
                $pdo->prepare(
                    'UPDATE users SET full_name = :n, phone = :p, membership_id = :mid, status = :st,
                     suspension_reason = :sr, suspension_type = :stype, suspended_at = COALESCE(suspended_at, NOW())
                     WHERE id = :id'
                )->execute([
                    ':n' => $fullName, ':p' => $phone ?: null, ':mid' => $membershipId, ':st' => $status,
                    ':sr' => $suspReason ?: 'Akun dinonaktifkan oleh administrator.', ':stype' => $suspType, ':id' => $id,
                ]);
                $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :id')->execute([':id' => $id]);
            } else {
                $pdo->prepare(
                    'UPDATE users SET full_name = :n, phone = :p, membership_id = :mid, status = :st,
                     suspension_reason = NULL, suspension_type = NULL, suspended_at = NULL
                     WHERE id = :id'
                )->execute([':n' => $fullName, ':p' => $phone ?: null, ':mid' => $membershipId, ':st' => $status, ':id' => $id]);
            }
            if (!empty($b['password'])) {
                $newPassword = (string)$b['password'];
                if (strlen($newPassword) < 8) {
                    Response::error('Password pengguna minimal 8 karakter', 'WEAK_PASSWORD', 422);
                }
                $pdo->prepare('UPDATE users SET password_hash = :pw WHERE id = :id')
                    ->execute([':pw' => Security::hashPassword($newPassword), ':id' => $id]);
            }
            AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'user_update', "Update user #{$id} ({$status})");
            Response::ok(['id' => $id], 'Data pengguna diperbarui');
        }

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string)($b['password'] ?? '')) < 8) {
            Response::error('Nama, email valid, dan password minimal 8 karakter wajib diisi', 'INVALID_USER_INPUT', 422);
        }
        $pdo->prepare(
            'INSERT INTO users (full_name, email, phone, password_hash, referral_code, membership_id, status)
             VALUES (:n, :e, :p, :pw, :rc, :mid, :st)'
        )->execute([
            ':n' => $fullName, ':e' => $email, ':p' => $phone ?: null,
            ':pw' => Security::hashPassword((string)$b['password']),
            ':rc' => Security::generateReferralCode($fullName),
            ':mid' => $membershipId, ':st' => $status,
        ]);
        $newId = (int)$pdo->lastInsertId();
        WalletService::ensureWallet($pdo, $newId);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'user_create', "Tambah user #{$newId} ({$email})");
        Response::ok(['id' => $newId], 'Pengguna baru berhasil ditambahkan', 201);
    }

    /** DELETE /api/v1/admin/users/{id} */
    public static function deleteUser(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $pdo->prepare('UPDATE users SET status = "deleted" WHERE id = :id')->execute([':id' => $id]);
        $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :id')->execute([':id' => $id]);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'user_delete', "Nonaktifkan & hapus sesi user #{$id}");
        Response::ok(['deleted' => true], 'Akun pengguna dinonaktifkan & seluruh sesi dicabut');
    }

    /** POST /api/v1/admin/wallets/adjust */
    public static function adjustWallet(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['finance', 'admin'], true);
        $b = Response::jsonBody();
        $userId = (int)($b['user_id'] ?? 0);
        $direction = ($b['direction'] ?? 'credit') === 'debit' ? -1 : 1;
        $amount = abs((int)($b['amount'] ?? 0));
        $note = trim((string)($b['note'] ?? 'Penyesuaian saldo oleh admin'));

        if ($userId <= 0 || $amount <= 0) {
            Response::error('User ID dan nominal wajib lebih dari 0', 'INVALID_WALLET_INPUT', 422);
        }
        try {
            $res = WalletService::mutate(
                $pdo,
                $userId,
                $direction * $amount,
                $direction > 0 ? 'admin_credit' : 'admin_debit',
                'ADM-' . Security::generateRefId('WAL'),
                $note,
                null,
                'admin:' . $admin['username']
            );
            AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'wallet_adjust', "User #{$userId} " . ($direction > 0 ? '+' : '-') . $amount . " ({$note})");
            Response::ok($res, 'Saldo pengguna berhasil diperbarui');
        } catch (RuntimeException $e) {
            Response::error($e->getMessage() === 'SALDO_TIDAK_CUKUP' ? 'Saldo pengguna tidak cukup untuk didebit' : $e->getMessage(), 'WALLET_ADJUST_FAILED', 400);
        }
    }

    /** POST /api/v1/admin/points/adjust */
    public static function adjustPoints(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['finance', 'admin'], true);
        $b = Response::jsonBody();
        $userId = (int)($b['user_id'] ?? 0);
        $direction = ($b['direction'] ?? 'credit') === 'debit' ? -1 : 1;
        $points = abs((int)($b['points'] ?? $b['amount'] ?? 0));
        $reason = trim((string)($b['reason'] ?? $b['note'] ?? 'Penyesuaian poin oleh admin'));

        if ($userId <= 0 || $points <= 0) {
            Response::error('User ID dan jumlah poin wajib lebih dari 0', 'INVALID_POINTS_INPUT', 422);
        }
        $uStmt = $pdo->prepare('SELECT id, full_name FROM users WHERE id = :id LIMIT 1');
        $uStmt->execute([':id' => $userId]);
        $u = $uStmt->fetch();
        if (!$u) {
            Response::error('Pengguna tidak ditemukan', 'USER_NOT_FOUND', 404);
        }

        $pdo->beginTransaction();
        try {
            $ref = 'ADM-PTS-' . Security::generateRefId('PT');
            $after = WalletService::addPoints($pdo, $userId, $direction * $points, $reason, $ref);
            $pdo->commit();
            AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'points_adjust', "User #{$userId} " . ($direction > 0 ? '+' : '-') . "{$points} poin ({$reason})");
            Response::ok(['user_id' => $userId, 'points_after' => $after, 'delta' => $direction * $points], 'Poin member berhasil diperbarui');
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getMessage() === 'POIN_TIDAK_CUKUP') {
                Response::error('Poin pengguna tidak mencukupi untuk dikurangi', 'INSUFFICIENT_POINTS', 400);
            }
            Security::logError($pdo, 'admin_points_adjust', $e->getMessage(), ['user_id' => $userId]);
            Response::error('Gagal memperbarui poin member', 'POINTS_ADJUST_FAILED', 400);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Security::logError($pdo, 'admin_points_adjust', $e->getMessage(), ['user_id' => $userId]);
            Response::error('Gagal memperbarui poin member', 'POINTS_ADJUST_FAILED', 500);
        }
    }

    /** POST /api/v1/admin/memberships/save */
    public static function saveMembership(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $b = Response::jsonBody();
        $id = (int)($b['id'] ?? 0);
        $billingCycle = in_array($b['billing_cycle'] ?? 'lifetime', ['lifetime', 'daily', 'weekly', 'monthly', 'yearly'], true)
            ? (string)$b['billing_cycle']
            : 'lifetime';
        $durationDays = max(0, (int)($b['duration_days'] ?? 0));
        $benefitsJson = is_array($b['benefits_json'] ?? null)
            ? json_encode($b['benefits_json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : trim((string)($b['benefits_json'] ?? ''));
        $voucherCode = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim((string)($b['voucher_code'] ?? ''))));

        $params = [
            ':n' => trim((string)($b['name'] ?? '')),
            ':bc' => trim((string)($b['badge_color'] ?? '#1B8EF2')),
            ':mt' => max(0, (int)($b['min_transactions'] ?? 0)),
            ':ms' => max(0, (int)($b['min_spend'] ?? 0)),
            ':up' => max(0, (int)($b['upgrade_price'] ?? 0)),
            ':bcyc' => $billingCycle,
            ':dd' => $durationDays,
            ':dp' => (float)($b['discount_percent'] ?? 0),
            ':cp' => (float)($b['cashback_percent'] ?? 0),
            ':cm' => (float)($b['commission_percent'] ?? 0),
            ':pm' => max(1.0, (float)($b['points_multiplier'] ?? 1.0)),
            ':ben' => $benefitsJson !== '' ? $benefitsJson : null,
            ':vc' => $voucherCode !== '' ? mb_substr($voucherCode, 0, 40) : null,
            ':en' => isset($b['enabled']) ? (int)(bool)$b['enabled'] : 1,
        ];
        if ($params[':n'] === '') {
            Response::error('Nama membership wajib diisi', 'MISSING_NAME', 422);
        }
        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare('UPDATE memberships SET name=:n, badge_color=:bc, min_transactions=:mt, min_spend=:ms, upgrade_price=:up, billing_cycle=:bcyc, duration_days=:dd, discount_percent=:dp, cashback_percent=:cp, commission_percent=:cm, points_multiplier=:pm, benefits_json=:ben, voucher_code=:vc, enabled=:en WHERE id=:id')->execute($params);
        } else {
            $pdo->prepare('INSERT INTO memberships (name,badge_color,min_transactions,min_spend,upgrade_price,billing_cycle,duration_days,discount_percent,cashback_percent,commission_percent,points_multiplier,benefits_json,voucher_code,enabled) VALUES (:n,:bc,:mt,:ms,:up,:bcyc,:dd,:dp,:cp,:cm,:pm,:ben,:vc,:en)')->execute($params);
            $id = (int)$pdo->lastInsertId();
        }
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'membership_save', "Simpan membership {$params[':n']}");
        Response::ok(['id' => $id], 'Tier membership tersimpan');
    }

    /** DELETE /api/v1/admin/memberships/{id} */
    public static function deleteMembership(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        if ($id <= 1) {
            Response::error('Tier Regular default tidak dapat dihapus', 'PROTECTED_TIER', 400);
        }
        $pdo->prepare('UPDATE users SET membership_id = 1 WHERE membership_id = :id')->execute([':id' => $id]);
        $pdo->prepare('DELETE FROM memberships WHERE id = :id')->execute([':id' => $id]);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'membership_delete', "Hapus tier membership #{$id}");
        Response::ok(['deleted' => true], 'Tier membership dihapus');
    }

    /** POST /api/v1/admin/categories/save */
    public static function saveCategory(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['operator', 'admin'], true);
        $b = Response::jsonBody();
        $id = (int)($b['id'] ?? 0);
        $name = trim((string)($b['name'] ?? ''));
        $slug = strtolower(preg_replace('/[^a-z0-9-]+/', '-', trim((string)($b['slug'] ?? $name))));
        if ($name === '' || $slug === '') {
            Response::error('Nama & slug kategori wajib diisi', 'INVALID_CATEGORY', 422);
        }
        $procMode = in_array($b['processing_mode'] ?? 'inherit', ['inherit', 'manual', 'auto'], true) ? $b['processing_mode'] : 'inherit';
        $params = [
            ':n' => $name, ':s' => $slug,
            ':in' => trim((string)($b['icon_name'] ?? 'fa-mobile-screen')),
            ':iu' => trim((string)($b['icon_url'] ?? '')) ?: null,
            ':it' => trim((string)($b['input_type'] ?? 'phone')),
            ':il' => trim((string)($b['input_label'] ?? 'Nomor Tujuan')),
            ':pm' => $procMode,
            ':blk' => !empty($b['is_blocked']) ? 1 : 0,
            ':br' => trim((string)($b['block_reason'] ?? '')) ?: null,
            ':so' => (int)($b['sort_order'] ?? 0),
            ':en' => isset($b['enabled']) ? (int)(bool)$b['enabled'] : 1,
        ];
        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare('UPDATE categories SET name=:n, slug=:s, icon_name=:in, icon_url=:iu, input_type=:it, input_label=:il, processing_mode=:pm, is_blocked=:blk, block_reason=:br, sort_order=:so, enabled=:en WHERE id=:id')->execute($params);
        } else {
            $pdo->prepare('INSERT INTO categories (name,slug,icon_name,icon_url,input_type,input_label,processing_mode,is_blocked,block_reason,sort_order,enabled) VALUES (:n,:s,:in,:iu,:it,:il,:pm,:blk,:br,:so,:en)')->execute($params);
            $id = (int)$pdo->lastInsertId();
        }
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'category_save', "Simpan kategori {$name}");
        Response::ok(['id' => $id], 'Kategori produk tersimpan');
    }

    /** DELETE /api/v1/admin/categories/{id} */
    public static function deleteCategory(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['operator', 'admin'], true);
        $pdo->prepare('DELETE FROM categories WHERE id = :id')->execute([':id' => $id]);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'category_delete', "Hapus kategori #{$id}");
        Response::ok(['deleted' => true], 'Kategori dihapus');
    }

    /** POST /api/v1/admin/products/save */
    public static function saveProduct(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['operator', 'admin'], true);
        $b = Response::jsonBody();
        $id = (int)($b['id'] ?? 0);
        $code = strtoupper(trim((string)($b['code'] ?? '')));
        $name = trim((string)($b['name'] ?? ''));
        if ($code === '' || $name === '') {
            Response::error('Kode dan nama produk wajib diisi', 'INVALID_PRODUCT', 422);
        }
        $provCode = trim((string)($b['provider_code'] ?? 'okeconnect'));
        $provIdStmt = $pdo->prepare('SELECT id FROM providers WHERE provider_code = :pc LIMIT 1');
        $provIdStmt->execute([':pc' => $provCode]);
        $provId = $provIdStmt->fetchColumn() ?: null;

        $procMode = in_array($b['processing_mode'] ?? 'inherit', ['inherit', 'manual', 'auto'], true) ? $b['processing_mode'] : 'inherit';
        $params = [
            ':cid' => max(1, (int)($b['category_id'] ?? 1)),
            ':pid' => $provId,
            ':c' => $code,
            ':n' => $name,
            ':d' => trim((string)($b['description'] ?? '')),
            ':img' => trim((string)($b['image_url'] ?? '')) ?: null,
            ':pc' => $provCode,
            ':sku' => trim((string)($b['provider_sku'] ?? $code)),
            ':pm' => $procMode,
            ':cap' => max(0, (int)($b['capital_price'] ?? 0)),
            ':sell' => max(1, (int)($b['selling_price'] ?? 0)),
            ':com' => max(0, (int)($b['commission'] ?? 0)),
            ':stk' => max(0, (int)($b['stock'] ?? 9999)),
            ':pop' => !empty($b['is_popular']) ? 1 : 0,
            ':blk' => !empty($b['is_blocked']) ? 1 : 0,
            ':br' => trim((string)($b['block_reason'] ?? '')) ?: null,
            ':st' => in_array($b['status'] ?? 'active', ['active', 'inactive', 'empty'], true) ? $b['status'] : 'active',
        ];
        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare('UPDATE products SET category_id=:cid, provider_id=:pid, code=:c, name=:n, description=:d, image_url=:img, provider_code=:pc, provider_sku=:sku, processing_mode=:pm, capital_price=:cap, selling_price=:sell, commission=:com, stock=:stk, is_popular=:pop, is_blocked=:blk, block_reason=:br, status=:st WHERE id=:id')->execute($params);
        } else {
            $pdo->prepare('INSERT INTO products (category_id,provider_id,code,name,description,image_url,provider_code,provider_sku,processing_mode,capital_price,selling_price,commission,stock,is_popular,is_blocked,block_reason,status) VALUES (:cid,:pid,:c,:n,:d,:img,:pc,:sku,:pm,:cap,:sell,:com,:stk,:pop,:blk,:br,:st)')->execute($params);
            $id = (int)$pdo->lastInsertId();
        }
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'product_save', "Simpan produk {$code}");
        Response::ok(['id' => $id], 'Produk berhasil disimpan');
    }

    /** DELETE /api/v1/admin/products/{id} */
    public static function deleteProduct(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['operator', 'admin'], true);
        $pdo->prepare('DELETE FROM products WHERE id = :id')->execute([':id' => $id]);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'product_delete', "Hapus produk #{$id}");
        Response::ok(['deleted' => true], 'Produk dihapus');
    }

    /** POST /api/v1/admin/products/bulk-add — Bulk import selected provider_products into products with markup */
    public static function bulkAddProviderProducts(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['operator', 'admin'], true);
        $b = Response::jsonBody();
        $ids = array_values(array_filter(array_map('intval', is_array($b['provider_product_ids'] ?? null) ? $b['provider_product_ids'] : [])));
        $categoryId = max(1, (int)($b['category_id'] ?? 1));
        $markupType = ($b['markup_type'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed';
        $markupValue = max(0, (float)($b['markup_value'] ?? 500));

        if (empty($ids)) {
            Response::error('Pilih minimal satu produk provider untuk ditambahkan massal', 'EMPTY_SELECTION', 422);
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare(
            "SELECT pp.*, pr.provider_code FROM provider_products pp
             INNER JOIN providers pr ON pr.id = pp.provider_id
             WHERE pp.id IN ({$placeholders})"
        );
        $stmt->execute($ids);
        $rows = $stmt->fetchAll();

        $ins = $pdo->prepare(
            'INSERT INTO products (category_id, provider_id, code, name, description, provider_code, provider_sku, capital_price, selling_price, status)
             VALUES (:cid, :pid, :code, :name, :desc, :pcode, :sku, :cap, :sell, :st)
             ON DUPLICATE KEY UPDATE capital_price = VALUES(capital_price), selling_price = VALUES(selling_price), status = VALUES(status)'
        );

        $imported = 0;
        foreach ($rows as $r) {
            $cap = (int)$r['capital_price'];
            $sell = $markupType === 'percent' ? (int)ceil($cap + ($cap * $markupValue / 100)) : ($cap + (int)$markupValue);
            $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $r['provider_code'] . '_' . $r['provider_sku']));
            $ins->execute([
                ':cid' => $categoryId,
                ':pid' => $r['provider_id'],
                ':code' => mb_substr($code, 0, 64),
                ':name' => $r['product_name'],
                ':desc' => trim(($r['brand_label'] ?? '') . ' - ' . ($r['category_label'] ?? '')),
                ':pcode' => $r['provider_code'],
                ':sku' => $r['provider_sku'],
                ':cap' => $cap,
                ':sell' => max($cap + 100, $sell),
                ':st' => $r['seller_status'] === 'active' ? 'active' : 'empty',
            ]);
            $imported++;
        }

        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'products_bulk_add', "Bulk import {$imported} produk ke kategori #{$categoryId}");
        Response::ok(['imported' => $imported], "{$imported} produk berhasil diimpor dari provider H2H");
    }

    /** POST /api/v1/admin/providers/save */
    public static function saveProvider(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['operator', 'admin'], true);
        $b = Response::jsonBody();
        $code = trim((string)($b['provider_code'] ?? ''));
        if (!in_array($code, ['okeconnect', 'digiflazz'], true)) {
            Response::error('Provider tidak didukung', 'INVALID_PROVIDER', 422);
        }

        $baseUrl = trim((string)($b['base_url'] ?? ''));
        $existingStmt = $pdo->prepare('SELECT base_url FROM providers WHERE provider_code = :pc LIMIT 1');
        $existingStmt->execute([':pc' => $code]);
        $existingBaseUrl = (string)($existingStmt->fetchColumn() ?: '');

        $isOperatorOnly = ($admin['role'] ?? '') === 'operator';
        if ($isOperatorOnly) {
            if ($baseUrl !== '' && $baseUrl !== $existingBaseUrl) {
                Response::error('Role operator tidak diizinkan mengubah base URL provider', 'ADMIN_FORBIDDEN', 403);
            }
            foreach (['api_key_or_sign', 'pin', 'password_val', 'webhook_secret'] as $secCol) {
                if (isset($b[$secCol]) && trim((string)$b[$secCol]) !== '') {
                    Response::error('Role operator tidak diizinkan mengubah kredensial rahasia provider', 'ADMIN_FORBIDDEN', 403);
                }
            }
        }

        if ($baseUrl !== '') {
            try {
                $allowedHosts = $code === 'digiflazz' ? ['api.digiflazz.com'] : ['h2h.okeconnect.com'];
                $baseUrl = Security::assertExternalProviderUrl($baseUrl, $allowedHosts);
            } catch (RuntimeException $e) {
                Response::error($e->getMessage(), 'INVALID_PROVIDER_URL', 422);
            }
        }

        $procMode = in_array($b['processing_mode'] ?? 'inherit', ['inherit', 'manual', 'auto'], true) ? $b['processing_mode'] : 'inherit';
        $sets = [
            'display_name = :dn', 'base_url = :bu', 'auth_mode = :am',
            'member_id = :mid', 'username = :un', 'sandbox_mode = :sb',
            'processing_mode = :pm', 'maintenance_mode = :mm', 'enabled = :en',
        ];
        $params = [
            ':dn' => trim((string)($b['display_name'] ?? ucfirst($code))),
            ':bu' => $baseUrl,
            ':am' => trim((string)($b['auth_mode'] ?? 'sign')),
            ':mid' => trim((string)($b['member_id'] ?? '')),
            ':un' => trim((string)($b['username'] ?? '')),
            ':sb' => !empty($b['sandbox_mode']) ? 1 : 0,
            ':pm' => $procMode,
            ':mm' => !empty($b['maintenance_mode']) ? 1 : 0,
            ':en' => !empty($b['enabled']) ? 1 : 0,
            ':pc' => $code,
        ];
        // Update sensitive secrets only if non-empty in payload and encrypt at rest
        foreach (['api_key_or_sign' => ':ak', 'pin' => ':pin', 'password_val' => ':pw', 'webhook_secret' => ':ws'] as $col => $ph) {
            if (isset($b[$col]) && trim((string)$b[$col]) !== '') {
                $sets[] = "{$col} = {$ph}";
                $params[$ph] = Security::sealSettingValue(trim((string)$b[$col]));
            }
        }
        $pdo->prepare('UPDATE providers SET ' . implode(', ', $sets) . ' WHERE provider_code = :pc')->execute($params);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'provider_save', "Update konfigurasi provider {$code}");
        Response::ok(['provider_code' => $code], 'Konfigurasi provider H2H disimpan');
    }

    /** POST /api/v1/admin/providers/{code}/test */
    public static function testProvider(PDO $pdo, string $code): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['operator', 'admin'], true);
        $cfg = $code === 'digiflazz' ? DigiflazzService::getConfig($pdo) : OkeConnectService::getConfig($pdo);
        if (!$cfg) {
            Response::error('Provider tidak ditemukan', 'PROVIDER_NOT_FOUND', 404);
        }
        $res = $code === 'digiflazz' ? DigiflazzService::checkBalance($pdo, $cfg) : OkeConnectService::checkBalance($pdo, $cfg);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'provider_test', "Test {$code}: " . ($res['ok'] ? 'OK' : 'FAIL'));
        Response::ok($res, $res['message']);
    }

    /** POST /api/v1/admin/providers/{code}/sync */
    public static function syncProviderProducts(PDO $pdo, string $code): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['operator', 'admin'], true);
        $cfg = $code === 'digiflazz' ? DigiflazzService::getConfig($pdo) : OkeConnectService::getConfig($pdo);
        if (!$cfg) {
            Response::error('Provider tidak ditemukan', 'PROVIDER_NOT_FOUND', 404);
        }
        $res = $code === 'digiflazz' ? DigiflazzService::fetchProducts($pdo, $cfg) : OkeConnectService::fetchProducts($pdo, $cfg);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'provider_sync', "Sync {$code}: " . $res['synced'] . ' produk');
        Response::ok($res, $res['message']);
    }

    /** POST /api/v1/admin/transactions/{id}/status */
    public static function updateTransactionStatus(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['finance', 'operator', 'admin'], true);
        $b = Response::jsonBody();
        $newStatus = trim((string)($b['status'] ?? ''));
        $allowed = ['waiting_payment', 'waiting_confirmation', 'processing', 'pending', 'pending_review', 'success', 'failed', 'cancelled', 'expired', 'refunded'];
        if (!in_array($newStatus, $allowed, true)) {
            Response::error('Status transaksi tidak valid', 'INVALID_STATUS', 422);
        }

        $pdo->beginTransaction();
        $trx = null;
        $notifId = null;
        $didRefund = false;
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
            if ($trx['status'] === 'success' && in_array($newStatus, ['waiting_payment', 'waiting_confirmation', 'pending', 'processing', 'pending_review'], true)) {
                $pdo->rollBack();
                Response::error('Transaksi yang sudah sukses tidak dapat dikembalikan ke status menunggu', 'INVALID_STATUS_TRANSITION', 409);
            }

            if ($newStatus === 'refunded' && $trx['payment_status'] !== 'paid') {
                $pdo->rollBack();
                Response::error('Transaksi belum berstatus dibayar sehingga tidak dapat direfund', 'CANNOT_REFUND_UNPAID', 409);
            }

            $sn = trim((string)($b['serial_number'] ?? ($trx['serial_number'] ?? '')));
            $note = trim((string)($b['note'] ?? 'Update status oleh admin'));

            $shouldRefund = !empty($trx['user_id'])
                && $trx['payment_status'] === 'paid'
                && $trx['status'] !== 'refunded'
                && (
                    $newStatus === 'refunded'
                    || (in_array($newStatus, ['failed', 'cancelled'], true) && strtolower((string)$trx['payment_method_code']) === 'saldo')
                );

            if ($shouldRefund) {
                WalletService::mutate(
                    $pdo,
                    (int)$trx['user_id'],
                    (int)$trx['total_amount'],
                    'refund',
                    'REFUND-' . $trx['ref_id'],
                    'Refund transaksi ' . $trx['ref_id'] . ' (' . $newStatus . ')',
                    $trx['ref_id'],
                    'admin:' . $admin['username']
                );
                $didRefund = true;
            }

            $payStatus = $didRefund || $newStatus === 'refunded'
                ? 'refunded'
                : (in_array($newStatus, ['success', 'processing'], true) ? 'paid' : $trx['payment_status']);

            $pdo->prepare(
                'UPDATE transactions SET status = :st, payment_status = :ps, serial_number = :sn, customer_message = :msg,
                 admin_note = :an, refunded_at = CASE WHEN :rf = 1 THEN COALESCE(refunded_at, NOW()) ELSE refunded_at END
                 WHERE id = :id'
            )->execute([
                ':st' => $newStatus,
                ':ps' => $payStatus,
                ':sn' => $sn ?: null,
                ':msg' => $note,
                ':an' => $note,
                ':rf' => ($didRefund || $newStatus === 'refunded') ? 1 : 0,
                ':id' => $id,
            ]);

            $pdo->prepare('INSERT INTO transaction_logs (transaction_id, status_from, status_to, note, actor) VALUES (:tid, :sf, :st, :n, :a)')
                ->execute([':tid' => $id, ':sf' => $trx['status'], ':st' => $newStatus, ':n' => $note . ($didRefund ? ' (Saldo direfund otomatis)' : ''), ':a' => 'admin:' . $admin['username']]);

            // Award loyalty points idempotently when manually confirmed as success
            if ($newStatus === 'success' && $trx['status'] !== 'success' && !empty($trx['user_id'])) {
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

            $pendingTrxNotif = null;
            if (!empty($trx['user_id']) && ($newStatus === 'success' || $didRefund)) {
                $pendingTrxNotif = [
                    'event' => $newStatus === 'success' ? 'trx_success' : 'trx_failed',
                    'title' => $newStatus === 'success' ? 'Transaksi Berhasil' : 'Dana Transaksi Dikembalikan',
                    'body' => $newStatus === 'success'
                        ? ($trx['product_name'] . ' (' . $trx['ref_id'] . ') berhasil diproses.' . ($sn !== '' ? ' SN: ' . $sn : ''))
                        : ('Saldo Rp ' . number_format((float)$trx['total_amount'], 0, ',', '.') . ' dari transaksi ' . $trx['ref_id'] . ' telah dikembalikan ke dompet Anda.'),
                    'user_id' => (int)$trx['user_id'],
                ];
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Security::logError($pdo, 'admin_trx_status', $e->getMessage(), ['trx_id' => $id]);
            Response::error('Gagal memperbarui status transaksi', 'TRX_STATUS_FAILED', 500);
        }

        // Dispatch push notification & optional H2H after DB lock is released
        if ($pendingTrxNotif !== null && class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, $pendingTrxNotif['event'], [
                'title' => $pendingTrxNotif['title'],
                'body' => $pendingTrxNotif['body'],
                'target_type' => 'user',
                'target_id' => $pendingTrxNotif['user_id'],
                'target_page_id' => 'riwayat',
                'channel_id' => 'transactions',
            ]);
        }

        if (!empty($b['dispatch_h2h']) && $newStatus === 'processing') {
            $pStmt = $pdo->prepare('SELECT * FROM products WHERE id = :pid LIMIT 1');
            $pStmt->execute([':pid' => $trx['product_id']]);
            if ($prod = $pStmt->fetch()) {
                $uObj = null;
                if (!empty($trx['user_id'])) {
                    $uStmt = $pdo->prepare('SELECT u.*, m.points_multiplier FROM users u LEFT JOIN memberships m ON m.id = u.membership_id WHERE u.id = :uid LIMIT 1');
                    $uStmt->execute([':uid' => $trx['user_id']]);
                    $uObj = $uStmt->fetch() ?: null;
                }
                TransactionController::dispatchToProvider($pdo, $id, $prod, $trx['ref_id'], $trx['destination'], $uObj);
            }
        }

        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'trx_status', "TRX {$trx['ref_id']} -> {$newStatus}" . ($didRefund ? ' (+refund)' : ''));
        Response::ok(['id' => $id, 'status' => $newStatus, 'refunded' => $didRefund], $didRefund ? 'Status diperbarui & saldo member direfund otomatis' : 'Status transaksi berhasil diperbarui');
    }

    /** POST /api/v1/admin/transactions/{id}/check-h2h */
    public static function reconcileTransaction(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['finance', 'operator', 'admin'], true);
        $stmt = $pdo->prepare(
            'SELECT t.*, p.provider_sku FROM transactions t INNER JOIN products p ON p.id = t.product_id WHERE t.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $trx = $stmt->fetch();
        if (!$trx) {
            Response::error('Transaksi tidak ditemukan', 'TRX_NOT_FOUND', 404);
        }
        $prov = $trx['provider_code'] ?? 'okeconnect';
        $cfg = $prov === 'digiflazz' ? DigiflazzService::getConfig($pdo) : OkeConnectService::getConfig($pdo);
        if (!$cfg) {
            Response::error('Konfigurasi provider H2H tidak ditemukan', 'PROVIDER_MISSING', 404);
        }
        $check = $prov === 'digiflazz'
            ? DigiflazzService::checkStatus($pdo, $cfg, $trx['ref_id'], (string)$trx['provider_sku'], (string)$trx['destination'])
            : OkeConnectService::checkStatus($pdo, $cfg, $trx['ref_id'], (string)$trx['provider_sku'], (string)$trx['destination']);

        $finalStatus = $check['status'];
        $didRefund = false;
        $notifId = null;

        $pdo->beginTransaction();
        try {
            $lockStmt = $pdo->prepare('SELECT * FROM transactions WHERE id = :id FOR UPDATE');
            $lockStmt->execute([':id' => $id]);
            $locked = $lockStmt->fetch();
            if ($locked && !in_array($locked['status'], ['success', 'refunded', 'cancelled', 'expired'], true)) {
                if ($finalStatus === 'failed' && !empty($locked['user_id']) && $locked['payment_status'] === 'paid' && strtolower((string)$locked['payment_method_code']) === 'saldo') {
                    WalletService::mutate($pdo, (int)$locked['user_id'], (int)$locked['total_amount'], 'refund', 'REFUND-' . $locked['ref_id'], 'Refund otomatis cek H2H gagal ' . $locked['ref_id'], $locked['ref_id'], 'admin:' . $admin['username']);
                    $finalStatus = 'refunded';
                    $didRefund = true;
                }

                $pdo->prepare(
                    'UPDATE transactions SET status = :st, provider_status = :pst,
                     payment_status = CASE WHEN :rf = 1 THEN "refunded" ELSE payment_status END,
                     refunded_at = CASE WHEN :rf2 = 1 THEN COALESCE(refunded_at, NOW()) ELSE refunded_at END,
                     serial_number = COALESCE(NULLIF(:sn, ""), serial_number),
                     customer_message = :msg, provider_raw_response = :raw WHERE id = :id'
                )->execute([
                    ':st' => $finalStatus, ':pst' => $check['status'],
                    ':rf' => $didRefund ? 1 : 0, ':rf2' => $didRefund ? 1 : 0,
                    ':sn' => (string)($check['serial_number'] ?? ''),
                    ':msg' => $check['message'], ':raw' => $check['raw'], ':id' => $id,
                ]);

                $pdo->prepare('INSERT INTO transaction_logs (transaction_id, status_from, status_to, note, actor) VALUES (:tid, :sf, :st, :n, :a)')
                    ->execute([':tid' => $id, ':sf' => $locked['status'], ':st' => $finalStatus, ':n' => 'Cek H2H: ' . $check['message'] . ($didRefund ? ' (Saldo direfund)' : ''), ':a' => 'admin:' . $admin['username']]);

                if ($finalStatus === 'success' && $locked['status'] !== 'success' && !empty($locked['user_id'])) {
                    $ptsCheck = $pdo->prepare('SELECT COUNT(*) FROM points WHERE user_id = :uid AND reference_id = :ref AND delta > 0');
                    $ptsCheck->execute([':uid' => $locked['user_id'], ':ref' => $locked['ref_id']]);
                    if ((int)$ptsCheck->fetchColumn() === 0) {
                        $mStmt = $pdo->prepare('SELECT m.points_multiplier FROM users u INNER JOIN memberships m ON m.id = u.membership_id WHERE u.id = :uid LIMIT 1');
                        $mStmt->execute([':uid' => $locked['user_id']]);
                        $mult = (float)($mStmt->fetchColumn() ?: 1.0);
                        $pts = max(1, (int)floor((int)$locked['selling_price'] / 5000) * max(1, (int)round($mult)));
                        WalletService::addPoints($pdo, (int)$locked['user_id'], $pts, 'Reward transaksi ' . $locked['ref_id'], $locked['ref_id']);
                    }
                }

                $pendingReconNotif = null;
                if (!empty($locked['user_id']) && ($finalStatus === 'success' || $didRefund)) {
                    $pendingReconNotif = [
                        'event' => $finalStatus === 'success' ? 'trx_success' : 'trx_failed',
                        'title' => $finalStatus === 'success' ? 'Transaksi Berhasil' : 'Dana Transaksi Dikembalikan',
                        'body' => $finalStatus === 'success'
                            ? ($locked['product_name'] . ' (' . $locked['ref_id'] . ') berhasil diproses.' . (!empty($check['serial_number']) ? ' SN: ' . $check['serial_number'] : ''))
                            : ('Saldo Rp ' . number_format((float)$locked['total_amount'], 0, ',', '.') . ' dari transaksi ' . $locked['ref_id'] . ' telah dikembalikan ke dompet Anda.'),
                        'user_id' => (int)$locked['user_id'],
                    ];
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Response::error('Gagal memperbarui hasil cek H2H', 'RECONCILE_FAILED', 500);
        }

        if (!empty($pendingReconNotif) && class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, $pendingReconNotif['event'], [
                'title' => $pendingReconNotif['title'],
                'body' => $pendingReconNotif['body'],
                'target_type' => 'user',
                'target_id' => $pendingReconNotif['user_id'],
                'target_page_id' => 'riwayat',
                'channel_id' => 'transactions',
            ]);
        }

        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'trx_check_h2h', "Cek H2H {$trx['ref_id']} => {$finalStatus}");
        Response::ok(array_merge($check, ['status' => $finalStatus, 'refunded' => $didRefund]), 'Status H2H diperiksa: ' . $finalStatus);
    }

    /** POST /api/v1/admin/topups/{id}/process */
    public static function processTopup(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['finance', 'admin'], true);
        $b = Response::jsonBody();
        $action = ($b['action'] ?? '') === 'approve' ? 'approved' : 'rejected';
        $note = trim((string)($b['admin_note'] ?? ''));

        $pdo->beginTransaction();
        $topup = null;
        $walletRes = null;
        $notifId = null;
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

            $pdo->prepare('UPDATE topups SET status = :st, admin_note = :n, approved_by = :aid, approved_at = NOW() WHERE id = :id')
                ->execute([':st' => $action, ':n' => $note, ':aid' => $admin['id'], ':id' => $id]);
            try {
                $pdo->prepare('INSERT INTO topup_logs (topup_id, status_from, status_to, note, actor) VALUES (:tid, :sf, :st, :n, :a)')
                    ->execute([':tid' => $id, ':sf' => $topup['status'], ':st' => $action, ':n' => $note ?: ('Diproses admin: ' . $action), ':a' => 'admin:' . $admin['username']]);
            } catch (Throwable) {
            }

            $pendingTopupNotif = null;
            if ($action === 'approved') {
                $walletRes = WalletService::mutate(
                    $pdo,
                    (int)$topup['user_id'],
                    (int)$topup['amount'],
                    'topup',
                    'TOPUP-' . $topup['topup_code'],
                    'Top Up Saldo ' . $topup['topup_code'],
                    $topup['topup_code'],
                    'admin:' . $admin['username']
                );
                $pendingTopupNotif = [
                    'event' => 'topup_success',
                    'title' => 'Top Up Berhasil',
                    'body' => 'Saldo Rp ' . number_format((float)$topup['amount'], 0, ',', '.') . ' telah masuk ke dompet Skyzz Pedia Anda.',
                    'user_id' => (int)$topup['user_id'],
                    'page' => 'mutasi',
                ];
            } else {
                $pendingTopupNotif = [
                    'event' => 'topup_failed',
                    'title' => 'Top Up Ditolak',
                    'body' => 'Top Up ' . $topup['topup_code'] . ' ditolak. ' . ($note ?: 'Hubungi CS jika ada kendala.'),
                    'user_id' => (int)$topup['user_id'],
                    'page' => 'topup',
                ];
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Security::logError($pdo, 'admin_topup_process', $e->getMessage(), ['topup_id' => $id]);
            Response::error('Gagal memproses top up', 'TOPUP_PROCESS_FAILED', 500);
        }

        if (!empty($pendingTopupNotif) && class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, $pendingTopupNotif['event'], [
                'title' => $pendingTopupNotif['title'],
                'body' => $pendingTopupNotif['body'],
                'target_type' => 'user',
                'target_id' => $pendingTopupNotif['user_id'],
                'target_page_id' => $pendingTopupNotif['page'],
                'channel_id' => 'transactions',
            ]);
        }

        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'topup_' . $action, "Topup {$topup['topup_code']} Rp {$topup['amount']}");
        Response::ok([
            'status' => $action,
            'balance_after' => $walletRes['balance_after'] ?? null,
        ], $action === 'approved' ? 'Top up disetujui dan saldo otomatis masuk' : 'Top up ditolak');
    }

    /** POST /api/v1/admin/payment-methods/save */
    public static function savePaymentMethod(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['finance', 'admin'], true);
        $b = Response::jsonBody();
        $id = (int)($b['id'] ?? 0);
        $code = strtolower(preg_replace('/[^a-z0-9_]/', '_', trim((string)($b['code'] ?? ''))));
        $name = trim((string)($b['name'] ?? ''));
        if ($code === '' || $name === '') {
            Response::error('Kode dan nama metode pembayaran wajib diisi', 'INVALID_PM', 422);
        }
        $topupMode = in_array($b['topup_mode'] ?? 'inherit', ['inherit', 'manual', 'auto'], true) ? $b['topup_mode'] : 'inherit';
        $params = [
            ':c' => $code, ':n' => $name,
            ':mt' => trim((string)($b['method_type'] ?? 'qris_static')),
            ':tm' => $topupMode,
            ':an' => trim((string)($b['account_number'] ?? '')) ?: null,
            ':nm' => trim((string)($b['account_name'] ?? '')) ?: null,
            ':qr' => trim((string)($b['qris_image_url'] ?? '')) ?: null,
            ':lg' => trim((string)($b['logo_url'] ?? '')) ?: null,
            ':af' => max(0, (int)($b['admin_fee'] ?? 0)),
            ':mn' => max(1000, (int)($b['min_amount'] ?? 10000)),
            ':mx' => max(10000, (int)($b['max_amount'] ?? 10000000)),
            ':rl' => !empty($b['requires_login']) ? 1 : 0,
            ':rp' => !empty($b['requires_proof']) ? 1 : 0,
            ':at' => !empty($b['allow_topup']) ? 1 : 0,
            ':tbr' => trim((string)($b['topup_block_reason'] ?? '')) ?: null,
            ':ac' => !empty($b['allow_checkout']) ? 1 : 0,
            ':ins' => trim((string)($b['instructions'] ?? '')),
            ':so' => (int)($b['sort_order'] ?? 0),
            ':en' => isset($b['enabled']) ? (int)(bool)$b['enabled'] : 1,
        ];
        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare('UPDATE payment_methods SET code=:c,name=:n,method_type=:mt,topup_mode=:tm,account_number=:an,account_name=:nm,qris_image_url=:qr,logo_url=:lg,admin_fee=:af,min_amount=:mn,max_amount=:mx,requires_login=:rl,requires_proof=:rp,allow_topup=:at,topup_block_reason=:tbr,allow_checkout=:ac,instructions=:ins,sort_order=:so,enabled=:en WHERE id=:id')->execute($params);
        } else {
            $pdo->prepare('INSERT INTO payment_methods (code,name,method_type,topup_mode,account_number,account_name,qris_image_url,logo_url,admin_fee,min_amount,max_amount,requires_login,requires_proof,allow_topup,topup_block_reason,allow_checkout,instructions,sort_order,enabled) VALUES (:c,:n,:mt,:tm,:an,:nm,:qr,:lg,:af,:mn,:mx,:rl,:rp,:at,:tbr,:ac,:ins,:so,:en)')->execute($params);
            $id = (int)$pdo->lastInsertId();
        }
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'payment_method_save', "Simpan metode {$code}");
        Response::ok(['id' => $id], 'Metode pembayaran tersimpan');
    }

    /** POST /api/v1/admin/payment-methods/upload-qris */
    public static function uploadQrisImage(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['finance', 'admin'], true);
        if (empty($_FILES['image'])) {
            Response::error('File gambar QRIS wajib diunggah', 'MISSING_IMAGE', 400);
        }
        $url = Security::saveUploadedImage($_FILES['image'], 'qris');
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'qris_upload', "Upload QRIS {$url}");
        Response::ok(['qris_image_url' => $url], 'Gambar QRIS berhasil diunggah');
    }

    /** DELETE /api/v1/admin/payment-methods/{id} */
    public static function deletePaymentMethod(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['finance', 'admin'], true);
        $pdo->prepare('DELETE FROM payment_methods WHERE id = :id AND code <> "saldo"')->execute([':id' => $id]);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'payment_method_delete', "Hapus metode #{$id}");
        Response::ok(['deleted' => true], 'Metode pembayaran dihapus');
    }

    /** POST /api/v1/admin/motazr/test */
    public static function testMotazrConnection(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['finance', 'admin'], true);
        MotazrService::ensureSchema($pdo);
        $cfg = MotazrService::getConfig($pdo);
        $res = MotazrService::testConnection($cfg);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'motazr_test', ($res['ok'] ? 'OK: ' : 'FAIL: ') . $res['message']);
        if (!$res['ok']) {
            Response::error($res['message'], 'MOTAZR_TEST_FAILED', 422, ['http_code' => $res['http_code']]);
        }
        Response::ok([
            'http_code' => $res['http_code'],
            'api_url' => $cfg['api_url'],
            'callback_url' => $cfg['callback_url'],
        ], $res['message']);
    }
}
