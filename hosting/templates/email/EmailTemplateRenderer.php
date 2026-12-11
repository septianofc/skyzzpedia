<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — iPhone-Style HTML Email Template Renderer
 */
class EmailTemplateRenderer
{
    private const ALLOWED = [
        'otp_code',
        'welcome',
        'topup_paid',
        'trx_receipt',
        'membership_active',
        'appeal_status',
    ];

    public static function render(string $template, array $vars = []): string
    {
        $safeName = preg_replace('/[^a-z0-9_]/', '', strtolower($template)) ?: 'welcome';
        if (!in_array($safeName, self::ALLOWED, true)) {
            $safeName = 'welcome';
        }

        $e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $appName = (string)($vars['app_name'] ?? 'Skyzz Pedia');
        $year = date('Y');

        $tplFile = __DIR__ . '/' . $safeName . '.php';
        ob_start();
        if (is_file($tplFile)) {
            include $tplFile;
        }
        $contentHtml = (string)ob_get_clean();

        $layoutFile = __DIR__ . '/layout.php';
        ob_start();
        if (is_file($layoutFile)) {
            include $layoutFile;
        } else {
            echo $contentHtml;
        }
        return (string)ob_get_clean();
    }
}
