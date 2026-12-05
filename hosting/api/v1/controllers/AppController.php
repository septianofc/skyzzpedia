<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - App Config, Custom Pages, Payment Methods & Notifications Controller (JSON Only)
 */
class AppController
{
    public static function getConfig(PDO $pdo): never
    {
        $headers = AuthMiddleware::getAppHeaders();
        $app = AuthMiddleware::getApplication($pdo);
        $member = AuthMiddleware::optionalMember($pdo);

        // Cache-ID short-circuit
        if ($headers['cache_id'] !== '' && $headers['cache_id'] === $app['cache_id']) {
            Response::ok([
                'not_modified' => true,
                'cache_id' => $app['cache_id'],
            ], 'Konfigurasi tidak berubah');
        }

        $nav = $pdo->query(
            'SELECT nav_key AS id, label, icon_name, icon_url, active_color, inactive_color,
                    position, shape, nav_type AS type, target, sort_order, requires_login
             FROM app_navigation WHERE enabled = 1 ORDER BY sort_order ASC, id ASC'
        )->fetchAll();

        $deeplinks = $pdo->query(
            'SELECT name, path_pattern, scheme_url, web_url, target_type, target_value, requires_login, fallback_url
             FROM app_deeplinks WHERE enabled = 1 ORDER BY id ASC'
        )->fetchAll();

        $pages = $pdo->query(
            'SELECT page_id, name, page_type, version, cache_id, requires_login, cache_enabled
             FROM app_pages WHERE enabled = 1 ORDER BY id ASC'
        )->fetchAll();

        $verStmt = $pdo->prepare(
            'SELECT version_name, version_code, min_version_code, download_url, play_store_url,
                    force_update, message, changelog_json
             FROM app_versions WHERE app_id = :aid AND is_active = 1
             ORDER BY version_code DESC LIMIT 1'
        );
        $verStmt->execute([':aid' => $app['app_id']]);
        $latestVer = $verStmt->fetch();

        $updateInfo = [
            'available' => $latestVer ? ((int)$latestVer['version_code'] > $headers['version_code']) : false,
            'force' => $latestVer ? ((int)$latestVer['force_update'] === 1 || $headers['version_code'] < (int)$latestVer['min_version_code']) : false,
            'latest_version' => $latestVer['version_name'] ?? $app['app_version'],
            'latest_version_code' => (int)($latestVer['version_code'] ?? $app['version_code']),
            'download_url' => $latestVer['download_url'] ?? '',
            'play_store_url' => $latestVer['play_store_url'] ?? '',
            'message' => $latestVer['message'] ?? '',
            'changelog' => $latestVer ? (json_decode((string)$latestVer['changelog_json'], true) ?: []) : [],
        ];

        $settings = $app['settings'];
        Response::ok([
            'app' => [
                'id' => $app['app_id'],
                'name' => $app['app_name'],
                'store_name' => $app['store_name'],
                'package_name' => $app['package_name'],
                'version' => $app['app_version'],
                'version_code' => (int)$app['version_code'],
                'cache_id' => $app['cache_id'],
                'logo_url' => $app['logo_url'],
                'icon_url' => $app['icon_url'],
                'website_url' => $app['website_url'],
                'privacy_policy_url' => $app['privacy_policy_url'],
                'terms_url' => $app['terms_url'],
                'account_deletion_url' => $app['account_deletion_url'],
                'admin_whatsapp' => $app['admin_whatsapp'],
                'admin_email' => $app['admin_email'],
                'maintenance_mode' => (int)$app['maintenance_mode'] === 1,
                'maintenance_message' => (string)$app['maintenance_message'],
            ],
            'theme' => [
                'primary' => $app['theme_primary'],
                'dark' => $app['theme_dark'],
                'light' => $app['theme_light'],
                'accent' => $app['theme_accent'],
            ],
            'features' => [
                'require_login' => (bool)($settings['require_login'] ?? false),
                'guest_mode' => (bool)($settings['guest_mode'] ?? true),
                'guest_can_transact' => (bool)($settings['guest_can_transact'] ?? true),
                'google_login' => (bool)($settings['google_login'] ?? true),
                'email_login' => (bool)($settings['email_login'] ?? true),
                'phone_login' => (bool)($settings['phone_login'] ?? true),
                'wallet_enabled' => (bool)($settings['wallet_enabled'] ?? true),
                'qris_enabled' => (bool)($settings['qris_enabled'] ?? true),
                'pin_lock_enabled' => (bool)($settings['pin_lock_enabled'] ?? true),
                'biometric_enabled' => (bool)($settings['biometric_enabled'] ?? true),
                'show_topup_on_low_balance' => (bool)($settings['show_topup_on_low_balance'] ?? true),
                'require_topup_proof' => (bool)($settings['require_topup_proof'] ?? true),
                'point_name' => (string)($settings['point_name'] ?? 'Skyzz Coin'),
                'point_to_rupiah' => (int)($settings['point_to_rupiah'] ?? 10),
                'store_open_hours' => (string)($settings['store_open_hours'] ?? '00:00 - 23:59 WIB'),
            ],
            'update' => $updateInfo,
            'navigation' => $nav,
            'deeplinks' => $deeplinks,
            'pages_manifest' => $pages,
            'member_authenticated' => $member !== null,
        ], 'Konfigurasi aplikasi berhasil dimuat');
    }

