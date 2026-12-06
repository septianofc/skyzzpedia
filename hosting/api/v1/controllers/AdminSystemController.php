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

        if ($ex) {
            $pdo->prepare(
                'UPDATE custom_pages SET name=:n, page_type=:pt, unified_code=:uc, version=:v, cache_id=:cid,
                 requires_login=:rl, cache_enabled=:ce, api_permissions_json=:ap, enabled=:en WHERE id=:id'
            )->execute([
                ':n' => $name, ':pt' => trim((string)($b['page_type'] ?? 'unified_code')),
                ':uc' => $code, ':v' => $newVer, ':cid' => $cacheId,
                ':rl' => !empty($b['requires_login']) ? 1 : 0,
                ':ce' => isset($b['cache_enabled']) ? (int)(bool)$b['cache_enabled'] : 1,
                ':ap' => $perms, ':en' => isset($b['enabled']) ? (int)(bool)$b['enabled'] : 1,
                ':id' => $ex['id'],
            ]);
        } else {
            $pdo->prepare(
                'INSERT INTO custom_pages (page_id, name, page_type, unified_code, version, cache_id, requires_login, cache_enabled, api_permissions_json, enabled)
                 VALUES (:pid, :n, :pt, :uc, :v, :cid, :rl, :ce, :ap, :en)'
            )->execute([
                ':pid' => $pageId, ':n' => $name, ':pt' => trim((string)($b['page_type'] ?? 'unified_code')),
                ':uc' => $code, ':v' => 1, ':cid' => $cacheId,
                ':rl' => !empty($b['requires_login']) ? 1 : 0,
                ':ce' => isset($b['cache_enabled']) ? (int)(bool)$b['cache_enabled'] : 1,
                ':ap' => $perms, ':en' => isset($b['enabled']) ? (int)(bool)$b['enabled'] : 1,
            ]);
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
            $stmt = $pdo->prepare(
                'INSERT INTO app_settings (setting_key, setting_value, setting_group) VALUES (:k, :v, :g)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
            );
            foreach ($b['settings'] as $k => $v) {
                $safeKey = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$k);
                if ($safeKey !== '') {
                    $stmt->execute([':k' => $safeKey, ':v' => is_bool($v) ? ($v ? '1' : '0') : (string)$v, ':g' => $group]);
                }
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

        $targetType = in_array($b['target_type'] ?? 'all', ['all', 'user', 'membership'], true) ? $b['target_type'] : 'all';
        $targetId = !empty($b['target_id']) ? (int)$b['target_id'] : null;

        $pdo->prepare(
            'INSERT INTO notifications (target_type, target_id, title, body, image_url, sound, importance, channel_id, target_page_id, fcm_status)
             VALUES (:tt, :tid, :t, :b, :img, :snd, :imp, :ch, :tp, "queued")'
        )->execute([
            ':tt' => $targetType,
            ':tid' => $targetId,
            ':t' => $title,
            ':b' => $body,
            ':img' => trim((string)($b['image_url'] ?? '')) ?: null,
            ':snd' => trim((string)($b['sound'] ?? 'default')),
            ':imp' => in_array($b['importance'] ?? 'high', ['low', 'default', 'high'], true) ? $b['importance'] : 'high',
            ':ch' => trim((string)($b['channel_id'] ?? 'promos')),
            ':tp' => trim((string)($b['target_page_id'] ?? 'beranda')),
        ]);
        $nid = (int)$pdo->lastInsertId();

        $nStmt = $pdo->prepare('SELECT * FROM notifications WHERE id = :id LIMIT 1');
        $nStmt->execute([':id' => $nid]);
        $notifRow = $nStmt->fetch();
        $dispatch = $notifRow ? FcmService::sendNotification($pdo, $notifRow) : ['sent' => 0, 'failed' => 0];

        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'notif_send', "Kirim notifikasi #{$nid}: {$title}");
        Response::ok(['notification_id' => $nid, 'dispatch' => $dispatch], 'Notifikasi tersimpan dan diproses');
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

        $pdo->prepare('UPDATE account_deletion_requests SET status = :st, processed_at = NOW() WHERE id = :id')
            ->execute([':st' => $status, ':id' => $id]);

        if ($status === 'completed' && !empty($req['user_id'])) {
            $pdo->prepare('UPDATE users SET status = "deleted" WHERE id = :uid')->execute([':uid' => $req['user_id']]);
            $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :uid')->execute([':uid' => $req['user_id']]);
        }

        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'account_deletion_' . $status, "Permintaan hapus akun #{$id} ({$req['email']})");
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

    /** GET /api/v1/admin/system-diagnostics */
    public static function systemDiagnostics(PDO $pdo): never
    {
        AuthMiddleware::requireAdmin($pdo);
        $cfg = Database::config();
        $root = $cfg['hosting_root'];
        $dbTest = Database::testConnection();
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
                ['name' => 'Folder uploads/ writable', 'ok' => is_writable($cfg['security']['upload_dir'])],
                ['name' => 'Ekstensi cURL', 'ok' => extension_loaded('curl')],
                ['name' => 'Ekstensi OpenSSL', 'ok' => extension_loaded('openssl')],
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
        }
        AuthMiddleware::logAdmin($pdo, (int)$admin['id'], 'logs_clear', 'Bersihkan log: ' . $target);
        Response::ok(['cleared' => $target], 'Log berhasil dibersihkan');
    }

    public static function bumpAppCacheId(PDO $pdo): string
    {
        $newCache = 'skyzz-' . date('YmdHis') . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        $pdo->prepare('UPDATE app_configs SET cache_id = :c ORDER BY id ASC LIMIT 1')->execute([':c' => $newCache]);
        return $newCache;
    }
}
