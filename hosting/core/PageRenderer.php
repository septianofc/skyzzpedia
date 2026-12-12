<?php
declare(strict_types=1);

require_once __DIR__ . '/ShortcodeEngine.php';

/**
 * Skyzz Pedia — Custom Page Mode Renderer (unified_code | webview_url | kotlin_spec)
 * Generates HMAC-SHA256 signed user payload parameters for external URL pages.
 */
class PageRenderer
{
    public static function buildSignedExternalUrl(string $rawUrl, array $app, ?array $user = null): string
    {
        $url = trim($rawUrl);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return '';
        }

        $payload = [
            'is_logged_in' => $user !== null,
            'user_id' => $user ? (int)$user['id'] : 0,
            'name' => $user ? (string)$user['full_name'] : 'Pengunjung',
            'email' => $user ? (string)$user['email'] : '',
            'phone' => $user ? (string)($user['phone'] ?? '') : '',
            'balance' => $user ? (int)$user['balance'] : 0,
            'points' => $user ? (int)($user['points'] ?? 0) : 0,
            'membership' => $user ? (string)($user['membership_name'] ?? 'Regular') : 'Guest',
            'discount_percent' => $user ? (float)($user['discount_percent'] ?? 0) : 0.0,
            'cashback_percent' => $user ? (float)($user['cashback_percent'] ?? 0) : 0.0,
            'membership_expires_at' => $user ? ($user['membership_expires_at'] ?? null) : null,
            'referral_code' => $user ? (string)($user['referral_code'] ?? '') : '',
            'user_status' => $user ? (string)($user['status'] ?? 'active') : 'guest',
            'app_name' => (string)($app['app_name'] ?? 'Skyzz Pedia'),
            'store_name' => (string)($app['store_name'] ?? 'Skyzz Pedia'),
            'theme_primary' => (string)($app['theme_primary'] ?? '#1B8EF2'),
            'ts' => time(),
        ];

        $b64 = rtrim(strtr(base64_encode((string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
        $secret = (string)(Database::config()['security']['token_secret'] ?? 'skyzzpedia');
        $sig = hash_hmac('sha256', $b64, $secret);

        $sep = str_contains($url, '?') ? '&' : '?';
        return $url . $sep . 'skyzz_user=' . rawurlencode($b64) . '&skyzz_sig=' . rawurlencode($sig);
    }

    public static function render(PDO $pdo, array $app, array $page, ?array $user = null, array $extra = []): array
    {
        $mode = (string)($page['page_mode'] ?? 'unified_code');
        if (!in_array($mode, ['unified_code', 'webview_url', 'kotlin_spec'], true)) {
            $mode = 'unified_code';
        }

        $signedUrl = '';
        $renderedHtml = '';
        $renderedFooter = '';
        $kotlinSpec = (string)($page['kotlin_spec'] ?? '');

        if ($mode === 'webview_url') {
            $signedUrl = self::buildSignedExternalUrl((string)($page['external_url'] ?? ''), $app, $user);
        } elseif ($mode === 'unified_code') {
            $rawTemplate = (string)($page['unified_code'] ?? '');
            $rawFooter = trim((string)($page['footer_html'] ?? ''));
            if ($rawFooter === '') {
                $rawFooter = trim((string)($app['settings']['custom_page_default_footer'] ?? ''));
            }
            $renderedFooter = $rawFooter !== '' ? ShortcodeEngine::render($rawFooter, $app, $user, $extra) : '';
            $hasFooterPlaceholder = str_contains($rawTemplate, '{{footer_custom}}');
            if ($renderedFooter !== '') {
                $extra['footer_custom'] = $renderedFooter;
            }
            $renderedHtml = ShortcodeEngine::render($rawTemplate, $app, $user, $extra);
            if ($renderedFooter !== '' && !$hasFooterPlaceholder) {
                $renderedHtml .= "\n<footer class=\"skyzz-custom-footer\">" . $renderedFooter . '</footer>';
            }
        }

        return [
            'page_id' => (string)($page['page_id'] ?? ''),
            'name' => (string)($page['name'] ?? ''),
            'page_type' => (string)($page['page_type'] ?? 'custom'),
            'page_category' => (string)($page['page_category'] ?? 'custom_feature'),
            'page_mode' => $mode,
            'external_url' => $signedUrl,
            'kotlin_spec' => $kotlinSpec,
            'rendered_html' => $renderedHtml,
            'rendered_footer_html' => $renderedFooter,
            'version' => (int)($page['version'] ?? 1),
        ];
    }
}
