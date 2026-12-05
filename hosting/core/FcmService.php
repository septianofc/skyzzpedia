<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Firebase Cloud Messaging HTTP v1 Dispatcher (PHP 8.2+ cPanel Compatible)
 * Uses pure OpenSSL RSA JWT signing for OAuth2 Service Account tokens.
 * Passes internal target_page_id only (ZERO Android Deep Links).
 */
class FcmService
{
    public static function sendNotification(PDO $pdo, array $notifRow): array
    {
        $settings = [];
        foreach ($pdo->query('SELECT setting_key, setting_value FROM app_settings WHERE setting_group = "firebase"')->fetchAll() as $r) {
            $settings[$r['setting_key']] = $r['setting_value'];
        }

        if (($settings['firebase_enabled'] ?? '0') !== '1') {
            $pdo->prepare('UPDATE notifications SET fcm_status = "stored_only" WHERE id = :id')->execute([':id' => $notifRow['id']]);
            return ['sent' => 0, 'failed' => 0, 'mode' => 'in_app_only'];
        }

        $serviceJsonRaw = trim((string)($settings['fcm_service_account_json'] ?? ''));
        $projectId = trim((string)($settings['fcm_project_id'] ?? ''));
        $sa = json_decode($serviceJsonRaw, true);
        if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
            $pdo->prepare('UPDATE notifications SET fcm_status = "unconfigured" WHERE id = :id')->execute([':id' => $notifRow['id']]);
            return ['sent' => 0, 'failed' => 0, 'mode' => 'unconfigured'];
        }
        if ($projectId === '') {
            $projectId = (string)($sa['project_id'] ?? '');
        }
        if ($projectId === '') {
            return ['sent' => 0, 'failed' => 0, 'mode' => 'missing_project_id'];
        }

        $accessToken = self::fetchOAuthToken($sa);
        if ($accessToken === null) {
            Security::logError($pdo, 'fcm_oauth', 'Gagal mendapatkan OAuth2 access token Firebase');
            $pdo->prepare('UPDATE notifications SET fcm_status = "oauth_failed" WHERE id = :id')->execute([':id' => $notifRow['id']]);
            return ['sent' => 0, 'failed' => 0, 'mode' => 'oauth_failed'];
        }

        $devices = self::resolveTargetDevices($pdo, $notifRow);
        $sent = 0;
        $failed = 0;
        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $logStmt = $pdo->prepare(
            'INSERT INTO notification_logs (notification_id, device_uuid, http_code, response_body) VALUES (:nid, :dev, :code, :body)'
        );

        foreach ($devices as $dev) {
            $payload = [
                'message' => [
                    'token' => $dev['fcm_token'],
                    'notification' => array_filter([
                        'title' => (string)$notifRow['title'],
                        'body' => (string)$notifRow['body'],
                        'image' => !empty($notifRow['image_url']) ? (string)$notifRow['image_url'] : null,
                    ], static fn($v) => $v !== null && $v !== ''),
                    'android' => [
                        'priority' => ($notifRow['importance'] ?? 'high') === 'low' ? 'NORMAL' : 'HIGH',
                        'notification' => [
                            'channel_id' => (string)($notifRow['channel_id'] ?? 'transactions'),
                            'sound' => (string)($notifRow['sound'] ?? 'default'),
                        ],
                    ],
                    'data' => [
                        'notification_id' => (string)$notifRow['id'],
                        'target_page_id' => (string)($notifRow['target_page_id'] ?? 'beranda'),
                        'channel_id' => (string)($notifRow['channel_id'] ?? 'transactions'),
                    ],
                ],
            ];

            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $accessToken,
                    'Content-Type: application/json',
                ],
                CURLOPT_TIMEOUT => 12,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $logStmt->execute([
                ':nid' => $notifRow['id'],
                ':dev' => $dev['device_uuid'],
                ':code' => $code,
                ':body' => mb_substr(is_string($body) ? $body : '', 0, 500),
            ]);

            if ($code >= 200 && $code < 300) {
                $sent++;
            } else {
                $failed++;
            }
        }

        $status = $sent > 0 ? 'sent' : ($failed > 0 ? 'failed' : 'no_devices');
        $pdo->prepare('UPDATE notifications SET fcm_status = :st WHERE id = :id')
            ->execute([':st' => $status, ':id' => $notifRow['id']]);

        return ['sent' => $sent, 'failed' => $failed, 'mode' => 'fcm_v1'];
    }

    private static function resolveTargetDevices(PDO $pdo, array $notifRow): array
    {
        $type = $notifRow['target_type'] ?? 'all';
        $targetId = $notifRow['target_id'] ?? null;
        $isPromo = ($notifRow['channel_id'] ?? '') === 'promos';

        if ($type === 'user' && $targetId) {
            $stmt = $pdo->prepare('SELECT device_uuid, fcm_token FROM firebase_devices WHERE user_id = :uid AND fcm_token <> ""');
            $stmt->execute([':uid' => (int)$targetId]);
            return $stmt->fetchAll();
        }
        if ($type === 'membership' && $targetId) {
            $stmt = $pdo->prepare(
                'SELECT fd.device_uuid, fd.fcm_token
                 FROM firebase_devices fd
                 INNER JOIN users u ON u.id = fd.user_id
                 WHERE u.membership_id = :mid AND fd.fcm_token <> ""'
            );
            $stmt->execute([':mid' => (int)$targetId]);
            return $stmt->fetchAll();
        }
        $col = $isPromo ? 'notif_promo_enabled' : 'notif_trx_enabled';
        return $pdo->query("SELECT device_uuid, fcm_token FROM firebase_devices WHERE {$col} = 1 AND fcm_token <> '' LIMIT 500")->fetchAll();
    }

    private static function fetchOAuthToken(array $sa): ?string
    {
        $now = time();
        $header = self::b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = self::b64url(json_encode([
            'iss' => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));
        $unsigned = $header . '.' . $claims;
        $sig = '';
        if (!openssl_sign($unsigned, $sig, (string)$sa['private_key'], OPENSSL_ALGO_SHA256)) {
            return null;
        }
        $jwt = $unsigned . '.' . self::b64url($sig);

        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]),
            CURLOPT_TIMEOUT => 12,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);
        $decoded = is_string($resp) ? json_decode($resp, true) : null;
        return is_array($decoded) && !empty($decoded['access_token']) ? (string)$decoded['access_token'] : null;
    }

    private static function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
