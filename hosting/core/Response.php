<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Strict JSON API Response Helper
 * All server-to-APK responses are strictly formatted JSON envelopes.
 */
class Response
{
    private static ?string $cachedRawBody = null;

    public static function sendCorsHeaders(array $allowedOrigins = []): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
            header('Access-Control-Allow-Credentials: true');
        }
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-App-Id, X-App-Package, X-App-Name, X-App-Version, X-App-Version-Code, X-App-Cache-Id, X-Device-Uuid, X-Device-Key-Id, X-Device-Model, X-Os-Version, X-App-Signature, X-Cert-Zip-Sha256, X-App-Source-Path, X-Tracer-Pid, X-Security-Flags, X-Installer-Package, X-Play-Integrity-Token, X-Integrity-Challenge, X-Integrity-Request-Hash, X-Idempotency-Key, X-CSRF-Token, X-Request-Timestamp, X-Request-Nonce, X-Body-Sha256, X-Request-Signature, X-Key-Challenge, X-Key-Challenge-Signature, X-Recaptcha-Token, X-Recaptcha-Pass, X-Turnstile-Token, X-Gate-Ticket, X-Open-Api-Token, X-Closed-Api-Token');
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
    }

    public static function requestId(): string
    {
        return 'REQ-' . strtoupper(bin2hex(random_bytes(6)));
    }

    public static function ok(mixed $data = null, string $message = 'Berhasil', int $status = 200, array $extraMeta = []): never
    {
        http_response_code($status);
        echo json_encode([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => array_merge([
                'request_id' => self::requestId(),
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            ], $extraMeta),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error(string $message, string $code = 'INVALID_REQUEST', int $status = 400, mixed $details = null): never
    {
        http_response_code($status);
        $errorObj = ['code' => $code];
        if ($details !== null) {
            $errorObj['details'] = $details;
        }
        echo json_encode([
            'success' => false,
            'message' => $message,
            'error' => $errorObj,
            'meta' => [
                'request_id' => self::requestId(),
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function rawBody(): string
    {
        if (self::$cachedRawBody === null) {
            $raw = file_get_contents('php://input');
            self::$cachedRawBody = ($raw === false) ? '' : $raw;
        }
        return self::$cachedRawBody;
    }

    public static function jsonBody(): array
    {
        $raw = self::rawBody();
        if (trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            self::error('Payload JSON tidak valid', 'INVALID_JSON', 400);
        }
        return $decoded;
    }
}
