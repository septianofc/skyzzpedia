<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Safe Idempotent Runtime Schema Updater (MySQL 5.7 / 8.0 / MariaDB)
 * Ensures newly added columns and tables exist on live cPanel deployments without failing on duplicate columns.
 */
class SchemaUpdater
{
    private static bool $ensured = false;

    public static function ensure(PDO $pdo): void
    {
        if (self::$ensured) {
            return;
        }
        self::$ensured = true;

        $addCol = static function (string $table, string $column, string $ddl) use ($pdo): void {
            try {
                $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
                $safeCol = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                $exists = $pdo->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeCol}'")->fetch();
                if (!$exists) {
                    $pdo->exec("ALTER TABLE `{$safeTable}` ADD COLUMN `{$safeCol}` {$ddl}");
                }
            } catch (Throwable) {
            }
        };

        $addCol('custom_pages', 'page_category', "ENUM('core_template','custom_feature') NOT NULL DEFAULT 'custom_feature' AFTER page_type");
        $addCol('custom_pages', 'page_mode', "ENUM('unified_code','webview_url','kotlin_spec') NOT NULL DEFAULT 'unified_code' AFTER page_category");
        $addCol('custom_pages', 'external_url', 'VARCHAR(500) DEFAULT NULL AFTER page_mode');
        $addCol('custom_pages', 'kotlin_spec', 'MEDIUMTEXT DEFAULT NULL AFTER external_url');
        $addCol('custom_pages', 'footer_html', 'MEDIUMTEXT DEFAULT NULL AFTER api_permissions_json');

