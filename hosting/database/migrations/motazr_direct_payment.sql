-- ============================================================================
-- Skyzz Pedia — SQL Tambahan Khusus Fitur MotaZR Direct Payment
-- Kompatibel 100% dengan MySQL 5.7 / MySQL 8.0 / MariaDB (phpMyAdmin & cPanel)
-- Aman dijalankan berulang kali (idempoten) tanpa perlu hak CREATE ROUTINE.
-- ============================================================================

SET NAMES utf8mb4;
SET @skyzz_db = DATABASE();

-- 1. Pastikan payment_methods mendukung method_type='gateway' dan kolom topup_mode
ALTER TABLE `payment_methods`
    MODIFY COLUMN `method_type` ENUM('wallet','qris_static','qris_dynamic','bank_transfer','ewallet','virtual_account','gateway') NOT NULL;

SET @c_pm_tm = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @skyzz_db AND TABLE_NAME = 'payment_methods' AND COLUMN_NAME = 'topup_mode'
);
SET @sql_pm_tm = IF(
    @c_pm_tm = 0,
    'ALTER TABLE `payment_methods` ADD COLUMN `topup_mode` ENUM(''inherit'',''manual'',''auto'') NOT NULL DEFAULT ''inherit'' AFTER `method_type`',
    'SELECT 1'
);
PREPARE stmt_pm_tm FROM @sql_pm_tm;
EXECUTE stmt_pm_tm;
DEALLOCATE PREPARE stmt_pm_tm;

-- 2. Pastikan tabel topups mendukung mode proses, referensi gateway, dan status expired
SET @c_top_pm = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @skyzz_db AND TABLE_NAME = 'topups' AND COLUMN_NAME = 'processing_mode'
);
SET @sql_top_pm = IF(
    @c_top_pm = 0,
    'ALTER TABLE `topups` ADD COLUMN `processing_mode` ENUM(''manual'',''auto'') NOT NULL DEFAULT ''manual'' AFTER `payment_method_code`',
    'SELECT 1'
);
PREPARE stmt_top_pm FROM @sql_top_pm;
EXECUTE stmt_top_pm;
DEALLOCATE PREPARE stmt_top_pm;

SET @c_top_pr = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @skyzz_db AND TABLE_NAME = 'topups' AND COLUMN_NAME = 'payment_reference'
);
SET @sql_top_pr = IF(
    @c_top_pr = 0,
    'ALTER TABLE `topups` ADD COLUMN `payment_reference` VARCHAR(120) DEFAULT NULL AFTER `proof_image_url`',
    'SELECT 1'
);
PREPARE stmt_top_pr FROM @sql_top_pr;
EXECUTE stmt_top_pr;
DEALLOCATE PREPARE stmt_top_pr;

ALTER TABLE `topups`
    MODIFY COLUMN `status` ENUM('pending','waiting_confirmation','processing','approved','rejected','expired') NOT NULL DEFAULT 'pending';

-- 3. Tabel log status Top Up (termasuk aktivitas MotaZR)
CREATE TABLE IF NOT EXISTS `topup_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `topup_id` BIGINT UNSIGNED NOT NULL,
    `status_from` VARCHAR(40) DEFAULT NULL,
    `status_to` VARCHAR(40) NOT NULL,
    `note` TEXT,
    `actor` VARCHAR(64) DEFAULT 'system',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_tpl_topup` (`topup_id`),
    CONSTRAINT `fk_topup_logs_topup` FOREIGN KEY (`topup_id`) REFERENCES `topups`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Invoice Pembayaran MotaZR Direct Payment
CREATE TABLE IF NOT EXISTS `payment_invoices` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `uuid` VARCHAR(100) NOT NULL UNIQUE,
    `client_ref` VARCHAR(100) NOT NULL UNIQUE,
    `topup_id` BIGINT UNSIGNED DEFAULT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `gateway` VARCHAR(40) NOT NULL DEFAULT 'motazr',
    `amount` BIGINT UNSIGNED NOT NULL,
    `unique_code` INT UNSIGNED NOT NULL DEFAULT 0,
    `total` BIGINT UNSIGNED NOT NULL,
    `duplicate_flag` TINYINT(1) NOT NULL DEFAULT 0,
    `payment_url` VARCHAR(500) NOT NULL DEFAULT '',
    `status` ENUM('pending','paid','expired','cancelled','failed') NOT NULL DEFAULT 'pending',
    `expires_at` DATETIME DEFAULT NULL,
    `paid_at` DATETIME DEFAULT NULL,
    `cancelled_at` DATETIME DEFAULT NULL,
    `raw_response` MEDIUMTEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_pinv_user_status` (`user_id`, `status`, `created_at`),
    INDEX `idx_pinv_topup` (`topup_id`),
    CONSTRAINT `fk_pinv_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pinv_topup` FOREIGN KEY (`topup_id`) REFERENCES `topups`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Log Webhook Callback MotaZR
CREATE TABLE IF NOT EXISTS `payment_webhook_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `gateway` VARCHAR(40) NOT NULL DEFAULT 'motazr',
    `event_name` VARCHAR(64) NOT NULL DEFAULT 'unknown',
    `delivery_id` VARCHAR(120) DEFAULT '',
    `uuid` VARCHAR(100) DEFAULT '',
    `client_ref` VARCHAR(100) DEFAULT '',
    `signature_valid` TINYINT(1) NOT NULL DEFAULT 0,
    `process_status` VARCHAR(40) NOT NULL DEFAULT 'received',
    `headers_json` TEXT,
    `payload_json` MEDIUMTEXT,
    `error_message` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_pwl_time` (`created_at`),
    INDEX `idx_pwl_uuid` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Seed Default Pengaturan & Metode Pembayaran MotaZR Direct Payment
INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('motazr_enabled', '0', 'payment'),
('motazr_api_key', '', 'payment'),
('motazr_webhook_secret', '', 'payment'),
('motazr_api_url', 'https://app.motazr.com/api/payment', 'payment'),
('motazr_min_amount', '10000', 'payment'),
('motazr_max_amount', '5000000', 'payment'),
('motazr_expiry_minutes', '60', 'payment');

INSERT IGNORE INTO `payment_methods` (
    `code`, `name`, `method_type`, `topup_mode`, `account_number`, `account_name`,
    `qris_image_url`, `admin_fee`, `min_amount`, `max_amount`, `requires_login`,
    `requires_proof`, `allow_topup`, `allow_checkout`, `instructions`, `sort_order`, `enabled`
) VALUES (
    'motazr', 'MotaZR Direct Payment', 'gateway', 'auto', NULL, 'MotaZR Gateway',
    NULL, 0, 10000, 5000000, 1,
    0, 1, 0, 'Pembayaran otomatis melalui MotaZR Direct Payment. Transfer tepat sesuai Total Bayar hingga digit kode unik.', 1, 0
);
