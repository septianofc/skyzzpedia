<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Hardened Multi-Layer Security, Risk Policy, Anti-Replay & Upload Service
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

    public static function generateCryptoCode(int $length = 10): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
    }

    public static function hashToken(string $token): string
    {
        $secret = Database::config()['security']['token_secret'];
        return hash_hmac('sha256', $token, $secret);
    }

    public static function generateReferralCode(string $name): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z]/', '', $name) ?: 'SKZ');
        return substr($prefix, 0, 4) . strtoupper(bin2hex(random_bytes(3)));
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

    public static function enforceRateLimit(PDO $pdo, string $scope, int $maxPerMinute = 120): void
    {
        $bucket = $scope . ':' . self::clientIp() . ':' . date('YmdHi');
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO rate_limits (bucket_key, hit_count, window_start) VALUES (:k, 1, NOW())
                 ON DUPLICATE KEY UPDATE hit_count = hit_count + 1'
            );
            $stmt->execute([':k' => substr($bucket, 0, 120)]);
            $cntStmt = $pdo->prepare('SELECT hit_count FROM rate_limits WHERE bucket_key = :k LIMIT 1');
            $cntStmt->execute([':k' => substr($bucket, 0, 120)]);
            if ((int)$cntStmt->fetchColumn() > $maxPerMinute) {
                Response::error('Terlalu banyak permintaan. Coba lagi dalam 1 menit.', 'RATE_LIMITED', 429);
            }
        } catch (Throwable) {
        }
    }

    /**
     * Optional timestamp + nonce anti-replay guard for sensitive POST/DELETE calls.
     * Enforces replay protection whenever client supplies X-Request-Nonce & X-Request-Timestamp.
     */
    public static function verifyAntiReplay(PDO $pdo): void
    {
        $ts = trim((string)($_SERVER['HTTP_X_REQUEST_TIMESTAMP'] ?? ''));
        $nonce = trim((string)($_SERVER['HTTP_X_REQUEST_NONCE'] ?? ''));
        if ($ts === '' || $nonce === '') {
            return;
        }
        $tsInt = (int)$ts;
        if (abs(time() - $tsInt) > 300) {
            Response::error('Permintaan kedaluwarsa. Periksa jam perangkat Anda lalu coba lagi.', 'REPLAY_TIMESTAMP_EXPIRED', 400);
        }
        $bucket = 'nonce:' . substr(preg_replace('/[^A-Za-z0-9_-]/', '', $nonce), 0, 80);
        try {
            $check = $pdo->prepare('SELECT hit_count FROM rate_limits WHERE bucket_key = :k LIMIT 1');
            $check->execute([':k' => $bucket]);
            if ($check->fetchColumn()) {
                Response::error('Permintaan duplikat terdeteksi (anti-replay).', 'REPLAY_DETECTED', 409);
            }
            $pdo->prepare('INSERT INTO rate_limits (bucket_key, hit_count, window_start) VALUES (:k, 1, NOW())')
                ->execute([':k' => $bucket]);
        } catch (Throwable) {
        }
    }

    /**
     * Server-side Risk Assessment & Play Integrity Enforcement Engine.
     * Evaluates Developer Mode / ADB, Root, Hooking/Device Mods, Tamper/Signature, Emulator,
     * and Google Play Integrity against admin-configured policies:
     * allow | warn | limit_trx | extra_verify | block_login
     */
    public static function evaluateDeviceRisk(PDO $pdo, array $app, array $headers, ?int $userId, string $context = 'general'): array
    {
        $settings = $app['settings'] ?? [];
        $flagsRaw = strtolower((string)($headers['security_flags'] ?? ''));
        $flags = array_values(array_filter(array_map('trim', explode(',', $flagsRaw))));
        $apkSig = strtoupper(trim((string)($headers['app_signature'] ?? '')));
        $expectedSig = strtoupper(trim((string)($settings['apk_expected_sha256'] ?? '')));
        $projectNum = (int)($settings['play_integrity_project_number'] ?? 0);

        $triggers = [];
        if (in_array('root', $flags, true) || in_array('rooted', $flags, true)) {
            $triggers['root'] = (string)($settings['risk_policy_root'] ?? 'block_login');
        }
        if (in_array('dev_mode', $flags, true) || in_array('adb_enabled', $flags, true)) {
            $triggers['dev_mode'] = (string)($settings['risk_policy_dev_mode'] ?? 'block_login');
        }
        if (in_array('debugger', $flags, true)) {
            $triggers['debugger'] = (string)($settings['risk_policy_debugger'] ?? 'block_login');
        }
        if (in_array('hooking_mod', $flags, true) || in_array('tamper', $flags, true) || in_array('hook', $flags, true)) {
            $triggers['tamper'] = (string)($settings['risk_policy_tamper'] ?? 'block_login');
        }
        if (in_array('vpn', $flags, true) || in_array('proxy', $flags, true)) {
            $triggers['vpn_proxy'] = (string)($settings['risk_policy_vpn'] ?? 'block_login');
        }
        if (in_array('mitm_cert', $flags, true) || in_array('sniffer', $flags, true)) {
            $triggers['mitm_sniffer'] = (string)($settings['risk_policy_mitm_cert'] ?? 'block_login');
        }
        if (in_array('emulator', $flags, true)) {
            $triggers['emulator'] = (string)($settings['risk_policy_emulator'] ?? 'warn');
        }
        if ($expectedSig !== '' && $apkSig !== '' && !hash_equals($expectedSig, $apkSig)) {
            $triggers['signature_mismatch'] = (string)($settings['risk_policy_tamper'] ?? 'block_login');
        }

        if (class_exists('PlayIntegrityVerifier')) {
            $pi = PlayIntegrityVerifier::assess($headers, $settings, $flags);
            foreach ($pi['triggers'] as $k => $v) {
                $triggers[$k] = $v;
            }
        } elseif (in_array('play_integrity_fail', $flags, true) || in_array('integrity_fail', $flags, true)) {
            $triggers['play_integrity_fail'] = (string)($settings['risk_policy_play_integrity'] ?? 'warn');
        }

        if (empty($triggers)) {
            return [
                'action' => 'allow',
                'flags' => $flags,
                'triggers' => [],
                'warning' => null,
                'message' => '',
                'play_integrity_project_number' => $projectNum,
            ];
        }

        $severityOrder = ['allow' => 0, 'warn' => 1, 'extra_verify' => 2, 'limit_trx' => 3, 'block_login' => 4];
        $highest = 'allow';
        foreach ($triggers as $act) {
            if (($severityOrder[$act] ?? 0) > ($severityOrder[$highest] ?? 0)) {
                $highest = $act;
            }
        }

        self::logSecurityEvent($pdo, $userId, $headers['device_uuid'] ?? '', implode(',', array_keys($triggers)), $highest, [
            'context' => $context,
            'flags' => $flags,
            'installer' => $headers['installer_package'] ?? '',
            'has_play_integrity' => !empty($headers['integrity_token']),
            'app_version' => $headers['app_version'] ?? '',
        ]);

        if ($highest === 'block_login' && in_array($context, ['login', 'register', 'transaction', 'topup', 'daget'], true)) {
            Response::error(
                'Akses aplikasi ditolak oleh kebijakan keamanan Skyzz Pedia (' . implode(', ', array_keys($triggers)) . '). Nonaktifkan VPN, Proxy, Sertifikat MITM, Mode Pengembangan, Root, atau modifikasi HP.',
                'SECURITY_POLICY_BLOCKED',
                403,
                ['policy_action' => $highest, 'triggers' => array_keys($triggers)]
            );
        }
        if ($highest === 'limit_trx' && in_array($context, ['transaction', 'daget'], true)) {
            Response::error(
                'Transaksi dibatasi pada perangkat dengan indikator risiko tinggi (' . implode(', ', array_keys($triggers)) . ').',
                'SECURITY_TRX_LIMITED',
                403,
                ['policy_action' => $highest, 'triggers' => array_keys($triggers)]
            );
        }

        $msg = $highest === 'block_login'
            ? 'Akses aplikasi ditolak: terdeteksi pelanggaran keamanan (' . implode(', ', array_keys($triggers)) . '). Nonaktifkan VPN, Sertifikat Pengguna, Mode Pengembangan, Root, atau modifikasi sistem.'
            : ($highest !== 'allow'
                ? 'Peringatan keamanan perangkat terdeteksi (' . implode(', ', array_keys($triggers)) . ').'
                : '');

        return [
            'action' => $highest,
            'flags' => $flags,
            'triggers' => array_keys($triggers),
            'warning' => $msg ?: null,
            'message' => $msg,
            'play_integrity_project_number' => $projectNum,
        ];
    }

    public static function logSecurityEvent(PDO $pdo, ?int $userId, string $deviceUuid, string $eventType, string $actionTaken, array $meta = []): void
    {
        try {
            $pdo->prepare(
                'INSERT INTO security_events (user_id, device_uuid, event_type, action_taken, ip_address, meta_json)
                 VALUES (:uid, :dev, :et, :act, :ip, :meta)'
            )->execute([
                ':uid' => $userId,
                ':dev' => mb_substr($deviceUuid, 0, 100),
                ':et' => mb_substr($eventType, 0, 80),
                ':act' => mb_substr($actionTaken, 0, 40),
                ':ip' => self::clientIp(),
                ':meta' => json_encode($meta),
            ]);
        } catch (Throwable) {
        }
    }

    /** Prevent open redirect to foreign untrusted domains */
    public static function assertSafeInternalTarget(string $target, string $baseUrl): string
    {
        $t = trim($target);
        if ($t === '') {
            return '/';
        }
        if (str_starts_with($t, '/')) {
            return str_starts_with($t, '//') ? '/' : $t;
        }
        $baseHost = strtolower((string)(parse_url($baseUrl, PHP_URL_HOST) ?: 'app.septianfr.web.id'));
        $parsed = parse_url($t);
        if (!$parsed || empty($parsed['host']) || strtolower((string)($parsed['scheme'] ?? '')) !== 'https') {
            Response::error('Target URL tidak valid atau tidak menggunakan HTTPS', 'INVALID_TARGET_URL', 400);
        }
        if (strtolower((string)$parsed['host']) !== $baseHost) {
            Response::error('Open redirect ke domain asing dilarang oleh kebijakan keamanan', 'OPEN_REDIRECT_BLOCKED', 400);
        }
        return $t;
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
            Response::error('Host provider tidak termasuk allowlist resmi', 'DISALLOWED_PROVIDER_HOST', 400);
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
        $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($allowedMimes[$mime])) {
            Response::error('Format gambar wajib JPG, PNG, atau WEBP', 'INVALID_MIME_TYPE', 400);
        }

        $safeFolder = preg_replace('/[^a-z0-9_-]/i', '', $subFolder) ?: 'proofs';
        $baseDir = rtrim($cfg['upload_dir'], '/');
        $targetDir = $baseDir . '/' . $safeFolder;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
            Response::error('Direktori upload gagal dibuat', 'UPLOAD_DIR_ERROR', 500);
        }
        $realBase = realpath($baseDir);
        $realTarget = realpath($targetDir);
        if ($realBase === false || $realTarget === false || !str_starts_with($realTarget . DIRECTORY_SEPARATOR, $realBase . DIRECTORY_SEPARATOR)) {
            Response::error('Path upload tidak valid', 'INVALID_STORAGE_PATH', 400);
        }

        $filename = date('Ymd_His_') . bin2hex(random_bytes(8)) . '.' . $allowedMimes[$mime];
        $destPath = $realTarget . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            Response::error('Gagal menyimpan gambar upload', 'UPLOAD_MOVE_ERROR', 500);
        }
        return '/uploads/' . $safeFolder . '/' . $filename;
    }

    public static function logError(PDO $pdo, string $source, string $message, array $context = []): void
    {
        try {
            $pdo->prepare('INSERT INTO error_logs (source, level, message, context_json) VALUES (:s, "ERROR", :m, :c)')
                ->execute([':s' => $source, ':m' => mb_substr($message, 0, 2000), ':c' => json_encode($context)]);
        } catch (Throwable) {
        }
    }
}
