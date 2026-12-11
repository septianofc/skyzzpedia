<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — FCM HTTP v1 Queue + OAuth2 Token Cache + Built-In Device-ID Inbox
 */
class FcmService
{
    public static function sendNotification(PDO $pdo, array $notifRow, bool $queueOnly = false): array
    {
        $devices = self::resolveTargetDevices($pdo, $notifRow);
        $fcmTargets = array_values(array_filter($devices, static fn(array $d): bool => trim((string)($d['fcm_token'] ?? '')) !== ''));
        $deviceOnlyTargets = array_values(array_filter($devices, static fn(array $d): bool => trim((string)($d['fcm_token'] ?? '')) === ''));

        $logStmt = $pdo->prepare(
            'INSERT INTO notification_logs (notification_id, device_uuid, http_code, response_body) VALUES (:nid, :dev, :code, :body)'
        );

        $deviceInboxDelivered = 0;
        foreach ($deviceOnlyTargets as $dev) {
            try {
                $logStmt->execute([
                    ':nid' => $notifRow['id'],
                    ':dev' => $dev['device_uuid'],
                    ':code' => 200,
                    ':body' => 'BUILT_IN_DEVICE_ID_DELIVERY',
                ]);
                $deviceInboxDelivered++;
            } catch (Throwable) {
            }
        }

        $settings = self::loadFirebaseSettings($pdo);
        $fbEnabled = ($settings['firebase_enabled'] ?? '0') === '1';

        if (!$fbEnabled || empty($fcmTargets)) {
            if (!$fbEnabled) {
                foreach ($fcmTargets as $dev) {
                    try {
                        $logStmt->execute([
                            ':nid' => $notifRow['id'],
                            ':dev' => $dev['device_uuid'],
                            ':code' => 200,
                            ':body' => 'BUILT_IN_DEVICE_ID_DELIVERY',
                        ]);
                        $deviceInboxDelivered++;
                    } catch (Throwable) {
                    }
                }
            }
            $status = $deviceInboxDelivered > 0 ? 'device_delivered' : 'device_inbox_ready';
            $pdo->prepare('UPDATE notifications SET fcm_status = :st WHERE id = :id')
                ->execute([':st' => $status, ':id' => $notifRow['id']]);
            return [
                'sent' => $deviceInboxDelivered,
                'fcm_sent' => 0,
                'device_delivered' => $deviceInboxDelivered,
                'failed' => 0,
                'queued' => 0,
                'mode' => 'device_id_builtin',
            ];
        }

        $sa = self::loadServiceAccount($settings);
        if ($sa === null) {
            $pdo->prepare('UPDATE notifications SET fcm_status = "device_delivered" WHERE id = :id')->execute([':id' => $notifRow['id']]);
            return [
                'sent' => $deviceInboxDelivered,
                'fcm_sent' => 0,
                'device_delivered' => $deviceInboxDelivered,
                'failed' => 0,
                'queued' => 0,
                'mode' => 'device_id_builtin',
            ];
        }

        $queuedCount = self::enqueueFcmTargets($pdo, $notifRow, $fcmTargets);
        if ($queueOnly) {
            $pdo->prepare('UPDATE notifications SET fcm_status = "queued" WHERE id = :id')->execute([':id' => $notifRow['id']]);
            return [
                'sent' => $deviceInboxDelivered,
                'fcm_sent' => 0,
                'device_delivered' => $deviceInboxDelivered,
                'failed' => 0,
                'queued' => $queuedCount,
                'mode' => 'fcm_queued',
            ];
        }

        $processed = self::processQueue($pdo, max(10, $queuedCount), (int)$notifRow['id']);
        return [
            'sent' => (int)$processed['accepted'] + $deviceInboxDelivered,
            'fcm_sent' => (int)$processed['accepted'],
            'device_delivered' => $deviceInboxDelivered,
            'failed' => (int)$processed['failed'],
            'invalid_tokens' => (int)$processed['invalid_token'],
            'queued' => $queuedCount,
            'mode' => ((int)$processed['accepted'] > 0) ? 'fcm_v1_plus_device' : 'device_id_builtin',
        ];
    }

