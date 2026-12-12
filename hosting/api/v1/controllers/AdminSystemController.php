<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Admin Dynamic Pages, Navigation, Theme, App/API/Firebase/Security Settings,
 * Announcements, Notifications, Account Deletion, Admins & RBAC Controller
 * ZERO Deep Link endpoints.
 */
class AdminSystemController
{
    /** POST /api/v1/admin/pages/save */
    public static function saveCustomPage(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $b = Response::jsonBody();
        $pageId = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($b['page_id'] ?? ''))));
        $name = trim((string)($b['name'] ?? ''));
        $code = (string)($b['unified_code'] ?? '');
        if ($pageId === '' || $name === '') {
            Response::error('ID halaman dan nama halaman wajib diisi', 'INVALID_PAGE', 422);
        }

        $exStmt = $pdo->prepare('SELECT id, version FROM custom_pages WHERE page_id = :pid LIMIT 1');
        $exStmt->execute([':pid' => $pageId]);
        $ex = $exStmt->fetch();

        $newVer = $ex ? ((int)$ex['version'] + 1) : 1;
        $cacheId = $pageId . '-v' . $newVer . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
        $perms = json_encode(is_array($b['api_permissions'] ?? null) ? $b['api_permissions'] : []);
        $footerHtml = (string)($b['footer_html'] ?? '');
        $pageCategory = ($b['page_category'] ?? 'custom_feature') === 'core_template' ? 'core_template' : 'custom_feature';
        $pageMode = in_array($b['page_mode'] ?? 'unified_code', ['unified_code', 'webview_url', 'kotlin_spec'], true)
            ? (string)$b['page_mode']
            : 'unified_code';
        $externalUrl = trim((string)($b['external_url'] ?? ''));
        $kotlinSpec = (string)($b['kotlin_spec'] ?? '');
        $hasFooterCol = self::hasColumn($pdo, 'custom_pages', 'footer_html');
        $hasCatCol = self::hasColumn($pdo, 'custom_pages', 'page_category');
        $hasModeCol = self::hasColumn($pdo, 'custom_pages', 'page_mode');
        $hasExtCol = self::hasColumn($pdo, 'custom_pages', 'external_url');
        $hasKtCol = self::hasColumn($pdo, 'custom_pages', 'kotlin_spec');

        if ($ex) {
            $sql = 'UPDATE custom_pages SET name=:n, page_type=:pt, unified_code=:uc, version=:v, cache_id=:cid,
                    requires_login=:rl, cache_enabled=:ce, api_permissions_json=:ap, enabled=:en';
            $params = [
                ':n' => $name, ':pt' => trim((string)($b['page_type'] ?? 'unified_code')),
                ':uc' => $code, ':v' => $newVer, ':cid' => $cacheId,
                ':rl' => !empty($b['requires_login']) ? 1 : 0,
                ':ce' => isset($b['cache_enabled']) ? (int)(bool)$b['cache_enabled'] : 1,
                ':ap' => $perms, ':en' => isset($b['enabled']) ? (int)(bool)$b['enabled'] : 1,
                ':id' => $ex['id'],
            ];
            if ($hasFooterCol) {
                $sql .= ', footer_html=:fh';
                $params[':fh'] = $footerHtml;
            }
            if ($hasCatCol) {
                $sql .= ', page_category=:pc';
                $params[':pc'] = $pageCategory;
            }
            if ($hasModeCol) {
                $sql .= ', page_mode=:pm';
                $params[':pm'] = $pageMode;
            }
            if ($hasExtCol) {
                $sql .= ', external_url=:eu';
                $params[':eu'] = $externalUrl !== '' ? $externalUrl : null;
            }
            if ($hasKtCol) {
                $sql .= ', kotlin_spec=:ks';
                $params[':ks'] = $kotlinSpec !== '' ? $kotlinSpec : null;
            }
            $sql .= ' WHERE id=:id';
            $pdo->prepare($sql)->execute($params);
        } else {
            $cols = 'page_id, name, page_type, unified_code, version, cache_id, requires_login, cache_enabled, api_permissions_json, enabled';
            $vals = ':pid, :n, :pt, :uc, :v, :cid, :rl, :ce, :ap, :en';
            $params = [
                ':pid' => $pageId, ':n' => $name, ':pt' => trim((string)($b['page_type'] ?? 'unified_code')),
                ':uc' => $code, ':v' => 1, ':cid' => $cacheId,
                ':rl' => !empty($b['requires_login']) ? 1 : 0,
                ':ce' => isset($b['cache_enabled']) ? (int)(bool)$b['cache_enabled'] : 1,
                ':ap' => $perms, ':en' => isset($b['enabled']) ? (int)(bool)$b['enabled'] : 1,
            ];
            if ($hasFooterCol) {
                $cols .= ', footer_html';
                $vals .= ', :fh';
                $params[':fh'] = $footerHtml;
            }
            if ($hasCatCol) {
                $cols .= ', page_category';
                $vals .= ', :pc';
                $params[':pc'] = $pageCategory;
            }
            if ($hasModeCol) {
                $cols .= ', page_mode';
                $vals .= ', :pm';
                $params[':pm'] = $pageMode;
            }
            if ($hasExtCol) {
                $cols .= ', external_url';
                $vals .= ', :eu';
                $params[':eu'] = $externalUrl !== '' ? $externalUrl : null;
            }
            if ($hasKtCol) {
                $cols .= ', kotlin_spec';
                $vals .= ', :ks';
                $params[':ks'] = $kotlinSpec !== '' ? $kotlinSpec : null;
            }
            $pdo->prepare("INSERT INTO custom_pages ({$cols}) VALUES ({$vals})")->execute($params);
        }

        // Save version snapshot for rollback
        $pdo->prepare('INSERT INTO custom_page_versions (page_id, version, unified_code, changed_by) VALUES (:pid, :v, :uc, :aid)')
            ->execute([':pid' => $pageId, ':v' => $newVer, ':uc' => $code, ':aid' => $admin['id']]);

        self::bumpAppCacheId($pdo);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'page_save', "Publikasi halaman {$pageId} v{$newVer}");
        Response::ok(['page_id' => $pageId, 'version' => $newVer, 'cache_id' => $cacheId], 'Halaman kustom berhasil dipublikasikan');
    }

    /** GET /api/v1/admin/pages/{page_id}/versions */
    public static function getPageVersions(PDO $pdo, string $pageId): never
    {
        AuthMiddleware::requireAdmin($pdo, ['admin']);
        $stmt = $pdo->prepare('SELECT id, page_id, version, created_at FROM custom_page_versions WHERE page_id = :pid ORDER BY version DESC LIMIT 20');
        $stmt->execute([':pid' => $pageId]);
        Response::ok(['versions' => $stmt->fetchAll()]);
    }

    /** POST /api/v1/admin/pages/{page_id}/rollback */
    public static function rollbackCustomPage(PDO $pdo, string $pageId): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $b = Response::jsonBody();
        $ver = (int)($b['version'] ?? 0);
        $stmt = $pdo->prepare('SELECT unified_code FROM custom_page_versions WHERE page_id = :pid AND version = :v LIMIT 1');
        $stmt->execute([':pid' => $pageId, ':v' => $ver]);
        $oldCode = $stmt->fetchColumn();
        if ($oldCode === false) {
            Response::error('Versi halaman tidak ditemukan', 'VERSION_NOT_FOUND', 404);
        }
        $cacheId = $pageId . '-rb-' . substr(bin2hex(random_bytes(3)), 0, 6);
        $pdo->prepare('UPDATE custom_pages SET unified_code = :uc, version = version + 1, cache_id = :cid WHERE page_id = :pid')
            ->execute([':uc' => $oldCode, ':cid' => $cacheId, ':pid' => $pageId]);
        self::bumpAppCacheId($pdo);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'page_rollback', "Rollback {$pageId} ke v{$ver}");
        Response::ok(['page_id' => $pageId, 'rolled_back_to' => $ver], "Halaman dikembalikan ke versi {$ver}");
    }

    /** DELETE /api/v1/admin/pages/{id} */
    public static function deleteCustomPage(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $pdo->prepare('DELETE FROM custom_pages WHERE id = :id')->execute([':id' => $id]);
        self::bumpAppCacheId($pdo);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'page_delete', "Hapus halaman #{$id}");
        Response::ok(['deleted' => true], 'Halaman kustom dihapus');
    }

    /** POST /api/v1/admin/navigation/save */
    public static function saveNavigation(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $b = Response::jsonBody();
        $id = (int)($b['id'] ?? 0);
        $navKey = strtolower(preg_replace('/[^a-z0-9_]/', '_', trim((string)($b['nav_key'] ?? ''))));
        $label = trim((string)($b['label'] ?? ''));
        $target = trim((string)($b['target'] ?? 'beranda'));
        $pageType = ($b['page_type'] ?? 'custom_page') === 'url' ? 'url' : 'custom_page';

        if ($navKey === '' || $label === '' || $target === '') {
            Response::error('Key, label, dan target navigasi wajib diisi', 'INVALID_NAV', 422);
        }
        $params = [
            ':nk' => $navKey, ':lb' => $label,
            ':in' => trim((string)($b['icon_name'] ?? 'fa-house')),
            ':iu' => trim((string)($b['icon_url'] ?? '')) ?: null,
            ':ac' => trim((string)($b['active_color'] ?? '#1B8EF2')),
            ':ic' => trim((string)($b['inactive_color'] ?? '#7A869A')),
            ':pos' => ($b['position'] ?? 'normal') === 'center' ? 'center' : 'normal',
            ':shp' => ($b['shape'] ?? 'default') === 'circle_elevated' ? 'circle_elevated' : 'default',
            ':pt' => $pageType, ':tg' => $target,
            ':so' => (int)($b['sort_order'] ?? 0),
            ':rl' => !empty($b['requires_login']) ? 1 : 0,
            ':en' => isset($b['enabled']) ? (int)(bool)$b['enabled'] : 1,
        ];
        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare('UPDATE custom_navigation SET nav_key=:nk,label=:lb,icon_name=:in,icon_url=:iu,active_color=:ac,inactive_color=:ic,position=:pos,shape=:shp,page_type=:pt,target=:tg,sort_order=:so,requires_login=:rl,enabled=:en WHERE id=:id')->execute($params);
        } else {
            $pdo->prepare('INSERT INTO custom_navigation (nav_key,label,icon_name,icon_url,active_color,inactive_color,position,shape,page_type,target,sort_order,requires_login,enabled) VALUES (:nk,:lb,:in,:iu,:ac,:ic,:pos,:shp,:pt,:tg,:so,:rl,:en)')->execute($params);
            $id = (int)$pdo->lastInsertId();
        }
        self::bumpAppCacheId($pdo);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'nav_save', "Simpan navigasi {$navKey}");
        Response::ok(['id' => $id], 'Navigasi kustom diperbarui');
    }

    /** DELETE /api/v1/admin/navigation/{id} */
    public static function deleteNavigation(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $pdo->prepare('DELETE FROM custom_navigation WHERE id = :id')->execute([':id' => $id]);
        self::bumpAppCacheId($pdo);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'nav_delete', "Hapus navigasi #{$id}");
        Response::ok(['deleted' => true], 'Item navigasi dihapus');
    }

    /** POST /api/v1/admin/settings/save — Theme, App Config, API, Firebase, Login/Guest, Security, Legal */
    public static function saveAppSettings(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $b = Response::jsonBody();

        if (!empty($b['app_config']) && is_array($b['app_config'])) {
            $ac = $b['app_config'];
            $allowedCols = [
                'app_name', 'store_name', 'app_version', 'version_code', 'theme_primary', 'theme_dark',
                'theme_light', 'theme_accent', 'logo_url', 'icon_url', 'website_url',
                'privacy_policy_url', 'terms_url', 'account_deletion_url',
                'admin_whatsapp', 'admin_email', 'maintenance_mode', 'maintenance_message',
            ];
            $sets = [];
            $params = [];
            foreach ($allowedCols as $col) {
                if (array_key_exists($col, $ac)) {
                    $sets[] = "{$col} = :{$col}";
                    $params[":{$col}"] = $col === 'maintenance_mode' ? ((int)(bool)$ac[$col]) : ($col === 'version_code' ? (int)$ac[$col] : (string)$ac[$col]);
                }
            }
            if (!empty($sets)) {
                $pdo->prepare('UPDATE app_configs SET ' . implode(', ', $sets) . ' ORDER BY id ASC LIMIT 1')->execute($params);
            }
        }

        if (!empty($b['settings']) && is_array($b['settings'])) {
            $group = preg_replace('/[^a-z0-9_]/', '', (string)($b['setting_group'] ?? 'general')) ?: 'general';
            $settingsIn = $b['settings'];
            if (
                $group === 'payment'
                || array_key_exists('motazr_enabled', $settingsIn)
                || array_key_exists('direct_payment_enabled', $settingsIn)
                || array_key_exists('motazr_api_key', $settingsIn)
                || array_key_exists('motazr_pay_enabled', $settingsIn)
                || array_key_exists('motazr_pay_api_key', $settingsIn)
                || array_key_exists('motazr_pay_disbursement_api_key', $settingsIn)
            ) {
                MotazrService::ensureSchema($pdo);
                MotazrPayService::ensureSchema($pdo);
            }
            // Keep motazr_enabled <-> direct_payment_enabled aligned
            if (array_key_exists('motazr_enabled', $settingsIn) && !array_key_exists('direct_payment_enabled', $settingsIn)) {
                $settingsIn['direct_payment_enabled'] = $settingsIn['motazr_enabled'];
            } elseif (array_key_exists('direct_payment_enabled', $settingsIn) && !array_key_exists('motazr_enabled', $settingsIn)) {
                $settingsIn['motazr_enabled'] = $settingsIn['direct_payment_enabled'];
            }
            // Keep unified MotaZR Webhook Secret & IP Allowlist mirrored across both keys
            if (array_key_exists('motazr_webhook_secret', $settingsIn) && !array_key_exists('motazr_pay_webhook_secret', $settingsIn)) {
                $settingsIn['motazr_pay_webhook_secret'] = $settingsIn['motazr_webhook_secret'];
            } elseif (array_key_exists('motazr_pay_webhook_secret', $settingsIn) && !array_key_exists('motazr_webhook_secret', $settingsIn)) {
                $settingsIn['motazr_webhook_secret'] = $settingsIn['motazr_pay_webhook_secret'];
            }
            if (!empty($settingsIn['clear_motazr_webhook_secret']) || !empty($settingsIn['clear_motazr_pay_webhook_secret'])) {
                $settingsIn['clear_motazr_webhook_secret'] = '1';
                $settingsIn['clear_motazr_pay_webhook_secret'] = '1';
            }
            if (array_key_exists('motazr_allowed_ips', $settingsIn) && !array_key_exists('motazr_pay_allowed_ips', $settingsIn)) {
                $settingsIn['motazr_pay_allowed_ips'] = $settingsIn['motazr_allowed_ips'];
            } elseif (array_key_exists('motazr_pay_allowed_ips', $settingsIn) && !array_key_exists('motazr_allowed_ips', $settingsIn)) {
                $settingsIn['motazr_allowed_ips'] = $settingsIn['motazr_pay_allowed_ips'];
            }

            $secretClearMap = [
                'play_integrity_service_account_json' => 'clear_play_integrity_sa',
                'fcm_service_account_json' => 'clear_fcm_sa',
                'onesignal_rest_api_key' => 'clear_onesignal_rest_key',
                'smtp_app_password' => 'clear_smtp_app_password',
                'payment_gateway_webhook_secret' => 'clear_payment_gateway_secret',
                'motazr_api_key' => 'clear_motazr_api_key',
                'motazr_webhook_secret' => 'clear_motazr_webhook_secret',
                'motazr_pay_api_key' => 'clear_motazr_pay_api_key',
                'motazr_pay_disbursement_api_key' => 'clear_motazr_pay_disbursement_api_key',
                'motazr_pay_webhook_secret' => 'clear_motazr_pay_webhook_secret',
                'turnstile_secret_key' => 'clear_turnstile_secret',
                'recaptcha_v3_secret_key' => 'clear_recaptcha_v3_secret',
            ];
            $skipKeys = [
                'clear_play_integrity_sa', 'clear_fcm_sa', 'clear_onesignal_rest_key', 'clear_smtp_app_password',
                'clear_payment_gateway_secret',
                'clear_motazr_api_key', 'clear_motazr_webhook_secret',
                'clear_motazr_pay_api_key', 'clear_motazr_pay_disbursement_api_key', 'clear_motazr_pay_webhook_secret',
                'clear_turnstile_secret', 'clear_recaptcha_v3_secret',
                'has_play_integrity_sa', 'has_fcm_sa', 'has_onesignal_rest_key', 'has_smtp_app_password',
                'has_payment_gateway_secret',
                'has_motazr_api_key', 'has_motazr_webhook_secret', 'motazr_callback_url',
                'has_motazr_pay_api_key', 'has_motazr_pay_disbursement_key', 'has_motazr_pay_webhook_secret',
                'motazr_pay_callback_url', 'motazr_pay_transfer_callback_url', 'motazr_pay_return_url',
                'has_turnstile_secret', 'has_recaptcha_v3_secret',
            ];
            if (array_key_exists('smtp_username', $settingsIn) && !array_key_exists('smtp_user', $settingsIn)) {
                $settingsIn['smtp_user'] = $settingsIn['smtp_username'];
            } elseif (array_key_exists('smtp_user', $settingsIn) && !array_key_exists('smtp_username', $settingsIn)) {
                $settingsIn['smtp_username'] = $settingsIn['smtp_user'];
            }

            $stmt = $pdo->prepare(
                'INSERT INTO app_settings (setting_key, setting_value, setting_group) VALUES (:k, :v, :g)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), setting_group = VALUES(setting_group)'
            );
            foreach ($settingsIn as $k => $v) {
                $safeKey = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$k);
                if ($safeKey === '' || in_array($safeKey, $skipKeys, true)) {
                    continue;
                }
                $valStr = is_bool($v) ? ($v ? '1' : '0') : (string)$v;
                if ($safeKey === 'fcm_service_account_path' && trim($valStr) !== '') {
                    $cleanPath = trim($valStr);
                    if (!is_file($cleanPath) || !is_readable($cleanPath)) {
                        Response::error('File Service Account FCM di path tersebut tidak ditemukan atau tidak terbaca.', 'INVALID_FCM_SA_PATH', 422);
                    }
                    $parsedPathSa = json_decode((string)@file_get_contents($cleanPath), true);
                    if (!is_array($parsedPathSa) || empty($parsedPathSa['client_email']) || empty($parsedPathSa['private_key'])) {
                        Response::error('Isi file Service Account FCM pada path tersebut tidak valid.', 'INVALID_FCM_SA_PATH', 422);
                    }
                }
                if (($safeKey === 'motazr_api_url' || $safeKey === 'motazr_pay_api_base') && trim($valStr) !== '') {
                    try {
                        $valStr = MotazrService::assertSafeMotazrUrl($valStr);
                    } catch (RuntimeException $e) {
                        Response::error($e->getMessage(), 'INVALID_MOTAZR_URL', 422);
                    }
                }
                if (isset($secretClearMap[$safeKey])) {
                    $clearFlag = $settingsIn[$secretClearMap[$safeKey]] ?? '0';
                    $shouldClear = ($clearFlag === '1' || $clearFlag === true);
                    if (trim($valStr) === '') {
                        if ($shouldClear) {
                            $stmt->execute([':k' => $safeKey, ':v' => '', ':g' => $group]);
                        }
                        continue;
                    }
                    if (str_ends_with($safeKey, '_json')) {
                        $parsedSa = json_decode($valStr, true);
                        if (!is_array($parsedSa) || empty($parsedSa['client_email']) || empty($parsedSa['private_key'])) {
                            Response::error('Format JSON Service Account tidak valid (wajib memiliki client_email dan private_key).', 'INVALID_SERVICE_ACCOUNT_JSON', 422);
                        }
                    }
                }
                if (Security::isSensitiveSettingKey($safeKey) && trim($valStr) !== '') {
                    $valStr = Security::sealSettingValue($valStr);
                }
                $stmt->execute([':k' => $safeKey, ':v' => $valStr, ':g' => $group]);
            }

            if (array_key_exists('motazr_enabled', $settingsIn) || array_key_exists('direct_payment_enabled', $settingsIn) || array_key_exists('motazr_min_amount', $settingsIn) || array_key_exists('motazr_max_amount', $settingsIn) || array_key_exists('motazr_api_key', $settingsIn)) {
                $mCfg = MotazrService::getConfig($pdo);
                self::syncMotazrPaymentMethod($pdo, $mCfg);
            }
            if (array_key_exists('motazr_pay_enabled', $settingsIn) || array_key_exists('motazr_pay_min_amount', $settingsIn) || array_key_exists('motazr_pay_max_amount', $settingsIn) || array_key_exists('motazr_pay_api_key', $settingsIn)) {
                $mpCfg = MotazrPayService::getConfig($pdo);
                self::syncMotazrPayPaymentMethod($pdo, $mpCfg);
            }
        }

        $newCache = self::bumpAppCacheId($pdo);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'settings_save', 'Update pengaturan aplikasi/tema/API/keamanan');
        Response::ok(['cache_id' => $newCache], 'Pengaturan berhasil disimpan dan disinkronkan');
    }

    /** POST /api/v1/admin/versions/save */
    public static function saveAppVersion(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $b = Response::jsonBody();
        $app = AuthMiddleware::getAppConfig($pdo);
        $verName = trim((string)($b['version_name'] ?? 'v1.0.0.0'));
        $verCode = max(1, (int)($b['version_code'] ?? 1));
        $minCode = max(1, (int)($b['min_version_code'] ?? 1));

        $pdo->prepare(
            'INSERT INTO app_versions (app_id, version_name, version_code, min_version_code, download_url, play_store_url, force_update, message, changelog_json, is_active)
             VALUES (:aid, :vn, :vc, :mc, :du, :pu, :fu, :msg, :cl, 1)'
        )->execute([
            ':aid' => $app['app_id'], ':vn' => $verName, ':vc' => $verCode, ':mc' => $minCode,
            ':du' => trim((string)($b['download_url'] ?? $app['website_url'])),
            ':pu' => trim((string)($b['play_store_url'] ?? '')),
            ':fu' => !empty($b['force_update']) ? 1 : 0,
            ':msg' => trim((string)($b['message'] ?? 'Versi baru Skyzz Pedia tersedia')),
            ':cl' => json_encode(is_array($b['changelog'] ?? null) ? $b['changelog'] : []),
        ]);
        self::bumpAppCacheId($pdo);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'version_publish', "Rilis versi {$verName} (code {$verCode})");
        Response::ok(['version_name' => $verName], 'Versi aplikasi berhasil diterbitkan', 201);
    }

    /** POST /api/v1/admin/announcements/save */
    public static function saveAnnouncement(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin', 'cs'], true);
        $b = Response::jsonBody();
        $id = (int)($b['id'] ?? 0);
        $title = trim((string)($b['title'] ?? ''));
        $body = trim((string)($b['body'] ?? ''));
        if ($title === '' || $body === '') {
            Response::error('Judul dan isi pengumuman wajib diisi', 'INVALID_ANNOUNCEMENT', 422);
        }
        $params = [
            ':t' => $title, ':b' => $body,
            ':bg' => trim((string)($b['badge'] ?? 'INFO')),
            ':tp' => trim((string)($b['target_page_id'] ?? 'beranda')),
            ':ac' => isset($b['is_active']) ? (int)(bool)$b['is_active'] : 1,
        ];
        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare('UPDATE announcements SET title=:t, body=:b, badge=:bg, target_page_id=:tp, is_active=:ac WHERE id=:id')->execute($params);
        } else {
            $pdo->prepare('INSERT INTO announcements (title, body, badge, target_page_id, is_active) VALUES (:t, :b, :bg, :tp, :ac)')->execute($params);
            $id = (int)$pdo->lastInsertId();
        }
        self::bumpAppCacheId($pdo);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'announcement_save', "Simpan pengumuman {$title}");
        Response::ok(['id' => $id], 'Pengumuman berhasil disimpan');
    }

    /** DELETE /api/v1/admin/announcements/{id} */
    public static function deleteAnnouncement(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin', 'cs'], true);
        $pdo->prepare('DELETE FROM announcements WHERE id = :id')->execute([':id' => $id]);
        Response::ok(['deleted' => true], 'Pengumuman dihapus');
    }

    /** POST /api/v1/admin/notifications/send */
    public static function sendNotification(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin', 'cs'], true);
        $b = Response::jsonBody();
        $title = trim((string)($b['title'] ?? ''));
        $body = trim((string)($b['body'] ?? ''));
        if ($title === '' || $body === '') {
            Response::error('Judul dan pesan notifikasi wajib diisi', 'INVALID_NOTIF', 422);
        }

        $targetType = in_array($b['target_type'] ?? 'all', ['all', 'user', 'membership', 'device'], true) ? $b['target_type'] : 'all';
        $targetId = !empty($b['target_id']) ? (int)$b['target_id'] : null;
        $targetDeviceUuid = trim((string)($b['target_device_uuid'] ?? ''));
        if ($targetType === 'device' && $targetDeviceUuid === '') {
            Response::error('Device UUID tujuan wajib diisi saat mengirim ke perangkat tertentu', 'MISSING_TARGET_DEVICE', 422);
        }

        // Ensure schema supports target_type='device' and target_device_uuid gracefully
        try {
            $colChk = $pdo->query("SHOW COLUMNS FROM notifications LIKE 'target_device_uuid'")->fetch();
            if (!$colChk) {
                $pdo->exec("ALTER TABLE notifications MODIFY COLUMN target_type ENUM('all','user','membership','device') NOT NULL DEFAULT 'all', ADD COLUMN target_device_uuid VARCHAR(100) DEFAULT NULL AFTER target_id");
            }
        } catch (Throwable) {
        }

        $dispatch = NotificationDispatcher::dispatch($pdo, 'admin', [
            'title' => $title,
            'body' => $body,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'target_device_uuid' => $targetType === 'device' ? mb_substr($targetDeviceUuid, 0, 100) : '',
            'image_url' => trim((string)($b['image_url'] ?? '')),
            'sound' => trim((string)($b['sound'] ?? 'default')),
            'importance' => in_array($b['importance'] ?? 'high', ['low', 'default', 'high'], true) ? $b['importance'] : 'high',
            'channel_id' => trim((string)($b['channel_id'] ?? 'promos')),
            'target_page_id' => trim((string)($b['target_page_id'] ?? 'beranda')),
            'created_by_admin' => (int)$admin['id'],
            'queue_only' => !empty($b['queue_only']),
        ]);
        $nid = (int)($dispatch['notification_id'] ?? 0);

        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'notif_send', "Kirim notifikasi #{$nid}: {$title}");
        Response::ok(['notification_id' => $nid, 'dispatch' => $dispatch], 'Notifikasi tersimpan & dikirim ke perangkat');
    }

    /** POST /api/v1/admin/account-deletions/{id}/process */
    public static function processAccountDeletion(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin', 'cs'], true);
        $b = Response::jsonBody();
        $status = in_array($b['status'] ?? 'completed', ['verified', 'completed', 'rejected'], true) ? $b['status'] : 'completed';

        $stmt = $pdo->prepare('SELECT * FROM account_deletion_requests WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $req = $stmt->fetch();
        if (!$req) {
            Response::error('Permintaan penghapusan akun tidak ditemukan', 'NOT_FOUND', 404);
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE account_deletion_requests SET status = :st, processed_at = NOW() WHERE id = :id')
                ->execute([':st' => $status, ':id' => $id]);

            if ($status === 'completed' && !empty($req['user_id'])) {
                $uid = (int)$req['user_id'];
                $uStmt = $pdo->prepare('SELECT id, email, photo_url FROM users WHERE id = :uid LIMIT 1 FOR UPDATE');
                $uStmt->execute([':uid' => $uid]);
                $uRow = $uStmt->fetch();

                $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :uid')->execute([':uid' => $uid]);
                $pdo->prepare('DELETE FROM user_devices WHERE user_id = :uid')->execute([':uid' => $uid]);
                $pdo->prepare('DELETE FROM firebase_devices WHERE user_id = :uid')->execute([':uid' => $uid]);

                if ($uRow) {
                    $photoUrl = trim((string)($uRow['photo_url'] ?? ''));
                    if ($photoUrl !== '' && str_starts_with($photoUrl, '/uploads/avatars/')) {
                        $uploadBase = realpath((string)(Database::config()['security']['upload_dir'] ?? ''));
                        $rel = ltrim(substr($photoUrl, strlen('/uploads/')), '/');
                        if ($uploadBase !== false && $rel !== '') {
                            $candidate = realpath($uploadBase . DIRECTORY_SEPARATOR . $rel);
                            if ($candidate !== false && str_starts_with($candidate, $uploadBase . DIRECTORY_SEPARATOR) && is_file($candidate)) {
                                @unlink($candidate);
                            }
                        }
                    }

                    $origEmail = strtolower(trim((string)($uRow['email'] ?: $req['email'])));
                    $anonEmail = 'deleted_' . $uid . '_' . bin2hex(random_bytes(4)) . '@deleted.local';
                    $pdo->prepare(
                        'UPDATE users
                         SET full_name = "Pengguna Dihapus",
                             email = :em,
                             phone = NULL,
                             password_hash = "!DELETED!",
                             app_pin_hash = NULL,
                             trx_pin_hash = NULL,
                             photo_url = NULL,
                             google_sub = NULL,
                             biometric_enabled = 0,
                             suspension_reason = NULL,
                             suspension_type = NULL,
                             suspended_at = NULL,
                             status = "deleted"
                         WHERE id = :uid'
                    )->execute([':em' => $anonEmail, ':uid' => $uid]);

                    try {
                        $pdo->prepare(
                            'INSERT INTO account_deletion_logs (original_user_id, email_hash, reason, source, ip_address)
                             VALUES (:uid, :eh, :r, "admin_panel", :ip)'
                        )->execute([
                            ':uid' => $uid,
                            ':eh' => hash('sha256', $origEmail),
                            ':r' => mb_substr((string)($req['reason'] ?? 'Disetujui oleh admin'), 0, 500),
                            ':ip' => Security::clientIp(),
                        ]);
                    } catch (Throwable) {
                    }
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'account_deletion_' . $status, "Permintaan hapus akun #{$id}");
        Response::ok(['id' => $id, 'status' => $status], 'Permintaan penghapusan akun diperbarui');
    }

    /** POST /api/v1/admin/admins/save */
    public static function saveAdmin(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin'], true);
        $b = Response::jsonBody();
        $id = (int)($b['id'] ?? 0);
        $username = strtolower(preg_replace('/[^a-zA-Z0-9_.-]/', '', trim((string)($b['username'] ?? ''))));
        $email = strtolower(trim((string)($b['email'] ?? '')));
        $fullName = trim((string)($b['full_name'] ?? ''));
        $roleId = max(1, (int)($b['role_id'] ?? 2));
        $active = isset($b['is_active']) ? (int)(bool)$b['is_active'] : 1;

        if ($id > 0) {
            $pdo->prepare('UPDATE admins SET full_name=:n, email=:e, role_id=:rid, is_active=:ac WHERE id=:id')
                ->execute([':n' => $fullName, ':e' => $email, ':rid' => $roleId, ':ac' => $active, ':id' => $id]);
            if (!empty($b['password'])) {
                $pdo->prepare('UPDATE admins SET password_hash=:pw WHERE id=:id')
                    ->execute([':pw' => Security::hashPassword((string)$b['password']), ':id' => $id]);
            }
            AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'admin_update', "Update admin #{$id}");
            Response::ok(['id' => $id], 'Akun admin diperbarui');
        }

        if ($username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string)($b['password'] ?? '')) < 8) {
            Response::error('Username, email valid, dan password minimal 8 karakter wajib diisi', 'INVALID_ADMIN_INPUT', 422);
        }
        $pdo->prepare('INSERT INTO admins (role_id, username, email, full_name, password_hash, is_active) VALUES (:rid, :u, :e, :n, :pw, :ac)')
            ->execute([':rid' => $roleId, ':u' => $username, ':e' => $email, ':n' => $fullName ?: $username, ':pw' => Security::hashPassword((string)$b['password']), ':ac' => $active]);
        $newId = (int)$pdo->lastInsertId();
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'admin_create', "Tambah admin {$username}");
        Response::ok(['id' => $newId], 'Admin baru berhasil ditambahkan', 201);
    }

    /** DELETE /api/v1/admin/admins/{id} */
    public static function deleteAdmin(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin'], true);
        if ((int)$admin['id'] === $id) {
            Response::error('Anda tidak dapat menghapus akun sendiri', 'SELF_DELETE_FORBIDDEN', 400);
        }
        $pdo->prepare('DELETE FROM admins WHERE id = :id')->execute([':id' => $id]);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'admin_delete', "Hapus admin #{$id}");
        Response::ok(['deleted' => true], 'Akun admin dihapus');
    }

    /** POST /api/v1/admin/appeals/{id}/process */
    public static function processAppeal(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin', 'cs'], true);
        $b = Response::jsonBody();
        $decision = ($b['status'] ?? '') === 'approved' ? 'approved' : 'rejected';
        $reply = trim((string)($b['admin_note'] ?? $b['admin_response'] ?? ''));

        $stmt = $pdo->prepare('SELECT * FROM account_appeals WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $ap = $stmt->fetch();
        if (!$ap) {
            Response::error('Permintaan banding tidak ditemukan', 'APPEAL_NOT_FOUND', 404);
        }

        $pdo->prepare('UPDATE account_appeals SET status = :st, admin_note = :rep, reviewed_by = :aid, reviewed_at = NOW() WHERE id = :id')
            ->execute([':st' => $decision, ':rep' => $reply ?: ($decision === 'approved' ? 'Banding disetujui, akun diaktifkan kembali.' : 'Banding ditolak.'), ':aid' => $admin['id'], ':id' => $id]);

        if ($decision === 'approved' && !empty($ap['user_id'])) {
            $pdo->prepare('UPDATE users SET status = "active", suspension_reason = NULL, suspension_type = NULL, suspended_at = NULL WHERE id = :uid')
                ->execute([':uid' => $ap['user_id']]);
        }

        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'appeal_' . $decision, "Banding #{$id} ({$ap['email']}) -> {$decision}");
        Response::ok(['id' => $id, 'status' => $decision], $decision === 'approved' ? 'Banding disetujui dan akun diaktifkan kembali' : 'Banding ditolak');
    }

    /** POST /api/v1/admin/devices/{id}/toggle */
    public static function toggleDeviceBlock(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $stmt = $pdo->prepare('SELECT * FROM user_devices WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $dev = $stmt->fetch();
        if (!$dev) {
            Response::error('Perangkat tidak ditemukan', 'DEVICE_NOT_FOUND', 404);
        }
        $next = !empty($dev['is_blocked']) ? 0 : 1;
        $pdo->prepare('UPDATE user_devices SET is_blocked = :b WHERE id = :id')->execute([':b' => $next, ':id' => $id]);
        if ($next === 1) {
            $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE device_uuid = :du')->execute([':du' => $dev['device_uuid']]);
        }
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], $next ? 'device_block' : 'device_unblock', "Device {$dev['device_uuid']} -> " . ($next ? 'BLOCKED' : 'ACTIVE'));
        Response::ok(['id' => $id, 'is_blocked' => (bool)$next], $next ? 'Perangkat diblokir & sesi dicabut' : 'Blokir perangkat dibuka');
    }

    /** POST /api/v1/admin/sessions/{id}/revoke */
    public static function revokeUserSession(PDO $pdo, int $sessionId): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin', 'cs'], true);
        $stmt = $pdo->prepare('SELECT id, user_id, device_uuid, revoked FROM user_sessions WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $sessionId]);
        $sess = $stmt->fetch();
        if (!$sess) {
            Response::error('Sesi tidak ditemukan', 'SESSION_NOT_FOUND', 404);
        }
        $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE id = :id')->execute([':id' => $sessionId]);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'session_revoke', "Cabut sesi #{$sessionId} (user #{$sess['user_id']}, dev {$sess['device_uuid']})");
        Response::ok(['revoked' => true, 'session_id' => $sessionId], 'Sesi login pengguna berhasil dicabut');
    }

    /** POST /api/v1/admin/dagets/save */
    public static function saveDaget(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin', 'finance'], true);
        $b = Response::jsonBody();
        $id = (int)($b['id'] ?? 0);
        $title = trim((string)($b['title'] ?? ''));
        $description = trim((string)($b['description'] ?? $b['note'] ?? ''));
        $splitMode = ($b['split_mode'] ?? $b['split_type'] ?? 'random') === 'equal' ? 'equal' : 'random';
        $totalAmount = max(1000, (int)($b['total_amount'] ?? 0));
        $maxRecipients = max(1, min(1000, (int)($b['max_recipients'] ?? $b['max_claims'] ?? 10)));
        if (isset($b['is_active'])) {
            $isActive = !empty($b['is_active']) ? 1 : 0;
        } else {
            $isActive = (($b['status'] ?? 'active') === 'active') ? 1 : 0;
        }
        $expiresAt = trim((string)($b['expires_at'] ?? ''));
        $pinPlain = preg_replace('/[^0-9]/', '', (string)($b['pin'] ?? ''));
        $customStyle = preg_replace('/[^a-zA-Z0-9_#-]/', '', trim((string)($b['custom_style'] ?? 'ocean'))) ?: 'ocean';
        $visibility = ($b['visibility'] ?? 'private') === 'public' ? 'public' : 'private';
        $hasStyle = self::hasColumn($pdo, 'dagets', 'custom_style');
        $hasVis = self::hasColumn($pdo, 'dagets', 'visibility');

        if ($title === '') {
            Response::error('Judul Skyzz Daget wajib diisi', 'INVALID_DAGET', 422);
        }

        if ($id > 0) {
            $sets = ['title = :t', 'description = :d', 'is_active = :ia', 'expires_at = :ex'];
            $params = [':t' => mb_substr($title, 0, 140), ':d' => mb_substr($description, 0, 500), ':ia' => $isActive, ':ex' => $expiresAt ?: null, ':id' => $id];
            if ($hasStyle) {
                $sets[] = 'custom_style = :cs';
                $params[':cs'] = mb_substr($customStyle, 0, 60);
            }
            if ($hasVis) {
                $sets[] = 'visibility = :vis';
                $params[':vis'] = $visibility;
            }
            if ($pinPlain !== '' && strlen($pinPlain) >= 4) {
                $sets[] = 'pin_hash = :ph';
                $params[':ph'] = Security::hashPassword($pinPlain);
            }
            $pdo->prepare('UPDATE dagets SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
            AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'daget_update', "Update Daget #{$id} (active={$isActive})");
            Response::ok(['id' => $id, 'is_active' => (bool)$isActive, 'visibility' => $visibility], 'Skyzz Daget diperbarui');
        }

        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim((string)($b['code'] ?? ''))));
        if (strlen($code) < 6) {
            $code = 'DG' . Security::generateCryptoCode(10);
        }
        $cols = 'code, creator_type, creator_admin_id, title, description, total_amount, remaining_amount, max_recipients, split_mode, pin_hash, is_active, expires_at';
        $vals = ':c, "admin", :aid, :t, :d, :ta, :ra, :mr, :sm, :ph, :ia, :ex';
        $insParams = [
            ':c' => $code, ':aid' => $admin['id'], ':t' => mb_substr($title, 0, 140), ':d' => mb_substr($description, 0, 500),
            ':ta' => $totalAmount, ':ra' => $totalAmount, ':mr' => $maxRecipients, ':sm' => $splitMode,
            ':ph' => ($pinPlain !== '' && strlen($pinPlain) >= 4) ? Security::hashPassword($pinPlain) : null,
            ':ia' => $isActive, ':ex' => $expiresAt ?: null,
        ];
        if ($hasStyle) {
            $cols .= ', custom_style';
            $vals .= ', :cs';
            $insParams[':cs'] = mb_substr($customStyle, 0, 60);
        }
        if ($hasVis) {
            $cols .= ', visibility';
            $vals .= ', :vis';
            $insParams[':vis'] = $visibility;
        }
        $pdo->prepare("INSERT INTO dagets ({$cols}) VALUES ({$vals})")->execute($insParams);
        $newId = (int)$pdo->lastInsertId();
        $baseUrl = rtrim((string)(Database::config()['base_url'] ?? 'https://app.septianfr.web.id'), '/');
        if ($visibility === 'public' && class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, 'daget', [
                'title' => 'Skyzz Daget Baru Tersedia!',
                'body' => $title . ' senilai total Rp ' . number_format($totalAmount, 0, ',', '.') . ' siap diklaim!',
                'target_type' => 'all',
                'target_page_id' => 'daget',
                'channel_id' => 'promos',
                'created_by_admin' => (int)$admin['id'],
            ]);
        }
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'daget_create', "Buat Daget {$code} Rp {$totalAmount}");
        Response::ok(['id' => $newId, 'code' => $code, 'visibility' => $visibility, 'share_url' => $baseUrl . '/daget/' . $code], 'Skyzz Daget berhasil dibuat', 201);
    }

    /** POST /api/v1/admin/device-appeals/{id}/process */
    public static function processDeviceAppeal(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin', 'cs'], true);
        $b = Response::jsonBody();
        $decision = ($b['status'] ?? '') === 'approved' ? 'approved' : 'rejected';
        $reply = trim((string)($b['admin_note'] ?? $b['admin_response'] ?? ''));

        $stmt = $pdo->prepare('SELECT * FROM device_appeals WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $ap = $stmt->fetch();
        if (!$ap) {
            Response::error('Permintaan banding perangkat tidak ditemukan', 'DEVICE_APPEAL_NOT_FOUND', 404);
        }

        $pdo->prepare('UPDATE device_appeals SET status = :st, admin_note = :rep, reviewed_by = :aid, reviewed_at = NOW() WHERE id = :id')
            ->execute([':st' => $decision, ':rep' => $reply ?: ($decision === 'approved' ? 'Blokir perangkat dibuka.' : 'Banding perangkat ditolak.'), ':aid' => $admin['id'], ':id' => $id]);

        if ($decision === 'approved' && !empty($ap['device_uuid'])) {
            $pdo->prepare('UPDATE user_devices SET is_blocked = 0 WHERE device_uuid = :du')
                ->execute([':du' => $ap['device_uuid']]);
        }
        if (!empty($ap['user_id']) && class_exists('NotificationDispatcher')) {
            NotificationDispatcher::dispatch($pdo, 'admin', [
                'title' => $decision === 'approved' ? 'Banding Perangkat Disetujui' : 'Banding Perangkat Ditolak',
                'body' => $decision === 'approved'
                    ? 'Akses perangkat Anda telah dipulihkan. Silakan buka kembali aplikasi.'
                    : ('Banding perangkat ditolak: ' . ($reply ?: 'Tidak memenuhi kriteria keamanan.')),
                'target_type' => 'user',
                'target_id' => (int)$ap['user_id'],
                'target_page_id' => 'profil',
                'channel_id' => 'transactions',
            ]);
        }

        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'device_appeal_' . $decision, "Banding device #{$id} ({$ap['device_uuid']}) -> {$decision}");
        Response::ok(['id' => $id, 'status' => $decision], $decision === 'approved' ? 'Banding perangkat disetujui & blokir perangkat dibuka' : 'Banding perangkat ditolak');
    }

    /** POST /api/v1/admin/smtp/test */
    public static function testSmtpEmail(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $b = Response::jsonBody();
        $toEmail = strtolower(trim((string)($b['to_email'] ?? $b['email'] ?? $admin['email'] ?? '')));
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            Response::error('Alamat email tujuan uji coba tidak valid.', 'INVALID_EMAIL', 422);
        }
        $res = MailService::sendTestEmail($pdo, $toEmail);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'smtp_test', "Test SMTP ke {$toEmail}: " . ($res['ok'] ? 'OK' : ($res['error'] ?? 'FAIL')));
        if (empty($res['ok'])) {
            Response::error($res['error'] ?? 'Gagal mengirim email uji coba SMTP.', 'SMTP_TEST_FAILED', 422);
        }
        Response::ok(['to_email' => $toEmail], 'Email uji coba SMTP berhasil dikirim ke ' . $toEmail);
    }

    /** POST /api/v1/admin/notifications/process-queue */
    public static function processNotificationQueue(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $res = FcmService::processQueue($pdo, 50);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'notif_queue_process', 'Proses queue FCM: ' . json_encode($res));
        Response::ok($res, 'Antrean notifikasi FCM berhasil diproses');
    }

    /** DELETE /api/v1/admin/dagets/{id} */
    public static function deleteDaget(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $pdo->prepare('UPDATE dagets SET is_active = 0 WHERE id = :id')->execute([':id' => $id]);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'daget_disable', "Nonaktifkan Daget #{$id}");
        Response::ok(['disabled' => true], 'Skyzz Daget dinonaktifkan');
    }

    /** POST /api/v1/admin/deeplinks/save */
    public static function saveDeeplink(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $b = Response::jsonBody();
        $id = (int)($b['id'] ?? 0);
        $aliasCode = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($b['alias_code'] ?? $b['alias'] ?? ''))));
        if ($aliasCode === '') {
            $aliasCode = strtolower(Security::generateCryptoCode(8));
        }

        $rawTargetType = strtolower(trim((string)($b['target_type'] ?? 'custom_page')));
        $targetTypeMap = ['page' => 'custom_page', 'history' => 'transaction', 'referral' => 'profile'];
        $targetType = $targetTypeMap[$rawTargetType] ?? $rawTargetType;
        $allowedTargets = ['home', 'product', 'category', 'transaction', 'profile', 'custom_page', 'topup', 'daget'];
        if (!in_array($targetType, $allowedTargets, true)) {
            Response::error('Tipe target deep link tidak valid', 'INVALID_TARGET_TYPE', 422);
        }

        $targetValue = trim((string)($b['target_value'] ?? 'beranda'));
        if (str_contains($targetValue, '://') || str_starts_with($targetValue, '//') || str_contains($targetValue, '..') || preg_match('/[<>"]/', $targetValue)) {
            Response::error('Target value tidak diizinkan (anti open-redirect / XSS)', 'UNSAFE_TARGET', 422);
        }
        $targetValue = mb_substr($targetValue, 0, 160);

        $allowedLinkTypes = ['static', 'dynamic', 'temporary', 'one_time', 'expiring', 'campaign', 'referral', 'claim', 'custom_page'];
        $linkType = strtolower(trim((string)($b['link_type'] ?? '')));
        if (!in_array($linkType, $allowedLinkTypes, true)) {
            $linkType = !empty($b['one_time']) ? 'one_time' : 'dynamic';
        }

        $extraParams = is_array($b['params'] ?? null) ? $b['params'] : [];
        foreach (['campaign', 'utm_source', 'utm_medium', 'utm_campaign'] as $utmKey) {
            if (!empty($b[$utmKey])) {
                $extraParams[$utmKey] = trim((string)$b[$utmKey]);
            }
        }
        $paramsJson = json_encode($extraParams, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';

        $params = [
            ':al' => mb_substr($aliasCode, 0, 64),
            ':tl' => mb_substr(trim((string)($b['title'] ?? $aliasCode)), 0, 140),
            ':lt' => $linkType,
            ':tt' => $targetType,
            ':tv' => $targetValue,
            ':pj' => $paramsJson,
            ':mu' => !empty($b['max_uses']) ? max(1, (int)$b['max_uses']) : null,
            ':ex' => trim((string)($b['expires_at'] ?? '')) ?: null,
            ':ac' => isset($b['is_active']) ? (int)(bool)$b['is_active'] : 1,
        ];

        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare(
                'UPDATE deeplinks SET alias_code=:al, title=:tl, link_type=:lt, target_type=:tt, target_value=:tv,
                 params_json=:pj, max_uses=:mu, expires_at=:ex, is_active=:ac
                 WHERE id=:id'
            )->execute($params);
        } else {
            $params[':cb'] = $admin['id'];
            $pdo->prepare(
                'INSERT INTO deeplinks (alias_code, title, link_type, target_type, target_value, params_json, max_uses, expires_at, is_active, created_by)
                 VALUES (:al, :tl, :lt, :tt, :tv, :pj, :mu, :ex, :ac, :cb)'
            )->execute($params);
            $id = (int)$pdo->lastInsertId();
        }
        $baseUrl = rtrim((string)(Database::config()['base_url'] ?? 'https://app.septianfr.web.id'), '/');
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'deeplink_save', "Simpan App Link /open/{$aliasCode} -> {$targetType}:{$targetValue}");
        Response::ok(['id' => $id, 'alias_code' => $aliasCode, 'alias' => $aliasCode, 'url' => $baseUrl . '/open/' . $aliasCode], 'App Link berhasil disimpan');
    }

    /** DELETE /api/v1/admin/deeplinks/{id} */
    public static function deleteDeeplink(PDO $pdo, int $id): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $pdo->prepare('DELETE FROM deeplinks WHERE id = :id')->execute([':id' => $id]);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'deeplink_delete', "Hapus Deep Link #{$id}");
        Response::ok(['deleted' => true], 'Deep Link dihapus');
    }

    /** GET /api/v1/admin/backup/export — Lightweight SQL backup download for cPanel */
    public static function exportBackupSql(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin']);
        $tables = [
            'app_configs', 'app_settings', 'memberships', 'categories', 'products',
            'payment_methods', 'custom_pages', 'custom_navigation', 'announcements', 'deeplinks', 'dagets',
        ];
        $sql = "-- Skyzz Pedia SQL Configuration Backup\n-- Generated: " . date('Y-m-d H:i:s') . " WIB\n\nSET FOREIGN_KEY_CHECKS=0;\n\n";
        foreach ($tables as $t) {
            try {
                $rows = $pdo->query("SELECT * FROM `{$t}` LIMIT 1000")->fetchAll();
                if (empty($rows)) {
                    continue;
                }
                $sql .= "-- Table: {$t}\n";
                foreach ($rows as $row) {
                    if ($t === 'app_settings') {
                        $sKey = (string)($row['setting_key'] ?? '');
                        $sVal = (string)($row['setting_value'] ?? '');
                        if (Security::isSensitiveSettingKey($sKey)
                            || in_array($sKey, ['open_api_token_hash', 'closed_api_token_hash'], true)
                            || str_starts_with($sVal, 'enc:v1:')) {
                            $row['setting_value'] = '[REDACTED_SECRET]';
                        }
                    } elseif ($t === 'providers') {
                        foreach (['api_key_or_sign', 'pin', 'password_val', 'webhook_secret'] as $secCol) {
                            if (!empty($row[$secCol])) {
                                $row[$secCol] = '[REDACTED_SECRET]';
                            }
                        }
                    }
                    $cols = array_map(static fn ($c) => "`{$c}`", array_keys($row));
                    $vals = array_map(static fn ($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row));
                    $sql .= "REPLACE INTO `{$t}` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ");\n";
                }
                $sql .= "\n";
            } catch (Throwable) {
            }
        }
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'backup_export', 'Download backup SQL konfigurasi');
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="skyzz_pedia_backup_' . date('Ymd_His') . '.sql"');
        echo $sql;
        exit;
    }

    /** GET /api/v1/admin/system-diagnostics */
    public static function systemDiagnostics(PDO $pdo): never
    {
        AuthMiddleware::requireAdmin($pdo);
        $cfg = Database::config();
        $root = $cfg['hosting_root'];
        $dbTest = Database::testConnection();
        $app = AuthMiddleware::getAppConfig($pdo);
        $st = $app['settings'] ?? [];
        $hasAssetlinks = trim((string)($st['assetlinks_sha256_fingerprints'] ?? '')) !== '';
        Response::ok([
            'php_version' => PHP_VERSION,
            'hosting_root' => $root,
            'base_url' => $cfg['base_url'],
            'database' => $dbTest,
            'checks' => [
                ['name' => 'PHP >= 8.2', 'ok' => version_compare(PHP_VERSION, '8.2.0', '>=')],
                ['name' => 'config/config.php aktif', 'ok' => Database::isConfigured()],
                ['name' => 'Root .htaccess aktif', 'ok' => file_exists($root . '/.htaccess')],
                ['name' => 'API v1 .htaccess aktif', 'ok' => file_exists($root . '/api/v1/.htaccess')],
                ['name' => 'Turnstile Gate 1-File aktif', 'ok' => file_exists($root . '/turnstile-gate.php')],
                ['name' => 'Halaman Error 404/403/500 aktif', 'ok' => file_exists($root . '/views/errors/404.php')],
                ['name' => 'Health Endpoint (/health) aktif', 'ok' => file_exists($root . '/health.php')],
                ['name' => 'Folder uploads/ writable', 'ok' => is_writable($cfg['security']['upload_dir'])],
                ['name' => 'Ekstensi cURL', 'ok' => extension_loaded('curl')],
                ['name' => 'Ekstensi OpenSSL', 'ok' => extension_loaded('openssl')],
                ['name' => 'Android App Links SHA-256 terisi', 'ok' => $hasAssetlinks],
                ['name' => 'Installer sudah dihapus (aman)', 'ok' => !file_exists($root . '/install.php')],
            ],
            'cron_command' => '/usr/local/bin/php ' . $root . '/cron/runner.php >/dev/null 2>&1',
        ]);
    }

    /** POST /api/v1/admin/cache/bump */
    public static function forceCacheBump(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['admin'], true);
        $newCache = self::bumpAppCacheId($pdo);
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'cache_bump', 'Paksa sinkronisasi Cache-ID: ' . $newCache);
        Response::ok(['cache_id' => $newCache], 'Cache-ID baru diterbitkan: ' . $newCache);
    }

    /** POST /api/v1/admin/logs/clear */
    public static function clearLogs(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin'], true);
        $b = Response::jsonBody();
        $target = (string)($b['target'] ?? 'error_logs');
        if ($target === 'api_logs') {
            $pdo->exec('DELETE FROM api_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)');
        } elseif ($target === 'error_logs') {
            $pdo->exec('TRUNCATE TABLE error_logs');
        } elseif ($target === 'security_events') {
            $pdo->exec('DELETE FROM security_events WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)');
        }
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'logs_clear', 'Bersihkan log: ' . $target);
        Response::ok(['cleared' => $target], 'Log berhasil dibersihkan');
    }

    /** POST /api/v1/admin/tokens/rotate */
    public static function rotateApiTokens(PDO $pdo): never
    {
        $admin = AuthMiddleware::requireAdmin($pdo, ['super_admin', 'admin'], true);
        $b = Response::jsonBody();
        $target = strtolower(trim((string)($b['target'] ?? 'both')));
        if (!in_array($target, ['open', 'closed', 'both'], true)) {
            Response::error('Target token harus open, closed, atau both', 'INVALID_TOKEN_TARGET', 422);
        }

        $upsert = $pdo->prepare(
            'INSERT INTO app_settings (setting_key, setting_value, setting_group) VALUES (:k, :v, "api_tokens")
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );

        $issued = [];
        if ($target === 'open' || $target === 'both') {
            $rawOpen = 'skz_open_' . bin2hex(random_bytes(20));
            $prefixOpen = substr($rawOpen, 0, 14) . '...' . substr($rawOpen, -4);
            $upsert->execute([':k' => 'open_api_token_hash', ':v' => Security::hashToken($rawOpen)]);
            $upsert->execute([':k' => 'open_api_token_prefix', ':v' => $prefixOpen]);
            $issued['open_api_token'] = $rawOpen;
            $issued['open_api_token_prefix'] = $prefixOpen;
        }
        if ($target === 'closed' || $target === 'both') {
            $rawClosed = 'skz_closed_' . bin2hex(random_bytes(24));
            $prefixClosed = substr($rawClosed, 0, 16) . '...' . substr($rawClosed, -4);
            $upsert->execute([':k' => 'closed_api_token_hash', ':v' => Security::hashToken($rawClosed)]);
            $upsert->execute([':k' => 'closed_api_token_prefix', ':v' => $prefixClosed]);
            $issued['closed_api_token'] = $rawClosed;
            $issued['closed_api_token_prefix'] = $prefixClosed;
        }
        if (array_key_exists('open_api_require_token', $b)) {
            $upsert->execute([':k' => 'open_api_require_token', ':v' => !empty($b['open_api_require_token']) ? '1' : '0']);
        }

        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'api_token_rotate', 'Generate/Putar API Token (' . $target . ')');
        Response::ok($issued, 'Token API baru diterbitkan. Salin sekarang — token mentah hanya ditampilkan sekali.');
    }

    public static function bumpAppCacheId(PDO $pdo): string
    {
        $newCache = 'skyzz-' . date('YmdHis') . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        $pdo->prepare('UPDATE app_configs SET cache_id = :c ORDER BY id ASC LIMIT 1')->execute([':c' => $newCache]);
        return $newCache;
    }

    private static function hasColumn(PDO $pdo, string $table, string $column): bool
    {
        try {
            $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
            $safeCol = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
            return (bool)$pdo->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeCol}'")->fetch();
        } catch (Throwable) {
            return false;
        }
    }

    private static function syncMotazrPaymentMethod(PDO $pdo, array $cfg): void
    {
        try {
            MotazrService::ensureSchema($pdo);
            $enabled = (!empty($cfg['enabled']) && trim((string)($cfg['api_key'] ?? '')) !== '') ? 1 : 0;
            $min = max(1000, (int)($cfg['min_amount'] ?? 10000));
            $max = max($min, (int)($cfg['max_amount'] ?? 5000000));
            $exists = $pdo->query("SELECT id, name, instructions FROM payment_methods WHERE code = 'motazr' LIMIT 1")->fetch();
            if ($exists) {
                $curName = (string)($exists['name'] ?? '');
                $curInst = (string)($exists['instructions'] ?? '');
                $newName = (stripos($curName, 'motazr') !== false || trim($curName) === '') ? 'Transfer Kode Unik Otomatis' : $curName;
                $newInst = (stripos($curInst, 'motazr') !== false || trim($curInst) === '')
                    ? 'Pembayaran transfer otomatis dengan kode unik. Transfer tepat sesuai Total Bayar hingga digit kode unik.'
                    : $curInst;
                $pdo->prepare(
                    'UPDATE payment_methods SET name = :nm, account_name = "Gateway Transfer Otomatis", instructions = :ins, enabled = :en, min_amount = :mn, max_amount = :mx, topup_mode = "auto", requires_proof = 0, allow_topup = 1 WHERE id = :id'
                )->execute([':nm' => $newName, ':ins' => $newInst, ':en' => $enabled, ':mn' => $min, ':mx' => $max, ':id' => (int)$exists['id']]);
            } else {
                $pdo->prepare(
                    'INSERT INTO payment_methods (code, name, method_type, topup_mode, account_name, admin_fee, min_amount, max_amount, requires_login, requires_proof, allow_topup, allow_checkout, instructions, sort_order, enabled)
                     VALUES ("motazr", "Transfer Kode Unik Otomatis", "gateway", "auto", "Gateway Transfer Otomatis", 0, :mn, :mx, 1, 0, 1, 0, "Pembayaran transfer otomatis dengan kode unik. Transfer tepat sesuai Total Bayar hingga digit kode unik.", 1, :en)'
                )->execute([':mn' => $min, ':mx' => $max, ':en' => $enabled]);
            }
        } catch (Throwable) {
        }
    }

    private static function syncMotazrPayPaymentMethod(PDO $pdo, array $cfg): void
    {
        try {
            MotazrPayService::ensureSchema($pdo);
            $enabled = (!empty($cfg['motazr_pay_enabled']) && trim((string)($cfg['api_key'] ?? '')) !== '') ? 1 : 0;
            $min = max(1000, (int)($cfg['min_amount'] ?? 10000));
            $max = max($min, (int)($cfg['max_amount'] ?? 5000000));
            $exists = $pdo->query("SELECT id, name, instructions FROM payment_methods WHERE code = 'motazr_pay' LIMIT 1")->fetch();
            if ($exists) {
                $curName = (string)($exists['name'] ?? '');
                $curInst = (string)($exists['instructions'] ?? '');
                $newName = (stripos($curName, 'motazr') !== false || trim($curName) === '') ? 'Pembayaran Otomatis (QRIS, VA & E-Wallet)' : $curName;
                $newInst = (stripos($curInst, 'motazr') !== false || stripos($curInst, 'webview') !== false || trim($curInst) === '')
                    ? 'Pembayaran otomatis (QRIS, Virtual Account, atau E-Wallet) langsung di halaman aplikasi.'
                    : $curInst;
                $pdo->prepare(
                    'UPDATE payment_methods SET name = :nm, account_name = "Gateway Pembayaran Otomatis", instructions = :ins, enabled = :en, min_amount = :mn, max_amount = :mx, topup_mode = "auto", requires_proof = 0, allow_topup = 1 WHERE id = :id'
                )->execute([':nm' => $newName, ':ins' => $newInst, ':en' => $enabled, ':mn' => $min, ':mx' => $max, ':id' => (int)$exists['id']]);
            } else {
                $pdo->prepare(
                    'INSERT INTO payment_methods (code, name, method_type, topup_mode, account_name, admin_fee, min_amount, max_amount, requires_login, requires_proof, allow_topup, allow_checkout, instructions, sort_order, enabled)
                     VALUES ("motazr_pay", "Pembayaran Otomatis (QRIS, VA & E-Wallet)", "gateway", "auto", "Gateway Pembayaran Otomatis", 0, :mn, :mx, 1, 0, 1, 0, "Pembayaran otomatis (QRIS, Virtual Account, atau E-Wallet) langsung di halaman aplikasi.", 2, :en)'
                )->execute([':mn' => $min, ':mx' => $max, ':en' => $enabled]);
            }
        } catch (Throwable) {
        }
    }
}
