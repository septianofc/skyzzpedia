<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Device Fingerprint & App Security Header Validator
 */
class DeviceValidator
{
    public static function sanitizeDeviceUuid(string $uuid): string
    {
        return preg_replace('/[^A-Za-z0-9_.:-]/', '', trim($uuid)) ?? '';
    }

    public static function isValidDeviceUuid(string $uuid): bool
    {
        $clean = self::sanitizeDeviceUuid($uuid);
        $len = strlen($clean);
        return $len >= 8 && $len <= 96;
    }

    public static function sanitizePackageName(string $pkg): string
    {
        return preg_replace('/[^a-zA-Z0-9._]/', '', trim($pkg)) ?? '';
    }

    public static function isValidSha256Signature(string $sig): bool
    {
        $hex = strtolower(str_replace(':', '', trim($sig)));
        return preg_match('/^[a-f0-9]{64}$/', $hex) === 1;
    }

    public static function extractAppHeaderMeta(array $server): array
    {
        return [
            'device_uuid' => self::sanitizeDeviceUuid((string)($server['HTTP_X_DEVICE_UUID'] ?? '')),
            'package' => self::sanitizePackageName((string)($server['HTTP_X_APP_PACKAGE'] ?? '')),
            'version' => trim((string)($server['HTTP_X_APP_VERSION'] ?? '')),
            'version_code' => (int)($server['HTTP_X_APP_VERSION_CODE'] ?? 0),
        ];
    }
}
