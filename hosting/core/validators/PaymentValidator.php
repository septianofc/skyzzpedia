<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Payment & Topup Request Validator
 */
class PaymentValidator
{
    public static function validateTopupAmount(int $amount, int $min = 1000, int $max = 50000000): array
    {
        if ($amount < $min) {
            return ['ok' => false, 'message' => 'Nominal minimal Rp ' . number_format($min, 0, ',', '.')];
        }
        if ($amount > $max) {
            return ['ok' => false, 'message' => 'Nominal maksimal Rp ' . number_format($max, 0, ',', '.')];
        }
        return ['ok' => true, 'message' => ''];
    }

    public static function sanitizeGatewayCode(string $gateway): string
    {
        $clean = strtolower(preg_replace('/[^a-z0-9_-]/', '', trim($gateway)) ?? '');
        return $clean !== '' ? $clean : 'motazr';
    }

    public static function sanitizeChannelCode(string $channel): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim($channel)) ?? '');
    }

    public static function validateIdempotencyKey(string $key): bool
    {
        $clean = trim($key);
        return $clean !== '' && preg_match('/^[A-Za-z0-9_.:-]{8,96}$/', $clean) === 1;
    }

    public static function sanitizeMethodCode(string $code): string
    {
        return strtolower(preg_replace('/[^a-z0-9_-]/', '', trim($code)) ?? '');
    }
}
