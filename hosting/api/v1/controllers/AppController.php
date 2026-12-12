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

    /** GET /api/v1/security/challenge — Issue single-use Play Integrity attestation challenge */
    public static function securityChallenge(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'security_challenge', 60);
        $h = AuthMiddleware::getAppHeaders();
        $devUuid = trim((string)($h['device_uuid'] ?? ''));
        if ($devUuid === '') {
            Response::error('Header X-Device-Uuid wajib disertakan untuk challenge keamanan.', 'MISSING_DEVICE_UUID', 400);
        }
        $purpose = trim((string)($_GET['purpose'] ?? 'integrity'));
        $issued = PlayIntegrityVerifier::issueChallenge($pdo, $devUuid, $purpose);
        Response::ok($issued, 'Challenge keamanan diterbitkan');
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
        try {
            $pagesMeta = $pdo->query(
                'SELECT page_id, name, page_type, page_category, version, cache_id, requires_login, cache_enabled, updated_at
                 FROM custom_pages WHERE enabled = 1 ORDER BY id ASC'
            )->fetchAll();
        } catch (Throwable) {
            $pagesMeta = $pdo->query(
                'SELECT page_id, name, page_type, "custom_feature" AS page_category, version, cache_id, requires_login, cache_enabled, updated_at
                 FROM custom_pages WHERE enabled = 1 ORDER BY id ASC'
            )->fetchAll();
        }

        // Active announcements
        $announcements = $pdo->query(
            'SELECT id, title, body, badge, target_page_id, created_at
             FROM announcements WHERE is_active = 1 ORDER BY id DESC LIMIT 10'
        )->fetchAll();

        // Unread notification count & pending built-in notifications (works with or without FCM)
        $deviceUuid = trim((string)($h['device_uuid'] ?? ''));
        $pendingNotifs = self::queryMatchingNotifications($pdo, $user, $deviceUuid, 0, 10);
        $unreadNotif = 0;
        foreach ($pendingNotifs as $pn) {
            if ((int)($pn['is_read'] ?? 0) === 0) {
                $unreadNotif++;
            }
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
                'guest_mode_enabled' => false,
                'guest_checkout_enabled' => false,
                'registration_enabled' => ($settings['registration_enabled'] ?? '1') === '1',
                'google_login_enabled' => ($settings['google_login_enabled'] ?? '1') === '1',
                'google_web_client_id' => trim((string)($settings['google_web_client_id'] ?? '')),
                'pin_app_enabled' => ($settings['pin_app_enabled'] ?? '1') === '1',
                'pin_trx_enabled' => ($settings['pin_trx_enabled'] ?? '1') === '1',
                'biometric_enabled' => ($settings['biometric_enabled'] ?? '1') === '1',
                'firebase_enabled' => ($settings['firebase_enabled'] ?? '0') === '1',
                'turnstile_enabled' => ($settings['turnstile_enabled'] ?? '0') === '1' && trim((string)($settings['turnstile_site_key'] ?? '')) !== '',
                'turnstile_site_key' => trim((string)($settings['turnstile_site_key'] ?? '')),
                'turnstile_gate_slug' => ($gateSlug = strtolower(preg_replace('/[^a-z0-9_-]/', '', (string)($settings['turnstile_gate_slug'] ?? 'turnstile-gate')) ?: 'turnstile-gate')),
                'turnstile_gate_url' => $baseUrl . '/' . $gateSlug,
                'turnstile_gate_strict' => ($settings['turnstile_gate_strict'] ?? '1') === '1',
                'recaptcha_v3_enabled' => ($settings['recaptcha_v3_enabled'] ?? '0') === '1' && trim((string)($settings['recaptcha_v3_site_key'] ?? '')) !== '',
                'recaptcha_v3_site_key' => trim((string)($settings['recaptcha_v3_site_key'] ?? '')),
                'recaptcha_v3_all_forms' => ($settings['recaptcha_v3_all_forms'] ?? '0') === '1',
                'recaptcha_v3_min_score' => is_numeric($settings['recaptcha_v3_min_score'] ?? null) ? (float)$settings['recaptcha_v3_min_score'] : 0.5,
                'otp_login_enabled' => ($settings['otp_login_enabled'] ?? '0') === '1',
                'otp_register_enabled' => ($settings['otp_register_enabled'] ?? '0') === '1',
                'strict_register_play_integrity' => ($settings['strict_register_play_integrity'] ?? '0') === '1',
                'default_topup_mode' => ($settings['default_topup_mode'] ?? 'manual') === 'auto' ? 'auto' : 'manual',
                'default_transaction_mode' => ($settings['default_transaction_mode'] ?? 'manual') === 'auto' ? 'auto' : 'manual',
                'direct_payment_enabled' => (($settings['motazr_enabled'] ?? '0') === '1' || ($settings['direct_payment_enabled'] ?? '0') === '1') && ($settings['has_motazr_api_key'] ?? '0') === '1',
                'motazr_pay_enabled' => ($settings['motazr_pay_enabled'] ?? '0') === '1' && ($settings['has_motazr_pay_api_key'] ?? '0') === '1',
                'motazr_pay_qris_enabled' => ($settings['motazr_pay_qris_enabled'] ?? '1') === '1' && ($settings['has_motazr_pay_disbursement_key'] ?? '0') === '1',
                'default_payment_gateway' => ($settings['default_payment_gateway'] ?? 'motazr') === 'motazr_pay' ? 'motazr_pay' : 'motazr',
                'motazr_pay_detail_mode' => ($settings['motazr_pay_detail_mode'] ?? 'native') === 'custom_template' ? 'custom_template' : 'native',
                'motazr_pay_custom_template_id' => $settings['motazr_pay_custom_template_id'] ?? 'motazr_pay_detail',
                'apk_download_url' => trim((string)($settings['apk_download_url'] ?? '')) ?: ($ver['download_url'] ?? ''),
                'device_blocked' => AuthMiddleware::isDeviceBlocked($pdo, $deviceUuid),
                'is_logged_in' => $user !== null,
                'point_name' => $settings['point_name'] ?? 'Skyzz Coin',
                'store_open_hours' => $settings['store_open_hours'] ?? '00:00 - 23:59 WIB',
                'home_page_id' => $settings['home_page_id'] ?? 'beranda',
            ],
            'loading_config' => [
                'type' => in_array($settings['app_loading_type'] ?? 'default', ['default', 'logo', 'gif', 'video'], true) ? $settings['app_loading_type'] : 'default',
                'media_url' => trim((string)($settings['app_loading_media_url'] ?? '')),
                'text' => trim((string)($settings['app_loading_text'] ?? 'Memuat...')) ?: 'Memuat...',
            ],
            'onesignal' => [
                'enabled' => ($settings['onesignal_enabled'] ?? '0') === '1' && trim((string)($settings['onesignal_app_id'] ?? '')) !== '',
                'app_id' => trim((string)($settings['onesignal_app_id'] ?? '69b537e3-dfd6-48d3-a677-19331c3f6f89')),
            ],
            'receipt' => [
                'header' => $settings['receipt_header'] ?? 'SKYZZ PEDIA — STRUK RESMI',
                'footer' => $settings['receipt_footer'] ?? 'Terima kasih telah bertransaksi di Skyzz Pedia.',
                'paper_size' => $settings['receipt_paper_size'] ?? '58mm',
                'show_qr' => ($settings['receipt_show_qr'] ?? '1') === '1',
                'support_text' => $settings['receipt_support_text'] ?? ('Bantuan CS: ' . ($app['admin_whatsapp'] ?? '')),
                'logo_url' => $app['logo_url'] ?: '/assets/img/logo.png',
            ],
            'security_risk' => Security::evaluateDeviceRisk($pdo, $app, $h, $user ? (int)$user['id'] : null, 'config', $user ? (int)$user['session_id'] : null),
            'navigation' => $navigation,
            'pages_index' => array_map(static fn(array $p): array => [
                'page_id' => $p['page_id'],
                'name' => $p['name'],
                'page_category' => $p['page_category'] ?? 'custom_feature',
                'version' => (int)$p['version'],
                'cache_id' => $p['cache_id'],
                'requires_login' => (bool)$p['requires_login'],
                'cache_enabled' => (bool)$p['cache_enabled'],
            ], $pagesMeta),
            'announcements' => $announcements,
            'unread_notifications' => $unreadNotif,
            'pending_notifications' => $pendingNotifs,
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
        $safeQueryParams = [];
        foreach ($_GET as $qk => $qv) {
            if ($qk === 'route') continue;
            if (is_string($qk) && preg_match('/^[a-zA-Z0-9_-]{1,40}$/', $qk) && !is_array($qv)) {
                $valStr = mb_substr(trim((string)$qv), 0, 200);
                $safeQueryParams[$qk] = $valStr;
                $extra['param.' . $qk] = $valStr;
                $extra['query.' . $qk] = $valStr;
            }
        }
        if (!empty($_GET['category_id'])) {
            $cStmt = $pdo->prepare('SELECT id, name, slug FROM categories WHERE id = :cid LIMIT 1');
            $cStmt->execute([':cid' => (int)$_GET['category_id']]);
            if ($cat = $cStmt->fetch()) {
                $extra['nama_kategori'] = $cat['name'];
                $extra['category.name'] = $cat['name'];
                $extra['category.slug'] = $cat['slug'];
            }
        }
        if (!empty($_GET['product_id'])) {
            $pStmt = $pdo->prepare('SELECT p.code, p.name, p.selling_price, c.name AS cat_name FROM products p INNER JOIN categories c ON c.id = p.category_id WHERE p.id = :id LIMIT 1');
            $pStmt->execute([':id' => (int)$_GET['product_id']]);
            if ($prod = $pStmt->fetch()) {
                $priceFmt = number_format((float)$prod['selling_price'], 0, ',', '.');
                $extra['nama_produk'] = $prod['name'];
                $extra['harga_produk'] = $priceFmt;
                $extra['nama_kategori'] = $prod['cat_name'];
                $extra['product.name'] = $prod['name'];
                $extra['product.price'] = $priceFmt;
                $extra['product.code'] = $prod['code'];
            }
        }
        if (!empty($_GET['ref_id']) && $user) {
            $tStmt = $pdo->prepare('SELECT ref_id, status FROM transactions WHERE ref_id = :r AND user_id = :uid LIMIT 1');
            $tStmt->execute([':r' => (string)$_GET['ref_id'], ':uid' => $user['id']]);
            if ($trx = $tStmt->fetch()) {
                $extra['id_transaksi'] = $trx['ref_id'];
                $extra['status_transaksi'] = $trx['status'];
                $extra['transaction.id'] = $trx['ref_id'];
                $extra['transaction.status'] = $trx['status'];
            }
        }

        $extra['is_logged_in'] = $user ? '1' : '0';
        $extra['status_login'] = $user ? 'MEMBER' : 'PUBLIK';
        $baseUrl = rtrim((string)($app['website_url'] ?: Database::config()['base_url']), '/');
        $rendered = PageRenderer::render($pdo, $app, $page, $user, $extra);

        Response::ok([
            'page_id' => $page['page_id'],
            'name' => $page['name'],
            'page_type' => $page['page_type'],
            'page_category' => $page['page_category'] ?? 'custom_feature',
            'page_mode' => $rendered['page_mode'],
            'external_url' => $rendered['external_url'],
            'kotlin_spec' => $rendered['kotlin_spec'],
            'page_link' => $baseUrl . '/kustom/' . $page['page_id'],
            'query_params' => $safeQueryParams,
            'version' => (int)$page['version'],
            'cache_id' => $page['cache_id'],
            'requires_login' => (bool)$page['requires_login'],
            'cache_enabled' => (bool)$page['cache_enabled'],
            'api_permissions' => json_decode((string)($page['api_permissions_json'] ?? '[]'), true) ?: [],
            'rendered_html' => $rendered['rendered_html'],
            'rendered_footer_html' => $rendered['rendered_footer_html'],
            'updated_at' => $page['updated_at'],
        ], 'Halaman berhasil dimuat');
    }

    /** GET /api/v1/payment-methods */
    public static function paymentMethods(PDO $pdo): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::optionalUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), $user ? (int)$user['id'] : null, 'payment_methods', $user ? (int)$user['session_id'] : null);
        $purpose = $_GET['mode'] ?? $_GET['purpose'] ?? 'all';
        $where = 'enabled = 1';
        if ($purpose === 'topup') {
            $where .= ' AND allow_topup = 1';
        } elseif ($purpose === 'checkout') {
            $where .= ' AND allow_checkout = 1';
        }
        $rows = $pdo->query("SELECT * FROM payment_methods WHERE {$where} ORDER BY sort_order ASC, id ASC")->fetchAll();
        $st = $app['settings'] ?? [];
        $motazrReady = (($st['motazr_enabled'] ?? '0') === '1' || ($st['direct_payment_enabled'] ?? '0') === '1') && ($st['has_motazr_api_key'] ?? '0') === '1';
        $motazrPayReady = ($st['motazr_pay_enabled'] ?? '0') === '1' && ($st['has_motazr_pay_api_key'] ?? '0') === '1';
        $rows = array_values(array_filter($rows, static function (array $r) use ($motazrReady, $motazrPayReady): bool {
            $code = strtolower((string)($r['code'] ?? ''));
            if ($code === 'motazr') {
                return $motazrReady;
            }
            if ($code === 'motazr_pay') {
                return $motazrPayReady;
            }
            return true;
        }));
        Response::ok($rows);
    }

    /** GET /api/v1/notifications */
    public static function notifications(PDO $pdo): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        $h = AuthMiddleware::getAppHeaders();
        $deviceUuid = trim((string)($h['device_uuid'] ?? ''));
        $rows = self::queryMatchingNotifications($pdo, $user, $deviceUuid, 0, 50);
        Response::ok($rows);
    }

    /** GET /api/v1/notifications/pending?since_id=0 */
    public static function pendingNotifications(PDO $pdo): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        $h = AuthMiddleware::getAppHeaders();
        $deviceUuid = trim((string)($h['device_uuid'] ?? ($_GET['device_uuid'] ?? '')));
        $sinceId = max(0, (int)($_GET['since_id'] ?? 0));
        $rows = self::queryMatchingNotifications($pdo, $user, $deviceUuid, $sinceId, 20);
        Response::ok([
            'device_uuid' => $deviceUuid,
            'notifications' => $rows,
        ]);
    }

    private static function queryMatchingNotifications(PDO $pdo, ?array $user, string $deviceUuid, int $sinceId, int $limit): array
    {
        $limit = max(1, min(100, $limit));
        $userTs = ($user && !empty($user['created_at'])) ? strtotime((string)$user['created_at']) : false;
        $devTs = false;
        if ($deviceUuid !== '') {
            try {
                $dStmt = $pdo->prepare('SELECT created_at FROM firebase_devices WHERE device_uuid = :dev LIMIT 1');
                $dStmt->execute([':dev' => mb_substr($deviceUuid, 0, 100)]);
                $dRow = $dStmt->fetchColumn();
                if ($dRow) {
                    $devTs = strtotime((string)$dRow);
                }
            } catch (Throwable) {
            }
        }
        $cutoffTs = time();
        if ($userTs !== false && $devTs !== false) {
            $cutoffTs = max($userTs, $devTs);
        } elseif ($userTs !== false) {
            $cutoffTs = $userTs;
        } elseif ($devTs !== false) {
            $cutoffTs = $devTs;
        }
        $cutoff = date('Y-m-d H:i:s', $cutoffTs);

        $conds = ['target_type = "all"'];
        $params = [':sid' => $sinceId, ':cutoff' => $cutoff];
        if ($user) {
            $conds[] = '(target_type = "user" AND target_id = :uid)';
            $conds[] = '(target_type = "membership" AND target_id = :mid)';
            $params[':uid'] = $user['id'];
            $params[':mid'] = $user['membership_id'];
        }
        $hasDevCol = false;
        if ($deviceUuid !== '') {
            try {
                $colChk = $pdo->query("SHOW COLUMNS FROM notifications LIKE 'target_device_uuid'")->fetch();
                $hasDevCol = (bool)$colChk;
            } catch (Throwable) {
                $hasDevCol = false;
            }
            if ($hasDevCol) {
                $conds[] = '(target_type = "device" AND target_device_uuid = :dev)';
                $params[':dev'] = mb_substr($deviceUuid, 0, 100);
            }
        }
        $where = 'id > :sid AND created_at >= :cutoff AND (' . implode(' OR ', $conds) . ')';
        $sql = "SELECT id, target_type, title, body, image_url, channel_id, target_page_id, is_read, created_at
                FROM notifications WHERE {$where} ORDER BY id DESC LIMIT {$limit}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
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

    /**
     * POST /api/v1/device/fcm-token (and alias POST /api/v1/device/register)
     * ALWAYS persists device_uuid + device metadata into firebase_devices (even before FCM token arrives),
     * and updates fcm_token whenever Firebase Messaging issues or refreshes one.
     */
    public static function registerFcmToken(PDO $pdo): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        $h = AuthMiddleware::getAppHeaders();
        $body = Response::jsonBody();

        $deviceUuid = trim((string)($body['device_uuid'] ?? $h['device_uuid'] ?? ''));
        $fcmToken = trim((string)($body['fcm_token'] ?? ''));
        $deviceName = trim((string)($body['device_name'] ?? $h['device_model'] ?? 'Android Device'));
        $osVersion = trim((string)($body['os_version'] ?? $h['os_version'] ?? ''));
        $appVersion = trim((string)($body['app_version'] ?? $h['app_version'] ?? 'v1.0.0.0'));

        $app = AuthMiddleware::getAppConfig($pdo);
        Security::evaluateDeviceRisk($pdo, $app, $h, $user ? (int)$user['id'] : null, 'general', $user ? (int)$user['session_id'] : null);

        if ($deviceUuid === '') {
            Response::error('device_uuid wajib dikirim', 'MISSING_DEVICE_UUID', 400);
        }

        $ip = Security::clientIp();
        $stmt = $pdo->prepare(
            'INSERT INTO firebase_devices (user_id, device_uuid, device_name, os_version, app_version, fcm_token, last_ip, notif_trx_enabled, notif_promo_enabled)
             VALUES (:uid, :dev, :dname, :osv, :appv, :tok, :ip, :nt, :np)
             ON DUPLICATE KEY UPDATE
               user_id = COALESCE(VALUES(user_id), user_id),
               device_name = VALUES(device_name),
               os_version = VALUES(os_version),
               app_version = VALUES(app_version),
               fcm_token = IF(VALUES(fcm_token) <> "", VALUES(fcm_token), fcm_token),
               last_ip = VALUES(last_ip),
               notif_trx_enabled = VALUES(notif_trx_enabled),
               notif_promo_enabled = VALUES(notif_promo_enabled)'
        );
        $stmt->execute([
            ':uid' => $user ? $user['id'] : null,
            ':dev' => mb_substr($deviceUuid, 0, 100),
            ':dname' => mb_substr($deviceName, 0, 120),
            ':osv' => mb_substr($osVersion, 0, 40),
            ':appv' => mb_substr($appVersion, 0, 32),
            ':tok' => mb_substr($fcmToken, 0, 255),
            ':ip' => $ip,
            ':nt' => isset($body['notif_trx_enabled']) ? ((int)(bool)$body['notif_trx_enabled']) : 1,
            ':np' => isset($body['notif_promo_enabled']) ? ((int)(bool)$body['notif_promo_enabled']) : 1,
        ]);

        if ($user) {
            $pdo->prepare(
                'INSERT INTO user_devices (user_id, device_uuid, device_name, os_version, app_version, last_ip)
                 VALUES (:uid, :dev, :dname, :osv, :appv, :ip)
                 ON DUPLICATE KEY UPDATE
                   device_name = VALUES(device_name),
                   os_version = VALUES(os_version),
                   app_version = VALUES(app_version),
                   last_ip = VALUES(last_ip)'
            )->execute([
                ':uid' => $user['id'],
                ':dev' => mb_substr($deviceUuid, 0, 100),
                ':dname' => mb_substr($deviceName, 0, 120),
                ':osv' => mb_substr($osVersion, 0, 40),
                ':appv' => mb_substr($appVersion, 0, 32),
                ':ip' => $ip,
            ]);
        }

        Response::ok([
            'registered' => true,
            'device_uuid' => $deviceUuid,
            'has_fcm_token' => $fcmToken !== '',
            'linked_user_id' => $user ? (int)$user['id'] : null,
        ], 'ID Perangkat & Token FCM berhasil tersimpan');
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
            'membership_expires_at' => $user['membership_expires_at'] ?? null,
            'email_verified' => (bool)($user['email_verified'] ?? false),
            'discount_percent' => (float)$user['discount_percent'],
            'cashback_percent' => (float)$user['cashback_percent'],
            'biometric_enabled' => (bool)$user['biometric_enabled'],
            'has_app_pin' => (bool)$user['has_app_pin'],
            'has_trx_pin' => (bool)$user['has_trx_pin'],
            'status' => $user['status'],
        ];
    }
}
