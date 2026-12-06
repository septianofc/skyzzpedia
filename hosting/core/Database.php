<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Canonical Configuration & PDO Database Loader
 * Resolves cPanel subdomain root automatically (e.g. /home/caspedia/app.septianfr.web.id).
 */
class Database
{
    private static ?PDO $pdo = null;
    private static ?array $config = null;

    public static function isConfigured(): bool
    {
        return file_exists(dirname(__DIR__) . '/config/config.php');
    }

    public static function config(): array
    {
        if (self::$config !== null) {
            return self::$config;
        }
        $root = dirname(__DIR__);
        $localPath = $root . '/config/config.php';
        $examplePath = $root . '/config/config.example.php';

        $raw = file_exists($localPath)
            ? require $localPath
            : (file_exists($examplePath) ? require $examplePath : []);
        if (!is_array($raw)) {
            $raw = [];
        }

        $sec = is_array($raw['security'] ?? null) ? $raw['security'] : [];
        $cors = $sec['cors_origins'] ?? $sec['allowed_origins'] ?? ['https://app.septianfr.web.id'];
        $tokenSecret = trim((string)($sec['token_secret'] ?? ''));
        if ($tokenSecret === '') {
            $tokenSecret = hash('sha256', $root . '|' . php_uname('n') . '|skyzzpedia');
        }

        $baseUrl = rtrim((string)($raw['base_url'] ?? 'https://app.septianfr.web.id'), '/');
        $db = is_array($raw['db'] ?? null) ? $raw['db'] : [];

        self::$config = [
            'app_env' => (string)($raw['app_env'] ?? 'production'),
            'base_url' => $baseUrl,
            'hosting_root' => $root,
            'timezone' => (string)($raw['timezone'] ?? 'Asia/Jakarta'),
            'db' => [
                'host' => (string)($db['host'] ?? 'localhost'),
                'port' => (string)($db['port'] ?? '3306'),
                'name' => (string)($db['name'] ?? ''),
                'user' => (string)($db['user'] ?? ''),
                'pass' => (string)($db['pass'] ?? ''),
                'charset' => (string)($db['charset'] ?? 'utf8mb4'),
            ],
            'security' => [
                'token_secret' => $tokenSecret,
                'cron_secret' => (string)($sec['cron_secret'] ?? ''),
                'access_ttl_seconds' => (int)($sec['access_ttl_seconds'] ?? $sec['access_token_ttl'] ?? 86400),
                'refresh_ttl_seconds' => (int)($sec['refresh_ttl_seconds'] ?? $sec['refresh_token_ttl'] ?? 2592000),
                'admin_ttl_seconds' => (int)($sec['admin_ttl_seconds'] ?? 43200),
                'cors_origins' => is_array($cors) ? $cors : [$baseUrl],
                'rate_limit_per_minute' => (int)($sec['rate_limit_per_minute'] ?? 240),
                'upload_max_bytes' => (int)($sec['upload_max_bytes'] ?? 3145728),
                'upload_dir' => (string)($sec['upload_dir'] ?? ($root . '/uploads')),
            ],
        ];

        date_default_timezone_set(self::$config['timezone']);
        return self::$config;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $db = self::config()['db'];
        if ($db['name'] === '' || $db['user'] === '') {
            throw new RuntimeException('CONFIG_DB_INCOMPLETE');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $db['host'],
            $db['port'],
            $db['name'],
            $db['charset']
        );

        self::$pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return self::$pdo;
    }

    public static function testConnection(): array
    {
        try {
            $pdo = self::pdo();
            $version = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
            $tables = (int)$pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
            return ['ok' => true, 'mysql_version' => $version, 'tables' => $tables, 'error' => null];
        } catch (Throwable $e) {
            return ['ok' => false, 'mysql_version' => null, 'tables' => 0, 'error' => $e->getMessage()];
        }
    }
}
