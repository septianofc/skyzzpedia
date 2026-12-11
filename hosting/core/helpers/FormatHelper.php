<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Formatting & Privacy Masking Helpers
 */
class FormatHelper
{
    public static function idr(int|float $amount): string
    {
        return 'Rp ' . number_format((float)$amount, 0, ',', '.');
    }

    public static function maskPhone(string $phone): string
    {
        $clean = preg_replace('/[^0-9]/', '', $phone) ?? '';
        $len = strlen($clean);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }
        return substr($clean, 0, 4) . str_repeat('*', $len - 7) . substr($clean, -3);
    }

    public static function maskEmail(string $email): string
    {
        $parts = explode('@', trim($email), 2);
        if (count($parts) !== 2) {
            return '***';
        }
        [$local, $domain] = $parts;
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));
        return $visible . '***@' . $domain;
    }

    public static function formatDateTimeId(?string $isoOrSql): string
    {
        if ($isoOrSql === null || trim($isoOrSql) === '') {
            return '-';
        }
        $ts = strtotime($isoOrSql);
        if ($ts === false) {
            return $isoOrSql;
        }
        return date('d M Y, H:i', $ts) . ' WIB';
    }
}
