<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Google Play Integrity & Challenge-Bound Attestation Verifier
 * Works out-of-the-box on cPanel PHP 8.2 without Composer dependencies.
 * Verifies:
 *   1. Cryptographic Google Play Integrity API verdict (strictly PLAY_RECOGNIZED + MEETS_DEVICE_INTEGRITY / STRONG)
 *   2. Challenge / requestHash anti-replay binding on sensitive mutations
 *   3. Request package name & certificateSha256Digest against expected official release certs
 *   4. Token freshness (timestampMillis <= 300s) and single-use anti-replay tracking
 *   5. Explicit 'unavailable' distinction when GMS/Play Integrity service or SA JSON is absent
 */
class PlayIntegrityVerifier
{
    private const PLAY_STORE_PACKAGE = 'com.android.vending';

    /** Per-request memoization cache to prevent duplicate outbound calls or self-replay within same request */
    private static array $inRequestCache = [];

    public static function issueChallenge(PDO $pdo, string $deviceUuid, string $purpose = 'integrity'): array
    {
        $cleanPurpose = preg_replace('/[^a-zA-Z0-9_-]/', '', $purpose) ?: 'integrity';
        $challenge = bin2hex(random_bytes(16));
        $bucket = 'pichal:' . $challenge;

        try {
            $pdo->prepare(
                'INSERT INTO rate_limits (bucket_key, hit_count, window_start) VALUES (:k, 1, NOW())
                 ON DUPLICATE KEY UPDATE hit_count = 1, window_start = NOW()'
            )->execute([':k' => $bucket]);
        } catch (Throwable) {
        }

        return [
            'challenge' => $challenge,
            'purpose' => $cleanPurpose,
            'device_uuid' => mb_substr($deviceUuid, 0, 100),
            'ttl_seconds' => 300,
            'issued_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    public static function assess(
        PDO $pdo,
        array $app,
        array $headers,
        array $settings,
        array $flags,
        string $context = 'general'
    ): array {
        $installer = trim((string)($headers['installer_package'] ?? ''));
        $token = trim((string)($headers['integrity_token'] ?? ''));
        $challenge = trim((string)($headers['integrity_challenge'] ?? ''));
        $reqHash = strtolower(trim((string)($headers['integrity_request_hash'] ?? '')));
        $officialPkg = trim((string)($app['package_name'] ?? 'com.skyzzpediapay.app.id')) ?: 'com.skyzzpediapay.app.id';
        $projectNum = (int)($settings['play_integrity_project_number'] ?? 0);
        $expectedShaRaw = trim((string)($settings['apk_expected_sha256'] ?? ''));
        $saJsonRaw = AuthMiddleware::getSettingRaw($pdo, 'play_integrity_service_account_json');

        $signals = [];
        $verdictStatus = 'not_configured';

        // Installer attribution is strictly supporting intelligence (never sole trust decision)
        if (in_array('non_play_store', $flags, true) || ($installer !== '' && $installer !== self::PLAY_STORE_PACKAGE)) {
            $signals['non_play_store'] = true;
        }

        $httpMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $isStrictChallengeAction = in_array($httpMethod, ['POST', 'DELETE'], true)
            && in_array($context, ['login', 'register', 'transaction', 'topup', 'daget', 'pin', 'points', 'account_deletion'], true);

        if ($projectNum > 0) {
            if ($token === '') {
                if (in_array('play_integrity_fail', $flags, true) || in_array('integrity_fail', $flags, true)) {
                    $signals['play_integrity_unavailable'] = true;
                    $verdictStatus = 'unavailable';
                } else {
                    $signals['play_integrity_missing'] = true;
                    $verdictStatus = 'missing';
                }
            } elseif ($saJsonRaw === '') {
                $signals['play_integrity_unavailable'] = true;
                $verdictStatus = 'unavailable';
            } else {
                $tokenHash = hash('sha256', $token);
                $cacheKey = $tokenHash . '|' . ($isStrictChallengeAction ? 'strict' : 'read');
                if (isset(self::$inRequestCache[$cacheKey])) {
                    $remote = self::$inRequestCache[$cacheKey];
                } else {
                    $remote = self::verifyTokenWithGoogle(
                        $pdo,
                        $officialPkg,
                        $token,
                        $tokenHash,
                        $challenge,
                        $reqHash,
                        $headers,
                        $expectedShaRaw,
                        $saJsonRaw,
                        $isStrictChallengeAction,
                        $settings
                    );
                    self::$inRequestCache[$cacheKey] = $remote;
                }

                $verdictStatus = $remote['verdict'];
                foreach ($remote['signals'] as $sigKey => $active) {
                    if ($active) {
                        $signals[$sigKey] = true;
                    }
                }
            }
        } elseif ($token !== '' && $saJsonRaw !== '') {
            $tokenHash = hash('sha256', $token);
            $remote = self::verifyTokenWithGoogle(
                $pdo,
                $officialPkg,
                $token,
                $tokenHash,
                $challenge,
                $reqHash,
                $headers,
                $expectedShaRaw,
                $saJsonRaw,
                $isStrictChallengeAction,
                $settings
            );
            $verdictStatus = $remote['verdict'];
            foreach ($remote['signals'] as $sigKey => $active) {
                if ($active) {
                    $signals[$sigKey] = true;
                }
            }
        } elseif (in_array('play_integrity_fail', $flags, true) || in_array('integrity_fail', $flags, true)) {
            $signals['play_integrity_unavailable'] = true;
            $verdictStatus = 'unavailable';
        }

        return [
            'signals' => $signals,
            'verdict' => $verdictStatus,
            'installer_package' => $installer,
            'has_token' => $token !== '',
            'has_challenge' => $challenge !== '',
            'project_number' => $projectNum,
        ];
    }

    private static function verifyTokenWithGoogle(
        PDO $pdo,
        string $officialPkg,
        string $integrityToken,
        string $tokenHash,
        string $challenge,
        string $clientRequestHash,
        array $headers,
        string $expectedShaRaw,
        string $saJsonRaw,
        bool $isStrictChallengeAction,
        array $settings = []
    ): array {
        if (!function_exists('curl_init') || !function_exists('openssl_sign')) {
            return ['verdict' => 'unavailable', 'signals' => ['play_integrity_unavailable' => true]];
        }

        // Single-use anti-replay check on strict critical mutations
        $replayBucket = 'piused:' . substr($tokenHash, 0, 64);
        $readCacheBucket = 'picache:' . substr($tokenHash, 0, 64);
        if ($isStrictChallengeAction) {
            try {
                $usedStmt = $pdo->prepare('SELECT hit_count FROM rate_limits WHERE bucket_key = :k LIMIT 1');
                $usedStmt->execute([':k' => $replayBucket]);
                if ($usedStmt->fetchColumn()) {
                    return ['verdict' => 'replayed', 'signals' => ['play_integrity_replayed' => true]];
                }
            } catch (Throwable) {
            }
        } else {
            // Fast 3-minute DB verdict cache for non-mutation read endpoints using recent valid token
            try {
                $rcStmt = $pdo->prepare(
                    'SELECT hit_count FROM rate_limits
                     WHERE bucket_key = :k AND window_start >= DATE_SUB(NOW(), INTERVAL 3 MINUTE) LIMIT 1'
                );
                $rcStmt->execute([':k' => $readCacheBucket]);
                if ($rcStmt->fetchColumn()) {
                    return ['verdict' => 'passed', 'signals' => []];
                }
            } catch (Throwable) {
            }
        }

        $sa = json_decode($saJsonRaw, true);
        if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
            return ['verdict' => 'unavailable', 'signals' => ['play_integrity_unavailable' => true]];
        }

        $accessToken = self::mintGoogleAccessToken($sa, 'https://www.googleapis.com/auth/playintegrity');
        if ($accessToken === '') {
            return ['verdict' => 'unavailable', 'signals' => ['play_integrity_unavailable' => true]];
        }

        $safePkg = preg_replace('/[^a-zA-Z0-9._]/', '', $officialPkg);
        $url = 'https://playintegrity.googleapis.com/v1/' . rawurlencode($safePkg) . ':decodeIntegrityToken';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode(['integrityToken' => $integrityToken]),
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false || $code < 200 || $code >= 300) {
            if ($code === 400 || $code === 403) {
                return ['verdict' => 'invalid', 'signals' => ['play_integrity_invalid' => true]];
            }
            return ['verdict' => 'unavailable', 'signals' => ['play_integrity_unavailable' => true]];
        }

