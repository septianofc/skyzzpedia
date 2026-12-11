<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Bootstrap Feature Normalization & Cache Key Helper
 */
class BootstrapHelper
{
    public static function boolSetting(array $settings, string $key, bool $default = false): bool
    {
        if (!array_key_exists($key, $settings)) {
            return $default;
        }
        $val = trim((string)$settings[$key]);
        return $val === '1' || strcasecmp($val, 'true') === 0;
    }

    public static function stringSetting(array $settings, string $key, string $default = ''): string
    {
        $val = trim((string)($settings[$key] ?? ''));
        return $val !== '' ? $val : $default;
    }

    public static function buildEtag(string $cacheId, ?int $userId, int $unreadCount): string
    {
        $seed = $cacheId . ':' . ($userId ?? 0) . ':' . $unreadCount;
        return '"' . substr(hash('sha256', $seed), 0, 16) . '"';
    }
}
