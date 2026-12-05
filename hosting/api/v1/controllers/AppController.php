<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - App Dynamic Configuration, Health Check, Custom Page Engine & Notifications Controller
 * Strictly Online-First JSON API. Zero Deep Link / App Link responses.
 */
class AppController
{
    /** GET /api/v1/app/health */
    public static function health(PDO $pdo): never
    {
        $dbOk = true;
        try {
            $pdo->query('SELECT 1')->fetchColumn();
        } catch (Throwable) {
            $dbOk = false;
        }
        $app = AuthMiddleware::getAppConfig($pdo);
        $h = AuthMiddleware::getAppHeaders();

        Response::ok([
            'status' => $dbOk ? 'ok' : 'degraded',
            'database' => $dbOk,
            'maintenance_mode' => (bool)$app['maintenance_mode'],
            'maintenance_message' => (string)($app['maintenance_message'] ?? ''),
            'server_time' => gmdate('Y-m-d\TH:i:s\Z'),
            'app_id' => $app['app_id'],
            'cache_id' => $app['cache_id'],
            'client_version_code' => $h['version_code'],
        ], 'Server Skyzz Pedia online');
    }

    /** GET /api/v1/app/config */
    public static function config(PDO $pdo): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::optionalUser($pdo);
        $h = AuthMiddleware::getAppHeaders();
        $settings = $app['settings'] ?? [];

        // Latest version & force-update check
        $verStmt = $pdo->prepare('SELECT * FROM app_versions WHERE app_id = :aid AND is_active = 1 ORDER BY version_code DESC LIMIT 1');
        $verStmt->execute([':aid' => $app['app_id']]);
        $ver = $verStmt->fetch() ?: null;
        $needsUpdate = false;
        $forceUpdate = false;
        if ($ver) {
            $needsUpdate = $h['version_code'] < (int)$ver['version_code'];
            $forceUpdate = ((int)$ver['force_update'] === 1 && $needsUpdate)
                || ($h['version_code'] < (int)$ver['min_version_code']);
        }

        // Dynamic Bottom Navigation (strictly custom_page or external url — NO deeplinks)
        $navRows = $pdo->query(
            'SELECT nav_key, label, icon_name, icon_url, active_color, inactive_color, position, shape, page_type, target, sort_order, requires_login
             FROM custom_navigation WHERE enabled = 1 ORDER BY sort_order ASC, id ASC'
        )->fetchAll();

        $navigation = array_map(static fn(array $n): array => [
            'nav_key' => $n['nav_key'],
            'label' => $n['label'],
            'icon_name' => $n['icon_name'],
            'icon_url' => $n['icon_url'],
            'active_color' => $n['active_color'],
            'inactive_color' => $n['inactive_color'],
            'position' => $n['position'],
            'shape' => $n['shape'],
            'page_type' => $n['page_type'],
            'target' => $n['target'],
            'sort_order' => (int)$n['sort_order'],
            'requires_login' => (bool)$n['requires_login'],
        ], $navRows);

        // Active custom pages metadata index (APK fetches full page code via /pages/{page_id})
        $pagesMeta = $pdo->query(
            'SELECT page_id, name, page_type, version, cache_id, requires_login, cache_enabled, updated_at
             FROM custom_pages WHERE enabled = 1 ORDER BY id ASC'
        )->fetchAll();

        // Active announcements
        $announcements = $pdo->query(
            'SELECT id, title, body, badge, target_page_id, created_at
             FROM announcements WHERE is_active = 1 ORDER BY id DESC LIMIT 10'
        )->fetchAll();

