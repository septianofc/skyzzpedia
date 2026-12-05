<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Web Admin JSON Controller
 * First-run admin setup (no hardcoded default password), Dashboard, Unified Custom Pages,
 * Navigation, Deeplinks, Products & Bulk Import, Topup ACC (+ auto-process linked trx),
 * Members, H2H OkeConnect & Digiflazz, FCM Push, Legal, APK Updates & DB Backup.
 */
class AdminController
{
    public static function bootstrapStatus(PDO $pdo): never
    {
        $count = (int)$pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
        Response::ok(['needs_setup' => $count === 0], 'Status inisialisasi admin');
    }

    public static function bootstrapCreate(PDO $pdo): never
    {
        $count = (int)$pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
        if ($count > 0) {
            Response::error('Akun Super Admin sudah dibuat sebelumnya.', 'ADMIN_ALREADY_INITIALIZED', 409);
        }
        $body = Response::jsonBody();
        $username = trim((string)($body['username'] ?? 'admin'));
        $email = filter_var(trim((string)($body['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $fullName = trim((string)($body['full_name'] ?? 'Super Admin Skyzz Pedia'));
        $password = (string)($body['password'] ?? '');

        if ($username === '' || !$email || strlen($password) < 8) {
            Response::error('Username, email valid, dan password minimal 8 karakter wajib diisi.', 'VALIDATION_ERROR', 422);
        }

        $token = Security::generateToken(40);
        $pdo->prepare(
            'INSERT INTO admin_users (username, email, full_name, password_hash, role, api_token_hash, token_expires_at, last_login_at)
             VALUES (:u, :e, :fn, :ph, "super_admin", :th, DATE_ADD(NOW(), INTERVAL 12 HOUR), NOW())'
        )->execute([
            ':u' => $username,
            ':e' => $email,
            ':fn' => $fullName,
            ':ph' => Security::hashPassword($password),
            ':th' => Security::hashToken($token),
        ]);

        $adminId = (int)$pdo->lastInsertId();
        AuthMiddleware::logAdminAction($pdo, $adminId, 'admin_bootstrap', 'Akun Super Admin pertama dibuat');

        Response::ok([
            'token' => $token,
            'admin' => ['id' => $adminId, 'username' => $username, 'email' => $email, 'full_name' => $fullName, 'role' => 'super_admin'],
        ], 'Super Admin berhasil dibuat dan login', 201);
    }

    public static function login(PDO $pdo): never
    {
        $body = Response::jsonBody();
        $identity = trim((string)($body['username'] ?? $body['email'] ?? ''));
        $password = (string)($body['password'] ?? '');

        $stmt = $pdo->prepare('SELECT * FROM admin_users WHERE (username = :u OR email = :e) AND is_active = 1 LIMIT 1');
        $stmt->execute([':u' => $identity, ':e' => $identity]);
        $admin = $stmt->fetch();

        if (!$admin || !Security::verifyPassword($password, $admin['password_hash'])) {
            Response::error('Username/Email atau password admin salah.', 'ADMIN_INVALID_CREDENTIALS', 401);
        }

        $token = Security::generateToken(40);
        $pdo->prepare('UPDATE admin_users SET api_token_hash = :th, token_expires_at = DATE_ADD(NOW(), INTERVAL 12 HOUR), last_login_at = NOW() WHERE id = :id')
            ->execute([':th' => Security::hashToken($token), ':id' => $admin['id']]);
        AuthMiddleware::logAdminAction($pdo, (int)$admin['id'], 'admin_login', 'Login Web Admin');

        Response::ok([
            'token' => $token,
            'admin' => [
                'id' => (int)$admin['id'],
                'username' => $admin['username'],
                'email' => $admin['email'],
                'full_name' => $admin['full_name'],
                'role' => $admin['role'],
            ],
        ], 'Login admin berhasil');
    }

    public static function dashboard(PDO $pdo): never
    {
        AuthMiddleware::requireAdmin($pdo);
        $stats = [
            'total_members' => (int)$pdo->query('SELECT COUNT(*) FROM members')->fetchColumn(),
            'total_member_balance' => (int)$pdo->query('SELECT COALESCE(SUM(balance),0) FROM members')->fetchColumn(),
            'today_transactions' => (int)$pdo->query('SELECT COUNT(*) FROM transactions WHERE DATE(created_at)=CURDATE()')->fetchColumn(),
            'today_revenue' => (int)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM transactions WHERE DATE(created_at)=CURDATE() AND status='success'")->fetchColumn(),
            'pending_topups' => (int)$pdo->query("SELECT COUNT(*) FROM topups WHERE status IN ('pending','waiting_confirmation')")->fetchColumn(),
            'pending_trx' => (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE status IN ('pending','pending_review','waiting_confirmation')")->fetchColumn(),
            'total_products' => (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn(),
            'total_custom_pages' => (int)$pdo->query('SELECT COUNT(*) FROM app_pages')->fetchColumn(),
            'providers' => $pdo->query('SELECT provider_code, display_name, connection_status, last_balance, last_checked_at, sandbox_mode, enabled FROM provider_configs')->fetchAll(),
            'recent_transactions' => $pdo->query('SELECT id, ref_id, product_name, destination, total_amount, payment_method_code, status, created_at FROM transactions ORDER BY id DESC LIMIT 10')->fetchAll(),
            'shortcodes' => ShortcodeEngine::availableCatalog(),
        ];
        Response::ok($stats, 'Dashboard statistik berhasil dimuat');
    }

    public static function saveAppSettings(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin']);
        $body = Response::jsonBody();
        $app = AuthMiddleware::getApplication($pdo);
        $newCacheId = 'skyzz-' . date('ymdHis');

        $mergedSettings = array_merge($app['settings'], is_array($body['settings'] ?? null) ? $body['settings'] : []);

        $pdo->prepare(
            'UPDATE applications SET
                app_name = :an, store_name = :sn, app_version = :av, version_code = :vc,
                cache_id = :cid, theme_primary = :tp, theme_dark = :td, theme_light = :tl, theme_accent = :ta,
                website_url = :wu, privacy_policy_url = :pp, terms_url = :tu, account_deletion_url = :ad,
                admin_whatsapp = :wa, admin_email = :em, maintenance_mode = :mm, maintenance_message = :msg,
                settings_json = :sj
             WHERE id = :id'
        )->execute([
            ':an' => trim((string)($body['app_name'] ?? $app['app_name'])),
            ':sn' => trim((string)($body['store_name'] ?? $app['store_name'])),
            ':av' => trim((string)($body['app_version'] ?? $app['app_version'])),
            ':vc' => (int)($body['version_code'] ?? $app['version_code']),
            ':cid' => $newCacheId,
            ':tp' => trim((string)($body['theme_primary'] ?? $app['theme_primary'])),
            ':td' => trim((string)($body['theme_dark'] ?? $app['theme_dark'])),
            ':tl' => trim((string)($body['theme_light'] ?? $app['theme_light'])),
            ':ta' => trim((string)($body['theme_accent'] ?? $app['theme_accent'])),
            ':wu' => trim((string)($body['website_url'] ?? $app['website_url'])),
            ':pp' => trim((string)($body['privacy_policy_url'] ?? $app['privacy_policy_url'])),
            ':tu' => trim((string)($body['terms_url'] ?? $app['terms_url'])),
            ':ad' => trim((string)($body['account_deletion_url'] ?? $app['account_deletion_url'])),
            ':wa' => trim((string)($body['admin_whatsapp'] ?? $app['admin_whatsapp'])),
            ':em' => trim((string)($body['admin_email'] ?? $app['admin_email'])),
            ':mm' => !empty($body['maintenance_mode']) ? 1 : 0,
            ':msg' => trim((string)($body['maintenance_message'] ?? '')),
            ':sj' => json_encode($mergedSettings, JSON_UNESCAPED_UNICODE),
            ':id' => $app['id'],
        ]);

        AuthMiddleware::logAdminAction($pdo, (int)$admin['id'], 'update_app_settings', 'Cache-ID baru: ' . $newCacheId);
        Response::ok(['cache_id' => $newCacheId], 'Pengaturan aplikasi & Cache-ID berhasil diperbarui');
    }

    // Unified Custom Pages (Single Code Field for HTML + CSS + JS)
    public static function listPages(PDO $pdo): never
    {
        AuthMiddleware::requireAdmin($pdo);
        $pages = $pdo->query('SELECT * FROM app_pages ORDER BY id DESC')->fetchAll();
        Response::ok($pages, 'Daftar halaman kustom');
    }

    public static function savePage(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin']);
        $body = Response::jsonBody();
        $pageId = preg_replace('/[^a-zA-Z0-9_\-]/', '', trim((string)($body['page_id'] ?? '')));
        $name = trim((string)($body['name'] ?? ''));
        $unifiedCode = (string)($body['unified_code'] ?? $body['code'] ?? '');
        $pageType = trim((string)($body['page_type'] ?? 'unified_code'));
        $requiresLogin = !empty($body['requires_login']) ? 1 : 0;
        $cacheEnabled = isset($body['cache_enabled']) ? (!empty($body['cache_enabled']) ? 1 : 0) : 1;
        $enabled = isset($body['enabled']) ? (!empty($body['enabled']) ? 1 : 0) : 1;
        $apiPerms = json_encode($body['api_permissions'] ?? ['categories.read', 'products.read']);

        if ($pageId === '' || $name === '') {
            Response::error('Page ID dan Nama Halaman wajib diisi.', 'VALIDATION_ERROR', 422);
        }

        $existsStmt = $pdo->prepare('SELECT * FROM app_pages WHERE page_id = :pid LIMIT 1');
        $existsStmt->execute([':pid' => $pageId]);
        $existing = $existsStmt->fetch();

        if ($existing) {
            $newVer = (int)$existing['version'] + 1;
            $newCacheId = "page-{$pageId}-v{$newVer}-" . substr(md5($unifiedCode), 0, 6);
            $pdo->prepare('INSERT INTO app_page_versions (page_id, version, unified_code, changed_by) VALUES (:pid, :v, :c, :aid)')
                ->execute([':pid' => $pageId, ':v' => $existing['version'], ':c' => $existing['unified_code'], ':aid' => $admin['id']]);

            $pdo->prepare(
                'UPDATE app_pages SET name = :n, page_type = :pt, unified_code = :uc, version = :v, cache_id = :cid,
                        requires_login = :rl, cache_enabled = :ce, api_permissions_json = :ap, enabled = :en
                 WHERE page_id = :pid'
            )->execute([
                ':n' => $name, ':pt' => $pageType, ':uc' => $unifiedCode, ':v' => $newVer, ':cid' => $newCacheId,
                ':rl' => $requiresLogin, ':ce' => $cacheEnabled, ':ap' => $apiPerms, ':en' => $enabled, ':pid' => $pageId,
            ]);
        } else {
            $newVer = 1;
            $newCacheId = "page-{$pageId}-v1-" . substr(md5($unifiedCode), 0, 6);
            $pdo->prepare(
                'INSERT INTO app_pages (page_id, name, page_type, unified_code, version, cache_id, requires_login, cache_enabled, api_permissions_json, enabled)
                 VALUES (:pid, :n, :pt, :uc, 1, :cid, :rl, :ce, :ap, :en)'
            )->execute([
                ':pid' => $pageId, ':n' => $name, ':pt' => $pageType, ':uc' => $unifiedCode, ':cid' => $newCacheId,
                ':rl' => $requiresLogin, ':ce' => $cacheEnabled, ':ap' => $apiPerms, ':en' => $enabled,
            ]);
        }

        // Bump global app cache_id so APK knows custom pages changed
        $pdo->prepare('UPDATE applications SET cache_id = :cid')->execute([':cid' => 'skyzz-' . date('ymdHis')]);
        AuthMiddleware::logAdminAction($pdo, (int)$admin['id'], 'save_custom_page', "Page: {$pageId} v{$newVer}");

        Response::ok(['page_id' => $pageId, 'version' => $newVer, 'cache_id' => $newCacheId], 'Halaman kustom tersimpan dalam satu blok kode');
    }

    public static function listNavigation(PDO $pdo): never
    {
        AuthMiddleware::requireAdmin($pdo);
        Response::ok($pdo->query('SELECT * FROM app_navigation ORDER BY sort_order ASC, id ASC')->fetchAll(), 'Daftar navigasi');
    }

    public static function saveNavigation(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin']);
        $b = Response::jsonBody();
        $navKey = preg_replace('/[^a-zA-Z0-9_\-]/', '', trim((string)($b['nav_key'] ?? 'nav_' . time())));
        $pdo->prepare(
            'INSERT INTO app_navigation (nav_key, label, icon_name, icon_url, position, shape, nav_type, target, sort_order, requires_login, enabled)
             VALUES (:k, :l, :in, :iu, :pos, :sh, :nt, :tg, :so, :rl, :en)
             ON DUPLICATE KEY UPDATE label=VALUES(label), icon_name=VALUES(icon_name), icon_url=VALUES(icon_url),
             position=VALUES(position), shape=VALUES(shape), nav_type=VALUES(nav_type), target=VALUES(target),
             sort_order=VALUES(sort_order), requires_login=VALUES(requires_login), enabled=VALUES(enabled)'
        )->execute([
            ':k' => $navKey,
            ':l' => trim((string)($b['label'] ?? 'Menu')),
            ':in' => trim((string)($b['icon_name'] ?? 'apps')),
            ':iu' => trim((string)($b['icon_url'] ?? '')) ?: null,
            ':pos' => ($b['position'] ?? 'normal') === 'center' ? 'center' : 'normal',
            ':sh' => ($b['shape'] ?? 'default') === 'circle_elevated' ? 'circle_elevated' : 'default',
            ':nt' => trim((string)($b['nav_type'] ?? 'native')),
            ':tg' => trim((string)($b['target'] ?? 'home')),
            ':so' => (int)($b['sort_order'] ?? 1),
            ':rl' => !empty($b['requires_login']) ? 1 : 0,
            ':en' => isset($b['enabled']) ? (!empty($b['enabled']) ? 1 : 0) : 1,
        ]);
        $pdo->prepare('UPDATE applications SET cache_id = :cid')->execute([':cid' => 'skyzz-' . date('ymdHis')]);
        AuthMiddleware::logAdminAction($pdo, (int)$admin['id'], 'save_navigation', $navKey);
        Response::ok(['nav_key' => $navKey], 'Menu navigasi berhasil disimpan');
    }

    public static function saveDeeplink(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin']);
        $b = Response::jsonBody();
        $pattern = trim((string)($b['path_pattern'] ?? ''));
        if ($pattern === '') {
            Response::error('Path pattern deeplink wajib diisi.', 'VALIDATION_ERROR', 422);
        }
        $pdo->prepare(
            'INSERT INTO app_deeplinks (name, path_pattern, scheme_url, web_url, target_type, target_value, requires_login, enabled)
             VALUES (:n, :pp, :su, :wu, :tt, :tv, :rl, :en)
             ON DUPLICATE KEY UPDATE name=VALUES(name), scheme_url=VALUES(scheme_url), web_url=VALUES(web_url),
             target_type=VALUES(target_type), target_value=VALUES(target_value), requires_login=VALUES(requires_login), enabled=VALUES(enabled)'
        )->execute([
            ':n' => trim((string)($b['name'] ?? $pattern)),
            ':pp' => $pattern,
            ':su' => trim((string)($b['scheme_url'] ?? ('skyzzpedia://' . $pattern))),
            ':wu' => trim((string)($b['web_url'] ?? ('https://app.septianfr.web.id/open/' . $pattern))),
            ':tt' => trim((string)($b['target_type'] ?? 'custom_page')),
            ':tv' => trim((string)($b['target_value'] ?? $pattern)),
            ':rl' => !empty($b['requires_login']) ? 1 : 0,
            ':en' => isset($b['enabled']) ? (!empty($b['enabled']) ? 1 : 0) : 1,
        ]);
        $pdo->prepare('UPDATE applications SET cache_id = :cid')->execute([':cid' => 'skyzz-' . date('ymdHis')]);
        AuthMiddleware::logAdminAction($pdo, (int)$admin['id'], 'save_deeplink', $pattern);
        Response::ok(['path_pattern' => $pattern], 'Deeplink berhasil disimpan');
    }

    public static function listProductsAdmin(PDO $pdo): never
    {
        AuthMiddleware::requireAdmin($pdo);
        $prods = $pdo->query('SELECT p.*, c.name AS category_name FROM products p INNER JOIN categories c ON c.id = p.category_id ORDER BY p.id DESC LIMIT 300')->fetchAll();
        $cats = $pdo->query('SELECT * FROM categories ORDER BY sort_order ASC')->fetchAll();
        Response::ok(['products' => $prods, 'categories' => $cats], 'Data produk dan kategori');
    }

    public static function saveProduct(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin', 'operator']);
        $b = Response::jsonBody();
        $code = strtoupper(trim((string)($b['code'] ?? '')));
        if ($code === '' || empty($b['name'])) {
            Response::error('Kode dan nama produk wajib diisi.', 'VALIDATION_ERROR', 422);
        }
        $pdo->prepare(
            'INSERT INTO products (category_id, code, name, description, provider, provider_product_code, capital_price, selling_price, commission, stock, is_popular, status)
             VALUES (:cid, :code, :name, :desc, :prov, :pcode, :cap, :sell, :comm, :stk, :pop, :st)
             ON DUPLICATE KEY UPDATE category_id=VALUES(category_id), name=VALUES(name), description=VALUES(description),
             provider=VALUES(provider), provider_product_code=VALUES(provider_product_code), capital_price=VALUES(capital_price),
             selling_price=VALUES(selling_price), commission=VALUES(commission), stock=VALUES(stock), is_popular=VALUES(is_popular), status=VALUES(status)'
        )->execute([
            ':cid' => (int)($b['category_id'] ?? 1),
            ':code' => $code,
            ':name' => trim((string)$b['name']),
            ':desc' => trim((string)($b['description'] ?? '')),
            ':prov' => trim((string)($b['provider'] ?? 'okeconnect')),
            ':pcode' => trim((string)($b['provider_product_code'] ?? $code)),
            ':cap' => (int)($b['capital_price'] ?? 0),
            ':sell' => (int)($b['selling_price'] ?? 0),
            ':comm' => (int)($b['commission'] ?? 0),
            ':stk' => (int)($b['stock'] ?? 9999),
            ':pop' => !empty($b['is_popular']) ? 1 : 0,
            ':st' => in_array($b['status'] ?? 'active', ['active', 'inactive', 'empty'], true) ? $b['status'] : 'active',
        ]);
        AuthMiddleware::logAdminAction($pdo, (int)$admin['id'], 'save_product', $code);
        Response::ok(['code' => $code], 'Produk berhasil disimpan');
    }

    public static function bulkImportProducts(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin']);
        $b = Response::jsonBody();
        $items = $b['items'] ?? [];
        if (!is_array($items) || empty($items)) {
            Response::error('Daftar produk bulk import kosong.', 'VALIDATION_ERROR', 422);
        }

        $imported = 0;
        $stmt = $pdo->prepare(
            'INSERT INTO products (category_id, code, name, description, provider, provider_product_code, capital_price, selling_price, commission, status)
             VALUES (:cid, :code, :name, :desc, :prov, :pcode, :cap, :sell, :comm, "active")
             ON DUPLICATE KEY UPDATE name=VALUES(name), provider=VALUES(provider), provider_product_code=VALUES(provider_product_code),
             capital_price=VALUES(capital_price), selling_price=VALUES(selling_price), commission=VALUES(commission)'
        );
        foreach ($items as $item) {
            if (empty($item['code']) || empty($item['name'])) {
                continue;
            }
            $stmt->execute([
                ':cid' => (int)($item['category_id'] ?? 1),
                ':code' => strtoupper(trim((string)$item['code'])),
                ':name' => trim((string)$item['name']),
                ':desc' => trim((string)($item['description'] ?? '')),
                ':prov' => trim((string)($item['provider'] ?? 'okeconnect')),
                ':pcode' => trim((string)($item['provider_product_code'] ?? $item['code'])),
                ':cap' => (int)($item['capital_price'] ?? 0),
                ':sell' => (int)($item['selling_price'] ?? 0),
                ':comm' => (int)($item['commission'] ?? 0),
            ]);
            $imported++;
        }
        AuthMiddleware::logAdminAction($pdo, (int)$admin['id'], 'bulk_import_products', "Total: {$imported}");
        Response::ok(['imported' => $imported], "{$imported} produk berhasil diimpor secara massal.");
    }

    public static function listTopups(PDO $pdo): never
    {
        AuthMiddleware::requireAdmin($pdo);
        $rows = $pdo->query(
            'SELECT t.*, m.full_name, m.email FROM topups t
             INNER JOIN members m ON m.id = t.member_id ORDER BY t.id DESC LIMIT 100'
        )->fetchAll();
        Response::ok($rows, 'Daftar top up member');
    }

    /**
     * Approve Top Up: credits wallet atomically AND if linked_transaction_ref exists
     * (insufficient balance auto-topup flow), automatically debits & dispatches the transaction!
     */
    public static function decideTopup(PDO $pdo, int $topupId): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin', 'finance']);
        $b = Response::jsonBody();
        $action = strtolower(trim((string)($b['action'] ?? ''))); // approve | reject
        $note = trim((string)($b['note'] ?? ''));

        $stmt = $pdo->prepare('SELECT * FROM topups WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $topupId]);
        $topup = $stmt->fetch();
        if (!$topup) {
            Response::error('Top Up tidak ditemukan.', 'TOPUP_NOT_FOUND', 404);
        }
        if ($topup['status'] === 'approved' || $topup['status'] === 'rejected') {
            Response::error('Top Up sudah diputuskan sebelumnya.', 'TOPUP_ALREADY_DECIDED', 409);
        }

        if ($action === 'reject') {
            $pdo->prepare("UPDATE topups SET status = 'rejected', admin_note = :n, approved_by = :aid, approved_at = NOW() WHERE id = :id")
                ->execute([':n' => $note ?: 'Ditolak oleh admin', ':aid' => $admin['id'], ':id' => $topupId]);
            AuthMiddleware::logAdminAction($pdo, (int)$admin['id'], 'reject_topup', $topup['topup_code']);
            Response::ok(['id' => $topupId, 'status' => 'rejected'], 'Top Up ditolak');
        }

        if ($action !== 'approve') {
            Response::error('Aksi harus approve atau reject.', 'INVALID_ACTION', 422);
        }

        // Credit member wallet atomically
        $wallet = WalletService::mutate(
            $pdo,
            (int)$topup['member_id'],
            (int)$topup['amount'],
            'topup',
            'TOPUP-ACC-' . $topup['topup_code'],
            "Top Up Saldo disetujui ({$topup['topup_code']})",
            $topup['topup_code'],
            'admin:' . $admin['id']
        );

        $pdo->prepare("UPDATE topups SET status = 'approved', admin_note = :n, approved_by = :aid, approved_at = NOW() WHERE id = :id")
            ->execute([':n' => $note ?: 'Disetujui admin', ':aid' => $admin['id'], ':id' => $topupId]);

        $autoProcessedTrx = null;
        if (!empty($topup['linked_transaction_ref'])) {
            $tStmt = $pdo->prepare("SELECT * FROM transactions WHERE ref_id = :ref AND status = 'waiting_payment' LIMIT 1");
            $tStmt->execute([':ref' => $topup['linked_transaction_ref']]);
            $linked = $tStmt->fetch();
            if ($linked && $wallet['balance_after'] >= (int)$linked['total_amount']) {
                WalletService::mutate(
                    $pdo,
                    (int)$topup['member_id'],
                    -(int)$linked['total_amount'],
                    'debit_trx',
                    'TRX-AUTO-DEBIT-' . $linked['ref_id'],
                    "Auto-proses transaksi tertunda {$linked['ref_id']} setelah Top Up ACC",
                    $linked['ref_id'],
                    'auto_topup_link'
                );
                $pdo->prepare("UPDATE transactions SET payment_status = 'paid', status = 'processing' WHERE id = :id")
                    ->execute([':id' => $linked['id']]);
                $autoProcessedTrx = TransactionController::dispatchToProvider($pdo, (int)$linked['id']);
            }
        }

        AuthMiddleware::logAdminAction($pdo, (int)$admin['id'], 'approve_topup', $topup['topup_code']);
        Response::ok([
            'id' => $topupId,
            'status' => 'approved',
            'balance_after' => $wallet['balance_after'],
            'auto_processed_transaction' => $autoProcessedTrx,
        ], $autoProcessedTrx ? 'Top Up disetujui & transaksi tertunda diproses otomatis!' : 'Top Up berhasil disetujui');
    }

    public static function listMembers(PDO $pdo): never
    {
        AuthMiddleware::requireAdmin($pdo);
        $rows = $pdo->query(
            'SELECT m.id, m.full_name, m.email, m.phone, m.balance, m.points, m.status, m.referral_code,
                    ml.name AS membership_name, m.created_at
             FROM members m INNER JOIN membership_levels ml ON ml.id = m.membership_level_id
             ORDER BY m.id DESC LIMIT 200'
        )->fetchAll();
        Response::ok($rows, 'Daftar member');
    }

    public static function adjustMemberWallet(PDO $pdo, int $memberId): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin', 'finance']);
        $b = Response::jsonBody();
        $amount = (int)($b['amount'] ?? 0);
        $note = trim((string)($b['note'] ?? 'Penyesuaian saldo oleh admin'));
        if ($amount === 0) {
            Response::error('Nominal tidak boleh 0.', 'VALIDATION_ERROR', 422);
        }
        $type = $amount > 0 ? 'admin_credit' : 'admin_debit';
        $res = WalletService::mutate($pdo, $memberId, $amount, $type, 'ADM-ADJ-' . $memberId . '-' . time() . '-' . random_int(10, 99), $note, null, 'admin:' . $admin['id']);
        AuthMiddleware::logAdminAction($pdo, (int)$admin['id'], 'adjust_member_wallet', "Member #{$memberId}: {$amount}");
        Response::ok($res, 'Saldo member berhasil diperbarui');
    }

    public static function listTransactionsAdmin(PDO $pdo): never
    {
        AuthMiddleware::requireAdmin($pdo);
        $rows = $pdo->query('SELECT * FROM transactions ORDER BY id DESC LIMIT 150')->fetchAll();
        Response::ok($rows, 'Daftar semua transaksi');
    }

    public static function saveProviderConfig(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin']);
        $b = Response::jsonBody();
        $code = strtolower(trim((string)($b['provider_code'] ?? '')));
        if (!in_array($code, ['okeconnect', 'digiflazz'], true)) {
            Response::error('Provider tidak dikenali.', 'INVALID_PROVIDER', 422);
        }
        $pdo->prepare(
            'UPDATE provider_configs SET
                base_url = :bu, auth_mode = :am, member_id = :mid, username = :un,
                api_key_or_sign = IF(:ak <> "", :ak2, api_key_or_sign),
                pin = IF(:pin <> "", :pin2, pin),
                password_val = IF(:pw <> "", :pw2, password_val),
                webhook_secret = IF(:ws <> "", :ws2, webhook_secret),
                sandbox_mode = :sb, enabled = :en
             WHERE provider_code = :code'
        )->execute([
            ':bu' => trim((string)($b['base_url'] ?? '')),
            ':am' => trim((string)($b['auth_mode'] ?? 'sign')),
            ':mid' => trim((string)($b['member_id'] ?? '')),
            ':un' => trim((string)($b['username'] ?? '')),
            ':ak' => trim((string)($b['api_key_or_sign'] ?? '')),
            ':ak2' => trim((string)($b['api_key_or_sign'] ?? '')),
            ':pin' => trim((string)($b['pin'] ?? '')),
            ':pin2' => trim((string)($b['pin'] ?? '')),
            ':pw' => trim((string)($b['password_val'] ?? '')),
            ':pw2' => trim((string)($b['password_val'] ?? '')),
            ':ws' => trim((string)($b['webhook_secret'] ?? '')),
            ':ws2' => trim((string)($b['webhook_secret'] ?? '')),
            ':sb' => !empty($b['sandbox_mode']) ? 1 : 0,
            ':en' => isset($b['enabled']) ? (!empty($b['enabled']) ? 1 : 0) : 1,
            ':code' => $code,
        ]);
        AuthMiddleware::logAdminAction($pdo, (int)$admin['id'], 'update_provider', $code);
        Response::ok(['provider_code' => $code], 'Konfigurasi provider berhasil disimpan');
    }

    public static function testProvider(PDO $pdo, string $providerCode): never
    {
        AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin']);
        if ($providerCode === 'okeconnect') {
            Response::ok(OkeConnectService::checkBalance($pdo), 'Hasil tes koneksi OkeConnect');
        }
        if ($providerCode === 'digiflazz') {
            Response::ok(DigiflazzService::checkBalance($pdo), 'Hasil tes koneksi Digiflazz');
        }
        Response::error('Provider tidak dikenali.', 'INVALID_PROVIDER', 404);
    }

    public static function sendNotification(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin', 'cs']);
        $b = Response::jsonBody();
        $title = trim((string)($b['title'] ?? ''));
        $body = trim((string)($b['body'] ?? ''));
        if ($title === '' || $body === '') {
            Response::error('Judul dan isi notifikasi wajib diisi.', 'VALIDATION_ERROR', 422);
        }

        $pdo->prepare(
            'INSERT INTO notifications (target_type, target_id, title, body, image_url, sound, importance, channel_id, deeplink, fcm_status)
             VALUES (:tt, :tid, :ti, :bd, :img, :snd, :imp, :ch, :dl, "queued")'
        )->execute([
            ':tt' => in_array($b['target_type'] ?? 'all', ['all', 'member', 'membership'], true) ? $b['target_type'] : 'all',
            ':tid' => !empty($b['target_id']) ? (int)$b['target_id'] : null,
            ':ti' => $title,
            ':bd' => $body,
            ':img' => trim((string)($b['image_url'] ?? '')) ?: null,
            ':snd' => trim((string)($b['sound'] ?? 'default')),
            ':imp' => in_array($b['importance'] ?? 'high', ['low', 'default', 'high'], true) ? $b['importance'] : 'high',
            ':ch' => trim((string)($b['channel_id'] ?? 'general')),
            ':dl' => trim((string)($b['deeplink'] ?? 'skyzzpedia://home')),
        ]);
        $nid = (int)$pdo->lastInsertId();
        $nStmt = $pdo->prepare('SELECT * FROM notifications WHERE id = :id LIMIT 1');
        $nStmt->execute([':id' => $nid]);
        $notifRow = $nStmt->fetch();
        $fcmRes = FcmService::sendNotification($pdo, $notifRow);
        $pdo->prepare('UPDATE notifications SET fcm_status = :st WHERE id = :id')->execute([':st' => $fcmRes['status'], ':id' => $nid]);

        AuthMiddleware::logAdminAction($pdo, (int)$admin['id'], 'send_notification', $title);
        Response::ok(['id' => $nid, 'fcm' => $fcmRes], $fcmRes['message'], 201);
    }
}
