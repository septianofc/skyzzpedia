<?php
declare(strict_types=1);

require_once __DIR__ . '/MotazrService.php';
require_once __DIR__ . '/MotazrPayService.php';
require_once __DIR__ . '/NotificationDispatcher.php';

/**
 * Skyzz Pedia — Membership Subscription & Auto-Expiration Engine
 */
class MembershipService
{
    public static function calculateExpiry(?string $cycle, int $durationDays, ?string $baseTimestamp = null): ?string
    {
        $cleanCycle = strtolower(trim((string)($cycle ?? 'lifetime')));
        if ($cleanCycle === 'lifetime' || ($durationDays <= 0 && $cleanCycle === '')) {
            return null;
        }
        $days = $durationDays > 0 ? $durationDays : match ($cleanCycle) {
            'daily' => 1,
            'weekly' => 7,
            'monthly' => 30,
            'yearly' => 365,
            default => 0,
        };
        if ($days <= 0) {
            return null;
        }
        $start = ($baseTimestamp && strtotime($baseTimestamp) > time()) ? strtotime($baseTimestamp) : time();
        return date('Y-m-d H:i:s', $start + ($days * 86400));
    }

    public static function subscribeWithMotazrPay(PDO $pdo, array $app, array $user, int $membershipId, string $voucherCode = ''): array
    {
        MotazrPayService::ensureSchema($pdo);

        $stmt = $pdo->prepare('SELECT * FROM memberships WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $membershipId]);
        $tier = $stmt->fetch();
        if (!$tier) {
            return ['ok' => false, 'code' => 'MEMBERSHIP_NOT_FOUND', 'message' => 'Paket membership tidak ditemukan.'];
        }

        $price = (int)($tier['upgrade_price'] ?? 0);
        if ($price <= 0) {
            return ['ok' => false, 'code' => 'FREE_MEMBERSHIP', 'message' => 'Tier ini merupakan paket dasar gratis.'];
        }

        $appliedVoucher = false;
        if ($voucherCode !== '' && !empty($tier['voucher_code']) && strcasecmp(trim($voucherCode), trim((string)$tier['voucher_code'])) === 0) {
            $price = max(1000, (int)floor($price * 0.9));
            $appliedVoucher = true;
        }

        $payCfg = MotazrPayService::getConfig($pdo);
        $directCfg = MotazrService::getConfig($pdo);

        $gateway = '';
        if ($payCfg['motazr_pay_enabled'] && $payCfg['api_key'] !== '') {
            $gateway = 'motazr_pay';
        } elseif ($directCfg['enabled'] && $directCfg['api_key'] !== '') {
            $gateway = 'motazr';
        }

        if ($gateway === '') {
            return ['ok' => false, 'code' => 'GATEWAY_DISABLED', 'message' => 'Pembayaran otomatis membership belum diaktifkan oleh Admin.'];
        }

        $refId = Security::generateRefId('SUB');
        $desc = 'Upgrade Membership ' . (string)$tier['name'] . ' #' . $refId;

        if ($gateway === 'motazr_pay') {
            $expiryMin = max(5, (int)$payCfg['expiry_minutes']);
            $gw = MotazrPayService::createBill($payCfg, [
                'client_ref' => $refId,
                'amount' => $price,
                'description' => $desc,
                'expires_in' => $expiryMin * 60,
                'return_url' => $payCfg['return_url'] . '?client_ref=' . rawurlencode($refId),
                'callback_url' => $payCfg['callback_url'],
                'customer_ref' => 'USR-' . $user['id'],
                'customer_email' => (string)$user['email'],
                'customer_phone' => trim((string)($user['phone'] ?? '')) ?: '08000000000',
            ], $refId);
        } else {
            $expiryMin = max(5, (int)$directCfg['expiry_minutes']);
            $gw = MotazrService::createPayment($directCfg, [
                'client_ref' => $refId,
                'amount' => $price,
                'customer_ref' => 'USR-' . $user['id'],
                'customer_email' => (string)$user['email'],
                'customer_phone' => trim((string)($user['phone'] ?? '')) ?: '08000000000',
            ], $refId);
        }

        if (empty($gw['ok'])) {
            return ['ok' => false, 'code' => 'GATEWAY_ERROR', 'message' => (string)($gw['message'] ?? 'Gagal membuat tagihan upgrade membership.')];
        }

        $p = $gw['payment'] ?? [];
        $uuid = trim((string)($p['uuid'] ?? '')) ?: $refId;
        $fee = max(0, (int)($p['gateway_fee'] ?? 0));
        $uniqueCode = max(0, (int)($p['unique_code'] ?? 0));
        $totalPay = (int)($p['total'] ?? 0);
        if ($totalPay <= 0) {
            $totalPay = $price + $fee + $uniqueCode;
        }
        $payUrl = $gateway === 'motazr_pay'
            ? MotazrPayService::resolvePaymentUrl((string)($p['url'] ?? ''), $uuid)
            : trim((string)($p['url'] ?? ''));

        $expiresRaw = trim((string)($p['expired_at'] ?? ''));
        $expiresAtSql = $expiresRaw !== '' && strtotime($expiresRaw) !== false
            ? date('Y-m-d H:i:s', strtotime($expiresRaw))
            : date('Y-m-d H:i:s', time() + ($expiryMin * 60));

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO payment_invoices
                    (uuid, client_ref, topup_id, user_id, gateway, payment_method, payment_channel,
                     amount, unique_code, total, gateway_fee, duplicate_flag, payment_url, description,
                     status, expires_at, raw_response)
                 VALUES
                    (:uuid, :cref, NULL, :uid, :gw, :pm, :pc,
                     :amt, :uc, :tot, :fee, :dup, :url, :dsc,
                     "pending", :exp, :raw)'
            )->execute([
                ':uuid' => mb_substr($uuid, 0, 100),
                ':cref' => $refId,
                ':uid' => (int)$user['id'],
                ':gw' => $gateway,
                ':pm' => !empty($p['payment_method']) ? (string)$p['payment_method'] : null,
                ':pc' => !empty($p['payment_channel']) ? (string)$p['payment_channel'] : null,
                ':amt' => $price,
                ':uc' => $uniqueCode,
                ':tot' => $totalPay,
                ':fee' => $fee,
                ':dup' => !empty($p['duplicate']) ? 1 : 0,
                ':url' => $payUrl,
                ':dsc' => mb_substr($desc, 0, 250),
                ':exp' => $expiresAtSql,
                ':raw' => mb_substr((string)($gw['raw'] ?? json_encode($gw)), 0, 12000),
            ]);

            $pdo->prepare(
                'INSERT INTO membership_subscriptions (user_id, membership_id, invoice_uuid, client_ref, amount, billing_cycle, status)
                 VALUES (:uid, :mid, :uuid, :cref, :amt, :cyc, "pending")'
            )->execute([
                ':uid' => (int)$user['id'],
                ':mid' => (int)$tier['id'],
                ':uuid' => mb_substr($uuid, 0, 100),
                ':cref' => $refId,
                ':amt' => $price,
                ':cyc' => (string)($tier['billing_cycle'] ?? 'monthly'),
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'ok' => true,
            'invoice_uuid' => $uuid,
            'client_ref' => $refId,
            'gateway' => $gateway,
            'membership_id' => (int)$tier['id'],
            'membership_name' => (string)$tier['name'],
            'billing_cycle' => (string)($tier['billing_cycle'] ?? 'lifetime'),
            'duration_days' => (int)($tier['duration_days'] ?? 0),
            'voucher_applied' => $appliedVoucher,
            'amount' => $price,
            'fee' => $fee,
            'unique_code' => $uniqueCode,
            'total_amount' => $totalPay,
            'payment_url' => $payUrl,
            'expires_at' => $expiresAtSql,
        ];
    }

    public static function activateFromInvoiceIfLinked(PDO $pdo, array $invoice): bool
    {
        $uuid = trim((string)($invoice['uuid'] ?? $invoice['invoice_uuid'] ?? ''));
        $cref = trim((string)($invoice['client_ref'] ?? ''));
        if ($uuid === '' && $cref === '') {
            return false;
        }
        $stmt = $pdo->prepare('SELECT * FROM membership_subscriptions WHERE (invoice_uuid = :uuid OR client_ref = :cref) LIMIT 1');
        $stmt->execute([':uuid' => $uuid, ':cref' => $cref]);
        $sub = $stmt->fetch();
        if (!$sub || $sub['status'] === 'active') {
            return false;
        }

        $tierStmt = $pdo->prepare('SELECT * FROM memberships WHERE id = :id LIMIT 1');
        $tierStmt->execute([':id' => (int)$sub['membership_id']]);
        $tier = $tierStmt->fetch();
        if (!$tier) {
            return false;
        }

        $userStmt = $pdo->prepare('SELECT id, full_name, email, membership_id, membership_expires_at FROM users WHERE id = :id LIMIT 1');
        $userStmt->execute([':id' => (int)$sub['user_id']]);
        $user = $userStmt->fetch();
        if (!$user) {
            return false;
        }

        $baseTime = ((int)$user['membership_id'] === (int)$tier['id']) ? ($user['membership_expires_at'] ?? null) : null;
        $expiresAt = self::calculateExpiry((string)($tier['billing_cycle'] ?? 'lifetime'), (int)($tier['duration_days'] ?? 0), $baseTime);

        $pdo->prepare("UPDATE membership_subscriptions SET status = 'active', starts_at = NOW(), expires_at = :exp WHERE id = :id")
            ->execute([':exp' => $expiresAt, ':id' => (int)$sub['id']]);
        $pdo->prepare('UPDATE users SET membership_id = :mid, membership_expires_at = :exp WHERE id = :uid')
            ->execute([':mid' => (int)$tier['id'], ':exp' => $expiresAt, ':uid' => (int)$user['id']]);

        NotificationDispatcher::dispatch($pdo, 'membership', [
            'title' => 'Membership ' . $tier['name'] . ' Aktif!',
            'body' => 'Selamat! Paket membership ' . $tier['name'] . ' Anda sudah aktif' . ($expiresAt ? (' hingga ' . date('d M Y', strtotime($expiresAt))) : ' selamanya') . '.',
            'target_type' => 'user',
            'target_id' => (int)$user['id'],
            'target_page_id' => 'profil',
            'channel_id' => 'promos',
        ]);

        return true;
    }

    public static function expireOverdueSubscriptions(PDO $pdo): int
    {
        $baseTier = $pdo->query('SELECT id, name FROM memberships ORDER BY min_points ASC, id ASC LIMIT 1')->fetch();
        $baseId = $baseTier ? (int)$baseTier['id'] : 1;

        $expiredUsers = $pdo->query(
            "SELECT id, full_name, membership_id FROM users
             WHERE membership_expires_at IS NOT NULL
               AND membership_expires_at <= NOW()
               AND membership_id <> {$baseId}
             LIMIT 200"
        )->fetchAll();

        $count = 0;
        foreach ($expiredUsers as $u) {
            $pdo->prepare('UPDATE users SET membership_id = :bid, membership_expires_at = NULL WHERE id = :uid')
                ->execute([':bid' => $baseId, ':uid' => (int)$u['id']]);
            $pdo->prepare("UPDATE membership_subscriptions SET status = 'expired' WHERE user_id = :uid AND status = 'active' AND expires_at <= NOW()")
                ->execute([':uid' => (int)$u['id']]);
            NotificationDispatcher::dispatch($pdo, 'membership', [
                'title' => 'Masa Membership Berakhir',
                'body' => 'Paket membership Anda telah berakhir dan akun dikembalikan ke tier ' . ($baseTier['name'] ?? 'Regular') . '.',
                'target_type' => 'user',
                'target_id' => (int)$u['id'],
                'target_page_id' => 'profil',
                'channel_id' => 'system',
            ]);
            $count++;
        }
        return $count;
    }
}
