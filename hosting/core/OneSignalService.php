<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — OneSignal REST v1 Push Notification Client
 * Uses external_id alias (user_id) and segment targeting ('All').
 */
class OneSignalService
{
    public static function sendNotification(PDO $pdo, array $notifRow): array
    {
        $enabled = AuthMiddleware::getSettingRaw($pdo, 'onesignal_enabled') === '1';
        $appId = AuthMiddleware::getSettingRaw($pdo, 'onesignal_app_id');
        $restKey = AuthMiddleware::getSettingRaw($pdo, 'onesignal_rest_api_key');

        if (!$enabled || $appId === '' || $restKey === '') {
            return ['sent' => 0, 'failed' => 0, 'mode' => 'onesignal_not_configured'];
        }
        if (!function_exists('curl_init')) {
            return ['sent' => 0, 'failed' => 1, 'mode' => 'onesignal_no_curl'];
        }

        $bodyPayload = [
            'app_id' => $appId,
            'target_channel' => 'push',
            'headings' => ['en' => (string)($notifRow['title'] ?? 'Skyzz Pedia'), 'id' => (string)($notifRow['title'] ?? 'Skyzz Pedia')],
            'contents' => ['en' => (string)($notifRow['body'] ?? ''), 'id' => (string)($notifRow['body'] ?? '')],
            'data' => [
                'notification_id' => (string)($notifRow['id'] ?? '0'),
                'target_page_id' => (string)($notifRow['target_page_id'] ?? 'beranda'),
                'channel_id' => (string)($notifRow['channel_id'] ?? 'transactions'),
            ],
        ];
        if (!empty($notifRow['image_url'])) {
            $bodyPayload['big_picture'] = (string)$notifRow['image_url'];
        }

        $targetType = (string)($notifRow['target_type'] ?? 'all');
        $targetId = $notifRow['target_id'] ?? null;

        if ($targetType === 'user' && $targetId) {
            $bodyPayload['include_aliases'] = ['external_id' => [(string)(int)$targetId]];
        } elseif ($targetType === 'membership' && $targetId) {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE membership_id = :mid AND status = 'active' LIMIT 2000");
            $stmt->execute([':mid' => (int)$targetId]);
            $ids = array_map(static fn($v): string => (string)$v, $stmt->fetchAll(PDO::FETCH_COLUMN));
            if (empty($ids)) {
                return ['sent' => 0, 'failed' => 0, 'mode' => 'onesignal_empty_target'];
            }
            $bodyPayload['include_aliases'] = ['external_id' => $ids];
        } elseif ($targetType === 'device' && !empty($notifRow['target_device_uuid'])) {
            $stmt = $pdo->prepare('SELECT user_id FROM firebase_devices WHERE device_uuid = :dev AND user_id IS NOT NULL LIMIT 1');
            $stmt->execute([':dev' => (string)$notifRow['target_device_uuid']]);
            $uid = $stmt->fetchColumn();
            if ($uid) {
                $bodyPayload['include_aliases'] = ['external_id' => [(string)$uid]];
            } else {
                return ['sent' => 0, 'failed' => 0, 'mode' => 'onesignal_guest_device'];
            }
        } else {
            $bodyPayload['included_segments'] = ['All'];
        }

        $ch = curl_init('https://api.onesignal.com/notifications');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($bodyPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => [
                'Authorization: Key ' . $restKey,
                'Content-Type: application/json; charset=utf-8',
                'Accept: application/json',
            ],
            CURLOPT_TIMEOUT => 12,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        $respStr = is_string($resp) ? $resp : ($err ?: 'ONESIGNAL_EMPTY');
        try {
            $pdo->prepare('INSERT INTO notification_logs (notification_id, device_uuid, http_code, response_body) VALUES (:nid, :dev, :code, :body)')
                ->execute([
                    ':nid' => (int)($notifRow['id'] ?? 0),
                    ':dev' => 'onesignal:' . $targetType . ($targetId ? ('#' . $targetId) : ''),
                    ':code' => $code,
                    ':body' => mb_substr($respStr, 0, 500),
                ]);
        } catch (Throwable) {
        }

        $ok = $code >= 200 && $code < 300;
        if (!empty($notifRow['id'])) {
            try {
                $pdo->prepare('UPDATE notifications SET fcm_status = :st WHERE id = :id')
                    ->execute([':st' => $ok ? 'onesignal_sent' : 'device_delivered', ':id' => (int)$notifRow['id']]);
            } catch (Throwable) {
            }
        }

        return [
            'sent' => $ok ? 1 : 0,
            'failed' => $ok ? 0 : 1,
            'http_code' => $code,
            'mode' => 'onesignal',
            'response' => json_decode($respStr, true),
        ];
    }
}
