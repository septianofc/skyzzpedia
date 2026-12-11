<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — PPOB & Digital Transaction Validator
 */
class TransactionValidator
{
    public static function sanitizeTargetNumber(string $target): string
    {
        return preg_replace('/[^A-Za-z0-9@._-]/', '', trim($target)) ?? '';
    }

    public static function validateCustomerTarget(string $target, int $minLen = 4, int $maxLen = 64): array
    {
        $clean = self::sanitizeTargetNumber($target);
        $len = strlen($clean);
        if ($len < $minLen) {
            return ['ok' => false, 'message' => 'Nomor tujuan/ID pelanggan tidak boleh kosong atau terlalu pendek.'];
        }
        if ($len > $maxLen) {
            return ['ok' => false, 'message' => 'Nomor tujuan melebihi batas panjang yang diizinkan.'];
        }
        return ['ok' => true, 'clean' => $clean];
    }

    public static function sanitizeProductSku(string $sku): string
    {
        return preg_replace('/[^A-Za-z0-9_-]/', '', trim($sku)) ?? '';
    }

    public static function sanitizeVoucherCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim($code)) ?? '');
    }

    public static function validateQuantity(int $qty, int $min = 1, int $max = 100): bool
    {
        return $qty >= $min && $qty <= $max;
    }
}
