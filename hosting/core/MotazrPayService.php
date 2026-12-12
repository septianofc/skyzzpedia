<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — MotaZR Pay & QRIS Disbursement Service (Server-Side PHP cURL Only)
 * Docs reference: https://app.motazr.com/dokumentasi/motazr-pay
 * Strictly isolated from MotaZR Direct Payment (/api/payment).
 * Never exposes API keys or webhook secrets to Android APK, WebView, or browsers.
 */
class MotazrPayService
{
    private static bool $schemaEnsured = false;

    public static function ensureSchema(PDO $pdo): void
    {
        if (self::$schemaEnsured) {
            return;
        }
        try {
            MotazrService::ensureSchema($pdo);

            $hasQrisTbl = (bool)$pdo->query("SHOW TABLES LIKE 'qris_disbursements'")->fetchColumn();
            $hasFeeCol = (bool)$pdo->query("SHOW COLUMNS FROM `payment_invoices` LIKE 'gateway_fee'")->fetch();
            $hasMethodCol = (bool)$pdo->query("SHOW COLUMNS FROM `payment_invoices` LIKE 'payment_method'")->fetch();
            $hasCatCol = (bool)$pdo->query("SHOW COLUMNS FROM `custom_pages` LIKE 'page_category'")->fetch();

            if (!$hasFeeCol) {
                $pdo->exec("ALTER TABLE `payment_invoices` ADD COLUMN `gateway_fee` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `total`");
            }
            if (!$hasMethodCol) {
                $pdo->exec("ALTER TABLE `payment_invoices` ADD COLUMN `payment_method` VARCHAR(40) DEFAULT NULL AFTER `gateway`");
                $pdo->exec("ALTER TABLE `payment_invoices` ADD COLUMN `payment_channel` VARCHAR(40) DEFAULT NULL AFTER `payment_method`");
            }
            if (!(bool)$pdo->query("SHOW COLUMNS FROM `payment_invoices` LIKE 'description'")->fetch()) {
                $pdo->exec("ALTER TABLE `payment_invoices` ADD COLUMN `description` VARCHAR(255) DEFAULT NULL AFTER `payment_url`");
            }

            // Ensure wallet_ledgers ENUM supports QRIS disbursement & refund
            try {
                $wlCol = $pdo->query("SHOW COLUMNS FROM `wallet_ledgers` LIKE 'type'")->fetch();
                $wlType = (string)($wlCol['Type'] ?? '');
                if ($wlType !== '' && !str_contains($wlType, 'qris_disbursement')) {
                    $pdo->exec(
                        "ALTER TABLE `wallet_ledgers` MODIFY COLUMN `type` ENUM(
                            'topup','debit_trx','refund','transfer_in','transfer_out',
                            'point_convert','referral_bonus','admin_credit','admin_debit',
                            'daget_create','daget_claim','qris_disbursement','qris_refund'
                        ) NOT NULL"
                    );
                }
            } catch (Throwable) {
            }

            if (!$hasQrisTbl) {
                $pdo->exec(
                    "CREATE TABLE IF NOT EXISTS `qris_disbursements` (
                        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `client_ref` VARCHAR(100) NOT NULL UNIQUE,
                        `uuid` VARCHAR(100) DEFAULT NULL,
                        `user_id` BIGINT UNSIGNED NOT NULL,
                        `qr_string` MEDIUMTEXT NOT NULL,
                        `qr_string_hash` CHAR(64) NOT NULL,
                        `merchant_name` VARCHAR(160) DEFAULT '',
                        `merchant_nmid` VARCHAR(80) DEFAULT '',
                        `merchant_city` VARCHAR(100) DEFAULT '',
                        `qris_type` VARCHAR(24) DEFAULT 'static',
                        `amount` BIGINT UNSIGNED NOT NULL,
                        `fee` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        `total_deducted` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        `rrn` VARCHAR(100) DEFAULT NULL,
                        `reference_number` VARCHAR(100) DEFAULT NULL,
                        `status` ENUM('processing','success','failed') NOT NULL DEFAULT 'processing',
                        `failure_reason` VARCHAR(255) DEFAULT NULL,
                        `hold_released` TINYINT(1) NOT NULL DEFAULT 0,
                        `wallet_ledger_id` BIGINT UNSIGNED DEFAULT NULL,
                        `refund_ledger_id` BIGINT UNSIGNED DEFAULT NULL,
                        `raw_inquiry` MEDIUMTEXT,
                        `raw_response` MEDIUMTEXT,
                        `paid_at` DATETIME DEFAULT NULL,
                        `failed_at` DATETIME DEFAULT NULL,
                        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        INDEX `idx_qd_uuid` (`uuid`),
                        INDEX `idx_qd_user_status` (`user_id`, `status`, `created_at`),
                        INDEX `idx_qd_qr_hash` (`qr_string_hash`),
                        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            if (!$hasCatCol) {
                $pdo->exec("ALTER TABLE `custom_pages` ADD COLUMN `page_category` ENUM('core_template','custom_feature') NOT NULL DEFAULT 'custom_feature' AFTER `page_type`");
                $pdo->exec("UPDATE `custom_pages` SET `page_category` = 'core_template' WHERE `page_id` IN ('beranda','riwayat','mutasi','qris','rekap','profil','produk','checkout','topup','login','register','notifikasi','privacy-policy','kebijakan-layanan','motazr_pay_detail')");
            }

            $pdo->exec(
                "INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
                ('direct_payment_enabled', '0', 'payment'),
                ('motazr_pay_enabled', '0', 'payment'),
                ('default_payment_gateway', 'motazr', 'payment'),
                ('motazr_pay_api_key', '', 'payment'),
                ('motazr_pay_disbursement_api_key', '', 'payment'),
                ('motazr_pay_webhook_secret', '', 'payment'),
                ('motazr_pay_api_base', 'https://app.motazr.com/api/motazr-pay', 'payment'),
                ('motazr_pay_allowed_ips', '', 'payment'),
                ('motazr_pay_allowed_methods', 'all', 'payment'),
                ('motazr_pay_allowed_channels', '', 'payment'),
                ('motazr_pay_min_amount', '10000', 'payment'),
                ('motazr_pay_max_amount', '5000000', 'payment'),
                ('motazr_pay_expiry_minutes', '60', 'payment'),
                ('motazr_pay_qris_enabled', '1', 'payment'),
                ('motazr_pay_qris_min_amount', '1000', 'payment'),
                ('motazr_pay_qris_max_amount', '2000000', 'payment'),
                ('motazr_pay_qris_daily_limit', '5000000', 'payment'),
                ('motazr_pay_detail_mode', 'native', 'payment'),
                ('motazr_pay_custom_template_id', 'motazr_pay_detail', 'payment')"
            );

            $pdo->exec(
                "INSERT IGNORE INTO `payment_methods`
                (`code`, `name`, `method_type`, `topup_mode`, `account_number`, `account_name`, `qris_image_url`, `admin_fee`, `min_amount`, `max_amount`, `requires_login`, `requires_proof`, `allow_topup`, `allow_checkout`, `instructions`, `sort_order`, `enabled`)
                VALUES
                ('motazr_pay', 'Pembayaran Otomatis (QRIS, VA & E-Wallet)', 'gateway', 'auto', NULL, 'Gateway Pembayaran Otomatis', NULL, 0, 10000, 5000000, 1, 0, 1, 0, 'Pembayaran otomatis (QRIS, Virtual Account, atau E-Wallet) langsung di halaman aplikasi.', 2, 0)"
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
            'motazr_allowed_ips',
            'direct_payment_enabled',
            'motazr_pay_enabled',
            'default_payment_gateway',
            'motazr_pay_api_key',
            'motazr_pay_disbursement_api_key',
            'motazr_pay_webhook_secret',
            'motazr_pay_api_base',
            'motazr_pay_allowed_ips',
            'motazr_pay_allowed_methods',
            'motazr_pay_allowed_channels',
            'motazr_pay_min_amount',
            'motazr_pay_max_amount',
            'motazr_pay_expiry_minutes',
            'motazr_pay_qris_enabled',
            'motazr_pay_qris_min_amount',
            'motazr_pay_qris_max_amount',
            'motazr_pay_qris_daily_limit',
            'motazr_pay_detail_mode',
            'motazr_pay_custom_template_id',
        ];
        $placeholders = [];
        $params = [];
        foreach ($keys as $idx => $k) {
            $ph = ':mp' . $idx;
            $placeholders[] = $ph;
            $params[$ph] = $k;
        }
        $stmt = $pdo->prepare('SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN (' . implode(',', $placeholders) . ')');
        $stmt->execute($params);
        $raw = [];
        foreach ($stmt->fetchAll() as $row) {
            $raw[(string)$row['setting_key']] = trim(Security::unsealSettingValue((string)$row['setting_value']));
        }

        $apiBase = trim((string)($raw['motazr_pay_api_base'] ?? ''));
        if ($apiBase === '') {
            $apiBase = 'https://app.motazr.com/api/motazr-pay';
        }
        $minAmt = max(1000, (int)($raw['motazr_pay_min_amount'] ?? 10000));
        $maxAmt = max($minAmt, (int)($raw['motazr_pay_max_amount'] ?? 5000000));
        $expiryMin = max(5, min(1440, (int)($raw['motazr_pay_expiry_minutes'] ?? 60)));

        $qrisMin = max(1000, (int)($raw['motazr_pay_qris_min_amount'] ?? 1000));
        $qrisMax = max($qrisMin, (int)($raw['motazr_pay_qris_max_amount'] ?? 2000000));
        $qrisDaily = max($qrisMax, (int)($raw['motazr_pay_qris_daily_limit'] ?? 5000000));

        $cfgBase = Database::config();
        $siteUrl = rtrim((string)($cfgBase['base_url'] ?? 'https://app.septianfr.web.id'), '/');

        $directEnabled = (($raw['motazr_enabled'] ?? '0') === '1' || ($raw['direct_payment_enabled'] ?? '0') === '1')
            && trim((string)($raw['motazr_api_key'] ?? '')) !== '';
        $payKey = (string)($raw['motazr_pay_api_key'] ?? '');
        $disbKey = (string)($raw['motazr_pay_disbursement_api_key'] ?? '');
        $payEnabled = ($raw['motazr_pay_enabled'] ?? '0') === '1';

        $defaultGw = ($raw['default_payment_gateway'] ?? 'motazr') === 'motazr_pay' ? 'motazr_pay' : 'motazr';
        if ($defaultGw === 'motazr' && !$directEnabled && ($payEnabled && $payKey !== '')) {
            $defaultGw = 'motazr_pay';
        } elseif ($defaultGw === 'motazr_pay' && (!$payEnabled || $payKey === '') && $directEnabled) {
            $defaultGw = 'motazr';
        }

        $allowedMethods = array_values(array_filter(array_map(
            static fn(string $s): string => strtolower(trim($s)),
            explode(',', (string)($raw['motazr_pay_allowed_methods'] ?? 'all'))
        )));
        if (empty($allowedMethods)) {
            $allowedMethods = ['all'];
        }
        $allowedChannels = array_values(array_filter(array_map(
            static fn(string $s): string => strtoupper(trim($s)),
            explode(',', (string)($raw['motazr_pay_allowed_channels'] ?? ''))
        )));

        $unifiedCallback = $siteUrl . '/api/v1/callbacks/motazr';
        $webhookSecret = (string)($raw['motazr_pay_webhook_secret'] ?? '');
        if ($webhookSecret === '') {
            $webhookSecret = (string)($raw['motazr_webhook_secret'] ?? '');
        }
        $allowedIps = (string)($raw['motazr_pay_allowed_ips'] ?? '');
        if ($allowedIps === '') {
            $allowedIps = (string)($raw['motazr_allowed_ips'] ?? '');
        }

        return [
            'direct_payment_enabled' => $directEnabled,
            'motazr_pay_enabled' => $payEnabled,
            'default_gateway' => $defaultGw,
            'api_key' => $payKey,
            'disbursement_api_key' => $disbKey,
            'webhook_secret' => $webhookSecret,
            'api_base' => rtrim($apiBase, '/'),
            'callback_url' => $unifiedCallback,
            'transfer_callback_url' => $unifiedCallback,
            'return_url' => $siteUrl . '/open/motazr-pay-return',
            'allowed_ips' => $allowedIps,
            'allowed_methods' => $allowedMethods,
            'allowed_channels' => $allowedChannels,
            'min_amount' => $minAmt,
            'max_amount' => $maxAmt,
            'expiry_minutes' => $expiryMin,
            'qris_enabled' => ($raw['motazr_pay_qris_enabled'] ?? '1') === '1',
            'qris_min_amount' => $qrisMin,
            'qris_max_amount' => $qrisMax,
            'qris_daily_limit' => $qrisDaily,
            'detail_mode' => ($raw['motazr_pay_detail_mode'] ?? 'native') === 'custom_template' ? 'custom_template' : 'native',
            'custom_template_id' => preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($raw['motazr_pay_custom_template_id'] ?? 'motazr_pay_detail')) ?: 'motazr_pay_detail',
        ];
    }

    public static function assertSafeMotazrPayUrl(string $url): string
    {
        return MotazrService::assertSafeMotazrUrl($url);
    }

    public static function resolvePaymentUrl(string $candidateUrl, string $uuid): string
    {
        $clean = trim($candidateUrl);
        if ($clean !== '') {
            $parsed = parse_url($clean);
            if ($parsed && strtolower((string)($parsed['scheme'] ?? '')) === 'https') {
                $host = strtolower((string)($parsed['host'] ?? ''));
                if ($host === 'app.motazr.com' || $host === 'motazr.com' || str_ends_with($host, '.motazr.com')) {
                    return $clean;
                }
            }
        }
        $cleanUuid = preg_replace('/[^A-Za-z0-9_-]/', '', trim($uuid));
        return $cleanUuid !== '' ? ('https://app.motazr.com/bayar/' . rawurlencode($cleanUuid)) : '';
    }

    /**
     * MotaZR Pay — Buat Tagihan Pembayaran
     * POST https://app.motazr.com/api/motazr-pay/payments
     */
    public static function createBill(array $cfg, array $payload, string $idempotencyKey = ''): array
    {
        $apiKey = trim((string)($cfg['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'Layanan pembayaran tagihan belum dikonfigurasi.'];
        }
        $base = self::assertSafeMotazrPayUrl((string)($cfg['api_base'] ?? 'https://app.motazr.com/api/motazr-pay'));
        $headers = [];
        if (trim($idempotencyKey) !== '') {
            $headers[] = 'Idempotency-Key: ' . mb_substr(trim($idempotencyKey), 0, 120);
        }
        $res = self::request('POST', $base . '/payments', $apiKey, $payload, 25, $headers);
        if (!$res['ok']) {
            return $res;
        }
        $norm = self::normalizeBillData($res['data']);
        if ($norm['uuid'] === '' && $norm['url'] === '') {
            return [
                'ok' => false,
                'http_code' => $res['http_code'],
                'message' => 'Gateway pembayaran tidak menyertakan ID atau tautan tagihan.',
                'raw' => $res['raw'],
            ];
        }
        return [
            'ok' => true,
            'http_code' => $res['http_code'],
            'payment' => $norm,
            'raw' => $res['raw'],
        ];
    }

    /**
     * Cek Status Tagihan Pembayaran
     */
    public static function getBillStatus(array $cfg, string $uuid): array
    {
        $apiKey = trim((string)($cfg['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'Layanan pembayaran tagihan belum dikonfigurasi.'];
        }
        $cleanUuid = preg_replace('/[^A-Za-z0-9_-]/', '', trim($uuid));
        if ($cleanUuid === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'UUID tagihan pembayaran tidak valid.'];
        }
        $base = self::assertSafeMotazrPayUrl((string)($cfg['api_base'] ?? 'https://app.motazr.com/api/motazr-pay'));
        $res = self::request('GET', $base . '/payments/' . rawurlencode($cleanUuid), $apiKey, null, 15);
        if (!$res['ok']) {
            return $res;
        }
        return [
            'ok' => true,
            'http_code' => $res['http_code'],
            'payment' => self::normalizeBillData($res['data']),
            'raw' => $res['raw'],
        ];
    }

    public static function cancelBill(array $cfg, string $uuid): array
    {
        $apiKey = trim((string)($cfg['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'Layanan pembayaran tagihan belum dikonfigurasi.'];
        }
        $cleanUuid = preg_replace('/[^A-Za-z0-9_-]/', '', trim($uuid));
        if ($cleanUuid === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'UUID tagihan tidak valid.'];
        }
        $base = self::assertSafeMotazrPayUrl((string)($cfg['api_base'] ?? 'https://app.motazr.com/api/motazr-pay'));
        $res = self::request('POST', $base . '/payments/' . rawurlencode($cleanUuid) . '/cancel', $apiKey, [], 15);
        $code = (int)$res['http_code'];
        if ($res['ok']) {
            return [
                'ok' => true,
                'http_code' => $code,
                'payment' => self::normalizeBillData($res['data']),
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
     * Disbursement: Cek Merchant QRIS
     */
    public static function qrisInquiry(array $cfg, string $qrString, ?int $amount = null): array
    {
        $disbKey = trim((string)($cfg['disbursement_api_key'] ?? ''));
        if ($disbKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'Layanan Bayar QRIS belum dikonfigurasi.'];
        }
        $base = self::assertSafeMotazrPayUrl((string)($cfg['api_base'] ?? 'https://app.motazr.com/api/motazr-pay'));
        $payload = ['qr_string' => $qrString];
        if ($amount !== null && $amount > 0) {
            $payload['amount'] = $amount;
        }
        $res = self::request('POST', $base . '/transfers/qris/inquiry', $disbKey, $payload, 20);
        if (!$res['ok']) {
            return $res;
        }
        return [
            'ok' => true,
            'http_code' => $res['http_code'],
            'inquiry' => self::normalizeInquiryData($res['data']),
            'raw' => $res['raw'],
        ];
    }

    /**
     * Disbursement: Bayar QRIS dari Saldo
     */
    public static function qrisPay(array $cfg, string $clientRef, string $qrString, int $amount): array
    {
        $disbKey = trim((string)($cfg['disbursement_api_key'] ?? ''));
        if ($disbKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'Layanan Bayar QRIS belum dikonfigurasi.'];
        }
        $base = self::assertSafeMotazrPayUrl((string)($cfg['api_base'] ?? 'https://app.motazr.com/api/motazr-pay'));
        $payload = [
            'client_ref' => $clientRef,
            'qr_string' => $qrString,
            'amount' => $amount,
        ];
        $headers = ['Idempotency-Key: ' . mb_substr($clientRef, 0, 120)];
        $res = self::request('POST', $base . '/transfers/qris', $disbKey, $payload, 30, $headers);
        if (!$res['ok']) {
            return $res;
        }
        return [
            'ok' => true,
            'http_code' => $res['http_code'],
            'transfer' => self::normalizeTransferData($res['data']),
            'raw' => $res['raw'],
        ];
    }

    /**
     * Disbursement: Cek Status Transfer
     */
    public static function getTransferStatus(array $cfg, string $uuid): array
    {
        $disbKey = trim((string)($cfg['disbursement_api_key'] ?? ''));
        if ($disbKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'Layanan Bayar QRIS belum dikonfigurasi.'];
        }
        $cleanUuid = preg_replace('/[^A-Za-z0-9_-]/', '', trim($uuid));
        if ($cleanUuid === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'UUID transfer QRIS tidak valid.'];
        }
        $base = self::assertSafeMotazrPayUrl((string)($cfg['api_base'] ?? 'https://app.motazr.com/api/motazr-pay'));
        $res = self::request('GET', $base . '/transfers/' . rawurlencode($cleanUuid), $disbKey, null, 15);
        if (!$res['ok']) {
            return $res;
        }
        return [
            'ok' => true,
            'http_code' => $res['http_code'],
            'transfer' => self::normalizeTransferData($res['data']),
            'raw' => $res['raw'],
        ];
    }

    public static function testInvoiceConnection(array $cfg): array
    {
        $apiKey = trim((string)($cfg['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'API Key MotaZR Pay (Tagihan) masih kosong. Simpan kunci terlebih dahulu.'];
        }
        $base = self::assertSafeMotazrPayUrl((string)($cfg['api_base'] ?? 'https://app.motazr.com/api/motazr-pay'));
        $res = self::request('GET', $base . '/payments/00000000-0000-0000-0000-000000000000', $apiKey, null, 12);
        return self::interpretConnectionProbe($res, 'MotaZR Pay (Tagihan)');
    }

    public static function testDisbursementConnection(array $cfg): array
    {
        $disbKey = trim((string)($cfg['disbursement_api_key'] ?? ''));
        if ($disbKey === '') {
            return ['ok' => false, 'http_code' => 400, 'message' => 'API Key Disbursement MotaZR Pay masih kosong. Simpan kunci terlebih dahulu.'];
        }
        $base = self::assertSafeMotazrPayUrl((string)($cfg['api_base'] ?? 'https://app.motazr.com/api/motazr-pay'));
        $res = self::request('GET', $base . '/transfers/00000000-0000-0000-0000-000000000000', $disbKey, null, 12);
        return self::interpretConnectionProbe($res, 'MotaZR Pay (Disbursement QRIS)');
    }

    public static function inspectConfiguration(PDO $pdo): array
    {
        $cfg = self::getConfig($pdo);
        $directCfg = MotazrService::getConfig($pdo);
        $checks = [
            [
                'key' => 'direct_payment',
                'label' => 'MotaZR Direct Payment',
                'ok' => $directCfg['enabled'] && $directCfg['api_key'] !== '',
                'detail' => $directCfg['enabled']
                    ? ($directCfg['api_key'] !== '' ? 'Aktif & API Key tersimpan' : 'Aktif tapi API Key Direct Payment kosong')
                    : 'Nonaktif',
            ],
            [
                'key' => 'motazr_pay_bill',
                'label' => 'MotaZR Pay (Buat Tagihan)',
                'ok' => $cfg['motazr_pay_enabled'] && $cfg['api_key'] !== '',
                'detail' => $cfg['motazr_pay_enabled']
                    ? ($cfg['api_key'] !== '' ? 'Aktif & API Key Tagihan tersimpan' : 'Aktif tapi API Key Tagihan belum diisi')
                    : 'Nonaktif',
            ],
            [
                'key' => 'motazr_pay_disbursement',
                'label' => 'MotaZR Pay (Disbursement Bayar QRIS)',
                'ok' => $cfg['qris_enabled'] && $cfg['disbursement_api_key'] !== '',
                'detail' => $cfg['qris_enabled']
                    ? ($cfg['disbursement_api_key'] !== '' ? 'Aktif & API Key Disbursement tersimpan' : 'API Key Disbursement belum diisi')
                    : 'Fitur Bayar QRIS dinonaktifkan',
            ],
            [
                'key' => 'motazr_pay_webhook',
                'label' => 'Webhook Secret MotaZR Pay',
                'ok' => $cfg['webhook_secret'] !== '' || $cfg['api_key'] !== '',
                'detail' => $cfg['webhook_secret'] !== ''
                    ? 'Webhook Secret khusus tersimpan'
                    : ($cfg['api_key'] !== '' ? 'Menggunakan fallback API Key Tagihan (disarankan isi Webhook Secret khusus)' : 'Belum dikonfigurasi'),
            ],
            [
                'key' => 'motazr_pay_https',
                'label' => 'Validasi Endpoint HTTPS Resmi',
                'ok' => str_starts_with($cfg['api_base'], 'https://') && str_contains($cfg['api_base'], 'motazr.com'),
                'detail' => $cfg['api_base'],
            ],
            [
                'key' => 'php_curl',
                'label' => 'Ekstensi PHP cURL Server',
                'ok' => function_exists('curl_init'),
                'detail' => function_exists('curl_init') ? 'Aktif' : 'Ekstensi cURL tidak tersedia',
            ],
        ];
        return [
            'checks' => $checks,
            'callback_url' => $cfg['callback_url'],
            'transfer_callback_url' => $cfg['transfer_callback_url'],
            'default_gateway' => $cfg['default_gateway'],
        ];
    }

    public static function verifyWebhookSignature(
        string $rawBody,
        string $signatureHeader,
        array $candidateSecrets,
        string $timestampHeader = ''
    ): array {
        $secrets = array_values(array_unique(array_filter(array_map('trim', $candidateSecrets))));
        if (empty($secrets)) {
            return ['valid' => false, 'reason' => 'Webhook secret / API Key MotaZR Pay belum dikonfigurasi.'];
        }
        $lastErr = 'Signature tidak valid';
        foreach ($secrets as $sec) {
            $res = MotazrService::verifyWebhookSignature($rawBody, $signatureHeader, $sec, $timestampHeader);
            if (!empty($res['valid'])) {
                return $res;
            }
            if (!empty($res['reason'])) {
                $lastErr = (string)$res['reason'];
            }
        }
        return ['valid' => false, 'reason' => $lastErr];
    }

    public static function normalizeBillData(array $decoded): array
    {
        $src = (isset($decoded['data']) && is_array($decoded['data'])) ? $decoded['data'] : $decoded;
        $uuid = trim((string)($src['uuid'] ?? $src['id'] ?? $src['payment_id'] ?? ''));
        $rawUrl = trim((string)($src['payment_url'] ?? $src['url'] ?? $src['checkout_url'] ?? $src['invoice_url'] ?? ''));
        $payUrl = self::resolvePaymentUrl($rawUrl, $uuid);
        $statusRaw = (string)($src['status'] ?? $src['payment_status'] ?? 'pending');
        $amount = (int)($src['amount'] ?? 0);
        $fee = (int)($src['fee'] ?? $src['admin_fee'] ?? $src['gateway_fee'] ?? 0);
        $unique = (int)($src['unique_code'] ?? 0);
        $total = (int)($src['total'] ?? $src['total_amount'] ?? ($amount + $fee + $unique));

        return [
            'uuid' => $uuid,
            'url' => $payUrl,
            'status_raw' => $statusRaw,
            'status' => MotazrService::normalizeStatus($statusRaw),
            'client_ref' => trim((string)($src['client_ref'] ?? $src['reference'] ?? '')),
            'payment_method' => strtolower(trim((string)($src['method'] ?? $src['payment_method'] ?? ''))),
            'payment_channel' => strtoupper(trim((string)($src['channel'] ?? $src['payment_channel'] ?? ''))),
            'amount' => $amount,
            'gateway_fee' => $fee,
            'unique_code' => $unique,
            'total' => $total > 0 ? $total : $amount,
            'expired_at' => trim((string)($src['expired_at'] ?? $src['expires_at'] ?? '')),
            'paid_at' => trim((string)($src['paid_at'] ?? '')),
            'raw' => $src,
        ];
    }

    public static function normalizeInquiryData(array $decoded): array
    {
        $src = (isset($decoded['data']) && is_array($decoded['data'])) ? $decoded['data'] : $decoded;
        $merchant = is_array($src['merchant'] ?? null) ? $src['merchant'] : $src;

        $amount = (int)($src['amount'] ?? $src['nominal'] ?? 0);
        $fee = (int)($src['fee'] ?? $src['admin_fee'] ?? $src['biaya_admin'] ?? 0);
        $total = (int)($src['total'] ?? $src['total_amount'] ?? $src['total_debit'] ?? ($amount > 0 ? $amount + $fee : 0));
        $typeRaw = strtolower(trim((string)($src['qris_type'] ?? $src['type'] ?? ($amount > 0 ? 'dynamic' : 'static'))));
        $isDynamic = $typeRaw === 'dynamic' || $typeRaw === 'dinamis' || !empty($src['is_dynamic']);

        return [
            'merchant_name' => trim((string)($merchant['merchant_name'] ?? $merchant['name'] ?? $src['merchant_name'] ?? 'Merchant QRIS')),
            'merchant_nmid' => trim((string)($merchant['nmid'] ?? $merchant['merchant_nmid'] ?? $src['nmid'] ?? '')),
            'merchant_city' => trim((string)($merchant['merchant_city'] ?? $merchant['city'] ?? $src['merchant_city'] ?? '')),
            'qris_type' => $isDynamic ? 'dynamic' : 'static',
            'is_amount_editable' => !$isDynamic,
            'amount' => $amount,
            'fee' => max(0, $fee),
            'total' => max(0, $total),
            'min_amount' => (int)($src['min_amount'] ?? 1000),
            'max_amount' => (int)($src['max_amount'] ?? 2000000),
            'valid' => isset($src['valid']) ? (bool)$src['valid'] : true,
            'raw' => $src,
        ];
    }

    public static function normalizeTransferData(array $decoded): array
    {
        $src = (isset($decoded['data']) && is_array($decoded['data'])) ? $decoded['data'] : $decoded;
        $statusRaw = strtolower(trim((string)($src['status'] ?? $src['transfer_status'] ?? 'processing')));
        $normStatus = match ($statusRaw) {
            'success', 'paid', 'completed', 'settled', 'done' => 'success',
            'failed', 'rejected', 'error', 'cancelled', 'canceled', 'expired' => 'failed',
            default => 'processing',
        };
        $amount = (int)($src['amount'] ?? 0);
        $fee = max(0, (int)($src['fee'] ?? $src['admin_fee'] ?? 0));
        $total = (int)($src['total'] ?? $src['total_amount'] ?? $src['total_deducted'] ?? ($amount + $fee));

        return [
            'uuid' => trim((string)($src['uuid'] ?? $src['id'] ?? $src['transfer_id'] ?? '')),
            'client_ref' => trim((string)($src['client_ref'] ?? $src['reference'] ?? '')),
            'status_raw' => $statusRaw,
            'status' => $normStatus,
            'amount' => $amount,
            'fee' => $fee,
            'total' => $total,
            'rrn' => trim((string)($src['rrn'] ?? $src['retrieval_reference_number'] ?? '')),
            'reference_number' => trim((string)($src['reference_number'] ?? $src['ref_no'] ?? '')),
            'merchant_name' => trim((string)($src['merchant_name'] ?? '')),
            'merchant_nmid' => trim((string)($src['nmid'] ?? $src['merchant_nmid'] ?? '')),
            'failure_reason' => trim((string)($src['failure_reason'] ?? $src['error_message'] ?? $src['message'] ?? '')),
            'paid_at' => trim((string)($src['paid_at'] ?? $src['completed_at'] ?? '')),
            'raw' => $src,
        ];
    }

    private static function interpretConnectionProbe(array $res, string $label): array
    {
        $code = (int)($res['http_code'] ?? 0);
        if ($code === 401 || $code === 403) {
            return [
                'ok' => false,
                'http_code' => $code,
                'message' => "Koneksi ke {$label} terhubung, tetapi API Key ditolak (HTTP {$code}). Periksa Bearer API Key Anda.",
            ];
        }
        if ($code >= 200 && $code < 500 && empty($res['curl_error'])) {
            return [
                'ok' => true,
                'http_code' => $code,
                'message' => "Koneksi HTTPS ke {$label} berhasil & API Key terverifikasi (HTTP {$code}).",
            ];
        }
        return [
            'ok' => false,
            'http_code' => $code,
            'message' => $res['message'] ?: ("Gagal menghubungi server {$label} (HTTP {$code})."),
        ];
    }

    private static function request(string $method, string $url, string $apiKey, ?array $payload = null, int $timeoutSec = 25, array $extraHeaders = []): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'http_code' => 0, 'curl_error' => 'missing_curl', 'message' => 'Ekstensi PHP cURL belum aktif di server hosting.'];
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
                'curl_error' => $err ?: 'timeout',
                'is_ambiguous' => true,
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
            'is_ambiguous' => ($code >= 500 || $code === 429),
            'message' => $msg,
            'data' => $decoded,
            'raw' => (string)$raw,
        ];
    }
}
