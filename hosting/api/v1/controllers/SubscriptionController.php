<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Membership Tiers & Paid Subscription Controller
 */
class SubscriptionController
{
    /** GET /api/v1/membership/plans */
    public static function plans(PDO $pdo): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        $rows = $pdo->query(
            'SELECT id, name, badge_color, min_points, discount_percent, cashback_percent, points_multiplier,
                    upgrade_price, billing_cycle, duration_days, benefits_json, voucher_code
             FROM memberships ORDER BY min_points ASC, id ASC'
        )->fetchAll();

        $plans = array_map(static function (array $r): array {
            $benefits = json_decode((string)($r['benefits_json'] ?? '[]'), true);
            if (!is_array($benefits)) {
                $benefits = [];
            }
            return [
                'id' => (int)$r['id'],
                'name' => (string)$r['name'],
                'badge_color' => (string)$r['badge_color'],
                'min_points' => (int)$r['min_points'],
                'discount_percent' => (float)$r['discount_percent'],
                'cashback_percent' => (float)$r['cashback_percent'],
                'points_multiplier' => (float)($r['points_multiplier'] ?? 1.0),
                'upgrade_price' => (int)($r['upgrade_price'] ?? 0),
                'billing_cycle' => (string)($r['billing_cycle'] ?? 'lifetime'),
                'duration_days' => (int)($r['duration_days'] ?? 0),
                'benefits' => $benefits,
                'has_voucher' => trim((string)($r['voucher_code'] ?? '')) !== '',
            ];
        }, $rows);

        Response::ok([
            'plans' => $plans,
            'current_membership_id' => $user ? (int)$user['membership_id'] : null,
            'current_membership_name' => $user ? (string)($user['membership_name'] ?? 'Regular') : null,
            'membership_expires_at' => $user ? ($user['membership_expires_at'] ?? null) : null,
        ]);
    }

    /** POST /api/v1/membership/subscribe */
    public static function subscribe(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'membership_subscribe', 15);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        AuthMiddleware::assertDeviceNotBlocked($pdo, (string)(AuthMiddleware::getAppHeaders()['device_uuid'] ?? ''));

        $b = Response::jsonBody();
        $membershipId = (int)($b['membership_id'] ?? 0);
        $voucherCode = trim((string)($b['voucher_code'] ?? ''));
        if ($membershipId <= 0) {
            Response::error('Pilih paket membership terlebih dahulu.', 'INVALID_MEMBERSHIP', 422);
        }

        // Prevent duplicate pending payments
        PaymentController::assertNoPendingPayment($pdo, (int)$user['id']);

        $res = MembershipService::subscribeWithMotazrPay($pdo, $app, $user, $membershipId, $voucherCode);
        if (empty($res['ok'])) {
            $errCode = (string)($res['code'] ?? 'SUBSCRIBE_FAILED');
            $http = $errCode === 'MEMBERSHIP_NOT_FOUND' ? 404 : ($errCode === 'GATEWAY_DISABLED' ? 503 : 422);
            Response::error((string)($res['message'] ?? 'Gagal memproses langganan membership.'), $errCode, $http);
        }

        Response::ok($res, 'Tagihan upgrade membership berhasil dibuat. Selesaikan pembayaran untuk aktivasi otomatis.', 201);
    }

    /** GET /api/v1/membership/subscriptions */
    public static function mySubscriptions(PDO $pdo): never
    {
        $user = AuthMiddleware::requireUser($pdo);
        $stmt = $pdo->prepare(
            'SELECT ms.*, m.name AS membership_name, m.badge_color, pi.payment_url, pi.status AS invoice_status
             FROM membership_subscriptions ms
             INNER JOIN memberships m ON m.id = ms.membership_id
             LEFT JOIN payment_invoices pi ON (pi.uuid = ms.invoice_uuid OR pi.client_ref = ms.client_ref)
             WHERE ms.user_id = :uid
             ORDER BY ms.id DESC LIMIT 30'
        );
        $stmt->execute([':uid' => (int)$user['id']]);
        Response::ok([
            'subscriptions' => $stmt->fetchAll(),
            'current_membership_id' => (int)$user['membership_id'],
            'current_membership_name' => (string)($user['membership_name'] ?? 'Regular'),
            'membership_expires_at' => $user['membership_expires_at'] ?? null,
        ]);
    }
}
