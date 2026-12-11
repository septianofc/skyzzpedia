<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Authentication & Identity Input Validator
 */
class AuthValidator
{
    public static function validateEmail(string $email): bool
    {
        $clean = trim($email);
        return $clean !== '' && mb_strlen($clean) <= 190 && filter_var($clean, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }
        return $digits;
    }

    public static function validatePhone(string $phone): bool
    {
        $digits = self::normalizePhone($phone);
        $len = strlen($digits);
        return $len >= 9 && $len <= 16;
    }

    public static function validatePassword(string $password, int $minLength = 6): array
    {
        $len = mb_strlen($password);
        if ($len < $minLength) {
            return ['ok' => false, 'message' => "Kata sandi minimal {$minLength} karakter."];
        }
        if ($len > 128) {
            return ['ok' => false, 'message' => 'Kata sandi maksimal 128 karakter.'];
        }
        return ['ok' => true, 'message' => ''];
    }

    public static function validatePin(string $pin): bool
    {
        return preg_match('/^\d{6}$/', trim($pin)) === 1;
    }

    public static function validateFullName(string $name): bool
    {
        $clean = trim($name);
        $len = mb_strlen($clean);
        return $len >= 2 && $len <= 100;
    }

    public static function sanitizeReferralCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim($code)) ?? '');
    }
}