        $addCol('memberships', 'billing_cycle', "ENUM('lifetime','daily','weekly','monthly','yearly') NOT NULL DEFAULT 'lifetime' AFTER upgrade_price");
        $addCol('memberships', 'duration_days', 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER billing_cycle');
        $addCol('memberships', 'benefits_json', 'TEXT DEFAULT NULL AFTER points_multiplier');
        $addCol('memberships', 'voucher_code', 'VARCHAR(40) DEFAULT NULL AFTER benefits_json');

        $addCol('users', 'membership_expires_at', 'DATETIME DEFAULT NULL AFTER membership_id');
        $addCol('users', 'email_verified', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER membership_expires_at');

        $addCol('categories', 'is_blocked', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER processing_mode');
        $addCol('categories', 'block_reason', 'VARCHAR(255) DEFAULT NULL AFTER is_blocked');

        $addCol('products', 'is_blocked', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER processing_mode');
        $addCol('products', 'block_reason', 'VARCHAR(255) DEFAULT NULL AFTER is_blocked');

        $addCol('payment_methods', 'topup_block_reason', 'VARCHAR(255) DEFAULT NULL AFTER allow_topup');

        $addCol('dagets', 'visibility', "ENUM('public','private') NOT NULL DEFAULT 'private' AFTER custom_style");
        $addCol('topups', 'reminder_sent_at', 'DATETIME DEFAULT NULL AFTER expires_at');

        try {
            $purCol = $pdo->query("SHOW COLUMNS FROM `email_otps` LIKE 'purpose'")->fetch();
            $purType = (string)($purCol['Type'] ?? '');
            if ($purType !== '' && !str_contains($purType, 'appeal')) {
                $pdo->exec("ALTER TABLE `email_otps` MODIFY COLUMN `purpose` ENUM('login','register','reset','verify','appeal') NOT NULL DEFAULT 'login'");
            }
        } catch (Throwable) {
        }

        try {
            $hasPwl = (bool)$pdo->query("SHOW TABLES LIKE 'payment_webhook_logs'")->fetchColumn();
            if ($hasPwl) {
                $delCol = $pdo->query("SHOW COLUMNS FROM `payment_webhook_logs` LIKE 'delivery_id'")->fetch();
                $isNullable = strtoupper((string)($delCol['Null'] ?? 'NO')) === 'YES';
                if (!$isNullable) {
                    $pdo->exec("ALTER TABLE `payment_webhook_logs` MODIFY COLUMN `delivery_id` VARCHAR(120) DEFAULT NULL");
                }
                $pdo->exec("UPDATE `payment_webhook_logs` SET `delivery_id` = NULL WHERE `delivery_id` = ''");
                $hasUq = (bool)$pdo->query("SHOW INDEX FROM `payment_webhook_logs` WHERE Key_name = 'uq_pwl_gateway_delivery'")->fetch();
                if (!$hasUq) {
                    // Deduplicate any legacy repeated delivery_ids before adding unique constraint
                    $pdo->exec(
                        "UPDATE `payment_webhook_logs` p1
                         INNER JOIN `payment_webhook_logs` p2
                           ON p1.gateway = p2.gateway AND p1.delivery_id = p2.delivery_id AND p1.id > p2.id
                         SET p1.delivery_id = CONCAT(LEFT(p1.delivery_id, 100), '_dup_', p1.id)
                         WHERE p1.delivery_id IS NOT NULL"
                    );
                    $pdo->exec("ALTER TABLE `payment_webhook_logs` ADD UNIQUE KEY `uq_pwl_gateway_delivery` (`gateway`, `delivery_id`)");
                }
            }
        } catch (Throwable) {
        }

        $tables = [
            "CREATE TABLE IF NOT EXISTS device_appeals (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id BIGINT UNSIGNED DEFAULT NULL,
                device_uuid VARCHAR(100) NOT NULL,
                email VARCHAR(160) DEFAULT '',
                reason TEXT NOT NULL,
                status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                admin_note VARCHAR(500) DEFAULT NULL,
                reviewed_by INT UNSIGNED DEFAULT NULL,
                reviewed_at DATETIME DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_dev_appeals_status (status, created_at),
                INDEX idx_dev_appeals_uuid (device_uuid)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS notification_queue (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                notification_id BIGINT UNSIGNED NOT NULL,
                provider ENUM('fcm','onesignal','device_id') NOT NULL DEFAULT 'fcm',
                target_user_id BIGINT UNSIGNED DEFAULT NULL,
                target_device_uuid VARCHAR(100) DEFAULT NULL,
                fcm_token VARCHAR(255) DEFAULT NULL,
                payload_json MEDIUMTEXT DEFAULT NULL,
                status ENUM('QUEUED','PROCESSING','ACCEPTED','FAILED','INVALID_TOKEN') NOT NULL DEFAULT 'QUEUED',
                attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                http_code INT DEFAULT NULL,
                error_message VARCHAR(500) DEFAULT NULL,
                processed_at DATETIME DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_nq_status (status, created_at),
                INDEX idx_nq_notif (notification_id),
                FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS email_otps (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id BIGINT UNSIGNED DEFAULT NULL,
                email VARCHAR(160) NOT NULL,
                purpose ENUM('login','register','reset','verify','appeal') NOT NULL DEFAULT 'login',
                otp_hash CHAR(64) NOT NULL,
                attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                expires_at DATETIME NOT NULL,
                verified_at DATETIME DEFAULT NULL,
                ip_address VARCHAR(45) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_otp_email_purpose (email, purpose, expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS membership_subscriptions (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id BIGINT UNSIGNED NOT NULL,
                membership_id INT UNSIGNED NOT NULL,
                invoice_uuid VARCHAR(100) DEFAULT NULL,
                client_ref VARCHAR(100) NOT NULL UNIQUE,
                amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
                billing_cycle ENUM('lifetime','daily','weekly','monthly','yearly') NOT NULL DEFAULT 'monthly',
                status ENUM('pending','active','expired','cancelled') NOT NULL DEFAULT 'pending',
                starts_at DATETIME DEFAULT NULL,
                expires_at DATETIME DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_msub_user (user_id, status),
                INDEX idx_msub_exp (status, expires_at),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (membership_id) REFERENCES memberships(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS device_keys (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                device_uuid VARCHAR(100) NOT NULL,
                key_id CHAR(32) NOT NULL,
                algorithm VARCHAR(40) NOT NULL DEFAULT 'ECDSA_P256_SHA256',
                public_key_pem TEXT NOT NULL,
                public_key_spki_sha256 CHAR(64) NOT NULL,
                attestation_level ENUM('none','software','tee','strongbox') NOT NULL DEFAULT 'none',
                hardware_backed TINYINT(1) NOT NULL DEFAULT 0,
                attestation_summary_json TEXT DEFAULT NULL,
                status ENUM('active','revoked') NOT NULL DEFAULT 'active',
                last_used_at DATETIME DEFAULT NULL,
                last_ip VARCHAR(45) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_dev_key (device_uuid, key_id),
                INDEX idx_dev_key_status (device_uuid, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
        foreach ($tables as $ddl) {
            try {
                $pdo->exec($ddl);
            } catch (Throwable) {
            }
        }
        try {
            $pdo->exec(
                "INSERT IGNORE INTO app_settings (setting_key, setting_value, setting_group) VALUES
                ('require_device_key_signing', '1', 'security'),
                ('notification_provider', 'fcm', 'notifications'),
                ('onesignal_enabled', '0', 'notifications'),
                ('onesignal_app_id', '69b537e3-dfd6-48d3-a677-19331c3f6f89', 'notifications'),
                ('notif_event_topup_pending', '1', 'notifications'),
                ('notif_event_qris_transfer', '1', 'notifications')"
            );
        } catch (Throwable) {
        }
    }
}
