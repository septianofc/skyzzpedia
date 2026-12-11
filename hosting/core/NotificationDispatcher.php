<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Unified Multi-Provider Notification Dispatcher + Event Toggle Router
 * Routes events through FCM HTTP v1 Queue, OneSignal, or Built-In Device-ID Inbox.
 */
class NotificationDispatcher
{
    public static function formatQrisMessage(string $merchant, int $amount, string $status): string
    {
        $cleanMerchant = trim($merchant) !== '' ? trim($merchant) : 'Merchant QRIS';
        $formatted = 'Rp ' . number_format(max(0, $amount), 0, ',', '.');
        return "Pembayaran QRIS ke {$cleanMerchant} sebesar {$formatted} telah {$status}";
    }

    public static function isEventEnabled(PDO $pdo, string $eventKey): bool
    {
        $clean = preg_replace('/[^a-z0-9_]/', '', strtolower($eventKey));
        if ($clean === '' || $clean === 'admin') {
            return AuthMiddleware::getSettingRaw($pdo, 'notif_event_admin') !== '0';
        }
        $val = AuthMiddleware::getSettingRaw($pdo, 'notif_event_' . $clean);
        return $val !== '0';
    }

    public static function dispatch(PDO $pdo, string $eventKey, array $data): array
    {
        if (!self::isEventEnabled($pdo, $eventKey)) {
            return ['skipped' => true, 'reason' => 'event_disabled', 'event' => $eventKey];
        }

        $title = trim((string)($data['title'] ?? 'Skyzz Pedia'));
        $body = trim((string)($data['body'] ?? ''));
        $targetType = (string)($data['target_type'] ?? 'user');
        $targetId = !empty($data['target_id']) ? (int)$data['target_id'] : null;
        $targetDev = trim((string)($data['target_device_uuid'] ?? ''));
        $targetPageId = (string)($data['target_page_id'] ?? 'beranda');
        $channelId = (string)($data['channel_id'] ?? 'transactions');
        $importance = (string)($data['importance'] ?? 'high');
        $sound = (string)($data['sound'] ?? 'default');
        $imageUrl = (string)($data['image_url'] ?? '');
        $actionPayload = is_array($data['action_payload'] ?? null)
            ? json_encode($data['action_payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : (string)($data['action_payload'] ?? '');
        $createdBy = !empty($data['created_by_admin']) ? (int)$data['created_by_admin'] : null;

        $stmt = $pdo->prepare(
            "INSERT INTO notifications
                (title, body, image_url, target_type, target_id, target_device_uuid, target_page_id,
                 channel_id, importance, sound, action_payload, fcm_status, created_by_admin)
             VALUES (:t, :b, :img, :tt, :tid, :dev, :page, :ch, :imp, :snd, :ap, 'queued', :adm)"
        );
        $stmt->execute([
            ':t' => mb_substr($title, 0, 180),
            ':b' => $body,
            ':img' => $imageUrl !== '' ? $imageUrl : null,
            ':tt' => in_array($targetType, ['all', 'membership', 'user', 'device'], true) ? $targetType : 'user',
            ':tid' => $targetId,
            ':dev' => $targetDev !== '' ? $targetDev : null,
            ':page' => $targetPageId,
            ':ch' => $channelId,
            ':imp' => in_array($importance, ['high', 'default', 'low'], true) ? $importance : 'high',
            ':snd' => $sound,
            ':ap' => $actionPayload !== '' ? $actionPayload : null,
            ':adm' => $createdBy,
        ]);

        $notifId = (int)$pdo->lastInsertId();
        $rowStmt = $pdo->prepare('SELECT * FROM notifications WHERE id = :id LIMIT 1');
        $rowStmt->execute([':id' => $notifId]);
        $notifRow = $rowStmt->fetch() ?: ['id' => $notifId, 'title' => $title, 'body' => $body, 'target_type' => $targetType, 'target_id' => $targetId, 'target_device_uuid' => $targetDev, 'target_page_id' => $targetPageId, 'channel_id' => $channelId, 'importance' => $importance, 'sound' => $sound, 'image_url' => $imageUrl];

        $provider = strtolower(AuthMiddleware::getSettingRaw($pdo, 'notification_provider') ?: 'fcm');
        if ($provider === 'onesignal' && AuthMiddleware::getSettingRaw($pdo, 'onesignal_enabled') === '1') {
            $osResult = OneSignalService::sendNotification($pdo, $notifRow);
            $osResult['notification_id'] = $notifId;
            return $osResult;
        }

        $queueOnly = !empty($data['queue_only']);
        $fcmResult = FcmService::sendNotification($pdo, $notifRow, $queueOnly);
        $fcmResult['notification_id'] = $notifId;
        return $fcmResult;
    }
}
