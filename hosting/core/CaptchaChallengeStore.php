<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Signed Single-Use Turnstile Gate Tickets & Short-Lived reCAPTCHA v3 Passes
 */
class CaptchaChallengeStore
{
    private static function secret(): string
    {
        return (string)(Database::config()['security']['token_secret'] ?? 'skyzz-default-secret');
    }

    private static function b64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function b64UrlDecode(string $b64): ?string
    {
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $raw = base64_decode(strtr($b64, '-_', '+/'), true);
        return is_string($raw) ? $raw : null;
    }

    public static function signDwellToken(string $purpose, string $ip, int $ts): string
    {
        return hash_hmac('sha256', 'dwell|' . $purpose . '|' . $ip . '|' . $ts, self::secret());
    }

    public static function verifyDwellToken(string $purpose, string $ip, int $ts, string $sig, int $minAgeSec = 1, int $maxAgeSec = 1800): bool
    {
        if ($ts <= 0 || $sig === '') {
            return false;
        }
        $age = time() - $ts;
        if ($age < $minAgeSec || $age > $maxAgeSec) {
            return false;
        }
        $expected = self::signDwellToken($purpose, $ip, $ts);
        return hash_equals($expected, $sig);
    }

    /**
     * Issues a single-use IP-bound Turnstile gate ticket stored in rate_limits for atomic burn-on-use.
     */
    public static function issueGateTicket(PDO $pdo, string $purpose, string $ip, int $ttlSeconds = 300): string
    {
        $nonce = bin2hex(random_bytes(16));
        $bucket = 'gt:' . $nonce;
        $pdo->prepare(
            'INSERT INTO rate_limits (bucket_key, hit_count, window_start) VALUES (:k, 1, NOW())'
        )->execute([':k' => $bucket]);

        if (random_int(1, 50) === 1) {
            try {
                $pdo->exec("DELETE FROM rate_limits WHERE bucket_key LIKE 'gt:%' AND window_start < DATE_SUB(NOW(), INTERVAL 20 MINUTE)");
            } catch (Throwable) {
            }
        }

        $payload = json_encode([
            'n' => $nonce,
            'p' => $purpose,
            'ip' => $ip,
            'exp' => time() + max(30, $ttlSeconds),
        ], JSON_UNESCAPED_SLASHES);
        $b64 = self::b64UrlEncode((string)$payload);
        $sig = self::b64UrlEncode(hash_hmac('sha256', 'gt|' . $b64, self::secret(), true));
        return $b64 . '.' . $sig;
    }

    /**
     * Validates and atomically consumes a single-use gate_ticket.
     */
    public static function consumeGateTicket(PDO $pdo, string $ticket, string $expectedPurpose, string $ip): array
    {
        $clean = trim($ticket);
        if ($clean === '' || !str_contains($clean, '.')) {
            return ['ok' => false, 'reason' => 'Tiket Gerbang Turnstile tidak tersedia.'];
        }
        [$b64, $sig] = explode('.', $clean, 2);
        $expectedSig = self::b64UrlEncode(hash_hmac('sha256', 'gt|' . $b64, self::secret(), true));
        if (!hash_equals($expectedSig, $sig)) {
            return ['ok' => false, 'reason' => 'Tanda tangan tiket Gerbang Turnstile tidak valid.'];
        }
        $json = self::b64UrlDecode($b64);
        $data = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($data) || empty($data['n']) || empty($data['exp'])) {
            return ['ok' => false, 'reason' => 'Payload tiket Gerbang Turnstile rusak.'];
        }
        if ((int)$data['exp'] < time()) {
            return ['ok' => false, 'reason' => 'Tiket Gerbang Turnstile kedaluwarsa. Selesaikan ulang verifikasi.'];
        }
        $purpose = (string)($data['p'] ?? '');
        if ($expectedPurpose !== '' && $purpose !== $expectedPurpose && $purpose !== 'auth') {
            return ['ok' => false, 'reason' => 'Tujuan tiket Gerbang Turnstile tidak sesuai.'];
        }
        $boundIp = (string)($data['ip'] ?? '');
        if ($boundIp !== '' && $ip !== '' && !hash_equals($boundIp, $ip)) {
            return ['ok' => false, 'reason' => 'IP pengirim tidak cocok dengan tiket Gerbang Turnstile.'];
        }

        $bucket = 'gt:' . preg_replace('/[^a-f0-9]/', '', (string)$data['n']);
        $del = $pdo->prepare('DELETE FROM rate_limits WHERE bucket_key = :k LIMIT 1');
        $del->execute([':k' => $bucket]);
        if ($del->rowCount() !== 1) {
            return ['ok' => false, 'reason' => 'Tiket Gerbang Turnstile sudah pernah digunakan (anti-replay).'];
        }
        return ['ok' => true, 'purpose' => $purpose];
    }

    /**
     * Issues a short-lived IP-bound reCAPTCHA v3 pass token for subsequent GET/POST form navigation.
     */
    public static function issueRecaptchaPass(float $score, string $ip, int $ttlSeconds = 180): string
    {
        $payload = json_encode([
            'sc' => round($score, 2),
            'ip' => $ip,
            'exp' => time() + max(30, $ttlSeconds),
        ], JSON_UNESCAPED_SLASHES);
        $b64 = self::b64UrlEncode((string)$payload);
        $sig = self::b64UrlEncode(hash_hmac('sha256', 'rcp|' . $b64, self::secret(), true));
        return $b64 . '.' . $sig;
    }

    public static function verifyRecaptchaPass(string $pass, string $ip): bool
    {
        $clean = trim($pass);
        if ($clean === '' || !str_contains($clean, '.')) {
            return false;
        }
        [$b64, $sig] = explode('.', $clean, 2);
        $expectedSig = self::b64UrlEncode(hash_hmac('sha256', 'rcp|' . $b64, self::secret(), true));
        if (!hash_equals($expectedSig, $sig)) {
            return false;
        }
        $json = self::b64UrlDecode($b64);
        $data = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($data) || (int)($data['exp'] ?? 0) < time()) {
            return false;
        }
        $boundIp = (string)($data['ip'] ?? '');
        if ($boundIp !== '' && $ip !== '' && !hash_equals($boundIp, $ip)) {
            return false;
        }
        return true;
    }
}
