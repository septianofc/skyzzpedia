<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Hardened Outbound HTTP JSON Client
 */
class HttpClient
{
    public static function requestJson(
        string $method,
        string $url,
        ?array $payload = null,
        array $headers = [],
        int $timeoutSec = 15
    ): array {
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'status' => 0, 'body' => null, 'raw' => '', 'error' => 'cURL init failed'];
        }

        $hdrList = ['Accept: application/json'];
        if ($payload !== null) {
            $hdrList[] = 'Content-Type: application/json; charset=utf-8';
        }
        foreach ($headers as $k => $v) {
            $hdrList[] = is_int($k) ? (string)$v : ($k . ': ' . $v);
        }

        $opts = [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $hdrList,
            CURLOPT_CONNECTTIMEOUT => min(8, $timeoutSec),
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ];
        if ($payload !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        curl_setopt_array($ch, $opts);

        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return [
            'ok' => $status >= 200 && $status < 300,
            'status' => $status,
            'body' => is_array($decoded) ? $decoded : null,
            'raw' => is_string($raw) ? $raw : '',
            'error' => $err,
        ];
    }
}
