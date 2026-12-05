<?php
/**
 * Skyzz Pedia - Shared Hosting Configuration Template
 * Copy this file to config.php and fill in your cPanel MySQL & secrets.
 * NEVER commit config.php with real credentials to a public repository.
 */

return [
    'app_env' => getenv('APP_ENV') ?: 'production',
    'base_url' => getenv('APP_BASE_URL') ?: 'https://app.septianfr.web.id',
    'timezone' => 'Asia/Jakarta',

    // MySQL / MariaDB Shared Hosting Credentials
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'skyzzpedia_db',
        'user' => getenv('DB_USER') ?: 'skyzzpedia_user',
        'pass' => getenv('DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],

    // Security & Token Signing (Set strong 64-char random values via hosting env or config.php)
    'security' => [
        'token_secret' => getenv('TOKEN_SECRET') ?: '',
        'cron_secret' => getenv('CRON_SECRET') ?: '',
        'access_token_ttl' => 3600,          // 1 hour
        'refresh_token_ttl' => 2592000,      // 30 days
        'allowed_origins' => [
            'https://app.septianfr.web.id',
        ],
        'rate_limit_per_minute' => 120,
        'upload_max_bytes' => 3 * 1024 * 1024, // 3 MB
        'upload_dir' => dirname(__DIR__) . '/uploads',
    ],

    // Optional Google OAuth Client ID (for server-side ID token verification)
    'google' => [
        'client_id' => getenv('GOOGLE_CLIENT_ID') ?: '',
    ],

    // Optional Firebase Service Account JSON path (stored outside public_html)
    'fcm' => [
        'project_id' => getenv('FCM_PROJECT_ID') ?: '',
        'service_account_path' => getenv('FCM_SERVICE_ACCOUNT_PATH') ?: '',
    ],
];
