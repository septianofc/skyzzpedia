<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Google reCAPTCHA v3 All-Forms Shield (GET & POST) + APK Verification
 */
class BotShield
{
    public static function isOfficialNativeApkRequest(PDO $pdo, ?array $preloadedHeaders = null): bool
    {
        $h = $preloadedHeaders ?? AuthMiddleware::getAppHeaders();
        if (
            ($h['app_id'] ?? '') !== 'APP-SKYZZ-001'
            || ($h['package_name'] ?? '') !== 'com.skyzzpediapay.app.id'
            || trim((string)($h['device_uuid'] ?? '')) === ''
        ) {
            return false;
        }
        $hasUserSession = AuthMiddleware::optionalUser($pdo) !== null;
        $hasApkCert = trim((string)($h['app_signature'] ?? '')) !== ''
            && trim((string)($h['zip_signature_sha256'] ?? '')) !== '';
        return $hasUserSession || $hasApkCert;
    }

    /**
     * Enforces Google reCAPTCHA v3 on non-auth GET & POST routes/forms when admin enables recaptcha_v3_all_forms = '1'.
     */
    public static function enforceRecaptchaAllForms(PDO $pdo, string $method, string $route): void
    {
        if (!in_array($method, ['GET', 'POST'], true)) {
            return;
        }
        $exemptExact = [
            '/',
            '/index.php',
            '/app/health',
            '/app/config',
            '/security/challenge',
            '/auth/login',
            '/auth/register',
            '/auth/google',
            '/auth/refresh',
            '/auth/logout',
            '/device/fcm-token',
            '/device/register',
        ];
        if (in_array($route, $exemptExact, true)) {
            return;
        }
        foreach (['/captcha/', '/callbacks/', '/admin/', '/closed/'] as $prefix) {
            if (str_starts_with($route, $prefix) || $route === rtrim($prefix, '/')) {
                return;
            }
        }

        if (AuthMiddleware::getSettingRaw($pdo, 'recaptcha_v3_all_forms') !== '1') {
            return;
        }
        $siteKey = AuthMiddleware::getSettingRaw($pdo, 'recaptcha_v3_site_key');
        $secretKey = AuthMiddleware::getSettingRaw($pdo, 'recaptcha_v3_secret_key');
        if ($siteKey === '' || $secretKey === '') {
            return;
        }

        $requireApkToo = AuthMiddleware::getSettingRaw($pdo, 'recaptcha_v3_require_apk') === '1';
        if (!$requireApkToo && self::isOfficialNativeApkRequest($pdo)) {
            return;
        }

        $ip = Security::clientIp();
        $passToken = AuthMiddleware::getHeader('X-Recaptcha-Pass');
        if ($passToken === '' && isset($_GET['_rc_pass']) && is_string($_GET['_rc_pass'])) {
            $passToken = trim($_GET['_rc_pass']);
        }
        if ($passToken !== '' && CaptchaChallengeStore::verifyRecaptchaPass($passToken, $ip)) {
            return;
        }

        $rcToken = AuthMiddleware::getHeader('X-Recaptcha-Token');
        if ($rcToken === '' && isset($_GET['_rc_token']) && is_string($_GET['_rc_token'])) {
            $rcToken = trim($_GET['_rc_token']);
        }
        if ($rcToken === '' && $method === 'POST') {
            if (isset($_POST['recaptcha_v3_token']) && is_string($_POST['recaptcha_v3_token'])) {
                $rcToken = trim($_POST['recaptcha_v3_token']);
            } elseif (isset($_POST['g_recaptcha_response']) && is_string($_POST['g_recaptcha_response'])) {
                $rcToken = trim($_POST['g_recaptcha_response']);
            } else {
                $raw = file_get_contents('php://input');
                if (is_string($raw) && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $rcToken = trim((string)($decoded['recaptcha_v3_token'] ?? $decoded['g_recaptcha_response'] ?? ''));
                    }
                }
            }
        }

        $minScoreRaw = AuthMiddleware::getSettingRaw($pdo, 'recaptcha_v3_min_score');
        $minScore = is_numeric($minScoreRaw) ? max(0.1, min(0.9, (float)$minScoreRaw)) : 0.5;

        if ($rcToken === '') {
            Security::logSecurityEvent($pdo, null, AuthMiddleware::getHeader('X-Device-Uuid'), 'recaptcha_v3_missing', 'block', [
                'route' => $route,
                'method' => $method,
            ]);
            Response::error(
                'Permintaan ' . $method . ' memerlukan token Google reCAPTCHA v3 yang valid.',
                'RECAPTCHA_V3_REQUIRED',
                403
            );
        }

        $verify = Security::verifyRecaptchaV3($pdo, $rcToken, '', $minScore);
        if (empty($verify['ok'])) {
            Security::logSecurityEvent($pdo, null, AuthMiddleware::getHeader('X-Device-Uuid'), 'recaptcha_v3_failed', 'block', [
                'route' => $route,
                'method' => $method,
                'reason' => $verify['reason'] ?? '',
            ]);
            Response::error(
                $verify['reason'] ?: 'Verifikasi Google reCAPTCHA v3 gagal.',
                'RECAPTCHA_V3_FAILED',
                403
            );
        }
    }
}