        $decoded = json_decode($resp, true);
        $payload = $decoded['tokenPayloadExternal'] ?? null;
        if (!is_array($payload)) {
            return ['verdict' => 'invalid', 'signals' => ['play_integrity_invalid' => true]];
        }

        $signals = [];

        // 1. Validate Package Name strictly against official package
        $reqPkg = (string)($payload['requestDetails']['requestPackageName'] ?? '');
        $appPkg = (string)($payload['appIntegrity']['packageName'] ?? '');
        if (($reqPkg !== '' && $reqPkg !== $officialPkg) || ($appPkg !== '' && $appPkg !== $officialPkg)) {
            $signals['identity_mismatch'] = true;
            return ['verdict' => 'invalid', 'signals' => $signals];
        }

        // 2. Validate token freshness (<= 300 seconds)
        $tsMillis = (int)($payload['requestDetails']['timestampMillis'] ?? 0);
        if ($tsMillis > 0 && abs((time() * 1000) - $tsMillis) > 300000) {
            $signals['play_integrity_expired'] = true;
            return ['verdict' => 'expired', 'signals' => $signals];
        }

        // 3. Validate challenge binding & requestHash on strict critical mutations
        $payloadReqHash = strtolower(trim((string)($payload['requestDetails']['requestHash'] ?? $payload['requestDetails']['nonce'] ?? '')));
        if ($isStrictChallengeAction) {
            if ($challenge === '' || !self::consumeChallenge($pdo, $challenge)) {
                $signals['play_integrity_replayed'] = true;
                return ['verdict' => 'replayed', 'signals' => $signals];
            }
            $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
            $rawRoute = trim((string)($_GET['route'] ?? ''), '/');
            if ($rawRoute === '') {
                $uriPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '');
                if (preg_match('#/api/v1(?:/index\.php)?/(.*)$#i', $uriPath, $rm)) {
                    $rawRoute = trim($rm[1], '/');
                } elseif (!empty($_SERVER['PATH_INFO'])) {
                    $rawRoute = trim((string)$_SERVER['PATH_INFO'], '/');
                }
            }
            $cleanPath = '/' . $rawRoute;
            $devUuid = trim((string)($headers['device_uuid'] ?? ''));
            $expectedHash = strtolower(hash('sha256', $method . '|' . $cleanPath . '|' . $devUuid . '|' . $challenge));
            $strictHashRequired = ($settings['strict_register_play_integrity'] ?? '0') === '1';
            if ($strictHashRequired && $payloadReqHash === '') {
                $signals['play_integrity_invalid'] = true;
                return ['verdict' => 'invalid', 'signals' => $signals];
            }
            if ($payloadReqHash !== '' && !hash_equals($expectedHash, $payloadReqHash)) {
                $signals['play_integrity_invalid'] = true;
                return ['verdict' => 'invalid', 'signals' => $signals];
            }
        } elseif ($payloadReqHash !== '' && $clientRequestHash !== '' && !hash_equals($clientRequestHash, $payloadReqHash)) {
            $signals['play_integrity_invalid'] = true;
            return ['verdict' => 'invalid', 'signals' => $signals];
        }

        // 4. Verify certificateSha256Digest against expected official release certs (when configured)
        $certDigests = $payload['appIntegrity']['certificateSha256Digest'] ?? [];
        if ($expectedShaRaw !== '' && is_array($certDigests) && !empty($certDigests)) {
            if (!self::matchesAnyConfiguredCert($certDigests, $expectedShaRaw)) {
                $signals['signature_mismatch'] = true;
                return ['verdict' => 'invalid', 'signals' => $signals];
            }
        }

        // 5. Require STRICT PLAY_RECOGNIZED + MEETS_DEVICE_INTEGRITY or MEETS_STRONG_INTEGRITY
        $appVerdict = (string)($payload['appIntegrity']['appRecognitionVerdict'] ?? '');
        $devLabels = $payload['deviceIntegrity']['deviceRecognitionVerdict'] ?? [];
        $hasDeviceTrust = in_array('MEETS_DEVICE_INTEGRITY', $devLabels, true)
            || in_array('MEETS_STRONG_INTEGRITY', $devLabels, true);

        if ($appVerdict !== 'PLAY_RECOGNIZED') {
            $signals['play_integrity_unrecognized'] = true;
            return ['verdict' => 'unrecognized', 'signals' => $signals];
        }
        if (!$hasDeviceTrust) {
            $signals['play_integrity_invalid'] = true;
            return ['verdict' => 'invalid', 'signals' => $signals];
        }

        if ($isStrictChallengeAction) {
            try {
                $pdo->prepare('INSERT IGNORE INTO rate_limits (bucket_key, hit_count, window_start) VALUES (:k, 1, NOW())')
                    ->execute([':k' => $replayBucket]);
            } catch (Throwable) {
            }
        } else {
            try {
                $pdo->prepare(
                    'INSERT INTO rate_limits (bucket_key, hit_count, window_start) VALUES (:k, 1, NOW())
                     ON DUPLICATE KEY UPDATE window_start = NOW()'
                )->execute([':k' => $readCacheBucket]);
            } catch (Throwable) {
            }
        }

        return ['verdict' => 'passed', 'signals' => []];
    }

    private static function consumeChallenge(PDO $pdo, string $challenge): bool
    {
        $clean = preg_replace('/[^a-f0-9]/i', '', $challenge);
        if (strlen($clean) < 16) {
            return false;
        }
        $bucket = 'pichal:' . $clean;
        try {
            $stmt = $pdo->prepare(
                'SELECT hit_count FROM rate_limits
                 WHERE bucket_key = :k AND window_start >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) LIMIT 1'
            );
            $stmt->execute([':k' => $bucket]);
            if (!$stmt->fetchColumn()) {
                return false;
            }
            $pdo->prepare('DELETE FROM rate_limits WHERE bucket_key = :k')->execute([':k' => $bucket]);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function matchesAnyConfiguredCert(array $googleDigests, string $expectedShaRaw): bool
    {
        $expectedHexList = self::parseHexDigestList($expectedShaRaw);
        if (empty($expectedHexList)) {
            return true;
        }
        foreach ($googleDigests as $gd) {
            $gdStr = trim((string)$gd);
            if ($gdStr === '') {
                continue;
            }
            $gdHex = strtoupper(preg_replace('/[^A-Fa-f0-9]/', '', $gdStr));
            foreach ($expectedHexList as $expHex) {
                $bin = @hex2bin($expHex);
                if ($bin !== false) {
                    $b64Url = rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
                    $b64Std = base64_encode($bin);
                    if (hash_equals($b64Url, $gdStr) || hash_equals($b64Std, $gdStr)) {
                        return true;
                    }
                }
                if (strlen($gdHex) === 64 && hash_equals($expHex, $gdHex)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** @return string[] */
    public static function parseHexDigestList(string $raw): array
    {
        $parts = preg_split('/[\s,;]+/', trim($raw)) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $hex = strtoupper(preg_replace('/[^A-Fa-f0-9]/', '', $p));
            if (strlen($hex) === 64) {
                $out[] = $hex;
            }
        }
        return array_values(array_unique($out));
    }

    private static function mintGoogleAccessToken(array $sa, string $scope): string
    {
        $now = time();
        $b64 = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $header = $b64((string)json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $b64((string)json_encode([
            'iss' => $sa['client_email'],
            'scope' => $scope,
            'aud' => $sa['token_uri'] ?? 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 300,
        ]));
        $unsigned = $header . '.' . $claims;
        $sig = '';
        if (!openssl_sign($unsigned, $sig, (string)$sa['private_key'], OPENSSL_ALGO_SHA256)) {
            return '';
        }
        $jwt = $unsigned . '.' . $b64($sig);

        $ch = curl_init($sa['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]),
        ]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $parsed = $raw ? json_decode($raw, true) : null;
        return (string)($parsed['access_token'] ?? '');
    }
}
