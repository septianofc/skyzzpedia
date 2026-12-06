<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Template Konfigurasi cPanel Shared Hosting (Subdomain)
 * Domain       : https://app.septianfr.web.id
 * Folder Root  : /home/caspedia/app.septianfr.web.id/
 *
 * Cara pakai:
 * 1. Buka https://app.septianfr.web.id/install.php untuk setup otomatis 1-klik, ATAU
 * 2. Salin file ini menjadi config.php dan isi kredensial MySQL cPanel Anda.
 */

return [
    'app_env' => getenv('APP_ENV') ?: 'production',
    'base_url' => getenv('APP_BASE_URL') ?: 'https://app.septianfr.web.id',
    'hosting_root' => dirname(__DIR__),
    'timezone' => 'Asia/Jakarta',

    // Kredensial Database MySQL / MariaDB cPanel (buat di menu MySQL Databases cPanel)
    'db' => [
        'host' => getenv('DB_HOST') ?: 'localhost',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'caspedia_skyzzpedia',
        'user' => getenv('DB_USER') ?: 'caspedia_skyzz',
        'pass' => getenv('DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],

    // Keamanan, Token, CORS & Upload
    'security' => [
        'token_secret' => getenv('TOKEN_SECRET') ?: '',
        'cron_secret' => getenv('CRON_SECRET') ?: '',
        'access_ttl_seconds' => 86400,      // 24 jam
        'refresh_ttl_seconds' => 2592000,   // 30 hari
        'admin_ttl_seconds' => 43200,       // 12 jam
        'cors_origins' => [
            'https://app.septianfr.web.id',
        ],
        'rate_limit_per_minute' => 240,
        'upload_max_bytes' => 3 * 1024 * 1024, // 3 MB
        'upload_dir' => dirname(__DIR__) . '/uploads',
    ],
];