    public static function enqueueFcmTargets(PDO $pdo, array $notifRow, array $fcmTargets): int
    {
        $ins = $pdo->prepare(
            "INSERT INTO notification_queue
                (notification_id, provider, target_user_id, target_device_uuid, fcm_token, payload_json, status)
             VALUES (:nid, 'fcm', :uid, :dev, :tok, :pl, 'QUEUED')"
        );
        $count = 0;
        $payload = json_encode([
            'title' => (string)$notifRow['title'],
            'body' => (string)$notifRow['body'],
            'image_url' => (string)($notifRow['image_url'] ?? ''),
            'importance' => (string)($notifRow['importance'] ?? 'high'),
            'channel_id' => (string)($notifRow['channel_id'] ?? 'transactions'),
            'sound' => (string)($notifRow['sound'] ?? 'default'),
            'target_page_id' => (string)($notifRow['target_page_id'] ?? 'beranda'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        foreach ($fcmTargets as $dev) {
            try {
                $ins->execute([
                    ':nid' => (int)$notifRow['id'],
                    ':uid' => !empty($dev['user_id']) ? (int)$dev['user_id'] : null,
                    ':dev' => (string)($dev['device_uuid'] ?? ''),
                    ':tok' => (string)($dev['fcm_token'] ?? ''),
                    ':pl' => $payload,
                ]);
                $count++;
            } catch (Throwable) {
            }
        }
        return $count;
    }

    public static function processQueue(PDO $pdo, int $limit = 30, ?int $onlyNotifId = null): array
    {
        $settings = self::loadFirebaseSettings($pdo);
        $sa = self::loadServiceAccount($settings);
        $projectId = trim((string)($settings['fcm_project_id'] ?? ($sa['project_id'] ?? '')));

        if (($settings['firebase_enabled'] ?? '0') !== '1' || $sa === null || $projectId === '') {
            return ['processed' => 0, 'accepted' => 0, 'failed' => 0, 'invalid_token' => 0, 'error' => 'FCM belum aktif atau Service Account invalid.'];
        }

        $accessToken = self::fetchOAuthToken($sa);
        if ($accessToken === null) {
            Security::logError($pdo, 'fcm_oauth', 'Gagal mendapatkan OAuth2 access token Firebase');
            return ['processed' => 0, 'accepted' => 0, 'failed' => 0, 'invalid_token' => 0, 'error' => 'OAuth2 Firebase token gagal diambil.'];
        }

        $sql = "SELECT * FROM notification_queue WHERE status = 'QUEUED' AND provider = 'fcm'";
        $params = [];
        if ($onlyNotifId !== null) {
            $sql .= ' AND notification_id = :nid';
            $params[':nid'] = $onlyNotifId;
        }
        $sql .= ' ORDER BY id ASC LIMIT ' . max(1, min(200, $limit));
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        if (empty($rows)) {
            return ['processed' => 0, 'accepted' => 0, 'failed' => 0, 'invalid_token' => 0];
        }

        $accepted = 0;
        $failed = 0;
        $invalid = 0;
        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $logStmt = $pdo->prepare('INSERT INTO notification_logs (notification_id, device_uuid, http_code, response_body) VALUES (:nid, :dev, :code, :body)');
        $claimStmt = $pdo->prepare("UPDATE notification_queue SET status = 'PROCESSING', attempts = attempts + 1 WHERE id = :id AND status = 'QUEUED'");
        $doneStmt = $pdo->prepare('UPDATE notification_queue SET status = :st, http_code = :hc, error_message = :err, processed_at = NOW() WHERE id = :id');
        $touchedNotifs = [];

        foreach ($rows as $row) {
            $claimStmt->execute([':id' => $row['id']]);
            if ($claimStmt->rowCount() === 0) {
                continue;
            }
            $touchedNotifs[(int)$row['notification_id']] = true;
            $meta = json_decode((string)$row['payload_json'], true);
            if (!is_array($meta)) {
                $meta = [];
            }
            $token = trim((string)($row['fcm_token'] ?? ''));
            if ($token === '') {
                $doneStmt->execute([':st' => 'INVALID_TOKEN', ':hc' => 400, ':err' => 'Token kosong', ':id' => $row['id']]);
                $invalid++;
                continue;
            }

            $payload = [
                'message' => [
                    'token' => $token,
                    'notification' => array_filter([
                        'title' => (string)($meta['title'] ?? 'Skyzz Pedia'),
                        'body' => (string)($meta['body'] ?? ''),
                        'image' => !empty($meta['image_url']) ? (string)$meta['image_url'] : null,
                    ], static fn($v) => $v !== null && $v !== ''),
                    'android' => [
                        'priority' => ($meta['importance'] ?? 'high') === 'low' ? 'NORMAL' : 'HIGH',
                        'notification' => [
                            'channel_id' => (string)($meta['channel_id'] ?? 'transactions'),
                            'sound' => (string)($meta['sound'] ?? 'default'),
                        ],
                    ],
                    'data' => [
                        'notification_id' => (string)$row['notification_id'],
                        'target_page_id' => (string)($meta['target_page_id'] ?? 'beranda'),
                        'channel_id' => (string)($meta['channel_id'] ?? 'transactions'),
                    ],
                ],
            ];

            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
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
            $curlErr = curl_error($ch);
            curl_close($ch);

            $bodyStr = is_string($body) ? $body : ($curlErr ?: 'EMPTY_RESPONSE');
            try {
                $logStmt->execute([
                    ':nid' => (int)$row['notification_id'],
                    ':dev' => (string)($row['target_device_uuid'] ?? ''),
                    ':code' => $code,
                    ':body' => mb_substr($bodyStr, 0, 500),
                ]);
            } catch (Throwable) {
            }

            if ($code >= 200 && $code < 300) {
                $doneStmt->execute([':st' => 'ACCEPTED', ':hc' => $code, ':err' => null, ':id' => $row['id']]);
                $accepted++;
                continue;
            }

            $isUnregistered = str_contains($bodyStr, 'UNREGISTERED') || ($code === 404);
            if ($isUnregistered) {
                $doneStmt->execute([':st' => 'INVALID_TOKEN', ':hc' => $code, ':err' => mb_substr($bodyStr, 0, 480), ':id' => $row['id']]);
                try {
                    $pdo->prepare("UPDATE firebase_devices SET fcm_token = '' WHERE fcm_token = :tok")
                        ->execute([':tok' => $token]);
                } catch (Throwable) {
                }
                $invalid++;
            } else {
                $attemptsNow = (int)$row['attempts'] + 1;
                $nextStatus = $attemptsNow < 3 ? 'QUEUED' : 'FAILED';
                $doneStmt->execute([':st' => $nextStatus, ':hc' => $code, ':err' => mb_substr($bodyStr, 0, 480), ':id' => $row['id']]);
                $failed++;
            }
        }

        foreach (array_keys($touchedNotifs) as $nid) {
            try {
                $accCount = (int)$pdo->query("SELECT COUNT(*) FROM notification_queue WHERE notification_id = {$nid} AND status = 'ACCEPTED'")->fetchColumn();
                $qCount = (int)$pdo->query("SELECT COUNT(*) FROM notification_queue WHERE notification_id = {$nid} AND status IN ('QUEUED','PROCESSING')")->fetchColumn();
                $newSt = $qCount > 0 ? 'queued' : ($accCount > 0 ? 'sent' : 'device_fallback');
                $pdo->prepare('UPDATE notifications SET fcm_status = :st WHERE id = :id')->execute([':st' => $newSt, ':id' => $nid]);
            } catch (Throwable) {
            }
        }

        return [
            'processed' => count($rows),
            'accepted' => $accepted,
            'failed' => $failed,
            'invalid_token' => $invalid,
        ];
    }

    public static function loadFirebaseSettings(PDO $pdo): array
    {
        $settings = [];
        foreach ($pdo->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_group = 'firebase'")->fetchAll() as $r) {
            $settings[(string)$r['setting_key']] = Security::unsealSettingValue((string)$r['setting_value']);
        }
        return $settings;
    }

    public static function loadServiceAccount(array $settings): ?array
    {
        $path = trim((string)($settings['fcm_service_account_path'] ?? ''));
        $raw = '';
        if ($path !== '' && is_file($path) && is_readable($path)) {
            $fileContent = @file_get_contents($path);
            if (is_string($fileContent) && trim($fileContent) !== '') {
                $raw = $fileContent;
            }
        }
        if ($raw === '') {
            $raw = trim((string)($settings['fcm_service_account_json'] ?? ''));
        }
        if ($raw === '') {
            return null;
        }
        $sa = json_decode($raw, true);
        if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
            return null;
        }
        return $sa;
    }

    private static function resolveTargetDevices(PDO $pdo, array $notifRow): array
    {
        $type = $notifRow['target_type'] ?? 'all';
        $targetId = $notifRow['target_id'] ?? null;
        $targetDev = trim((string)($notifRow['target_device_uuid'] ?? ''));
        $isPromo = ($notifRow['channel_id'] ?? '') === 'promos';

        if ($type === 'device' && $targetDev !== '') {
            $stmt = $pdo->prepare('SELECT user_id, device_uuid, fcm_token FROM firebase_devices WHERE device_uuid = :dev LIMIT 1');
            $stmt->execute([':dev' => $targetDev]);
            $rows = $stmt->fetchAll();
            return !empty($rows) ? $rows : [['user_id' => $targetId, 'device_uuid' => $targetDev, 'fcm_token' => '']];
        }
        if ($type === 'user' && $targetId) {
            $stmt = $pdo->prepare('SELECT user_id, device_uuid, fcm_token FROM firebase_devices WHERE user_id = :uid');
            $stmt->execute([':uid' => (int)$targetId]);
            return $stmt->fetchAll();
        }
        if ($type === 'membership' && $targetId) {
            $stmt = $pdo->prepare(
                'SELECT fd.user_id, fd.device_uuid, fd.fcm_token
                 FROM firebase_devices fd
                 INNER JOIN users u ON u.id = fd.user_id
                 WHERE u.membership_id = :mid'
            );
            $stmt->execute([':mid' => (int)$targetId]);
            return $stmt->fetchAll();
        }
        $col = $isPromo ? 'notif_promo_enabled' : 'notif_trx_enabled';
        return $pdo->query("SELECT user_id, device_uuid, fcm_token FROM firebase_devices WHERE {$col} = 1 LIMIT 500")->fetchAll();
    }

    private static function fetchOAuthToken(array $sa): ?string
    {
        $cacheKey = sha1((string)$sa['client_email'] . '|' . (string)($sa['project_id'] ?? ''));
        $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . '/skyzz_fcm_oauth_' . $cacheKey . '.json';
        $now = time();

        if (is_file($cacheFile) && is_readable($cacheFile)) {
            $cached = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($cached) && !empty($cached['access_token']) && (int)($cached['expires_at'] ?? 0) > ($now + 120)) {
                return (string)$cached['access_token'];
            }
        }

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
        if (is_array($decoded) && !empty($decoded['access_token'])) {
            $ttl = max(300, (int)($decoded['expires_in'] ?? 3500));
            @file_put_contents($cacheFile, json_encode([
                'access_token' => (string)$decoded['access_token'],
                'expires_at' => $now + $ttl,
            ]));
            return (string)$decoded['access_token'];
        }
        return null;
    }

    private static function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
