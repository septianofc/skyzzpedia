<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — IP & CIDR Access Control (MotaZR Callback IP Whitelist & Firewall)
 */
class IpAccessControl
{
    /**
     * Parses a multi-line or comma-separated list of IPv4, IPv6, and CIDR rules.
     * Supports optional comments starting with # or // after whitespace.
     */
    public static function parseAllowlist(string $raw): array
    {
        $lines = preg_split('/[\r\n,;]+/', $raw) ?: [];
        $valid = [];
        foreach ($lines as $line) {
            $clean = trim($line);
            if ($clean === '') {
                continue;
            }
            $clean = preg_replace('/\s*(#|\/\/).*$/', '', $clean) ?? $clean;
            $clean = trim($clean);
            if ($clean === '') {
                continue;
            }
            if (self::isValidRule($clean)) {
                $valid[] = $clean;
            }
        }
        return array_values(array_unique($valid));
    }

    public static function isValidRule(string $rule): bool
    {
        if (filter_var($rule, FILTER_VALIDATE_IP)) {
            return true;
        }
        if (!str_contains($rule, '/')) {
            return false;
        }
        [$net, $maskStr] = explode('/', $rule, 2);
        if (!ctype_digit($maskStr)) {
            return false;
        }
        $bits = (int)$maskStr;
        if (filter_var($net, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $bits >= 0 && $bits <= 32;
        }
        if (filter_var($net, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return $bits >= 0 && $bits <= 128;
        }
        return false;
    }

    public static function matchesCidr(string $ip, string $rule): bool
    {
        $cleanIp = trim($ip);
        $cleanRule = trim($rule);
        if ($cleanIp === '' || $cleanRule === '') {
            return false;
        }

        if (!str_contains($cleanRule, '/')) {
            $ipBin = @inet_pton($cleanIp);
            $ruleBin = @inet_pton($cleanRule);
            return $ipBin !== false && $ruleBin !== false && hash_equals($ipBin, $ruleBin);
        }

        [$net, $maskStr] = explode('/', $cleanRule, 2);
        if (!ctype_digit($maskStr)) {
            return false;
        }
        $bits = (int)$maskStr;
        $ipBin = @inet_pton($cleanIp);
        $netBin = @inet_pton($net);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) {
            return false;
        }
        $maxBits = strlen($ipBin) * 8;
        if ($bits < 0 || $bits > $maxBits) {
            return false;
        }
        $fullBytes = intdiv($bits, 8);
        $remBits = $bits % 8;
        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($netBin, 0, $fullBytes)) {
            return false;
        }
        if ($remBits > 0) {
            $mask = (0xFF << (8 - $remBits)) & 0xFF;
            if ((ord($ipBin[$fullBytes]) & $mask) !== (ord($netBin[$fullBytes]) & $mask)) {
                return false;
            }
        }
        return true;
    }

    public static function isIpAllowed(string $ip, string $rawAllowlist): bool
    {
        $trimmed = trim($rawAllowlist);
        if ($trimmed === '') {
            return true;
        }
        $rules = self::parseAllowlist($trimmed);
        if (empty($rules)) {
            return false;
        }
        foreach ($rules as $rule) {
            if (self::matchesCidr($ip, $rule)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Enforces MotaZR webhook source IP allowlist before trusting payload or processing settlement.
     */
    public static function assertMotazrWebhookIpAllowed(PDO $pdo, array $cfg, string $event = '', string $delivery = '', string $gateway = 'motazr'): string
    {
        $clientIp = Security::clientIp();
        $allowlist = (string)($cfg['allowed_ips'] ?? '');
        if (self::isIpAllowed($clientIp, $allowlist)) {
            return $clientIp;
        }

        $gw = preg_replace('/[^a-z0-9_-]/', '', strtolower($gateway)) ?: 'motazr';
        $msg = 'IP pengirim callback pembayaran tidak diizinkan (' . $clientIp . ').';
        $delTrim = trim($delivery);
        try {
            $pdo->prepare(
                'INSERT INTO payment_webhook_logs (gateway, event_name, delivery_id, uuid, client_ref, signature_valid, process_status, headers_json, payload_json, error_message)
                 VALUES (:gw, :ev, :del, "", "", 0, "ip_rejected", :hdr, "", :err)'
            )->execute([
                ':gw' => mb_substr($gw, 0, 40),
                ':ev' => mb_substr($event ?: 'unknown', 0, 64),
                ':del' => $delTrim !== '' ? mb_substr($delTrim, 0, 120) : null,
                ':hdr' => json_encode([
                    'client_ip' => $clientIp,
                    'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? '',
                    'cf_connecting_ip' => $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
                ], JSON_UNESCAPED_SLASHES),
                ':err' => mb_substr($msg, 0, 250),
            ]);
        } catch (Throwable) {
        }

        Security::logSecurityEvent($pdo, null, 'webhook', $gw . '_ip_blocked', 'block', [
            'gateway' => $gw,
            'client_ip' => $clientIp,
            'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? '',
            'event' => $event,
            'delivery' => $delivery,
        ]);

        Response::error($msg, 'MOTAZR_IP_NOT_ALLOWED', 403);
    }
}
