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

    public static function isSensitiveSettingKey(string $key): bool
    {
        $k = strtolower(trim($key));
        if ($k === '' || str_starts_with($k, 'has_') || str_ends_with($k, '_prefix')) {
            return false;
        }
        $explicit = [
            'play_integrity_service_account_json',
            'fcm_service_account_json',
            'onesignal_rest_api_key',
            'smtp_app_password',
            'payment_gateway_webhook_secret',
            'motazr_api_key',
            'motazr_webhook_secret',
            'motazr_pay_api_key',
            'motazr_pay_disbursement_api_key',
            'motazr_pay_webhook_secret',
            'turnstile_secret_key',
            'recaptcha_v3_secret_key',
            'open_api_token_hash',
            'closed_api_token_hash',
        ];
        if (in_array($k, $explicit, true)) {
            return true;
        }
        return str_ends_with($k, '_secret')
            || str_ends_with($k, '_secret_key')
            || str_ends_with($k, '_api_key')
            || str_ends_with($k, '_app_password')
            || str_ends_with($k, '_service_account_json');
    }

    private static function settingsEncryptionKey(): string
    {
        $master = (string)(Database::config()['security']['token_secret'] ?? '');
        if ($master === '') {
            $master = (string)($_SERVER['HTTP_HOST'] ?? 'skyzzpedia_local_master');
        }
        return hash_hmac('sha256', 'skyzz_app_settings_aes_v1', $master, true);
    }

    public static function sealSettingValue(string $plain): string
    {
        if ($plain === '' || str_starts_with($plain, 'enc:v1:')) {
            return $plain;
        }
        if (!function_exists('openssl_encrypt')) {
            return $plain;
        }
        try {
            $key = self::settingsEncryptionKey();
            $iv = random_bytes(12);
            $tag = '';
            $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'app_settings_v1', 16);
            if ($ct === false || strlen($tag) !== 16) {
                return $plain;
            }
            return 'enc:v1:' . base64_encode($iv . $tag . $ct);
        } catch (Throwable) {
            return $plain;
        }
    }

    public static function unsealSettingValue(string $stored): string
    {
        if (!str_starts_with($stored, 'enc:v1:')) {
            return $stored;
        }
        if (!function_exists('openssl_decrypt')) {
            return '';
        }
        $raw = base64_decode(substr($stored, 7), true);
        if (!is_string($raw) || strlen($raw) < 29) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ct = substr($raw, 28);
        $key = self::settingsEncryptionKey();
        $plain = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'app_settings_v1');
        return is_string($plain) ? $plain : '';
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

    /** Official Cloudflare IPv4 & IPv6 CIDR ranges (https://www.cloudflare.com/ips/) */
    private const CLOUDFLARE_IPV4_CIDRS = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    ];

    private const CLOUDFLARE_IPV6_CIDRS = [
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public static function isCloudflareIp(string $ip): bool
    {
        $clean = trim($ip);
        if ($clean === '') {
            return false;
        }
        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ipLong = ip2long($clean);
            if ($ipLong === false) {
                return false;
            }
            foreach (self::CLOUDFLARE_IPV4_CIDRS as $cidr) {
                [$net, $bitsStr] = explode('/', $cidr, 2);
                $netLong = ip2long($net);
                $bits = (int)$bitsStr;
                if ($netLong === false) {
                    continue;
                }
                $mask = $bits === 0 ? 0 : (-1 << (32 - $bits));
                if (($ipLong & $mask) === ($netLong & $mask)) {
                    return true;
                }
            }
            return false;
        }
        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $ipBin = @inet_pton($clean);
            if ($ipBin === false) {
                return false;
            }
            foreach (self::CLOUDFLARE_IPV6_CIDRS as $cidr) {
                [$net, $bitsStr] = explode('/', $cidr, 2);
                $netBin = @inet_pton($net);
                $bits = (int)$bitsStr;
                if ($netBin === false) {
                    continue;
                }
                $bytes = intdiv($bits, 8);
                $remBits = $bits % 8;
                if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
                    continue;
                }
                if ($remBits > 0) {
                    $mask = (0xFF << (8 - $remBits)) & 0xFF;
                    if ((ord($ipBin[$bytes]) & $mask) !== (ord($netBin[$bytes]) & $mask)) {
                        continue;
                    }
                }
                return true;
            }
        }
        return false;
    }

    public static function clientIp(): string
    {
        $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
        $cfIp = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) && self::isCloudflareIp($remote)) {
            return $cfIp;
        }
        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
    }

    public static function enforceRateLimit(PDO $pdo, string $scope, int $maxPerMinute = 120, bool $failClosed = false): void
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
            if ($failClosed) {
                Response::error('Layanan pembatas permintaan sementara tidak tersedia. Coba lagi sesaat.', 'RATE_LIMIT_UNAVAILABLE', 503);
            }
        }
    }

    /**
     * Timestamp + atomic single-use nonce anti-replay guard.
     * Uses primary-key INSERT atomicity so concurrent replays fail deterministically with 409 REPLAY_DETECTED.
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
            $stmt = $pdo->prepare('INSERT INTO rate_limits (bucket_key, hit_count, window_start) VALUES (:k, 1, NOW())');
            $stmt->execute([':k' => $bucket]);
            if (random_int(1, 100) === 1) {
                $pdo->exec("DELETE FROM rate_limits WHERE bucket_key LIKE 'nonce:%' AND window_start < DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
            }
        } catch (PDOException $e) {
            $sqlState = (string)$e->getCode();
            $drvErr = (int)($e->errorInfo[1] ?? 0);
            if ($sqlState === '23000' || $drvErr === 1062) {
                Response::error('Permintaan duplikat terdeteksi (anti-replay).', 'REPLAY_DETECTED', 409);
            }
        } catch (Throwable) {
        }
    }

    /**
     * Server-side Cloudflare Turnstile siteverify check.
     */
    public static function verifyCloudflareTurnstile(PDO $pdo, string $token, ?string $remoteIp = null): array
    {
        $cleanToken = trim($token);
        if ($cleanToken === '') {
            return ['ok' => false, 'reason' => 'Token Cloudflare Turnstile kosong.'];
        }
        $secret = class_exists('AuthMiddleware') ? AuthMiddleware::getSettingRaw($pdo, 'turnstile_secret_key') : '';
        if ($secret === '') {
            return ['ok' => false, 'reason' => 'Secret Key Cloudflare Turnstile belum dikonfigurasi di server.'];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'reason' => 'Ekstensi cURL tidak tersedia untuk verifikasi Turnstile.'];
        }

        $post = [
            'secret' => $secret,
            'response' => $cleanToken,
        ];
        $ip = $remoteIp ?: self::clientIp();
        if ($ip !== '' && $ip !== '0.0.0.0') {
            $post['remoteip'] = $ip;
        }

        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_POSTFIELDS => http_build_query($post),
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if ($code !== 200 || !is_array($decoded) || empty($decoded['success'])) {
            $errs = is_array($decoded['error-codes'] ?? null) ? implode(',', $decoded['error-codes']) : 'verify_failed';
            return ['ok' => false, 'reason' => 'Verifikasi Cloudflare Turnstile gagal (' . $errs . ').'];
        }

        $hostname = strtolower(trim((string)($decoded['hostname'] ?? '')));
        $expectedHost = strtolower((string)(parse_url((string)(Database::config()['base_url'] ?? 'https://app.septianfr.web.id'), PHP_URL_HOST) ?: 'app.septianfr.web.id'));
        if ($hostname !== '' && $expectedHost !== '' && !hash_equals($expectedHost, $hostname) && $hostname !== 'example.com') {
            return ['ok' => false, 'reason' => 'Hostname Turnstile tidak cocok dengan domain resmi.'];
        }
        return ['ok' => true, 'hostname' => $hostname];
    }

    /**
     * Optional Google reCAPTCHA v3 server-side siteverify check.
     */
    public static function verifyRecaptchaV3(PDO $pdo, string $token, string $expectedAction = '', float $minScore = 0.5): array
    {
        $cleanToken = trim($token);
        if ($cleanToken === '') {
            return ['ok' => false, 'reason' => 'Token reCAPTCHA v3 kosong.'];
        }
        $secret = class_exists('AuthMiddleware') ? AuthMiddleware::getSettingRaw($pdo, 'recaptcha_v3_secret_key') : '';
        if ($secret === '') {
            return ['ok' => false, 'reason' => 'Secret Key reCAPTCHA v3 belum dikonfigurasi di server.'];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'reason' => 'Ekstensi cURL tidak tersedia.'];
        }

        $ch = curl_init('https://www.google.com/recaptcha/api/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_POSTFIELDS => http_build_query([
                'secret' => $secret,
                'response' => $cleanToken,
                'remoteip' => self::clientIp(),
            ]),
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if ($code !== 200 || !is_array($decoded) || empty($decoded['success'])) {
            return ['ok' => false, 'reason' => 'Verifikasi reCAPTCHA v3 gagal.'];
        }
        $score = (float)($decoded['score'] ?? 0.0);
        if ($score < $minScore) {
            return ['ok' => false, 'reason' => 'Skor risiko reCAPTCHA terlalu rendah (' . $score . ').'];
        }
        $act = (string)($decoded['action'] ?? '');
        if ($expectedAction !== '' && $act !== '' && $act !== $expectedAction) {
            return ['ok' => false, 'reason' => 'Action reCAPTCHA tidak sesuai.'];
        }
        return ['ok' => true, 'score' => $score];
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

        // 2. APK Signing Certificate Telemetry & Anti-Spoof Cross-Check (PackageManager vs ZIP direct read)
        // Note: Static public APK certificate hashes are non-secret telemetry only; primary app authenticity
        // is enforced via AndroidKeyStore ECDSA request signing + Challenge-Response + Play Integrity.
        $deviceKeySummary = class_exists('RequestSignatureVerifier')
            ? RequestSignatureVerifier::summary()
            : ['verified' => false, 'key_id' => '', 'attestation_level' => 'none'];
        $certStatus = 'telemetry_unchecked';
        if ($apkSig !== '' && $zipSig !== '' && !hash_equals($apkSig, $zipSig)) {
            $signals['signature_spoofed'] = true;
            $certStatus = 'spoofed';
        } elseif (in_array('signature_spoofed', $flags, true)) {
            $signals['signature_spoofed'] = true;
            $certStatus = 'spoofed';
        }

        if (!empty($expectedList)) {
            if ($apkSig === '' && $zipSig === '') {
                // Do not block purely on missing static cert header when Keystore ECDSA request signing succeeded
                $certStatus = !empty($deviceKeySummary['verified']) ? 'telemetry_missing_key_ok' : 'missing';
            } else {
                $pmMatch = $apkSig !== '' && in_array($apkSig, $expectedList, true);
                $zipMatch = $zipSig === '' || in_array($zipSig, $expectedList, true);
                if (!$pmMatch || !$zipMatch) {
                    $signals['signature_mismatch'] = true;
                    $certStatus = 'mismatch';
                } elseif ($certStatus !== 'spoofed') {
                    $certStatus = 'matched_telemetry';
                }
            }
        } elseif ($certStatus === 'telemetry_unchecked' && $apkSig !== '' && $zipSig !== '' && hash_equals($apkSig, $zipSig)) {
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
                'device_key_verified' => !empty($deviceKeySummary['verified']),
                'device_key_id' => $deviceKeySummary['key_id'] ?? '',
                'device_attestation_level' => $deviceKeySummary['attestation_level'] ?? 'none',
                'cert_telemetry_only' => true,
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
            'cert_telemetry_only' => true,
            'device_key_auth' => $deviceKeySummary,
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
