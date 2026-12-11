<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - OkeConnect H2H Service (Production cPanel PHP cURL)
 * Supports auth modes (sign / password), balance check, product sync, order execution, and status check.
 */
class OkeConnectService
{
    private const ALLOWED_HOSTS = ['h2h.okeconnect.com'];

    public static function getConfig(PDO $pdo): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM providers WHERE provider_code = "okeconnect" LIMIT 1');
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

        if ((int)$cfg['sandbox_mode'] === 1 || trim((string)$cfg['member_id']) === '') {
            $pdo->prepare('UPDATE providers SET connection_status = "sandbox_ok", last_checked_at = NOW() WHERE id = :id')
                ->execute([':id' => $cfg['id']]);
            return [
                'ok' => true,
                'sandbox' => true,
                'balance' => (int)($cfg['last_balance'] ?? 0),
                'message' => 'Mode Sandbox aktif. Isi Member ID & Signature/Password lalu nonaktifkan sandbox untuk koneksi H2H live.',
            ];
        }

        $query = [
            'memberID' => $cfg['member_id'],
            'pin' => $cfg['pin'],
            'password' => $cfg['password_val'],
        ];
        if (($cfg['auth_mode'] ?? 'sign') === 'sign' && trim((string)$cfg['api_key_or_sign']) !== '') {
            $query['sign'] = $cfg['api_key_or_sign'];
        }

        $res = self::httpGet($baseUrl . '/trx/balance?' . http_build_query($query));
        $parsedBalance = null;
        if (preg_match('/Saldo[^0-9]*([0-9\.,]+)/i', $res['body'], $m)) {
            $parsedBalance = (int)preg_replace('/[^0-9]/', '', $m[1]);
        }

        $ok = $res['http_code'] >= 200 && $res['http_code'] < 300 && $res['curl_error'] === '';
        $pdo->prepare(
            'UPDATE providers SET connection_status = :st, last_balance = COALESCE(:bal, last_balance), last_checked_at = NOW() WHERE id = :id'
        )->execute([
            ':st' => $ok ? 'connected' : 'error',
            ':bal' => $parsedBalance,
            ':id' => $cfg['id'],
        ]);

        if (!$ok) {
            Security::logError($pdo, 'okeconnect_balance', $res['curl_error'] ?: ('HTTP ' . $res['http_code']), ['body' => mb_substr($res['body'], 0, 400)]);
        }

