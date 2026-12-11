<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Per-Request Cryptographic Signature Enforcer
 * Canonical format (identical to Android CanonicalPayloadBuilder):
 *   METHOD \n CLEAN_API_PATH \n RAW_QUERY \n TIMESTAMP \n NONCE \n DEVICE_UUID \n KEY_ID \n BODY_SHA256
 */
class RequestSignatureVerifier
{
    public const MULTIPART_BODY_MARKER = 'MULTIPART_FORM';
    public const EMPTY_BODY_SHA256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    private static bool $verifiedCurrentRequest = false;
    private static string $verifiedKeyId = '';
    private static string $verifiedAttestationLevel = 'none';

    public static function isVerifiedRequest(): bool
    {
        return self::$verifiedCurrentRequest;
    }

    public static function summary(): array
    {
        return [
            'verified' => self::$verifiedCurrentRequest,
            'key_id' => self::$verifiedKeyId,
            'attestation_level' => self::$verifiedAttestationLevel,
        ];
    }

    public static function computeActualBodySha256(): string
    {
        $contentType = strtolower(trim((string)($_SERVER['CONTENT_TYPE'] ?? AuthMiddleware::getHeader('Content-Type'))));
        if (str_starts_with($contentType, 'multipart/form-data')) {
            return self::MULTIPART_BODY_MARKER;
        }
        $raw = Response::rawBody();
        if ($raw === '') {
            return self::EMPTY_BODY_SHA256;
        }
        return hash('sha256', $raw);
    }

    public static function extractRawQuery(): string
    {
        $reqUri = (string)($_SERVER['REQUEST_URI'] ?? '');
        if ($reqUri !== '') {
            $q = parse_url($reqUri, PHP_URL_QUERY);
            return is_string($q) ? $q : '';
        }
        return '';
    }

    public static function buildCanonicalString(
        string $method,
        string $cleanRoute,
        string $rawQuery,
        string $timestamp,
        string $nonce,
        string $deviceUuid,
        string $keyId,
        string $bodySha256
    ): string {
        $upperMethod = strtoupper(trim($method)) ?: 'GET';
        $normPath = '/' . ltrim(trim($cleanRoute), '/');
        if ($normPath === '') {
            $normPath = '/';
        }
        return $upperMethod . "\n"
            . $normPath . "\n"
            . ltrim(trim($rawQuery), '?') . "\n"
            . trim($timestamp) . "\n"
            . trim($nonce) . "\n"
            . trim($deviceUuid) . "\n"
            . trim($keyId) . "\n"
            . trim($bodySha256);
    }

