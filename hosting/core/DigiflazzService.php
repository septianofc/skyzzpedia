<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Digiflazz H2H Server-Side Integration
 * Supports Check Balance, Price List Sync, Prepaid Transaction, and Webhook Verification.
 */
class DigiflazzService
{
    private const ALLOWED_HOSTS = ['api.digiflazz.com'];

    public static function getConfig(PDO $pdo): array
    {
        $stmt = $pdo->prepare("SELECT * FROM provider_configs WHERE provider_code = 'digiflazz' LIMIT 1");
        $stmt->execute();
        $cfg = $stmt->fetch();
        if (!$cfg) {
            throw new RuntimeException('Konfigurasi provider Digiflazz tidak ditemukan.');
        }
        return $cfg;
    }

    public static function checkBalance(PDO $pdo): array
    {
        $cfg = self::getConfig($pdo);
        $baseUrl = rtrim($cfg['base_url'] ?: 'https://api.digiflazz.com/v1', '/');
        Security::assertExternalProviderUrl($baseUrl, self::ALLOWED_HOSTS);

        $username = (string)$cfg['username'];
        $apiKey = (string)$cfg['api_key_or_sign'];
        $payload = [
            'cmd' => 'deposit',
            'username' => $username,
            'sign' => md5($username . $apiKey . 'depo'),
        ];

        $res = self::httpPostJson($baseUrl . '/cek-saldo', $payload);
        self::logProvider($pdo, 'check_balance', null, json_encode(['cmd' => 'deposit', 'username' => $username]), $res['body'], $res['http_code']);

        $json = json_decode($res['body'], true);
        $deposit = isset($json['data']['deposit']) && is_numeric($json['data']['deposit'])
            ? (int)$json['data']['deposit'] : null;
        $ok = $res['http_code'] === 200 && $deposit !== null;

        $pdo->prepare(
            "UPDATE provider_configs
             SET last_balance = :bal, connection_status = :st, last_checked_at = NOW()
             WHERE provider_code = 'digiflazz'"
        )->execute([
            ':bal' => $deposit,
            ':st'  => $ok ? 'connected' : 'failed',
        ]);

        return [
            'connected' => $ok,
            'balance' => $deposit,
            'http_code' => $res['http_code'],
            'raw_response' => $res['body'],
            'message' => $ok
                ? 'Koneksi Digiflazz berhasil. Saldo: Rp ' . number_format((float)$deposit, 0, ',', '.')
                : ($json['data']['message'] ?? 'Gagal memverifikasi akun Digiflazz. Periksa Username & API Key.'),
        ];
    }

    public static function sendTransaction(PDO $pdo, array $trx, array $product): array
    {
        $cfg = self::getConfig($pdo);
        $baseUrl = rtrim($cfg['base_url'] ?: 'https://api.digiflazz.com/v1', '/');
        Security::assertExternalProviderUrl($baseUrl, self::ALLOWED_HOSTS);

        $username = (string)$cfg['username'];
        $apiKey = (string)$cfg['api_key_or_sign'];

        if ((int)$cfg['sandbox_mode'] === 1 && $username === '') {
            $sn = 'DF-SANDBOX-' . strtoupper(bin2hex(random_bytes(5)));
            $raw = json_encode(['data' => ['ref_id' => $trx['ref_id'], 'status' => 'Sukses', 'sn' => $sn, 'message' => 'Transaksi Sukses (Sandbox)']]);
            self::logProvider($pdo, 'trx_sandbox', $trx['ref_id'], 'sandbox', (string)$raw, 200);
            return [
                'status' => 'success',
                'provider_status' => 'Sukses',
                'serial_number' => $sn,
                'customer_message' => "Transaksi berhasil. SN: {$sn}",
                'raw' => (string)$raw,
            ];
        }

        $payload = [
            'username' => $username,
            'buyer_sku_code' => $product['provider_product_code'],
            'customer_no' => $trx['destination'],
            'ref_id' => $trx['ref_id'],
            'sign' => md5($username . $apiKey . $trx['ref_id']),
            'testing' => (int)$cfg['sandbox_mode'] === 1,
        ];

        $res = self::httpPostJson($baseUrl . '/transaction', $payload);
        $maskedReq = json_encode(array_merge($payload, ['sign' => '****']));
        self::logProvider($pdo, 'trx', $trx['ref_id'], (string)$maskedReq, $res['body'], $res['http_code']);

        $json = json_decode($res['body'], true);
        $data = $json['data'] ?? null;
        if (!is_array($data)) {
            return [
                'status' => 'pending_review',
                'provider_status' => 'invalid_json',
                'serial_number' => null,
                'customer_message' => 'Transaksi sedang ditinjau oleh sistem.',
                'raw' => $res['body'],
            ];
        }

        $st = strtolower((string)($data['status'] ?? ''));
        $sn = !empty($data['sn']) ? (string)$data['sn'] : null;
        if ($st === 'sukses') {
            return [
                'status' => 'success',
                'provider_status' => 'Sukses',
                'serial_number' => $sn,
                'customer_message' => $sn ? "Transaksi berhasil. SN: {$sn}" : 'Transaksi berhasil diproses.',
                'raw' => $res['body'],
            ];
        }
        if ($st === 'gagal') {
            return [
                'status' => 'failed',
                'provider_status' => 'Gagal',
                'serial_number' => null,
                'customer_message' => (string)($data['message'] ?? 'Transaksi gagal diproses Digiflazz.'),
                'raw' => $res['body'],
            ];
        }
        return [
            'status' => 'pending',
            'provider_status' => (string)($data['status'] ?? 'Pending'),
            'serial_number' => $sn,
            'customer_message' => (string)($data['message'] ?? 'Transaksi sedang diproses.'),
            'raw' => $res['body'],
        ];
    }

    public static function verifyWebhookSignature(string $rawBody, string $signatureHeader, string $secret): bool
    {
        if ($secret === '' || $signatureHeader === '') {
            return false;
        }
        $expected = 'sha1=' . hash_hmac('sha1', $rawBody, $secret);
        return hash_equals($expected, $signatureHeader);
    }

    private static function httpPostJson(string $url, array $payload): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        return [
            'http_code' => $code,
            'body' => $body !== false ? (string)$body : ('CURL_ERROR: ' . $err),
        ];
    }

    private static function logProvider(PDO $pdo, string $action, ?string $refId, string $maskedReq, string $rawResp, int $httpCode): void
    {
        $pdo->prepare(
            'INSERT INTO provider_logs (provider_code, action, ref_id, request_masked, response_raw, http_code)
             VALUES (:p, :a, :r, :req, :resp, :code)'
        )->execute([
            ':p' => 'digiflazz',
            ':a' => $action,
            ':r' => $refId,
            ':req' => $maskedReq,
            ':resp' => mb_substr($rawResp, 0, 4000),
            ':code' => $httpCode,
        ]);
    }
}
