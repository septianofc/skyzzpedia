<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Security Utilities
 * Argon2id/Bcrypt hashing, SHA-256 token hashing, safe URL validation,
 * and hardened file upload verification (MIME + extension + path confinement).
 */
class Security
{
    public static function hashPassword(string $plain): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_hash($plain, $algo);
    }

    public static function verifyPassword(string $plain, ?string $hash): bool
    {
        if ($hash === null || $hash === '') {
            return false;
        }
        return password_verify($plain, $hash);
    }

    public static function generateToken(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    public static function hashToken(string $token): string
    {
        $secret = Database::config()['security']['token_secret'];
        return hash_hmac('sha256', $token, $secret);
    }

    public static function generateReferralCode(string $name): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z]/', '', $name) ?: 'SKZ');
        $prefix = substr($prefix, 0, 4);
        return $prefix . strtoupper(bin2hex(random_bytes(3)));
    }

    public static function generateRefId(string $prefix = 'SKZ'): string
    {
        return $prefix . date('ymdHis') . strtoupper(bin2hex(random_bytes(3)));
    }

    public static function clientIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    public static function isSafeUrl(?string $url): bool
    {
        if ($url === null || $url === '') {
            return true;
        }
        if (str_starts_with($url, '/')) {
            return !str_starts_with($url, '//');
        }
        $parsed = parse_url($url);
        if (!$parsed || empty($parsed['scheme'])) {
            return false;
        }
        $scheme = strtolower($parsed['scheme']);
        return in_array($scheme, ['https', 'http', 'skyzzpedia'], true);
    }

    public static function assertExternalProviderUrl(string $url, array $allowedHosts): string
    {
        $parsed = parse_url($url);
        if (!$parsed || empty($parsed['scheme']) || empty($parsed['host'])) {
            Response::error('URL provider tidak valid', 'INVALID_PROVIDER_URL', 400);
        }
        $scheme = strtolower($parsed['scheme']);
        $host = strtolower($parsed['host']);
        if ($scheme !== 'https' || !in_array($host, $allowedHosts, true)) {
            Response::error('Host provider tidak termasuk dalam allowlist resmi', 'DISALLOWED_PROVIDER_HOST', 400);
        }
        return $url;
    }

    public static function saveUploadedImage(array $file, string $subFolder = 'proofs'): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::error('Gagal mengunggah berkas gambar', 'UPLOAD_FAILED', 400);
        }
        $cfg = Database::config()['security'];
        $maxBytes = (int)($cfg['upload_max_bytes'] ?? 3145728);
        if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
            Response::error('Ukuran gambar maksimal 3 MB', 'FILE_TOO_LARGE', 400);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];
        if (!isset($allowedMimes[$mime])) {
            Response::error('Format gambar harus JPG, PNG, atau WEBP', 'INVALID_MIME_TYPE', 400);
        }

        $safeFolder = preg_replace('/[^a-z0-9_-]/i', '', $subFolder) ?: 'proofs';
        $baseDir = rtrim($cfg['upload_dir'], '/');
        $targetDir = $baseDir . '/' . $safeFolder;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
            Response::error('Direktori unggahan tidak dapat dibuat', 'UPLOAD_DIR_ERROR', 500);
        }

        $realBase = realpath($baseDir);
        $realTarget = realpath($targetDir);
        if ($realBase === false || $realTarget === false || !str_starts_with($realTarget . DIRECTORY_SEPARATOR, $realBase . DIRECTORY_SEPARATOR)) {
            Response::error('Path penyimpanan tidak valid', 'INVALID_STORAGE_PATH', 400);
        }

        $filename = date('Ymd_His_') . bin2hex(random_bytes(8)) . '.' . $allowedMimes[$mime];
        $destPath = $realTarget . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            Response::error('Gagal menyimpan berkas unggahan', 'UPLOAD_MOVE_ERROR', 500);
        }

        return '/uploads/' . $safeFolder . '/' . $filename;
    }

    public static function maskSecret(string $val): string
    {
        $len = strlen($val);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }
        return substr($val, 0, 2) . str_repeat('*', max(4, $len - 4)) . substr($val, -2);
    }
}
