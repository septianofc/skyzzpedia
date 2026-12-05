<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - OkeConnect H2H Server-Side Integration
 * Supports SIGN mode and PIN+PASSWORD mode over HTTPS GET.
 * Includes strict response parsing with safe PENDING_REVIEW fallback
 * (never auto-refunds unrecognized provider messages).
 */
class OkeConnectService
{
    private const ALLOWED_HOSTS = ['h2h.okeconnect.com'];

    public static function getConfig(PDO $pdo): array
    {
        $stmt = $pdo->prepare("SELECT * FROM provider_configs WHERE provider_code = 'okeconnect' LIMIT 1");
        $stmt->execute();
        $cfg = $stmt->fetch();
        if (!$cfg) {
            throw new RuntimeException('Konfigurasi provider OkeConnect tidak ditemukan.');
        }
        return $cfg;
    }

    public static function checkBalance(PDO $pdo): array
    {
        $cfg = self::getConfig($pdo);
        $baseUrl = rtrim($cfg['base_url'] ?: 'https://h2h.okeconnect.com/trx', '/');
        Security::assertExternalProviderUrl($baseUrl, self::ALLOWED_HOSTS);

        $balanceUrl = str_ends_with($baseUrl, '/balance') ? $baseUrl : $baseUrl . '/balance';
        $params = [
            'memberID' => $cfg['member_id'],
            'pin'      => $cfg['pin'],
            'password' => $cfg['password_val'],
        ];

        $masked = $balanceUrl . '?memberID=' . urlencode((string)$cfg['member_id']) . '&pin=****&password=****';
        $res = self::httpGet($balanceUrl . '?' . http_build_query($params));

        self::logProvider($pdo, 'check_balance', null, $masked, $res['body'], $res['http_code']);

        $parsedBalance = self::parseBalanceResponse($res['body']);
        $ok = $res['http_code'] === 200 && $parsedBalance !== null;

        $pdo->prepare(
            "UPDATE provider_configs
             SET last_balance = :bal, connection_status = :st, last_checked_at = NOW()
             WHERE provider_code = 'okeconnect'"
        )->execute([
            ':bal' => $parsedBalance,
            ':st'  => $ok ? 'connected' : 'failed',
        ]);

        return [
            'connected' => $ok,
            'balance' => $parsedBalance,
            'http_code' => $res['http_code'],
            'raw_response' => $res['body'],
            'message' => $ok
                ? 'Koneksi OkeConnect berhasil. Saldo: Rp ' . number_format((float)$parsedBalance, 0, ',', '.')
                : 'Gagal memverifikasi saldo OkeConnect. Periksa Member ID, PIN, atau Password.',
        ];
    }

    public static function sendTransaction(PDO $pdo, array $trx, array $product): array
    {
        $cfg = self::getConfig($pdo);
        $baseUrl = rtrim($cfg['base_url'] ?: 'https://h2h.okeconnect.com/trx', '/');
        Security::assertExternalProviderUrl($baseUrl, self::ALLOWED_HOSTS);

        $params = [
            'product'  => $product['provider_product_code'],
            'dest'     => $trx['destination'],
            'refID'    => $trx['ref_id'],
            'memberID' => $cfg['member_id'],
        ];

        if (($cfg['auth_mode'] ?? 'sign') === 'sign' && !empty($cfg['api_key_or_sign'])) {
            $params['sign'] = $cfg['api_key_or_sign'];
        } else {
            $params['pin'] = $cfg['pin'];
            $params['password'] = $cfg['password_val'];
        }

        $masked = $baseUrl . '?product=' . urlencode($params['product'])
            . '&dest=' . urlencode($params['dest'])
            . '&refID=' . urlencode($params['refID'])
            . '&memberID=' . urlencode((string)$cfg['member_id'])
            . '&auth=****';

        // Sandbox simulation mode when provider credentials are not configured yet
        if ((int)$cfg['sandbox_mode'] === 1 && empty($cfg['member_id'])) {
            $sn = 'SN-SANDBOX-' . strtoupper(bin2hex(random_bytes(5)));
            $raw = "R#{$trx['ref_id']} {$params['product']}.{$params['dest']} SUKSES. SN/Ref: {$sn} Saldo Rp 1.500.000";
            self::logProvider($pdo, 'trx_sandbox', $trx['ref_id'], $masked, $raw, 200);
            return self::parseTransactionResponse($raw);
        }

        $res = self::httpGet($baseUrl . '?' . http_build_query($params));
        self::logProvider($pdo, 'trx', $trx['ref_id'], $masked, $res['body'], $res['http_code']);

        if ($res['http_code'] !== 200 || trim($res['body']) === '') {
            return [
                'status' => 'pending_review',
                'provider_status' => 'http_error',
                'serial_number' => null,
                'customer_message' => 'Transaksi sedang dicek sistem karena gangguan jaringan provider.',
                'raw' => $res['body'],
            ];
        }

        return self::parseTransactionResponse($res['body']);
    }

