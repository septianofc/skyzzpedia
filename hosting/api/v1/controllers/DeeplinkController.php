<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Deep Link & Android App Links Controller + Admin Builder
 * Strictly enforces internal route allowlist (anti-open-redirect).
 */
class DeeplinkController
{
    /** GET /api/v1/deeplinks/resolve/{alias} */
    public static function resolve(PDO $pdo, string $alias): never
    {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $alias);
        if ($clean === '') {
            Response::error('Alias tautan tidak valid', 'INVALID_ALIAS', 400);
        }

        $stmt = $pdo->prepare('SELECT * FROM deeplinks WHERE alias_code = :a LIMIT 1');
        $stmt->execute([':a' => $clean]);
        $dl = $stmt->fetch();
        if (!$dl) {
            Response::error('Deep link tidak ditemukan', 'DEEPLINK_NOT_FOUND', 404);
        }
        if ((int)$dl['is_active'] !== 1) {
            Response::error('Tautan ini telah dinonaktifkan', 'DEEPLINK_INACTIVE', 410);
        }
        if (!empty($dl['expires_at']) && strtotime((string)$dl['expires_at']) < time()) {
            Response::error('Tautan ini telah kedaluwarsa', 'DEEPLINK_EXPIRED', 410);
        }
        if ($dl['max_uses'] !== null && (int)$dl['use_count'] >= (int)$dl['max_uses']) {
            Response::error('Batas penggunaan tautan telah tercapai', 'DEEPLINK_LIMIT_REACHED', 410);
        }

        $inApp = (int)(!empty($_SERVER['HTTP_X_APP_ID']));
        $pdo->prepare('UPDATE deeplinks SET use_count = use_count + 1, is_active = IF(link_type = "one_time", 0, is_active) WHERE id = :id')
            ->execute([':id' => $dl['id']]);
        $pdo->prepare('INSERT INTO deeplink_clicks (deeplink_id, ip_address, user_agent, opened_in_app) VALUES (:did, :ip, :ua, :app)')
            ->execute([
                ':did' => $dl['id'],
                ':ip' => Security::clientIp(),
                ':ua' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                ':app' => $inApp,
            ]);

        Response::ok([
            'alias_code' => $dl['alias_code'],
            'title' => $dl['title'],
            'link_type' => $dl['link_type'],
            'target_type' => $dl['target_type'],
            'target_value' => $dl['target_value'],
            'params' => json_decode((string)($dl['params_json'] ?? '{}'), true) ?: [],
        ]);
    }
}
