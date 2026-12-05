<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Configuration & PDO Database Loader
 */
class Database
{
    private static ?PDO $pdo = null;
    private static ?array $config = null;

    public static function config(): array
    {
        if (self::$config !== null) {
            return self::$config;
        }
        $localPath = __DIR__ . '/config.php';
        $examplePath = __DIR__ . '/config.example.php';
        $cfg = file_exists($localPath) ? require $localPath : require $examplePath;

        if (empty($cfg['security']['token_secret'])) {
            // Ephemeral fallback if not yet configured in hosting env/config.php
            $cfg['security']['token_secret'] = hash('sha256', __FILE__ . php_uname('n'));
        }
        date_default_timezone_set($cfg['timezone'] ?? 'Asia/Jakarta');
        self::$config = $cfg;
        return self::$config;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $db = self::config()['db'];
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $db['host'],
            $db['port'],
            $db['name'],
            $db['charset'] ?? 'utf8mb4'
        );

        self::$pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return self::$pdo;
    }
}
