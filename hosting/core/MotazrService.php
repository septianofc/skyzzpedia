<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — MotaZR Direct Payment Service (Server-Side PHP cURL Only)
 * Docs reference: https://app.motazr.com/dokumentasi
 * Strictly scoped to MotaZR Direct Payment (/api/payment). API Key never leaves the server.
 */
class MotazrService
{
    private static bool $schemaEnsured = false;

    public static function ensureSchema(PDO $pdo): void
    {
        if (self::$schemaEnsured) {
            return;
        }
        try {
            $hasInv = (bool)$pdo->query("SHOW TABLES LIKE 'payment_invoices'")->fetchColumn();
            $hasLog = (bool)$pdo->query("SHOW TABLES LIKE 'payment_webhook_logs'")->fetchColumn();
            $hasTopLog = (bool)$pdo->query("SHOW TABLES LIKE 'topup_logs'")->fetchColumn();
            $hasTopRef = (bool)$pdo->query("SHOW COLUMNS FROM `topups` LIKE 'payment_reference'")->fetch();
            $hasPmMode = (bool)$pdo->query("SHOW COLUMNS FROM `payment_methods` LIKE 'topup_mode'")->fetch();
            $hasPwlIdx = $hasLog && (bool)$pdo->query("SHOW INDEX FROM `payment_webhook_logs` WHERE Key_name = 'idx_pwl_gateway_delivery'")->fetch();
            if ($hasInv && $hasLog && $hasTopLog && $hasTopRef && $hasPmMode && $hasPwlIdx) {
                self::$schemaEnsured = true;
                return;
            }
            if ($hasLog && !$hasPwlIdx) {
                try {
                    $pdo->exec("ALTER TABLE `payment_webhook_logs` ADD INDEX `idx_pwl_gateway_delivery` (`gateway`, `delivery_id`)");
                } catch (Throwable) {
                }
            }

            if (!$hasPmMode) {
                $pdo->exec("ALTER TABLE `payment_methods` MODIFY COLUMN `method_type` ENUM('wallet','qris_static','qris_dynamic','bank_transfer','ewallet','virtual_account','gateway') NOT NULL");
                $pdo->exec("ALTER TABLE `payment_methods` ADD COLUMN `topup_mode` ENUM('inherit','manual','auto') NOT NULL DEFAULT 'inherit' AFTER `method_type`");
            } else {
                $pdo->exec("ALTER TABLE `payment_methods` MODIFY COLUMN `method_type` ENUM('wallet','qris_static','qris_dynamic','bank_transfer','ewallet','virtual_account','gateway') NOT NULL");
            }

            if (!(bool)$pdo->query("SHOW COLUMNS FROM `topups` LIKE 'processing_mode'")->fetch()) {
                $pdo->exec("ALTER TABLE `topups` ADD COLUMN `processing_mode` ENUM('manual','auto') NOT NULL DEFAULT 'manual' AFTER `payment_method_code`");
            }
            if (!$hasTopRef) {
                $pdo->exec("ALTER TABLE `topups` ADD COLUMN `payment_reference` VARCHAR(120) DEFAULT NULL AFTER `proof_image_url`");
            }
            $pdo->exec("ALTER TABLE `topups` MODIFY COLUMN `status` ENUM('pending','waiting_confirmation','processing','approved','rejected','expired') NOT NULL DEFAULT 'pending'");

            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `topup_logs` (
                    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `topup_id` BIGINT UNSIGNED NOT NULL,
                    `status_from` VARCHAR(40) DEFAULT NULL,
                    `status_to` VARCHAR(40) NOT NULL,
                    `note` TEXT,
                    `actor` VARCHAR(64) DEFAULT 'system',
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (`topup_id`) REFERENCES `topups`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `payment_invoices` (
                    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `uuid` VARCHAR(100) NOT NULL UNIQUE,
                    `client_ref` VARCHAR(100) NOT NULL UNIQUE,
                    `topup_id` BIGINT UNSIGNED DEFAULT NULL,
                    `user_id` BIGINT UNSIGNED NOT NULL,
                    `gateway` VARCHAR(40) NOT NULL DEFAULT 'motazr',
                    `amount` BIGINT UNSIGNED NOT NULL,
                    `unique_code` INT UNSIGNED NOT NULL DEFAULT 0,
                    `total` BIGINT UNSIGNED NOT NULL,
                    `duplicate_flag` TINYINT(1) NOT NULL DEFAULT 0,
                    `payment_url` VARCHAR(500) NOT NULL DEFAULT '',
                    `status` ENUM('pending','paid','expired','cancelled','failed') NOT NULL DEFAULT 'pending',
                    `expires_at` DATETIME DEFAULT NULL,
                    `paid_at` DATETIME DEFAULT NULL,
                    `cancelled_at` DATETIME DEFAULT NULL,
                    `raw_response` MEDIUMTEXT,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX `idx_pinv_user_status` (`user_id`, `status`, `created_at`),
                    INDEX `idx_pinv_topup` (`topup_id`),
                    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
                    FOREIGN KEY (`topup_id`) REFERENCES `topups`(`id`) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `payment_webhook_logs` (
                    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `gateway` VARCHAR(40) NOT NULL DEFAULT 'motazr',
                    `event_name` VARCHAR(64) NOT NULL DEFAULT 'unknown',
                    `delivery_id` VARCHAR(120) DEFAULT '',
                    `uuid` VARCHAR(100) DEFAULT '',
                    `client_ref` VARCHAR(100) DEFAULT '',
                    `signature_valid` TINYINT(1) NOT NULL DEFAULT 0,
                    `process_status` VARCHAR(40) NOT NULL DEFAULT 'received',
                    `headers_json` TEXT,
                    `payload_json` MEDIUMTEXT,
                    `error_message` VARCHAR(255) DEFAULT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_pwl_time` (`created_at`),
                    INDEX `idx_pwl_uuid` (`uuid`),
                    INDEX `idx_pwl_gateway_delivery` (`gateway`, `delivery_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $pdo->exec(
                "INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
                ('motazr_enabled', '0', 'payment'),
                ('motazr_api_key', '', 'payment'),
                ('motazr_webhook_secret', '', 'payment'),
                ('motazr_api_url', 'https://app.motazr.com/api/payment', 'payment'),
                ('motazr_min_amount', '10000', 'payment'),
                ('motazr_max_amount', '5000000', 'payment'),
                ('motazr_expiry_minutes', '60', 'payment'),
                ('motazr_allowed_ips', '', 'payment')"
            );

            $pdo->exec(
                "INSERT IGNORE INTO `payment_methods` (
                    `code`, `name`, `method_type`, `topup_mode`, `account_number`, `account_name`,
                    `qris_image_url`, `admin_fee`, `min_amount`, `max_amount`, `requires_login`,
                    `requires_proof`, `allow_topup`, `allow_checkout`, `instructions`, `sort_order`, `enabled`
                ) VALUES (
                    'motazr', 'Transfer Kode Unik Otomatis', 'gateway', 'auto', NULL, 'Gateway Transfer Otomatis',
                    NULL, 0, 10000, 5000000, 1,
                    0, 1, 0, 'Pembayaran transfer otomatis dengan kode unik. Transfer tepat sesuai Total Bayar hingga digit kode unik.', 1, 0
                )"
            );

            self::$schemaEnsured = true;
        } catch (Throwable) {
        }
    }

    public static function getConfig(PDO $pdo): array
    {
        $keys = [
            'motazr_enabled',
            'motazr_api_key',
            'motazr_webhook_secret',
            'motazr_pay_webhook_secret',
            'motazr_api_url',
            'motazr_min_amount',
            'motazr_max_amount',
            'motazr_expiry_minutes',
            'motazr_allowed_ips',
            'motazr_pay_allowed_ips',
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
            $raw[(string)$row['setting_key']] = trim(Security::unsealSettingValue((string)$row['setting_value']));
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
        $webhookSecret = (string)($raw['motazr_webhook_secret'] ?? '');
        if ($webhookSecret === '') {
            $webhookSecret = (string)($raw['motazr_pay_webhook_secret'] ?? '');
        }
        $allowedIps = (string)($raw['motazr_allowed_ips'] ?? '');
        if ($allowedIps === '') {
            $allowedIps = (string)($raw['motazr_pay_allowed_ips'] ?? '');
        }

        return [
            'enabled' => ($raw['motazr_enabled'] ?? '0') === '1',
            'api_key' => (string)($raw['motazr_api_key'] ?? ''),
            'webhook_secret' => $webhookSecret,
            'api_url' => rtrim($apiUrl, '/'),
            'callback_url' => $siteUrl . '/api/v1/callbacks/motazr',
            'min_amount' => $minAmt,
            'max_amount' => $maxAmt,
            'expiry_minutes' => $expiryMin,
            'allowed_ips' => $allowedIps,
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

    public static function createPayment(array $cfg, array $payload, string $idempotencyKey = ''): array
    {
        $apiKey = trim((string)($cfg['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'Layanan pembayaran transfer otomatis belum dikonfigurasi.'];
        }
        $endpoint = self::assertSafeMotazrUrl((string)($cfg['api_url'] ?? 'https://app.motazr.com/api/payment'));
        $extraHeaders = [];
        if (trim($idempotencyKey) !== '') {
            $extraHeaders[] = 'Idempotency-Key: ' . mb_substr(trim($idempotencyKey), 0, 120);
        }
        $res = self::request('POST', $endpoint, $apiKey, $payload, 20, $extraHeaders);
        if (!$res['ok']) {
            return $res;
        }
        $normalized = self::normalizePaymentData($res['data']);
        if ($normalized['uuid'] === '' && $normalized['url'] === '') {
            return [
                'ok' => false,
                'http_code' => $res['http_code'],
                'message' => 'Gateway pembayaran tidak mengembalikan ID atau URL tagihan.',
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
            return ['ok' => false, 'http_code' => 400, 'message' => 'Layanan pembayaran transfer otomatis belum dikonfigurasi.'];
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

    public static function cancelPayment(array $cfg, string $uuid): array
    {
        $apiKey = trim((string)($cfg['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'Layanan pembayaran transfer otomatis belum dikonfigurasi.'];
        }
        $cleanUuid = preg_replace('/[^A-Za-z0-9_-]/', '', trim($uuid));
        if ($cleanUuid === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'UUID pembayaran tidak valid.'];
        }
        $base = self::assertSafeMotazrUrl((string)($cfg['api_url'] ?? 'https://app.motazr.com/api/payment'));
        $res = self::request('POST', $base . '/' . rawurlencode($cleanUuid) . '/cancel', $apiKey, []);
        $code = (int)$res['http_code'];
        if ($res['ok']) {
            return [
                'ok' => true,
                'http_code' => $code,
                'payment' => self::normalizePaymentData($res['data']),
                'raw' => $res['raw'],
            ];
        }
        if ($code === 404 || $code === 405) {
            return [
                'ok' => true,
                'not_supported_remotely' => true,
                'http_code' => $code,
                'message' => $res['message'],
                'raw' => $res['raw'],
            ];
        }
        return $res;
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

        // Standard MotaZR format: X-Motazr-Signature: t=TIMESTAMP,v1=SIGNATURE
        if (str_contains($sent, 'v1=')) {
            $tsVal = '';
            $v1Val = '';
            foreach (explode(',', $sent) as $part) {
                $kv = explode('=', trim($part), 2);
                if (count($kv) === 2) {
                    $k = strtolower(trim($kv[0]));
                    $v = trim($kv[1]);
                    if ($k === 't') {
                        $tsVal = $v;
                    } elseif ($k === 'v1') {
                        $v1Val = $v;
                    }
                }
            }
            if ($tsVal === '' || !ctype_digit($tsVal) || $v1Val === '') {
                return ['valid' => false, 'reason' => 'Format header X-Motazr-Signature (t=,v1=) tidak valid.'];
            }
            if (abs(time() - (int)$tsVal) > 300) {
                return ['valid' => false, 'reason' => 'Timestamp webhook melewati batas toleransi 5 menit (300 detik).'];
            }
            $expected = hash_hmac('sha256', $tsVal . '.' . $rawBody, $cleanSecret);
            if (hash_equals(strtolower($expected), strtolower($v1Val))) {
                return ['valid' => true, 'mode' => 'hmac_sha256_t_v1', 'timestamp' => (int)$tsVal];
            }
            return ['valid' => false, 'reason' => 'Tanda tangan HMAC v1 pada X-Motazr-Signature tidak cocok.'];
        }

        if (stripos($sent, 'sha256=') === 0) {
            $sent = trim(substr($sent, 7));
        }

        if ($timestampHeader !== '') {
            if (!ctype_digit($timestampHeader)) {
                return ['valid' => false, 'reason' => 'Format header X-Motazr-Timestamp tidak valid.'];
            }
            $ts = (int)$timestampHeader;
            if (abs(time() - $ts) > 300) {
                return ['valid' => false, 'reason' => 'Timestamp webhook melewati batas toleransi 5 menit (300 detik).'];
            }
            $calcWithTs = hash_hmac('sha256', $timestampHeader . '.' . $rawBody, $cleanSecret);
            if (hash_equals(strtolower($calcWithTs), strtolower($sent))) {
                return ['valid' => true, 'mode' => 'hmac_sha256_ts_dot_body', 'timestamp' => $ts];
            }
        }

        $calcBodyOnly = hash_hmac('sha256', $rawBody, $cleanSecret);
        if (hash_equals(strtolower($calcBodyOnly), strtolower($sent))) {
            return ['valid' => true, 'mode' => 'hmac_sha256_raw_body'];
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

    private static function request(string $method, string $url, string $apiKey, ?array $payload = null, int $timeoutSec = 20, array $extraHeaders = []): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'http_code' => 0, 'message' => 'Ekstensi PHP cURL belum aktif di server hosting.'];
        }
        $ch = curl_init($url);
        $headers = array_merge([
            'Authorization: Bearer ' . $apiKey,
            'Accept: application/json',
        ], $extraHeaders);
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
                'message' => 'Gagal menghubungi gateway pembayaran: ' . ($err ?: 'timeout'),
                'data' => [],
                'raw' => '',
            ];
        }

        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded)) {
            $decoded = [];
        }

        $ok = ($code >= 200 && $code < 300);
        $msg = (string)($decoded['message'] ?? $decoded['error'] ?? ($ok ? 'OK' : 'Gateway pembayaran mengembalikan HTTP ' . $code));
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
