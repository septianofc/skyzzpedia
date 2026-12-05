<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - App Header, Member Bearer Token, and Admin RBAC Middleware
 */
class AuthMiddleware
{
    public static function getBearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/Bearer\s+([A-Za-z0-9\-_\.=]+)/i', $header, $matches)) {
            return trim($matches[1]);
        }
        return null;
    }

    public static function getAppHeaders(): array
    {
        return [
            'app_id' => trim($_SERVER['HTTP_X_APP_ID'] ?? 'APP-SKYZZ-001'),
            'package_name' => trim($_SERVER['HTTP_X_APP_PACKAGE'] ?? 'com.skyzzpediapay.app.id'),
            'app_version' => trim($_SERVER['HTTP_X_APP_VERSION'] ?? 'v1.0.0.0'),
            'version_code' => (int)($_SERVER['HTTP_X_APP_VERSION_CODE'] ?? 1),
            'cache_id' => trim($_SERVER['HTTP_X_APP_CACHE_ID'] ?? ''),
        ];
    }

    public static function getApplication(PDO $pdo): array
    {
        $headers = self::getAppHeaders();
        $stmt = $pdo->prepare('SELECT * FROM applications WHERE app_id = :app_id OR package_name = :pkg LIMIT 1');
        $stmt->execute([
            ':app_id' => $headers['app_id'],
            ':pkg' => $headers['package_name'],
        ]);
        $app = $stmt->fetch();
        if (!$app) {
            $stmt = $pdo->query('SELECT * FROM applications ORDER BY id ASC LIMIT 1');
            $app = $stmt->fetch();
        }
        if (!$app) {
            Response::error('Konfigurasi aplikasi belum diinisialisasi di database', 'APP_NOT_CONFIGURED', 503);
        }
        $app['settings'] = json_decode((string)($app['settings_json'] ?? '{}'), true) ?: [];
        return $app;
    }

    public static function optionalMember(PDO $pdo): ?array
    {
        $token = self::getBearerToken();
        if (!$token) {
            return null;
        }
        $hash = Security::hashToken($token);
        $stmt = $pdo->prepare(
            'SELECT m.*, ml.name AS membership_name, ml.badge_color AS membership_color,
                    ml.discount_percent, ml.cashback_percent, ml.points_multiplier,
                    s.id AS session_id, s.device_uuid
             FROM member_sessions s
             INNER JOIN members m ON m.id = s.member_id
             INNER JOIN membership_levels ml ON ml.id = m.membership_level_id
             WHERE s.access_token_hash = :hash
               AND s.revoked = 0
               AND s.access_expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute([':hash' => $hash]);
        $member = $stmt->fetch();
        if (!$member) {
            return null;
        }
        if ($member['status'] !== 'active') {
            return null;
        }
        unset($member['password_hash'], $member['app_pin_hash'], $member['trx_pin_hash']);
        return $member;
    }

    public static function requireMember(PDO $pdo): array
    {
        $token = self::getBearerToken();
        if (!$token) {
            Response::error('Token akses diperlukan. Silakan login terlebih dahulu.', 'TOKEN_REQUIRED', 401);
        }
        $member = self::optionalMember($pdo);
        if (!$member) {
            Response::error('Sesi login tidak valid atau telah kedaluwarsa.', 'TOKEN_INVALID', 401);
        }
        return $member;
    }

    public static function requireAdmin(PDO $pdo, array $allowedRoles = []): array
    {
        $token = self::getBearerToken();
        if (!$token) {
            Response::error('Autentikasi admin diperlukan.', 'ADMIN_AUTH_REQUIRED', 401);
        }
        $hash = Security::hashToken($token);
        $stmt = $pdo->prepare(
            'SELECT id, username, email, full_name, role, is_active
             FROM admin_users
             WHERE api_token_hash = :hash
               AND is_active = 1
               AND token_expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute([':hash' => $hash]);
        $admin = $stmt->fetch();
        if (!$admin) {
            Response::error('Sesi admin tidak valid atau telah berakhir.', 'ADMIN_TOKEN_INVALID', 401);
        }
        if (!empty($allowedRoles) && !in_array($admin['role'], $allowedRoles, true) && $admin['role'] !== 'super_admin') {
            Response::error('Anda tidak memiliki izin untuk aksi ini.', 'ADMIN_FORBIDDEN', 403);
        }
        return $admin;
    }

    public static function logAdminAction(PDO $pdo, ?int $adminId, string $action, string $details = ''): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO admin_activity_logs (admin_id, action, details, ip_address) VALUES (:aid, :act, :det, :ip)'
        );
        $stmt->execute([
            ':aid' => $adminId,
            ':act' => $action,
            ':det' => $details,
            ':ip' => Security::clientIp(),
        ]);
    }
}
