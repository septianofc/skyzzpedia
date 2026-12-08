<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — MotaZR Direct Payment Service (Server-Side PHP cURL Only)
 * Docs reference: https://app.motazr.com/dokumentasi
 * Strictly scoped to MotaZR Direct Payment (/api/payment). API Key never leaves the server.
 */
class MotazrService
{
    public static function getConfig(PDO $pdo): array
    {
        $keys = [
            'motazr_enabled',
            'motazr_api_key',
            'motazr_webhook_secret',
            'motazr_api_url',
            'motazr_min_amount',
            'motazr_max_amount',
            'motazr_expiry_minutes',
        ];
        $placeholders = [];
        $params = [];
        foreach ($keys as $idx => $k) {
            $ph = ':k' . $idx;
            $placeholders[] = $ph;
            $params[$ph] = $k;
        }
        $stmt = $pdo->prepare('SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN (' . implode(',', $placeholders) . ')');
        $stmt->execute($params);
        $raw = [];
        foreach ($stmt->fetchAll() as $row) {
            $raw[(string)$row['setting_key']] = trim((string)$row['setting_value']);
        }

        $apiUrl = trim((string)($raw['motazr_api_url'] ?? ''));
        if ($apiUrl === '') {
            $apiUrl = 'https://app.motazr.com/api/payment';
        }
        $minAmt = max(1000, (int)($raw['motazr_min_amount'] ?? 10000));
        $maxAmt = max($minAmt, (int)($raw['motazr_max_amount'] ?? 5000000));
        $expiryMin = max(5, min(1440, (int)($raw['motazr_expiry_minutes'] ?? 60)));

        $cfgBase = Database::config();
        $siteUrl = rtrim((string)($cfgBase['base_url'] ?? 'https://app.septianfr.web.id'), '/');

        return [
            'enabled' => ($raw['motazr_enabled'] ?? '0') === '1',
            'api_key' => (string)($raw['motazr_api_key'] ?? ''),
            'webhook_secret' => (string)($raw['motazr_webhook_secret'] ?? ''),
            'api_url' => rtrim($apiUrl, '/'),
            'callback_url' => $siteUrl . '/api/v1/callbacks/motazr',
            'min_amount' => $minAmt,
            'max_amount' => $maxAmt,
            'expiry_minutes' => $expiryMin,
        ];
    }

    public static function assertSafeMotazrUrl(string $url): string
    {
        $parsed = parse_url($url);
        if (!$parsed || empty($parsed['scheme']) || empty($parsed['host'])) {
            throw new RuntimeException('URL API MotaZR tidak valid.');
        }
        $scheme = strtolower((string)$parsed['scheme']);
        $host = strtolower((string)$parsed['host']);
        $allowed = ($host === 'app.motazr.com' || $host === 'motazr.com' || str_ends_with($host, '.motazr.com'));
        if ($scheme !== 'https' || !$allowed) {
            throw new RuntimeException('URL API MotaZR wajib HTTPS pada domain resmi motazr.com.');
        }
        return rtrim($url, '/');
    }

