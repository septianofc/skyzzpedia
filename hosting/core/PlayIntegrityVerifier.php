<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Google Play Integrity & Installer Attribution Verifier
 * Works out-of-the-box on cPanel PHP 8.2 without external Composer dependencies.
 * Optionally validates Standard/Classic Play Integrity tokens via Google Play Integrity REST API
 * when Google Service Account JSON (play_integrity_service_account_json or fcm_service_account_json)
 * and Play Integrity package are configured in Admin Panel.
 */
class PlayIntegrityVerifier
{
    private const PLAY_STORE_PACKAGE = 'com.android.vending';

    public static function assess(array $headers, array $settings, array $flags): array
    {
        $installer = trim((string)($headers['installer_package'] ?? ''));
        $token = trim((string)($headers['integrity_token'] ?? ''));
        $projectNum = trim((string)($settings['play_integrity_project_number'] ?? ''));
        $requirePlayStore = ($settings['require_play_store_install'] ?? '0') === '1';
        $playPolicy = (string)($settings['risk_policy_play_integrity'] ?? 'warn');

        $triggers = [];

        if (in_array('non_play_store', $flags, true) || ($installer !== '' && $installer !== self::PLAY_STORE_PACKAGE)) {
            if ($requirePlayStore) {
                $triggers['non_play_store'] = 'block_login';
            } elseif ($playPolicy !== 'allow') {
                $triggers['non_play_store'] = $playPolicy;
            }
        }

        if (in_array('play_integrity_fail', $flags, true) || in_array('integrity_fail', $flags, true)) {
            $triggers['play_integrity_fail'] = $playPolicy;
        }

        // If Cloud Project Number is configured and device did not return a token, enforce playPolicy
        if ($projectNum !== '' && (int)$projectNum > 0 && $token === '') {
            $triggers['play_integrity_missing'] = $playPolicy;
        }

        $verifiedByGoogle = null;
        if ($token !== '' && !empty($settings['play_integrity_service_account_json'])) {
            $remote = self::verifyTokenWithGoogle(
                (string)($headers['package_name'] ?? 'com.skyzzpediapay.app.id'),
                $token,
                (string)$settings['play_integrity_service_account_json']
            );
            if ($remote !== null) {
                $verifiedByGoogle = $remote['passed'];
                if (!$remote['passed']) {
                    $triggers['play_integrity_verdict'] = $playPolicy === 'allow' ? 'block_login' : $playPolicy;
                }
            }
        }

        return [
            'triggers' => $triggers,
            'installer_package' => $installer,
            'has_token' => $token !== '',
            'project_number' => (int)$projectNum,
            'verified_by_google' => $verifiedByGoogle,
        ];
    }

    private static function verifyTokenWithGoogle(string $packageName, string $integrityToken, string $saJsonRaw): ?array
    {
        if (!function_exists('curl_init') || !function_exists('openssl_sign')) {
            return null;
        }
        $sa = json_decode($saJsonRaw, true);
        if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
            return null;
        }

        $accessToken = self::mintGoogleAccessToken($sa, 'https://www.googleapis.com/auth/playintegrity');
        if ($accessToken === '') {
            return null;
        }

        $safePkg = preg_replace('/[^a-zA-Z0-9._]/', '', $packageName);
        if ($safePkg === '') {
            return null;
        }

        $url = 'https://playintegrity.googleapis.com/v1/' . rawurlencode($safePkg) . ':decodeIntegrityToken';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode(['integrityToken' => $integrityToken]),
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false || $code < 200 || $code >= 300) {
            return null;
        }
        $decoded = json_decode($resp, true);
        $payload = $decoded['tokenPayloadExternal'] ?? null;
        if (!is_array($payload)) {
            return null;
        }

        $devLabels = $payload['deviceIntegrity']['deviceRecognitionVerdict'] ?? [];
        $appVerdict = (string)($payload['appIntegrity']['appRecognitionVerdict'] ?? '');
        $hasDeviceTrust = in_array('MEETS_DEVICE_INTEGRITY', $devLabels, true)
            || in_array('MEETS_STRONG_INTEGRITY', $devLabels, true);
        $hasAppTrust = $appVerdict === 'PLAY_RECOGNIZED' || $appVerdict === 'UNRECOGNIZED_VERSION';

        return ['passed' => $hasDeviceTrust && $hasAppTrust, 'verdict' => $payload];
    }

    private static function mintGoogleAccessToken(array $sa, string $scope): string
    {
        $now = time();
        $b64 = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $header = $b64((string)json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $b64((string)json_encode([
            'iss' => $sa['client_email'],
            'scope' => $scope,
            'aud' => $sa['token_uri'] ?? 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 300,
        ]));
        $unsigned = $header . '.' . $claims;
        $sig = '';
        if (!openssl_sign($unsigned, $sig, (string)$sa['private_key'], OPENSSL_ALGO_SHA256)) {
            return '';
        }
        $jwt = $unsigned . '.' . $b64($sig);

        $ch = curl_init($sa['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]),
        ]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $parsed = $raw ? json_decode($raw, true) : null;
        return (string)($parsed['access_token'] ?? '');
    }
}