        return [
            'ok' => $ok,
            'sandbox' => false,
            'balance' => $parsedBalance,
            'http_code' => $res['http_code'],
            'raw' => mb_substr($res['body'], 0, 500),
            'message' => $ok ? 'Koneksi OkeConnect H2H berhasil' : ('Gagal menghubungi OkeConnect: ' . ($res['curl_error'] ?: 'HTTP ' . $res['http_code'])),
        ];
    }

    public static function fetchProducts(PDO $pdo, array $cfg): array
    {
        $baseUrl = rtrim((string)$cfg['base_url'], '/');
        Security::assertExternalProviderUrl($baseUrl, self::ALLOWED_HOSTS);

        $url = 'https://h2h.okeconnect.com/harga/json?id=905ccd028329b0a&produk=all';
        $res = self::httpGet($url, 25);
        if ($res['curl_error'] !== '' || $res['http_code'] >= 400) {
            Security::logError($pdo, 'okeconnect_sync', $res['curl_error'] ?: ('HTTP ' . $res['http_code']));
            return ['ok' => false, 'synced' => 0, 'message' => 'Gagal mengambil daftar harga OkeConnect'];
        }

        $decoded = json_decode($res['body'], true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'synced' => 0, 'message' => 'Format daftar produk OkeConnect tidak valid'];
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
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }
            $sku = trim((string)($item['kode'] ?? $item['code'] ?? ''));
            $name = trim((string)($item['keterangan'] ?? $item['produk'] ?? $item['name'] ?? ''));
            $price = (int)preg_replace('/[^0-9]/', '', (string)($item['harga'] ?? $item['price'] ?? '0'));
            if ($sku === '' || $name === '' || $price <= 0) {
                continue;
            }
            $statusRaw = strtolower((string)($item['status'] ?? '1'));
            $sellerStatus = in_array($statusRaw, ['1', 'aktif', 'active', 'open', 'tersedia'], true) ? 'active' : 'empty';
            $stmt->execute([
                ':pid' => $cfg['id'],
                ':sku' => mb_substr($sku, 0, 80),
                ':name' => mb_substr($name, 0, 160),
                ':cat' => mb_substr((string)($item['kategori'] ?? $item['category'] ?? 'PPOB'), 0, 80),
                ':brand' => mb_substr((string)($item['provider'] ?? $item['brand'] ?? 'OkeConnect'), 0, 80),
                ':cap' => $price,
                ':st' => $sellerStatus,
                ':raw' => json_encode($item, JSON_UNESCAPED_UNICODE),
            ]);
            $count++;
        }

        return ['ok' => true, 'synced' => $count, 'message' => "Sinkronisasi {$count} produk OkeConnect selesai"];
    }

    public static function createOrder(PDO $pdo, array $cfg, string $refId, string $sku, string $destination): array
    {
        $baseUrl = rtrim((string)$cfg['base_url'], '/');
        Security::assertExternalProviderUrl($baseUrl, self::ALLOWED_HOSTS);

        if ((int)$cfg['sandbox_mode'] === 1 || trim((string)$cfg['member_id']) === '') {
            return [
                'status' => 'pending_review',
                'provider_trx_id' => 'OKE-SBX-' . strtoupper(bin2hex(random_bytes(4))),
                'serial_number' => null,
                'message' => 'Transaksi masuk antrean sandbox OkeConnect. Nonaktifkan mode sandbox & lengkapi kredensial untuk kirim live.',
                'raw' => json_encode(['sandbox' => true, 'ref_id' => $refId, 'sku' => $sku, 'dest' => $destination]),
            ];
        }

        $params = [
            'product' => $sku,
            'dest' => $destination,
            'refID' => $refId,
            'memberID' => $cfg['member_id'],
            'pin' => $cfg['pin'],
        ];
        if (($cfg['auth_mode'] ?? 'sign') === 'sign' && trim((string)$cfg['api_key_or_sign']) !== '') {
            $params['sign'] = $cfg['api_key_or_sign'];
        } else {
            $params['password'] = $cfg['password_val'];
        }

        $res = self::httpGet($baseUrl . '/trx?' . http_build_query($params), 25);
        return self::parseTrxResponse($pdo, $res, $refId);
    }

    public static function checkStatus(PDO $pdo, array $cfg, string $refId, string $sku, string $destination): array
    {
        $baseUrl = rtrim((string)$cfg['base_url'], '/');
        Security::assertExternalProviderUrl($baseUrl, self::ALLOWED_HOSTS);

        if ((int)$cfg['sandbox_mode'] === 1 || trim((string)$cfg['member_id']) === '') {
            return ['status' => 'pending_review', 'serial_number' => null, 'message' => 'Transaksi masih dalam mode sandbox', 'raw' => ''];
        }

        $params = [
            'memberID' => $cfg['member_id'],
            'product' => $sku,
            'dest' => $destination,
            'refID' => $refId,
            'pin' => $cfg['pin'],
            'password' => $cfg['password_val'],
            'check' => '1',
        ];
        $res = self::httpGet($baseUrl . '/trx?' . http_build_query($params), 20);
        return self::parseTrxResponse($pdo, $res, $refId);
    }

    private static function parseTrxResponse(PDO $pdo, array $res, string $refId): array
    {
        if ($res['curl_error'] !== '' || $res['http_code'] >= 500) {
            Security::logError($pdo, 'okeconnect_trx', $res['curl_error'] ?: ('HTTP ' . $res['http_code']), ['ref_id' => $refId]);
            return [
                'status' => 'pending',
                'provider_trx_id' => null,
                'serial_number' => null,
                'message' => 'Menunggu konfirmasi server provider',
                'raw' => mb_substr($res['body'], 0, 1000),
            ];
        }

        $body = trim($res['body']);
        $lower = strtolower($body);
        $sn = null;
        if (preg_match('/SN[:\s]*([^\s,.;]+)/i', $body, $m)) {
            $sn = trim($m[1]);
        }

        if (str_contains($lower, 'gagal') || str_contains($lower, 'salah') || str_contains($lower, 'saldo tidak cukup') || str_contains($lower, 'dibatalkan') || str_contains($lower, 'failed')) {
            $status = 'failed';
        } elseif (str_contains($lower, 'sukses') || str_contains($lower, 'berhasil')) {
            $status = 'success';
        } else {
            $status = 'pending';
        }

        return [
            'status' => $status,
            'provider_trx_id' => $refId,
            'serial_number' => $sn,
            'message' => mb_substr($body, 0, 240),
            'raw' => mb_substr($body, 0, 1000),
        ];
    }

    private static function httpGet(string $url, int $timeout = 20): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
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