    public static function createPayment(array $cfg, array $payload): array
    {
        $apiKey = trim((string)($cfg['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'API Key MotaZR belum diisi di Panel Admin.'];
        }
        $endpoint = self::assertSafeMotazrUrl((string)($cfg['api_url'] ?? 'https://app.motazr.com/api/payment'));
        $res = self::request('POST', $endpoint, $apiKey, $payload);
        if (!$res['ok']) {
            return $res;
        }
        $normalized = self::normalizePaymentData($res['data']);
        if ($normalized['uuid'] === '' && $normalized['url'] === '') {
            return [
                'ok' => false,
                'http_code' => $res['http_code'],
                'message' => 'Respons MotaZR tidak mengembalikan uuid atau URL pembayaran.',
                'raw' => $res['raw'],
            ];
        }
        return [
            'ok' => true,
            'http_code' => $res['http_code'],
            'payment' => $normalized,
            'raw' => $res['raw'],
        ];
    }

    public static function getPaymentStatus(array $cfg, string $uuid): array
    {
        $apiKey = trim((string)($cfg['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'API Key MotaZR belum diisi di Panel Admin.'];
        }
        $cleanUuid = preg_replace('/[^A-Za-z0-9_-]/', '', trim($uuid));
        if ($cleanUuid === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'UUID pembayaran tidak valid.'];
        }
        $base = self::assertSafeMotazrUrl((string)($cfg['api_url'] ?? 'https://app.motazr.com/api/payment'));
        $res = self::request('GET', $base . '/' . rawurlencode($cleanUuid), $apiKey, null);
        if (!$res['ok']) {
            return $res;
        }
        return [
            'ok' => true,
            'http_code' => $res['http_code'],
            'payment' => self::normalizePaymentData($res['data']),
            'raw' => $res['raw'],
        ];
    }

    /**
     * Tests connectivity & Bearer authentication against MotaZR without creating a real charge.
     */
    public static function testConnection(array $cfg): array
    {
        $apiKey = trim((string)($cfg['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'API Key MotaZR masih kosong. Simpan API Key terlebih dahulu.'];
        }
        $base = self::assertSafeMotazrUrl((string)($cfg['api_url'] ?? 'https://app.motazr.com/api/payment'));
        $probeUrl = $base . '/00000000-0000-0000-0000-000000000000';
        $res = self::request('GET', $probeUrl, $apiKey, null, 10);

        $code = (int)$res['http_code'];
        if ($code === 401 || $code === 403) {
            return [
                'ok' => false,
                'http_code' => $code,
                'message' => 'Koneksi ke MotaZR terhubung, tetapi API Key ditolak (HTTP ' . $code . '). Periksa Bearer API Key Anda.',
            ];
        }
        if ($code >= 200 && $code < 500 && empty($res['curl_error'])) {
            return [
                'ok' => true,
                'http_code' => $code,
                'message' => 'Koneksi HTTPS ke endpoint MotaZR berhasil & API Key terverifikasi (HTTP ' . $code . ').',
            ];
        }
        return [
            'ok' => false,
            'http_code' => $code,
            'message' => $res['message'] ?: ('Gagal menghubungi server MotaZR (HTTP ' . $code . ').'),
        ];
    }

    public static function verifyWebhookSignature(
        string $rawBody,
        string $signatureHeader,
        string $secret,
        string $timestampHeader = ''
    ): array {
        $cleanSecret = trim($secret);
        if ($cleanSecret === '') {
            return ['valid' => false, 'reason' => 'Webhook secret / API Key belum dikonfigurasi di server.'];
        }
        $sent = trim($signatureHeader);
        if ($sent === '') {
            return ['valid' => false, 'reason' => 'Header X-Motazr-Signature kosong.'];
        }
        if (stripos($sent, 'sha256=') === 0) {
            $sent = trim(substr($sent, 7));
        }

        if ($timestampHeader !== '' && ctype_digit($timestampHeader)) {
            $ts = (int)$timestampHeader;
            if (abs(time() - $ts) > 600) {
                return ['valid' => false, 'reason' => 'Timestamp webhook melewati batas toleransi 10 menit.'];
            }
        }

        $calcBodyOnly = hash_hmac('sha256', $rawBody, $cleanSecret);
        if (hash_equals(strtolower($calcBodyOnly), strtolower($sent))) {
            return ['valid' => true, 'mode' => 'hmac_sha256_raw_body'];
        }

        if ($timestampHeader !== '') {
            $calcWithTs = hash_hmac('sha256', $timestampHeader . '.' . $rawBody, $cleanSecret);
            if (hash_equals(strtolower($calcWithTs), strtolower($sent))) {
                return ['valid' => true, 'mode' => 'hmac_sha256_ts_dot_body'];
            }
        }

        return ['valid' => false, 'reason' => 'Tanda tangan HMAC X-Motazr-Signature tidak cocok.'];
    }

    public static function normalizeStatus(string $rawStatus): string
    {
        $s = strtolower(trim($rawStatus));
        return match ($s) {
            'paid', 'success', 'settled', 'completed', 'approved' => 'paid',
            'expired', 'timeout' => 'expired',
            'cancelled', 'canceled', 'void', 'failed', 'rejected' => 'cancelled',
            default => 'pending',
        };
    }

    public static function normalizePaymentData(array $decoded): array
    {
        $src = (isset($decoded['data']) && is_array($decoded['data'])) ? $decoded['data'] : $decoded;
        $statusRaw = (string)($src['status'] ?? $src['payment_status'] ?? 'pending');
        return [
            'uuid' => trim((string)($src['uuid'] ?? $src['id'] ?? $src['payment_id'] ?? '')),
            'url' => trim((string)($src['url'] ?? $src['payment_url'] ?? $src['checkout_url'] ?? '')),
            'status_raw' => $statusRaw,
            'status' => self::normalizeStatus($statusRaw),
            'client_ref' => trim((string)($src['client_ref'] ?? $src['reference'] ?? '')),
            'amount' => (int)($src['amount'] ?? 0),
            'unique_code' => (int)($src['unique_code'] ?? 0),
            'total' => (int)($src['total'] ?? $src['total_amount'] ?? ($src['amount'] ?? 0)),
            'duplicate' => !empty($src['duplicate']),
            'expired_at' => trim((string)($src['expired_at'] ?? $src['expires_at'] ?? '')),
            'paid_at' => trim((string)($src['paid_at'] ?? '')),
            'raw' => $src,
        ];
    }

    public static function sanitizeForLog(array $data): array
    {
        $blocked = ['api_key', 'secret', 'webhook_secret', 'authorization', 'token', 'password'];
        $out = [];
        foreach ($data as $k => $v) {
            $kl = strtolower((string)$k);
            $isSensitive = false;
            foreach ($blocked as $b) {
                if (str_contains($kl, $b)) {
                    $isSensitive = true;
                    break;
                }
            }
            if ($isSensitive) {
                $out[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $out[$k] = self::sanitizeForLog($v);
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    private static function request(string $method, string $url, string $apiKey, ?array $payload = null, int $timeoutSec = 20): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'http_code' => 0, 'message' => 'Ekstensi PHP cURL belum aktif di server hosting.'];
        }
        $ch = curl_init($url);
        $headers = [
            'Authorization: Bearer ' . $apiKey,
            'Accept: application/json',
        ];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if ($payload !== null && strtoupper($method) !== 'GET') {
            $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_POSTFIELDS] = $json;
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $err !== '') {
            return [
                'ok' => false,
                'http_code' => $code,
                'curl_error' => $err,
                'message' => 'Gagal menghubungi gateway MotaZR: ' . ($err ?: 'timeout'),
                'data' => [],
                'raw' => '',
            ];
        }

        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded)) {
            $decoded = [];
        }

        $ok = ($code >= 200 && $code < 300);
        $msg = (string)($decoded['message'] ?? $decoded['error'] ?? ($ok ? 'OK' : 'Gateway MotaZR mengembalikan HTTP ' . $code));
        return [
            'ok' => $ok,
            'http_code' => $code,
            'curl_error' => '',
            'message' => $msg,
            'data' => $decoded,
            'raw' => (string)$raw,
        ];
    }
}
