<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Digiflazz H2H Service (Production cPanel PHP cURL)
 * Supports balance check, price-list product sync, prepaid order execution, status check, and HMAC webhook verification.
 */
class DigiflazzService
{
    private const ALLOWED_HOSTS = ['api.digiflazz.com'];

    public static function getConfig(PDO $pdo): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM providers WHERE provider_code = "digiflazz" LIMIT 1');
        $stmt->execute();
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        foreach (['api_key_or_sign', 'pin', 'password_val', 'webhook_secret'] as $secCol) {
            if (isset($row[$secCol]) && is_string($row[$secCol])) {
                $row[$secCol] = Security::unsealSettingValue($row[$secCol]);
            }
        }
        return $row;
    }

    public static function checkBalance(PDO $pdo, array $cfg): array
    {
        $baseUrl = rtrim((string)$cfg['base_url'], '/');
        Security::assertExternalProviderUrl($baseUrl, self::ALLOWED_HOSTS);

        if ((int)$cfg['sandbox_mode'] === 1 || trim((string)$cfg['username']) === '' || trim((string)$cfg['api_key_or_sign']) === '') {
            $pdo->prepare('UPDATE providers SET connection_status = "sandbox_ok", last_checked_at = NOW() WHERE id = :id')
                ->execute([':id' => $cfg['id']]);
            return [
                'ok' => true,
                'sandbox' => true,
                'balance' => (int)($cfg['last_balance'] ?? 0),
                'message' => 'Mode Sandbox aktif. Lengkapi Username & API Key Digiflazz untuk cek saldo live.',
            ];
        }

        $payload = [
            'cmd' => 'deposit',
            'username' => $cfg['username'],
            'sign' => md5($cfg['username'] . $cfg['api_key_or_sign'] . 'depo'),
        ];
        $res = self::httpPostJson($baseUrl . '/cek-saldo', $payload);
        $decoded = json_decode($res['body'], true);
        $deposit = isset($decoded['data']['deposit']) ? (int)$decoded['data']['deposit'] : null;
        $ok = $res['http_code'] >= 200 && $res['http_code'] < 300 && $deposit !== null;

        $pdo->prepare(
            'UPDATE providers SET connection_status = :st, last_balance = COALESCE(:bal, last_balance), last_checked_at = NOW() WHERE id = :id'
        )->execute([
            ':st' => $ok ? 'connected' : 'error',
            ':bal' => $deposit,
            ':id' => $cfg['id'],
        ]);

        if (!$ok) {
            Security::logError($pdo, 'digiflazz_balance', $res['curl_error'] ?: ('HTTP ' . $res['http_code']), ['body' => mb_substr($res['body'], 0, 400)]);
        }

        return [
            'ok' => $ok,
            'sandbox' => false,
            'balance' => $deposit,
            'http_code' => $res['http_code'],
            'message' => $ok ? 'Koneksi Digiflazz berhasil' : ($decoded['data']['message'] ?? 'Gagal mengecek saldo Digiflazz'),
        ];
    }

    public static function fetchProducts(PDO $pdo, array $cfg): array
    {
        $baseUrl = rtrim((string)$cfg['base_url'], '/');
        Security::assertExternalProviderUrl($baseUrl, self::ALLOWED_HOSTS);

        if (trim((string)$cfg['username']) === '' || trim((string)$cfg['api_key_or_sign']) === '') {
            return ['ok' => false, 'synced' => 0, 'message' => 'Username dan API Key Digiflazz wajib diisi terlebih dahulu'];
        }

        $payload = [
            'cmd' => 'prepaid',
            'username' => $cfg['username'],
            'sign' => md5($cfg['username'] . $cfg['api_key_or_sign'] . 'pricelist'),
        ];
        $res = self::httpPostJson($baseUrl . '/price-list', $payload, 30);
        $decoded = json_decode($res['body'], true);
        $items = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];

        if (empty($items)) {
            Security::logError($pdo, 'digiflazz_sync', 'Empty or invalid price list', ['http' => $res['http_code'], 'body' => mb_substr($res['body'], 0, 400)]);
            return ['ok' => false, 'synced' => 0, 'message' => $decoded['data']['message'] ?? 'Daftar produk Digiflazz kosong atau kredensial salah'];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO provider_products (provider_id, provider_sku, product_name, category_label, brand_label, capital_price, seller_status, raw_json)
             VALUES (:pid, :sku, :name, :cat, :brand, :cap, :st, :raw)
             ON DUPLICATE KEY UPDATE
               product_name = VALUES(product_name),
               category_label = VALUES(category_label),
               brand_label = VALUES(brand_label),
               capital_price = VALUES(capital_price),
               seller_status = VALUES(seller_status),
               raw_json = VALUES(raw_json)'
        );

        $count = 0;
        foreach ($items as $item) {
            if (!is_array($item) || empty($item['buyer_sku_code'])) {
                continue;
            }
            $active = !empty($item['buyer_product_status']) && !empty($item['seller_product_status']);
            $stmt->execute([
                ':pid' => $cfg['id'],
                ':sku' => mb_substr((string)$item['buyer_sku_code'], 0, 80),
                ':name' => mb_substr((string)($item['product_name'] ?? $item['buyer_sku_code']), 0, 160),
                ':cat' => mb_substr((string)($item['category'] ?? 'PPOB'), 0, 80),
                ':brand' => mb_substr((string)($item['brand'] ?? 'Digiflazz'), 0, 80),
                ':cap' => max(0, (int)($item['price'] ?? 0)),
                ':st' => $active ? 'active' : 'empty',
                ':raw' => json_encode($item, JSON_UNESCAPED_UNICODE),
            ]);
            $count++;
        }

        return ['ok' => true, 'synced' => $count, 'message' => "Sinkronisasi {$count} produk Digiflazz selesai"];
    }

    public static function createOrder(PDO $pdo, array $cfg, string $refId, string $sku, string $destination): array
    {
        $baseUrl = rtrim((string)$cfg['base_url'], '/');
        Security::assertExternalProviderUrl($baseUrl, self::ALLOWED_HOSTS);

        if ((int)$cfg['sandbox_mode'] === 1 || trim((string)$cfg['username']) === '' || trim((string)$cfg['api_key_or_sign']) === '') {
            return [
                'status' => 'pending_review',
                'provider_trx_id' => 'DGF-SBX-' . strtoupper(bin2hex(random_bytes(4))),
                'serial_number' => null,
                'message' => 'Transaksi masuk antrean sandbox Digiflazz. Nonaktifkan mode sandbox untuk eksekusi live.',
                'raw' => json_encode(['sandbox' => true, 'ref_id' => $refId]),
            ];
        }

        $payload = [
            'username' => $cfg['username'],
            'buyer_sku_code' => $sku,
            'customer_no' => $destination,
            'ref_id' => $refId,
            'sign' => md5($cfg['username'] . $cfg['api_key_or_sign'] . $refId),
        ];

        $res = self::httpPostJson($baseUrl . '/transaction', $payload, 25);
        return self::parseResponse($pdo, $res, $refId);
    }

    public static function checkStatus(PDO $pdo, array $cfg, string $refId, string $sku, string $destination): array
    {
        return self::createOrder($pdo, $cfg, $refId, $sku, $destination);
    }

    public static function verifyWebhookSignature(string $rawBody, string $secret, string $headerSig): bool
    {
        if ($secret === '' || $headerSig === '') {
            return false;
        }
        $expected = 'sha1=' . hash_hmac('sha1', $rawBody, $secret);
        return hash_equals($expected, trim($headerSig));
    }

    private static function parseResponse(PDO $pdo, array $res, string $refId): array
    {
        if ($res['curl_error'] !== '' || $res['http_code'] >= 500) {
            Security::logError($pdo, 'digiflazz_trx', $res['curl_error'] ?: ('HTTP ' . $res['http_code']), ['ref_id' => $refId]);
            return [
                'status' => 'pending',
                'provider_trx_id' => null,
                'serial_number' => null,
                'message' => 'Menunggu konfirmasi Digiflazz',
                'raw' => mb_substr($res['body'], 0, 1000),
            ];
        }

        $decoded = json_decode($res['body'], true);
        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $rawStatus = strtolower((string)($data['status'] ?? 'pending'));
        $status = match ($rawStatus) {
            'sukses' => 'success',
            'gagal' => 'failed',
            default => 'pending',
        };

        return [
            'status' => $status,
            'provider_trx_id' => $data['ref_id'] ?? $refId,
            'serial_number' => !empty($data['sn']) ? (string)$data['sn'] : null,
            'message' => mb_substr((string)($data['message'] ?? 'Diproses Digiflazz'), 0, 240),
            'raw' => mb_substr($res['body'], 0, 1000),
        ];
    }

    private static function httpPostJson(string $url, array $payload, int $timeout = 20): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'SkyzzPedia-H2H/1.0',
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['http_code' => $code, 'body' => is_string($body) ? $body : '', 'curl_error' => $err];
    }
}
