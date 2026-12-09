<?php
declare(strict_types=1);
ini_set('display_errors', '0');

require_once __DIR__ . '/core/Database.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=600');

$baseUrl = rtrim((string)(Database::config()['base_url'] ?? 'https://app.septianfr.web.id'), '/');
$urls = [
    $baseUrl . '/privacy-policy',
    $baseUrl . '/kebijakan-layanan',
    $baseUrl . '/akun/account-deletion',
];

try {
    if (Database::isConfigured()) {
        $pdo = Database::pdo();
        foreach ($pdo->query('SELECT page_id FROM custom_pages WHERE enabled = 1 AND requires_login = 0 LIMIT 40')->fetchAll() as $p) {
            $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$p['page_id']);
            if ($slug !== '' && !in_array($slug, ['login', 'register'], true)) {
                $urls[] = $baseUrl . '/kustom/' . $slug;
            }
        }
    }
} catch (Throwable) {
}

$urls = array_values(array_unique($urls));
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo '  <url><loc>' . htmlspecialchars($u, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc><changefreq>weekly</changefreq></url>' . "\n";
}
echo '</urlset>';