        // Unread notification count
        $unreadNotif = 0;
        if ($user) {
            $uStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM notifications
                 WHERE is_read = 0 AND (target_type = "all"
                   OR (target_type = "user" AND target_id = :uid)
                   OR (target_type = "membership" AND target_id = :mid))'
            );
            $uStmt->execute([':uid' => $user['id'], ':mid' => $user['membership_id']]);
            $unreadNotif = (int)$uStmt->fetchColumn();
        }

        // Cache optimization hint ONLY when client Cache-ID matches server AND user auth state hasn't changed
        $cacheEnabled = ($settings['cache_enabled'] ?? '1') === '1';
        $notModified = $cacheEnabled && $h['cache_id'] !== '' && $h['cache_id'] === $app['cache_id'];

        $baseUrl = rtrim((string)($app['website_url'] ?: Database::config()['base_url']), '/');

        Response::ok([
            'app' => [
                'app_id' => $app['app_id'],
                'app_name' => $app['app_name'],
                'store_name' => $app['store_name'],
                'package_name' => $app['package_name'],
                'app_version' => $app['app_version'],
                'version_code' => (int)$app['version_code'],
                'cache_id' => $app['cache_id'],
                'not_modified' => $notModified,
                'cache_enabled' => $cacheEnabled,
                'logo_url' => $app['logo_url'],
                'icon_url' => $app['icon_url'],
                'website_url' => $baseUrl,
                'privacy_policy_url' => $app['privacy_policy_url'] ?: ($baseUrl . '/privacy-policy'),
                'terms_url' => $app['terms_url'] ?: ($baseUrl . '/kebijakan-layanan'),
                'account_deletion_url' => $app['account_deletion_url'] ?: ($baseUrl . '/akun/account-deletion'),
                'admin_whatsapp' => $app['admin_whatsapp'],
                'admin_email' => $app['admin_email'],
                'maintenance_mode' => (bool)$app['maintenance_mode'],
                'maintenance_message' => (string)($app['maintenance_message'] ?? ''),
            ],
            'theme' => [
                'primary' => $app['theme_primary'] ?: '#1B8EF2',
                'dark' => $app['theme_dark'] ?: '#0B4D8C',
                'light' => $app['theme_light'] ?: '#E8F4FE',
                'accent' => $app['theme_accent'] ?: '#FF6B00',
                'default_mode' => $settings['theme_mode'] ?? 'system',
            ],
            'version_control' => $ver ? [
                'latest_version' => $ver['version_name'],
                'latest_version_code' => (int)$ver['version_code'],
                'min_version_code' => (int)$ver['min_version_code'],
                'needs_update' => $needsUpdate,
                'force_update' => $forceUpdate,
                'download_url' => $ver['download_url'],
                'play_store_url' => $ver['play_store_url'],
                'message' => $ver['message'],
                'changelog' => json_decode((string)($ver['changelog_json'] ?? '[]'), true) ?: [],
            ] : [
                'latest_version' => $app['app_version'],
                'latest_version_code' => (int)$app['version_code'],
                'min_version_code' => 1,
                'needs_update' => false,
                'force_update' => false,
                'download_url' => $baseUrl,
                'play_store_url' => '',
                'message' => '',
                'changelog' => [],
            ],
            'features' => [
                'guest_mode_enabled' => ($settings['guest_mode_enabled'] ?? '1') === '1',
                'guest_checkout_enabled' => ($settings['guest_checkout_enabled'] ?? '1') === '1',
                'google_login_enabled' => ($settings['google_login_enabled'] ?? '1') === '1',
                'pin_app_enabled' => ($settings['pin_app_enabled'] ?? '1') === '1',
                'pin_trx_enabled' => ($settings['pin_trx_enabled'] ?? '1') === '1',
                'biometric_enabled' => ($settings['biometric_enabled'] ?? '1') === '1',
                'firebase_enabled' => ($settings['firebase_enabled'] ?? '0') === '1',
                'point_name' => $settings['point_name'] ?? 'Skyzz Coin',
                'store_open_hours' => $settings['store_open_hours'] ?? '00:00 - 23:59 WIB',
                'home_page_id' => $settings['home_page_id'] ?? 'beranda',
            ],
            'navigation' => $navigation,
            'pages_index' => array_map(static fn(array $p): array => [
                'page_id' => $p['page_id'],
                'name' => $p['name'],
                'version' => (int)$p['version'],
                'cache_id' => $p['cache_id'],
                'requires_login' => (bool)$p['requires_login'],
                'cache_enabled' => (bool)$p['cache_enabled'],
            ], $pagesMeta),
            'announcements' => $announcements,
            'unread_notifications' => $unreadNotif,
            'user' => $user ? self::formatUserSummary($user) : null,
        ], 'Konfigurasi aplikasi dimuat');
    }

    /** GET /api/v1/pages/{page_id} */
    public static function getPage(PDO $pdo, string $pageId): never
    {
        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', $pageId);
        if ($slug === '') {
            Response::error('ID halaman tidak valid', 'INVALID_PAGE_ID', 400);
        }

        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::optionalUser($pdo);

        $stmt = $pdo->prepare('SELECT * FROM custom_pages WHERE page_id = :pid AND enabled = 1 LIMIT 1');
        $stmt->execute([':pid' => $slug]);
        $page = $stmt->fetch();
        if (!$page) {
            Response::error('Halaman tidak ditemukan atau dinonaktifkan', 'PAGE_NOT_FOUND', 404);
        }

        if ((int)$page['requires_login'] === 1 && $user === null) {
            Response::error('Halaman ini memerlukan login akun Skyzz Pedia', 'LOGIN_REQUIRED', 401, ['redirect_page_id' => 'login']);
        }

        $extra = [];
        if (!empty($_GET['product_id'])) {
            $pStmt = $pdo->prepare('SELECT p.name, p.selling_price, c.name AS cat_name FROM products p INNER JOIN categories c ON c.id = p.category_id WHERE p.id = :id LIMIT 1');
            $pStmt->execute([':id' => (int)$_GET['product_id']]);
            if ($prod = $pStmt->fetch()) {
                $extra['nama_produk'] = $prod['name'];
                $extra['harga_produk'] = number_format((float)$prod['selling_price'], 0, ',', '.');
                $extra['nama_kategori'] = $prod['cat_name'];
            }
        }

        $renderedHtml = ShortcodeEngine::render((string)$page['unified_code'], $app, $user, $extra);

        Response::ok([
            'page_id' => $page['page_id'],
            'name' => $page['name'],
            'page_type' => $page['page_type'],
            'version' => (int)$page['version'],
            'cache_id' => $page['cache_id'],
            'requires_login' => (bool)$page['requires_login'],
            'cache_enabled' => (bool)$page['cache_enabled'],
            'api_permissions' => json_decode((string)($page['api_permissions_json'] ?? '[]'), true) ?: [],
            'rendered_html' => $renderedHtml,
            'updated_at' => $page['updated_at'],
        ], 'Halaman berhasil dimuat');
    }

    /** GET /api/v1/payment-methods */
    public static function paymentMethods(PDO $pdo): never
    {
        $purpose = $_GET['mode'] ?? $_GET['purpose'] ?? 'all';
        $where = 'enabled = 1';
        if ($purpose === 'topup') {
            $where .= ' AND allow_topup = 1';
        } elseif ($purpose === 'checkout') {
            $where .= ' AND allow_checkout = 1';
        }
        $rows = $pdo->query("SELECT * FROM payment_methods WHERE {$where} ORDER BY sort_order ASC, id ASC")->fetchAll();
        Response::ok($rows);
    }

    /** GET /api/v1/notifications */
    public static function notifications(PDO $pdo): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        if ($user) {
            $stmt = $pdo->prepare(
                'SELECT id, target_type, title, body, image_url, channel_id, target_page_id, is_read, created_at
                 FROM notifications
                 WHERE target_type = "all"
                    OR (target_type = "user" AND target_id = :uid)
                    OR (target_type = "membership" AND target_id = :mid)
                 ORDER BY id DESC LIMIT 50'
            );
            $stmt->execute([':uid' => $user['id'], ':mid' => $user['membership_id']]);
            $rows = $stmt->fetchAll();
        } else {
            $rows = $pdo->query(
                'SELECT id, target_type, title, body, image_url, channel_id, target_page_id, is_read, created_at
                 FROM notifications WHERE target_type = "all" ORDER BY id DESC LIMIT 25'
            )->fetchAll();
        }
        Response::ok($rows);
    }

    /** POST /api/v1/notifications/{id}/read */
    public static function markNotificationRead(PDO $pdo, int $id): never
    {
        $user = AuthMiddleware::requireUser($pdo);
        $stmt = $pdo->prepare(
            'UPDATE notifications SET is_read = 1
             WHERE id = :id AND (target_type = "user" AND target_id = :uid)'
        );
        $stmt->execute([':id' => $id, ':uid' => $user['id']]);
        Response::ok(['read' => true], 'Notifikasi ditandai sudah dibaca');
    }

    /** POST /api/v1/device/fcm-token */
    public static function registerFcmToken(PDO $pdo): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        $h = AuthMiddleware::getAppHeaders();
        $body = Response::jsonBody();

        $deviceUuid = trim((string)($body['device_uuid'] ?? $h['device_uuid'] ?? ''));
        $fcmToken = trim((string)($body['fcm_token'] ?? ''));
        if ($deviceUuid === '' || $fcmToken === '') {
            Response::error('device_uuid dan fcm_token wajib diisi', 'MISSING_FCM_PARAMS', 400);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO firebase_devices (user_id, device_uuid, fcm_token, notif_trx_enabled, notif_promo_enabled)
             VALUES (:uid, :dev, :tok, :nt, :np)
             ON DUPLICATE KEY UPDATE
               user_id = COALESCE(VALUES(user_id), user_id),
               fcm_token = VALUES(fcm_token),
               notif_trx_enabled = VALUES(notif_trx_enabled),
               notif_promo_enabled = VALUES(notif_promo_enabled)'
        );
        $stmt->execute([
            ':uid' => $user ? $user['id'] : null,
            ':dev' => mb_substr($deviceUuid, 0, 100),
            ':tok' => mb_substr($fcmToken, 0, 255),
            ':nt' => isset($body['notif_trx_enabled']) ? ((int)(bool)$body['notif_trx_enabled']) : 1,
            ':np' => isset($body['notif_promo_enabled']) ? ((int)(bool)$body['notif_promo_enabled']) : 1,
        ]);

        Response::ok(['registered' => true], 'Token FCM perangkat tersimpan');
    }

    public static function formatUserSummary(array $user): array
    {
        return [
            'id' => (int)$user['id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'phone' => $user['phone'],
            'photo_url' => $user['photo_url'] ?: '/assets/img/logo.png',
            'referral_code' => $user['referral_code'],
            'balance' => (int)$user['balance'],
            'pending_balance' => (int)($user['pending_balance'] ?? 0),
            'points' => (int)($user['points'] ?? 0),
            'membership_id' => (int)$user['membership_id'],
            'membership_name' => $user['membership_name'],
            'membership_color' => $user['membership_color'],
            'discount_percent' => (float)$user['discount_percent'],
            'cashback_percent' => (float)$user['cashback_percent'],
            'biometric_enabled' => (bool)$user['biometric_enabled'],
            'has_app_pin' => (bool)$user['has_app_pin'],
            'has_trx_pin' => (bool)$user['has_trx_pin'],
            'status' => $user['status'],
        ];
    }
}
