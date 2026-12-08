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
        $cfIp = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return $cfIp;
        }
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
     * Timestamp + single-use nonce anti-replay guard.
     * Enforces mandatory replay headers on sensitive POST/DELETE calls when strict_anti_replay = '1'.
     */
    public static function verifyAntiReplay(PDO $pdo, bool $requireOnSensitive = false): void
    {
        $ts = class_exists('AuthMiddleware')
            ? AuthMiddleware::getHeader('X-Request-Timestamp')
            : trim((string)($_SERVER['HTTP_X_REQUEST_TIMESTAMP'] ?? ''));
        $nonce = class_exists('AuthMiddleware')
            ? AuthMiddleware::getHeader('X-Request-Nonce')
            : trim((string)($_SERVER['HTTP_X_REQUEST_NONCE'] ?? ''));

        $strictReplay = true;
        if (class_exists('AuthMiddleware')) {
            $strictSetting = AuthMiddleware::getSettingRaw($pdo, 'strict_anti_replay');
            if ($strictSetting === '0') {
                $strictReplay = false;
            }
        }

        if ($ts === '' || $nonce === '') {
            if ($requireOnSensitive && $strictReplay) {
                Response::error('Header anti-replay (timestamp dan nonce) wajib disertakan pada permintaan sensitif.', 'REPLAY_HEADERS_MISSING', 400);
            }
            return;
        }
        $tsInt = (int)$ts;
        if (abs(time() - $tsInt) > 300) {
            Response::error('Permintaan kedaluwarsa. Periksa jam perangkat Anda lalu coba lagi.', 'REPLAY_TIMESTAMP_EXPIRED', 400);
        }
        $cleanNonce = substr(preg_replace('/[^A-Za-z0-9_-]/', '', $nonce), 0, 80);
        if (strlen($cleanNonce) < 8) {
            Response::error('Nonce anti-replay tidak valid.', 'INVALID_REPLAY_NONCE', 400);
        }
        $bucket = 'nonce:' . $cleanNonce;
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
     * Server-side Multi-Signal Risk Assessment & Policy Enforcement Engine.
     * Combines Identity, APK Certificate Cross-Check, Clone Detection, Hooking/Debugger,
     * Environment Signals, and Challenge-Bound Play Integrity Verdicts.
     */
    public static function evaluateDeviceRisk(
        PDO $pdo,
        array $app,
        array $headers,
        ?int $userId,
        string $context = 'general',
        ?int $sessionId = null
    ): array {
        $settings = $app['settings'] ?? [];
        $flagsRaw = strtolower((string)($headers['security_flags'] ?? ''));
        $flags = array_values(array_filter(array_map('trim', explode(',', $flagsRaw))));

        $normHex = static fn(string $v): string => strtoupper(preg_replace('/[^A-Fa-f0-9]/', '', $v));
        $apkSig = $normHex((string)($headers['app_signature'] ?? ''));
        $zipSig = $normHex((string)($headers['zip_signature_sha256'] ?? ''));
        $expectedRaw = (string)($settings['apk_expected_sha256'] ?? '');
        $expectedList = class_exists('PlayIntegrityVerifier')
            ? PlayIntegrityVerifier::parseHexDigestList($expectedRaw)
            : array_values(array_filter(array_map($normHex, preg_split('/[\s,;]+/', trim($expectedRaw)) ?: []), static fn(string $h): bool => strlen($h) === 64));

        $officialPkg = trim((string)($app['package_name'] ?? 'com.skyzzpediapay.app.id')) ?: 'com.skyzzpediapay.app.id';
        $claimedPkg = trim((string)($headers['package_name'] ?? ''));
        $projectNum = (int)($settings['play_integrity_project_number'] ?? 0);

        $signals = [];

        // 1. Official Package Identity Validation
        if (($claimedPkg !== '' && $claimedPkg !== $officialPkg) || in_array('identity_mismatch', $flags, true)) {
            $signals['identity_mismatch'] = true;
        }

        // 2. Dual APK Certificate Validation & Anti-Spoof Cross-Check (PackageManager vs ZIP direct read)
        $certStatus = 'unchecked';
        if ($apkSig !== '' && $zipSig !== '' && !hash_equals($apkSig, $zipSig)) {
            $signals['signature_spoofed'] = true;
            $certStatus = 'spoofed';
        } elseif (in_array('signature_spoofed', $flags, true)) {
            $signals['signature_spoofed'] = true;
            $certStatus = 'spoofed';
        }

        if (!empty($expectedList)) {
            if ($apkSig === '' && $zipSig === '') {
                $signals['signature_missing'] = true;
                $certStatus = 'missing';
            } else {
                $pmMatch = $apkSig !== '' && in_array($apkSig, $expectedList, true);
                $zipMatch = $zipSig === '' || in_array($zipSig, $expectedList, true);
                if (!$pmMatch || !$zipMatch) {
                    $signals['signature_mismatch'] = true;
                    $certStatus = 'mismatch';
                } elseif ($certStatus !== 'spoofed') {
                    $certStatus = 'matched';
                }
            }
        } elseif ($certStatus === 'unchecked' && $apkSig !== '' && $zipSig !== '' && hash_equals($apkSig, $zipSig)) {
            $certStatus = 'self_consistent';
        }

        // 3. Anti-Clone / Virtual Space / Sandbox Container Detection
        $apkSourcePath = strtolower(trim((string)($headers['apk_source_path'] ?? '')));
        if (
            in_array('cloned_app', $flags, true)
            || ($apkSourcePath !== '' && preg_match('/(\/virtual\/|\/blackbox\/|\/dualspace\/|\/multiapp\/|\/999\/|com\.lbe\.parallel|io\.va\.exposed|top\.niunaijun\.blackbox|com\.ludashi\.dualspace|com\.excelliance\.dualaid|com\.parallel\.space|info\.cloneapp)/i', $apkSourcePath))
        ) {
            $signals['apk_cloned'] = true;
        }

        // 4. Hooking, Debugger & Environment Threat Signals
        if (in_array('hooking_mod', $flags, true) || in_array('hook', $flags, true) || in_array('tamper', $flags, true)) {
            $signals['hooking_mod'] = true;
        }
        if (in_array('debugger', $flags, true) || (int)($headers['tracer_pid'] ?? 0) > 0) {
            $signals['debugger'] = true;
        }
        if (in_array('root', $flags, true) || in_array('rooted', $flags, true)) {
            $signals['root'] = true;
        }
        if (in_array('dev_mode', $flags, true) || in_array('adb_enabled', $flags, true)) {
            $signals['dev_mode'] = true;
        }
        if (in_array('vpn', $flags, true) || in_array('proxy', $flags, true)) {
            $signals['vpn_proxy'] = true;
        }
        if (in_array('mitm_cert', $flags, true) || in_array('sniffer', $flags, true)) {
            $signals['mitm_sniffer'] = true;
        }
        if (in_array('emulator', $flags, true)) {
            $signals['emulator'] = true;
        }

        // 5. Play Integrity Attestation & Supporting Installer Intelligence
        $integrityVerdict = 'not_configured';
        if (class_exists('PlayIntegrityVerifier')) {
            $pi = PlayIntegrityVerifier::assess($pdo, $app, $headers, $settings, $flags, $context);
            $integrityVerdict = (string)($pi['verdict'] ?? 'not_configured');
            foreach (($pi['signals'] ?? []) as $sigKey => $active) {
                if ($active) {
                    $signals[$sigKey] = true;
                }
            }
        } elseif (in_array('play_integrity_fail', $flags, true) || in_array('integrity_fail', $flags, true)) {
            $signals['play_integrity_unavailable'] = true;
            $integrityVerdict = 'unavailable';
        }

        // 6. Deterministic Multi-Signal Risk Scoring Engine
        if (class_exists('RiskScoringEngine')) {
            $assessment = RiskScoringEngine::assess($signals, $settings, $context);
        } else {
            $hasCritical = !empty($signals['identity_mismatch']) || !empty($signals['signature_mismatch']) || !empty($signals['signature_spoofed']) || !empty($signals['apk_cloned']);
            $decision = $hasCritical ? 'block' : (!empty($signals) ? 'warn' : 'allow');
            $assessment = [
                'risk_score' => $hasCritical ? 100 : (!empty($signals) ? 40 : 0),
                'risk_level' => $hasCritical ? 'critical' : 'low',
                'decision' => $decision,
                'action' => $decision === 'block' ? 'block_login' : $decision,
                'triggers' => array_fill_keys(array_keys(array_filter($signals)), $decision === 'block' ? 'block_login' : $decision),
                'score_breakdown' => [],
                'message' => '',
            ];
        }

        $decision = (string)$assessment['decision'];
        $legacyAction = (string)$assessment['action'];
        $triggerKeys = array_keys($assessment['triggers'] ?? []);
        $endpoint = trim((string)($_GET['route'] ?? ($_SERVER['REQUEST_URI'] ?? '')));

        if (!empty($triggerKeys) || $decision !== 'allow') {
            self::logSecurityEvent($pdo, $userId, (string)($headers['device_uuid'] ?? ''), implode(',', $triggerKeys) ?: 'policy_' . $decision, $legacyAction, [
                'context' => $context,
                'endpoint' => mb_substr($endpoint, 0, 120),
                'package_claimed' => $claimedPkg,
                'cert_status' => $certStatus,
                'integrity_verdict' => $integrityVerdict,
                'risk_score' => (int)$assessment['risk_score'],
                'session_id' => $sessionId,
                'decision' => $decision,
                'flags' => $flags,
                'installer' => $headers['installer_package'] ?? '',
                'has_play_integrity' => !empty($headers['integrity_token']),
                'score_breakdown' => $assessment['score_breakdown'] ?? [],
                'app_version' => $headers['app_version'] ?? '',
            ]);
        }

        // Hard backend enforcement on all endpoints except bootstrap config screen (which passes rejection payload to native UI)
        if ($decision === 'block' && !in_array($context, ['config', 'general'], true)) {
            Response::error(
                $assessment['message'] ?: ('Akses ditolak kebijakan keamanan (' . implode(', ', $triggerKeys) . ').'),
                'SECURITY_POLICY_BLOCKED',
                403,
                [
                    'policy_action' => $legacyAction,
                    'decision' => $decision,
                    'risk_score' => (int)$assessment['risk_score'],
                    'risk_level' => $assessment['risk_level'],
                    'triggers' => $triggerKeys,
                ]
            );
        }
        if ($decision === 'limit_sensitive' && in_array($context, ['transaction', 'topup', 'daget', 'points'], true)) {
            Response::error(
                'Transaksi dibatasi pada perangkat dengan skor risiko tinggi (' . (int)$assessment['risk_score'] . '/100: ' . implode(', ', $triggerKeys) . ').',
                'SECURITY_TRX_LIMITED',
                403,
                [
                    'policy_action' => $legacyAction,
                    'decision' => $decision,
                    'risk_score' => (int)$assessment['risk_score'],
                    'risk_level' => $assessment['risk_level'],
                    'triggers' => $triggerKeys,
                ]
            );
        }

        $msg = (string)($assessment['message'] ?? '');
        return [
            'action' => $legacyAction,
            'decision' => $decision,
            'risk_score' => (int)$assessment['risk_score'],
            'risk_level' => $assessment['risk_level'],
            'flags' => $flags,
            'triggers' => $triggerKeys,
            'score_breakdown' => $assessment['score_breakdown'] ?? [],
            'cert_status' => $certStatus,
            'integrity_verdict' => $integrityVerdict,
            'warning' => $msg !== '' ? $msg : null,
            'message' => $msg,
            'play_integrity_project_number' => $projectNum,
        ];
    }

    public static function logSecurityEvent(PDO $pdo, ?int $userId, string $deviceUuid, string $eventType, string $actionTaken, array $meta = []): void
    {
        // Strip any accidental credential fields before persisting telemetry
        unset($meta['integrity_token'], $meta['access_token'], $meta['refresh_token'], $meta['pin'], $meta['password'], $meta['private_key']);
        $metaJson = json_encode($meta);
        try {
            $pdo->prepare(
                'INSERT INTO security_events
                    (user_id, device_uuid, event_type, action_taken, ip_address, endpoint, package_claimed, cert_status, integrity_verdict, risk_score, session_id, decision, meta_json)
                 VALUES (:uid, :dev, :et, :act, :ip, :ep, :pkg, :cs, :iv, :rs, :sid, :dec, :meta)'
            )->execute([
                ':uid' => $userId,
                ':dev' => mb_substr($deviceUuid, 0, 100),
                ':et' => mb_substr($eventType, 0, 80),
                ':act' => mb_substr($actionTaken, 0, 40),
                ':ip' => self::clientIp(),
                ':ep' => mb_substr((string)($meta['endpoint'] ?? ''), 0, 120),
                ':pkg' => mb_substr((string)($meta['package_claimed'] ?? ''), 0, 100),
                ':cs' => mb_substr((string)($meta['cert_status'] ?? 'unchecked'), 0, 32),
                ':iv' => mb_substr((string)($meta['integrity_verdict'] ?? 'not_configured'), 0, 32),
                ':rs' => (int)($meta['risk_score'] ?? 0),
                ':sid' => isset($meta['session_id']) ? (int)$meta['session_id'] : null,
                ':dec' => mb_substr((string)($meta['decision'] ?? 'allow'), 0, 24),
                ':meta' => $metaJson,
            ]);
        } catch (Throwable) {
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
                    ':meta' => $metaJson,
                ]);
            } catch (Throwable) {
            }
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
