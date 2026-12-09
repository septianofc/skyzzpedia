<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Captcha Verification & Gate Configuration Controller (/api/v1/captcha/*)
 */
class CaptchaController
{
    /** GET /api/v1/captcha/config */
    public static function config(PDO $pdo): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $st = $app['settings'] ?? [];
        $baseUrl = rtrim((string)($app['website_url'] ?: (Database::config()['base_url'] ?? 'https://app.septianfr.web.id')), '/');
        $slug = strtolower(preg_replace('/[^a-z0-9_-]/', '', (string)($st['turnstile_gate_slug'] ?? 'turnstile-gate')) ?: 'turnstile-gate');

        Response::ok([
            'turnstile_enabled' => ($st['turnstile_enabled'] ?? '0') === '1'
                && trim((string)($st['turnstile_site_key'] ?? '')) !== ''
                && ($st['has_turnstile_secret'] ?? '0') === '1',
            'turnstile_site_key' => trim((string)($st['turnstile_site_key'] ?? '')),
            'turnstile_gate_slug' => $slug,
            'turnstile_gate_url' => $baseUrl . '/' . $slug,
            'turnstile_gate_strict' => ($st['turnstile_gate_strict'] ?? '1') === '1',
            'recaptcha_v3_enabled' => ($st['recaptcha_v3_enabled'] ?? '0') === '1'
                && trim((string)($st['recaptcha_v3_site_key'] ?? '')) !== ''
                && ($st['has_recaptcha_v3_secret'] ?? '0') === '1',
            'recaptcha_v3_site_key' => trim((string)($st['recaptcha_v3_site_key'] ?? '')),
            'recaptcha_v3_all_forms' => ($st['recaptcha_v3_all_forms'] ?? '0') === '1',
            'recaptcha_v3_min_score' => is_numeric($st['recaptcha_v3_min_score'] ?? null) ? (float)$st['recaptcha_v3_min_score'] : 0.5,
        ]);
    }

    /** POST /api/v1/captcha/turnstile-verify */
    public static function verifyTurnstile(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'captcha_turnstile', 25);
        $b = Response::jsonBody();
        $purpose = preg_replace('/[^a-z0-9_-]/i', '', (string)($b['purpose'] ?? 'login')) ?: 'login';
        $token = trim((string)($b['cf_turnstile_response'] ?? $b['token'] ?? $b['turnstile_token'] ?? ''));

        $check = Security::verifyCloudflareTurnstile($pdo, $token);
        if (empty($check['ok'])) {
            Security::logSecurityEvent($pdo, null, AuthMiddleware::getHeader('X-Device-Uuid'), 'turnstile_verify_failed', 'block', [
                'purpose' => $purpose,
                'reason' => $check['reason'] ?? '',
            ]);
            Response::error($check['reason'] ?: 'Verifikasi Cloudflare Turnstile gagal.', 'TURNSTILE_FAILED', 422);
        }

        $ticket = CaptchaChallengeStore::issueGateTicket($pdo, $purpose, Security::clientIp(), 300);
        Response::ok([
            'verified' => true,
            'purpose' => $purpose,
            'gate_ticket' => $ticket,
            'expires_in' => 300,
        ], 'Verifikasi Cloudflare Turnstile berhasil');
    }

    /** POST /api/v1/captcha/recaptcha-verify */
    public static function verifyRecaptcha(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'captcha_recaptcha', 40);
        $b = Response::jsonBody();
        $token = trim((string)($b['recaptcha_v3_token'] ?? $b['token'] ?? $b['g_recaptcha_response'] ?? ''));
        $action = preg_replace('/[^a-zA-Z0-9_\/-]/', '', (string)($b['action'] ?? 'form_submit'));
        $minScoreRaw = AuthMiddleware::getSettingRaw($pdo, 'recaptcha_v3_min_score');
        $minScore = is_numeric($minScoreRaw) ? max(0.1, min(0.9, (float)$minScoreRaw)) : 0.5;

        $check = Security::verifyRecaptchaV3($pdo, $token, $action, $minScore);
        if (empty($check['ok'])) {
            Security::logSecurityEvent($pdo, null, AuthMiddleware::getHeader('X-Device-Uuid'), 'recaptcha_v3_verify_failed', 'block', [
                'action' => $action,
                'reason' => $check['reason'] ?? '',
            ]);
            Response::error($check['reason'] ?: 'Verifikasi reCAPTCHA v3 gagal.', 'RECAPTCHA_V3_FAILED', 422);
        }

        $pass = CaptchaChallengeStore::issueRecaptchaPass((float)($check['score'] ?? 0.9), Security::clientIp(), 180);
        Response::ok([
            'verified' => true,
            'score' => (float)($check['score'] ?? 0.9),
            'recaptcha_pass' => $pass,
            'expires_in' => 180,
        ], 'Verifikasi Google reCAPTCHA v3 berhasil');
    }
}
