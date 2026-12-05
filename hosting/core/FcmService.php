<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Firebase Cloud Messaging HTTP v1 Sender (Pure PHP, Shared Hosting Compatible)
 * Uses Service Account JSON + OpenSSL RS256 JWT OAuth2 token exchange.
 */
class FcmService
{
    public static function sendNotification(PDO $pdo, array $notif): array
    {
        $fcmCfg = Database::config()['fcm'] ?? [];
        $projectId = trim((string)($fcmCfg['project_id'] ?? ''));
        $saPath = trim((string)($fcmCfg['service_account_path'] ?? ''));

        // Gather target device tokens
        $tokens = self::resolveTokens($pdo, (string)$notif['target_type'], $notif['target_id'] ? (int)$notif['target_id'] : null);
        if (empty($tokens)) {
            return ['sent' => 0, 'status' => 'stored_in_app_only', 'message' => 'Notifikasi tersimpan di inbox aplikasi (belum ada token FCM perangkat).'];
        }

        if ($projectId === '' || $saPath === '' || !is_readable($saPath)) {
            return ['sent' => 0, 'status' => 'fcm_not_configured', 'message' => 'Notifikasi tersimpan di inbox aplikasi. Atur FCM Service Account di config.php untuk push live.'];
        }

        $accessToken = self::fetchOAuthAccessToken($saPath);
        if (!$accessToken) {
            return ['sent' => 0, 'status' => 'oauth_failed', 'message' => 'Gagal mendapatkan token OAuth2 FCM.'];
        }

        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $sent = 0;

        foreach ($tokens as $token) {
            $payload = [
                'message' => [
                    'token' => $token,
                    'notification' => array_filter([
                        'title' => (string)$notif['title'],
                        'body' => (string)$notif['body'],
                        'image' => !empty($notif['image_url']) ? (string)$notif['image_url'] : null,
                    ]),
                    'android' => [
                        'priority' => ($notif['importance'] ?? 'high') === 'high' ? 'HIGH' : 'NORMAL',
                        'notification' => [
                            'channel_id' => (string)($notif['channel_id'] ?? 'general'),
                            'sound' => (string)($notif['sound'] ?? 'default'),
                        ],
                    ],
                    'data' => [
                        'deeplink' => (string)($notif['deeplink'] ?? 'skyzzpedia://home'),
                        'actions' => (string)($notif['actions_json'] ?? '[]'),
                        'notification_id' => (string)($notif['id'] ?? ''),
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
            ]);
            curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($httpCode === 200) {
                $sent++;
            }
        }

        return ['sent' => $sent, 'status' => $sent > 0 ? 'sent' : 'failed', 'message' => "Push FCM terkirim ke {$sent} perangkat."];
    }

    private static function resolveTokens(PDO $pdo, string $targetType, ?int $targetId): array
    {
        if ($targetType === 'member' && $targetId !== null) {
            $stmt = $pdo->prepare('SELECT fcm_token FROM member_devices WHERE member_id = :mid AND fcm_token IS NOT NULL AND fcm_token <> ""');
            $stmt->execute([':mid' => $targetId]);
            return array_column($stmt->fetchAll(), 'fcm_token');
        }
        if ($targetType === 'membership' && $targetId !== null) {
            $stmt = $pdo->prepare(
                'SELECT d.fcm_token FROM member_devices d
                 INNER JOIN members m ON m.id = d.member_id
                 WHERE m.membership_level_id = :lvl AND d.fcm_token IS NOT NULL AND d.fcm_token <> ""'
            );
            $stmt->execute([':lvl' => $targetId]);
            return array_column($stmt->fetchAll(), 'fcm_token');
        }
        $stmt = $pdo->query('SELECT DISTINCT fcm_token FROM member_devices WHERE fcm_token IS NOT NULL AND fcm_token <> "" LIMIT 500');
        return array_column($stmt->fetchAll(), 'fcm_token');
    }

    private static function fetchOAuthAccessToken(string $saPath): ?string
    {
        $sa = json_decode((string)file_get_contents($saPath), true);
        if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
            return null;
        }
        $now = time();
        $b64 = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $header = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $b64(json_encode([
            'iss' => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));
        $unsigned = $header . '.' . $claims;
        $signature = '';
        if (!openssl_sign($unsigned, $signature, $sa['private_key'], OPENSSL_ALGO_SHA256)) {
            return null;
        }
        $jwt = $unsigned . '.' . $b64($signature);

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
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);
        $data = json_decode((string)$resp, true);
        return is_array($data) && !empty($data['access_token']) ? (string)$data['access_token'] : null;
    }
}