    private static function isExemptRoute(string $route): bool
    {
        if (in_array($route, [
            '/',
            '/index.php',
            '/app/health',
            '/captcha/config',
            '/captcha/turnstile-verify',
            '/captcha/recaptcha-verify',
            '/security/challenge',
            '/device/key/register',
        ], true)) {
            return true;
        }
        foreach (['/callbacks/', '/webhooks/', '/admin/', '/closed/'] as $prefix) {
            if (str_starts_with($route, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Global enforcement called before controller dispatch in /api/v1/index.php.
     * Protects EVERY app GET, POST, PUT, PATCH, DELETE endpoint against spoofed/replayed/tampered requests.
     */
    public static function enforce(PDO $pdo, string $method, string $route): void
    {
        if (self::isExemptRoute($route)) {
            return;
        }
        // Validated external partner Open API calls use X-Open-Api-Token
        if (AuthMiddleware::getHeader('X-Open-Api-Token') !== '') {
            return;
        }

        $requireSigning = AuthMiddleware::getSettingRaw($pdo, 'require_device_key_signing') !== '0';

        $deviceUuid = AuthMiddleware::getHeader('X-Device-Uuid');
        $keyId = AuthMiddleware::getHeader('X-Device-Key-Id');
        $ts = AuthMiddleware::getHeader('X-Request-Timestamp');
        $nonce = AuthMiddleware::getHeader('X-Request-Nonce');
        $bodySha = strtolower(AuthMiddleware::getHeader('X-Body-Sha256'));
        $sigB64 = AuthMiddleware::getHeader('X-Request-Signature');

        $hasAnySigHeader = ($keyId !== '' || $sigB64 !== '' || $bodySha !== '');
        if (!$requireSigning && !$hasAnySigHeader) {
            return;
        }

        if ($deviceUuid === '' || $keyId === '' || $ts === '' || $nonce === '' || $bodySha === '' || $sigB64 === '') {
            Security::logSecurityEvent($pdo, null, $deviceUuid, 'request_signature_missing', 'block', [
                'route' => $route,
                'method' => $method,
                'has_key_id' => $keyId !== '',
            ]);
            Response::error(
                'Tanda tangan kriptografi perangkat wajib disertakan pada setiap permintaan.',
                'DEVICE_SIGNATURE_REQUIRED',
                403
            );
        }

        $keyRow = DeviceKeyRepository::findKey($pdo, $deviceUuid, $keyId);
        if (!$keyRow) {
            Response::error(
                'Kunci perangkat belum terdaftar. Aplikasi akan mendaftarkan kunci secara otomatis.',
                'DEVICE_KEY_NOT_REGISTERED',
                428
            );
        }
        if (($keyRow['status'] ?? 'revoked') !== 'active') {
            Security::logSecurityEvent($pdo, null, $deviceUuid, 'device_key_revoked_use', 'block', [
                'route' => $route,
                'key_id' => $keyId,
            ]);
            Response::error('Kunci keamanan perangkat ini telah dicabut.', 'DEVICE_KEY_REVOKED', 403);
        }

        self::assertTimestampNonceAndBodyAndVerify(
            $pdo,
            $method,
            $route,
            $deviceUuid,
            $keyId,
            $ts,
            $nonce,
            $bodySha,
            $sigB64,
            (string)$keyRow['public_key_pem']
        );

        self::$verifiedCurrentRequest = true;
        self::$verifiedKeyId = (string)$keyRow['key_id'];
        self::$verifiedAttestationLevel = (string)($keyRow['attestation_level'] ?? 'none');
        DeviceKeyRepository::touchLastUsed($pdo, (int)$keyRow['id'], Security::clientIp());
    }

    /**
     * Verifies anti-replay (timestamp + atomic nonce), body digest, and ECDSA canonical signature
     * against an explicit PEM public key (used both by enforce() and /device/key/register).
     */
    public static function verifyAdhocWithPem(
        PDO $pdo,
        string $method,
        string $route,
        string $deviceUuid,
        string $keyId,
        string $publicKeyPem
    ): void {
        $ts = AuthMiddleware::getHeader('X-Request-Timestamp');
        $nonce = AuthMiddleware::getHeader('X-Request-Nonce');
        $bodySha = strtolower(AuthMiddleware::getHeader('X-Body-Sha256'));
        $sigB64 = AuthMiddleware::getHeader('X-Request-Signature');

        if ($ts === '' || $nonce === '' || $bodySha === '' || $sigB64 === '') {
            Response::error('Header tanda tangan permintaan tidak lengkap.', 'REQUEST_SIGNATURE_MISSING', 403);
        }

        self::assertTimestampNonceAndBodyAndVerify(
            $pdo,
            $method,
            $route,
            $deviceUuid,
            $keyId,
            $ts,
            $nonce,
            $bodySha,
            $sigB64,
            $publicKeyPem
        );
    }

    private static function assertTimestampNonceAndBodyAndVerify(
        PDO $pdo,
        string $method,
        string $route,
        string $deviceUuid,
        string $keyId,
        string $ts,
        string $nonce,
        string $bodySha,
        string $sigB64,
        string $publicKeyPem
    ): void {
        if (!ctype_digit($ts) || abs(time() - (int)$ts) > 300) {
            Response::error('Timestamp tanda tangan kedaluwarsa. Sinkronkan jam perangkat Anda.', 'REPLAY_TIMESTAMP_EXPIRED', 400);
        }

        $cleanNonce = substr(preg_replace('/[^A-Za-z0-9_-]/', '', $nonce) ?: '', 0, 80);
        if (strlen($cleanNonce) < 8) {
            Response::error('Nonce tanda tangan tidak valid.', 'INVALID_REPLAY_NONCE', 400);
        }

        $actualBodySha = self::computeActualBodySha256();
        $expectedBodyShaNorm = strtoupper($bodySha) === self::MULTIPART_BODY_MARKER
            ? self::MULTIPART_BODY_MARKER
            : strtolower($bodySha);
        $actualBodyShaNorm = strtoupper($actualBodySha) === self::MULTIPART_BODY_MARKER
            ? self::MULTIPART_BODY_MARKER
            : strtolower($actualBodySha);

        if (!hash_equals($actualBodyShaNorm, $expectedBodyShaNorm)) {
            Security::logSecurityEvent($pdo, null, $deviceUuid, 'request_body_hash_mismatch', 'block', [
                'route' => $route,
                'method' => $method,
            ]);
            Response::error('Integritas payload permintaan tidak cocok.', 'REQUEST_BODY_HASH_MISMATCH', 403);
        }

        $canonical = self::buildCanonicalString(
            $method,
            $route,
            self::extractRawQuery(),
            $ts,
            $nonce,
            $deviceUuid,
            $keyId,
            $expectedBodyShaNorm
        );

        if (!ChallengeVerifier::verifyEcdsaSha256($canonical, $sigB64, $publicKeyPem)) {
            Security::logSecurityEvent($pdo, null, $deviceUuid, 'request_signature_invalid', 'block', [
                'route' => $route,
                'method' => $method,
                'key_id' => $keyId,
            ]);
            Response::error('Tanda tangan kriptografi permintaan tidak valid.', 'REQUEST_SIGNATURE_INVALID', 403);
        }

        // Consume nonce atomically AFTER cryptographic signature passes so unsigned probes don't lock valid nonces
        $bucket = 'sig_nonce:' . $cleanNonce;
        try {
            $stmt = $pdo->prepare('INSERT INTO rate_limits (bucket_key, hit_count, window_start) VALUES (:k, 1, NOW())');
            $stmt->execute([':k' => $bucket]);
            if (random_int(1, 100) === 1) {
                $pdo->exec("DELETE FROM rate_limits WHERE bucket_key LIKE 'sig_nonce:%' AND window_start < DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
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
}