    public static function parseBalanceResponse(string $raw): ?int
    {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }
        if (preg_match('/(gagal|salah|invalid|blocked|unauthorized|ditolak|error)/i', $clean)) {
            return null;
        }
        // Match plain integer or "Saldo: Rp 1.234.567" or JSON {"saldo": 12345}
        if (preg_match('/^\d+$/', $clean)) {
            return (int)$clean;
        }
        if (preg_match('/saldo[^0-9]*([0-9][0-9.,]*)/i', $clean, $m)) {
            $digits = preg_replace('/[^0-9]/', '', $m[1]);
            return $digits !== '' ? (int)$digits : null;
        }
        $json = json_decode($clean, true);
        if (is_array($json) && isset($json['balance']) && is_numeric($json['balance'])) {
            return (int)$json['balance'];
        }
        return null;
    }

    public static function parseTransactionResponse(string $raw): array
    {
        $lower = strtolower($raw);
        $sn = null;
        if (preg_match('/(?:sn\/ref|sn|token|ref)\s*[:=\-]?\s*([A-Za-z0-9\/\-\.]{5,80})/i', $raw, $m)) {
            $sn = trim($m[1], ' .;,');
        }

        if (preg_match('/\b(sukses|berhasil|success)\b/i', $lower)) {
            return [
                'status' => 'success',
                'provider_status' => 'success',
                'serial_number' => $sn,
                'customer_message' => $sn ? "Transaksi berhasil. SN: {$sn}" : 'Transaksi berhasil diproses.',
                'raw' => $raw,
            ];
        }

        if (preg_match('/(saldo tidak cukup|saldo kurang|insufficient)/i', $lower)) {
            return [
                'status' => 'failed',
                'provider_status' => 'provider_low_balance',
                'serial_number' => null,
                'customer_message' => 'Stok/saldo provider sedang habis. Dana akan dikembalikan ke saldo Anda.',
                'raw' => $raw,
            ];
        }

        if (preg_match('/(nomor tujuan salah|nomor salah|invalid dest|tujuan tidak valid|gagal|failed|ditolak|gangguan|kosong|closed)/i', $lower)) {
            return [
                'status' => 'failed',
                'provider_status' => 'failed',
                'serial_number' => null,
                'customer_message' => 'Transaksi gagal diproses oleh provider. Periksa nomor tujuan atau coba produk lain.',
                'raw' => $raw,
            ];
        }

        if (preg_match('/(pending|sedang diproses|akan diproses|menunggu jawaban|antrian|duplikat|sudah pernah)/i', $lower)) {
            return [
                'status' => 'pending',
                'provider_status' => 'pending',
                'serial_number' => $sn,
                'customer_message' => 'Transaksi sedang diproses oleh provider. Mohon tunggu beberapa saat.',
                'raw' => $raw,
            ];
        }

        // Safe fallback: NEVER auto-refund unknown response format
        return [
            'status' => 'pending_review',
            'provider_status' => 'unknown_response',
            'serial_number' => $sn,
            'customer_message' => 'Transaksi sedang ditinjau otomatis oleh admin.',
            'raw' => $raw,
        ];
    }

    private static function httpGet(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'SkyzzPedia-H2H/1.0',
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
            ':p' => 'okeconnect',
            ':a' => $action,
            ':r' => $refId,
            ':req' => $maskedReq,
            ':resp' => mb_substr($rawResp, 0, 4000),
            ':code' => $httpCode,
        ]);
    }
}