    /**
     * Unified Custom Page Endpoint: returns ONE combined `code` field (HTML + CSS + JS)
     * plus rendered shortcodes and api_permissions. Enforces Bearer Access Token when required.
     */
    public static function getCustomPage(PDO $pdo, string $pageId): never
    {
        $app = AuthMiddleware::getApplication($pdo);
        $settings = $app['settings'];
        $member = AuthMiddleware::optionalMember($pdo);

        $stmt = $pdo->prepare('SELECT * FROM app_pages WHERE page_id = :pid AND enabled = 1 LIMIT 1');
        $stmt->execute([':pid' => $pageId]);
        $page = $stmt->fetch();
        if (!$page) {
            Response::error('Halaman kustom tidak ditemukan.', 'PAGE_NOT_FOUND', 404);
        }

        $requireToken = ((int)$page['requires_login'] === 1) || !empty($settings['require_token_for_custom_pages']);
        if ($requireToken && $member === null) {
            Response::error('Halaman ini memerlukan Access Token member yang valid.', 'TOKEN_REQUIRED', 401);
        }

        $clientCache = AuthMiddleware::getAppHeaders()['cache_id'];
        if ((int)$page['cache_enabled'] === 1 && $clientCache !== '' && $clientCache === $page['cache_id'] && $member === null) {
            Response::ok(['not_modified' => true, 'page_id' => $page['page_id'], 'cache_id' => $page['cache_id']], 'Cache halaman masih terbaru');
        }

        $renderedCode = ShortcodeEngine::render((string)$page['unified_code'], $app, $member);

        Response::ok([
            'page_id' => $page['page_id'],
            'name' => $page['name'],
            'type' => $page['page_type'],
            'version' => (int)$page['version'],
            'cache_id' => $page['cache_id'],
            'requires_login' => (int)$page['requires_login'] === 1,
            'cache_enabled' => (int)$page['cache_enabled'] === 1,
            'external_url' => $page['external_url'],
            'code' => $renderedCode,
            'api_permissions' => json_decode((string)($page['api_permissions_json'] ?? '[]'), true) ?: [],
            'updated_at' => $page['updated_at'],
        ], 'Halaman kustom berhasil dimuat');
    }

    public static function getPaymentMethods(PDO $pdo): never
    {
        $member = AuthMiddleware::optionalMember($pdo);
        $mode = trim((string)($_GET['mode'] ?? 'checkout')); // checkout | topup
        $sql = 'SELECT code, name, method_type, account_number, account_name, qris_image_url, logo_url,
                       admin_fee, min_amount, max_amount, requires_login, requires_proof,
                       auto_confirm, allow_topup, allow_checkout, instructions
                FROM payment_methods WHERE enabled = 1';
        if ($mode === 'topup') {
            $sql .= ' AND allow_topup = 1';
        } else {
            $sql .= ' AND allow_checkout = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';

        $rows = $pdo->query($sql)->fetchAll();
        foreach ($rows as &$r) {
            $r['admin_fee'] = (int)$r['admin_fee'];
            $r['min_amount'] = (int)$r['min_amount'];
            $r['max_amount'] = (int)$r['max_amount'];
            $r['requires_login'] = (int)$r['requires_login'] === 1;
            $r['requires_proof'] = (int)$r['requires_proof'] === 1;
            $r['available_for_current_user'] = !$r['requires_login'] || ($member !== null);
        }
        Response::ok($rows, 'Daftar metode pembayaran berhasil dimuat');
    }

    public static function getNotifications(PDO $pdo): never
    {
        $member = AuthMiddleware::optionalMember($pdo);
        if ($member) {
            $stmt = $pdo->prepare(
                "SELECT id, title, body, image_url, deeplink, channel_id, is_read, created_at
                 FROM notifications
                 WHERE target_type = 'all'
                    OR (target_type = 'member' AND target_id = :mid)
                    OR (target_type = 'membership' AND target_id = :lvl)
                 ORDER BY id DESC LIMIT 50"
            );
            $stmt->execute([':mid' => $member['id'], ':lvl' => $member['membership_level_id']]);
        } else {
            $stmt = $pdo->query(
                "SELECT id, title, body, image_url, deeplink, channel_id, is_read, created_at
                 FROM notifications WHERE target_type = 'all' ORDER BY id DESC LIMIT 30"
            );
        }
        Response::ok($stmt->fetchAll(), 'Notifikasi berhasil dimuat');
    }

    public static function markNotificationRead(PDO $pdo, int $id): never
    {
        AuthMiddleware::requireMember($pdo);
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id')->execute([':id' => $id]);
        Response::ok(['id' => $id, 'is_read' => true], 'Notifikasi ditandai sudah dibaca');
    }
}
