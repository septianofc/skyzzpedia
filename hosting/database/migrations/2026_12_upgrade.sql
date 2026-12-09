-- ============================================================================
-- Skyzz Pedia — Incremental Production Migration (cPanel MySQL 5.7/8.0 & MariaDB)
-- Safe & idempotent on any existing Skyzz Pedia database without CREATE ROUTINE.
-- ============================================================================

SET NAMES utf8mb4;
SET @skyzz_db = DATABASE();

-- 1. users columns
SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='users' AND COLUMN_NAME='suspension_reason');
SET @q = IF(@c=0, 'ALTER TABLE `users` ADD COLUMN `suspension_reason` VARCHAR(500) DEFAULT NULL AFTER `status`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='users' AND COLUMN_NAME='suspension_type');
SET @q = IF(@c=0, 'ALTER TABLE `users` ADD COLUMN `suspension_type` ENUM(''temporary'',''permanent'') DEFAULT ''temporary'' AFTER `suspension_reason`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='users' AND COLUMN_NAME='suspended_at');
SET @q = IF(@c=0, 'ALTER TABLE `users` ADD COLUMN `suspended_at` DATETIME DEFAULT NULL AFTER `suspension_type`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 2. wallet_ledgers ENUM
ALTER TABLE `wallet_ledgers`
    MODIFY COLUMN `type` ENUM('topup','debit_trx','refund','transfer_in','transfer_out','point_convert','referral_bonus','admin_credit','admin_debit','daget_create','daget_claim') NOT NULL;

-- 3. user_devices columns
SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='user_devices' AND COLUMN_NAME='os_version');
SET @q = IF(@c=0, 'ALTER TABLE `user_devices` ADD COLUMN `os_version` VARCHAR(40) DEFAULT NULL AFTER `device_name`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='user_devices' AND COLUMN_NAME='is_blocked');
SET @q = IF(@c=0, 'ALTER TABLE `user_devices` ADD COLUMN `is_blocked` TINYINT(1) NOT NULL DEFAULT 0 AFTER `last_ip`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 4. firebase_devices columns
SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='firebase_devices' AND COLUMN_NAME='device_name');
SET @q = IF(@c=0, 'ALTER TABLE `firebase_devices` ADD COLUMN `device_name` VARCHAR(120) DEFAULT ''Android Device'' AFTER `device_uuid`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='firebase_devices' AND COLUMN_NAME='os_version');
SET @q = IF(@c=0, 'ALTER TABLE `firebase_devices` ADD COLUMN `os_version` VARCHAR(40) DEFAULT NULL AFTER `device_name`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='firebase_devices' AND COLUMN_NAME='app_version');
SET @q = IF(@c=0, 'ALTER TABLE `firebase_devices` ADD COLUMN `app_version` VARCHAR(32) DEFAULT ''v1.0.0.0'' AFTER `os_version`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='firebase_devices' AND COLUMN_NAME='last_ip');
SET @q = IF(@c=0, 'ALTER TABLE `firebase_devices` ADD COLUMN `last_ip` VARCHAR(45) DEFAULT NULL AFTER `fcm_token`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

ALTER TABLE `firebase_devices`
    MODIFY COLUMN `fcm_token` VARCHAR(255) NOT NULL DEFAULT '';

-- 5. categories, providers, products processing_mode
SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='categories' AND COLUMN_NAME='processing_mode');
SET @q = IF(@c=0, 'ALTER TABLE `categories` ADD COLUMN `processing_mode` ENUM(''inherit'',''manual'',''auto'') NOT NULL DEFAULT ''inherit'' AFTER `input_label`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='providers' AND COLUMN_NAME='processing_mode');
SET @q = IF(@c=0, 'ALTER TABLE `providers` ADD COLUMN `processing_mode` ENUM(''inherit'',''manual'',''auto'') NOT NULL DEFAULT ''inherit'' AFTER `sandbox_mode`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='providers' AND COLUMN_NAME='maintenance_mode');
SET @q = IF(@c=0, 'ALTER TABLE `providers` ADD COLUMN `maintenance_mode` TINYINT(1) NOT NULL DEFAULT 0 AFTER `processing_mode`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='products' AND COLUMN_NAME='processing_mode');
SET @q = IF(@c=0, 'ALTER TABLE `products` ADD COLUMN `processing_mode` ENUM(''inherit'',''manual'',''auto'') NOT NULL DEFAULT ''inherit'' AFTER `stock`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 6. payment_methods gateway ENUM & topup_mode
ALTER TABLE `payment_methods`
    MODIFY COLUMN `method_type` ENUM('wallet','qris_static','qris_dynamic','bank_transfer','ewallet','virtual_account','gateway') NOT NULL;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='payment_methods' AND COLUMN_NAME='topup_mode');
SET @q = IF(@c=0, 'ALTER TABLE `payment_methods` ADD COLUMN `topup_mode` ENUM(''inherit'',''manual'',''auto'') NOT NULL DEFAULT ''inherit'' AFTER `method_type`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 7. custom_pages footer_html
SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='custom_pages' AND COLUMN_NAME='footer_html');
SET @q = IF(@c=0, 'ALTER TABLE `custom_pages` ADD COLUMN `footer_html` MEDIUMTEXT DEFAULT NULL AFTER `unified_code`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 8. transactions columns & ENUM
SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='transactions' AND COLUMN_NAME='processing_mode');
SET @q = IF(@c=0, 'ALTER TABLE `transactions` ADD COLUMN `processing_mode` ENUM(''manual'',''auto'') NOT NULL DEFAULT ''manual'' AFTER `payment_status`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='transactions' AND COLUMN_NAME='admin_note');
SET @q = IF(@c=0, 'ALTER TABLE `transactions` ADD COLUMN `admin_note` VARCHAR(255) DEFAULT NULL AFTER `customer_message`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='transactions' AND COLUMN_NAME='refunded_at');
SET @q = IF(@c=0, 'ALTER TABLE `transactions` ADD COLUMN `refunded_at` DATETIME DEFAULT NULL AFTER `proof_image_url`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

ALTER TABLE `transactions`
    MODIFY COLUMN `status` ENUM('waiting_payment','waiting_confirmation','processing','pending','pending_review','success','failed','cancelled','refunded','expired') NOT NULL DEFAULT 'waiting_payment';

-- 9. topups columns & ENUM
SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='topups' AND COLUMN_NAME='processing_mode');
SET @q = IF(@c=0, 'ALTER TABLE `topups` ADD COLUMN `processing_mode` ENUM(''manual'',''auto'') NOT NULL DEFAULT ''manual'' AFTER `payment_method_code`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='topups' AND COLUMN_NAME='payment_reference');
SET @q = IF(@c=0, 'ALTER TABLE `topups` ADD COLUMN `payment_reference` VARCHAR(120) DEFAULT NULL AFTER `proof_image_url`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

ALTER TABLE `topups`
    MODIFY COLUMN `status` ENUM('pending','waiting_confirmation','processing','approved','rejected','expired') NOT NULL DEFAULT 'pending';

-- 10. Topup logs, MotaZR Payment Invoices & Webhook Logs
CREATE TABLE IF NOT EXISTS `topup_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `topup_id` BIGINT UNSIGNED NOT NULL,
    `status_from` VARCHAR(40) DEFAULT NULL,
    `status_to` VARCHAR(40) NOT NULL,
    `note` TEXT,
    `actor` VARCHAR(64) DEFAULT 'system',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`topup_id`) REFERENCES `topups`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`topup_id`) REFERENCES `topups`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- 11. Account Deletions, Appeals, Deeplinks, Dagets, Security Events
CREATE TABLE IF NOT EXISTS `account_deletion_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `original_user_id` BIGINT UNSIGNED NOT NULL,
    `email_hash` CHAR(64) NOT NULL,
    `reason` TEXT,
    `source` ENUM('app_auto','web_auto','admin') NOT NULL DEFAULT 'app_auto',
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `deleted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `account_appeals` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `email` VARCHAR(160) NOT NULL,
    `message` TEXT NOT NULL,
    `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `admin_note` VARCHAR(500) DEFAULT NULL,
    `reviewed_by` INT UNSIGNED DEFAULT NULL,
    `reviewed_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `deeplinks` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `alias_code` VARCHAR(64) NOT NULL UNIQUE,
    `title` VARCHAR(140) NOT NULL,
    `link_type` ENUM('static','dynamic','temporary','one_time','expiring','campaign','referral','claim','custom_page') NOT NULL DEFAULT 'dynamic',
    `target_type` ENUM('home','product','category','transaction','profile','custom_page','topup','daget') NOT NULL DEFAULT 'home',
    `target_value` VARCHAR(160) NOT NULL DEFAULT '',
    `params_json` TEXT,
    `max_uses` INT UNSIGNED DEFAULT NULL,
    `use_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `claim_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `expires_at` DATETIME DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `deeplink_clicks` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `deeplink_id` BIGINT UNSIGNED NOT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `user_agent` VARCHAR(255) DEFAULT NULL,
    `opened_in_app` TINYINT(1) NOT NULL DEFAULT 0,
    `clicked_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`deeplink_id`) REFERENCES `deeplinks`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `dagets` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(32) NOT NULL UNIQUE,
    `creator_type` ENUM('admin','user') NOT NULL DEFAULT 'admin',
    `creator_user_id` BIGINT UNSIGNED DEFAULT NULL,
    `creator_admin_id` INT UNSIGNED DEFAULT NULL,
    `title` VARCHAR(140) NOT NULL,
    `description` VARCHAR(500) DEFAULT '',
    `custom_style` VARCHAR(64) NOT NULL DEFAULT 'ocean',
    `total_amount` BIGINT UNSIGNED NOT NULL,
    `remaining_amount` BIGINT UNSIGNED NOT NULL,
    `max_recipients` INT UNSIGNED NOT NULL,
    `claimed_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `split_mode` ENUM('equal','random') NOT NULL DEFAULT 'random',
    `pin_hash` VARCHAR(255) DEFAULT NULL,
    `min_membership_id` INT UNSIGNED DEFAULT NULL,
    `expires_at` DATETIME DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='dagets' AND COLUMN_NAME='custom_style');
SET @q = IF(@c=0, 'ALTER TABLE `dagets` ADD COLUMN `custom_style` VARCHAR(64) NOT NULL DEFAULT ''ocean'' AFTER `description`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS `daget_claims` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `daget_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `idempotency_key` VARCHAR(120) NOT NULL UNIQUE,
    `amount` BIGINT UNSIGNED NOT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `claimed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_daget_user` (`daget_id`, `user_id`),
    FOREIGN KEY (`daget_id`) REFERENCES `dagets`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `security_events` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` BIGINT UNSIGNED DEFAULT NULL,
    `device_uuid` VARCHAR(100) DEFAULT NULL,
    `event_type` VARCHAR(80) NOT NULL,
    `action_taken` VARCHAR(40) NOT NULL DEFAULT 'warn',
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `endpoint` VARCHAR(120) DEFAULT NULL,
    `package_claimed` VARCHAR(100) DEFAULT NULL,
    `cert_status` VARCHAR(32) NOT NULL DEFAULT 'unchecked',
    `integrity_verdict` VARCHAR(32) NOT NULL DEFAULT 'not_configured',
    `risk_score` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `session_id` BIGINT UNSIGNED DEFAULT NULL,
    `decision` VARCHAR(24) NOT NULL DEFAULT 'allow',
    `meta_json` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='security_events' AND COLUMN_NAME='endpoint');
SET @q = IF(@c=0, 'ALTER TABLE `security_events` ADD COLUMN `endpoint` VARCHAR(120) DEFAULT NULL AFTER `ip_address`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='security_events' AND COLUMN_NAME='package_claimed');
SET @q = IF(@c=0, 'ALTER TABLE `security_events` ADD COLUMN `package_claimed` VARCHAR(100) DEFAULT NULL AFTER `endpoint`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='security_events' AND COLUMN_NAME='cert_status');
SET @q = IF(@c=0, 'ALTER TABLE `security_events` ADD COLUMN `cert_status` VARCHAR(32) NOT NULL DEFAULT ''unchecked'' AFTER `package_claimed`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='security_events' AND COLUMN_NAME='integrity_verdict');
SET @q = IF(@c=0, 'ALTER TABLE `security_events` ADD COLUMN `integrity_verdict` VARCHAR(32) NOT NULL DEFAULT ''not_configured'' AFTER `cert_status`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='security_events' AND COLUMN_NAME='risk_score');
SET @q = IF(@c=0, 'ALTER TABLE `security_events` ADD COLUMN `risk_score` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `integrity_verdict`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='security_events' AND COLUMN_NAME='session_id');
SET @q = IF(@c=0, 'ALTER TABLE `security_events` ADD COLUMN `session_id` BIGINT UNSIGNED DEFAULT NULL AFTER `risk_score`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='security_events' AND COLUMN_NAME='decision');
SET @q = IF(@c=0, 'ALTER TABLE `security_events` ADD COLUMN `decision` VARCHAR(24) NOT NULL DEFAULT ''allow'' AFTER `session_id`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 12. Settings, MotaZR Payment Method & Notifications
INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('default_topup_mode', 'manual', 'payment'),
('default_transaction_mode', 'manual', 'payment'),
('registration_enabled', '1', 'auth'),
('max_devices_per_user', '5', 'auth'),
('max_login_attempts', '10', 'auth'),
('risk_policy_root', 'block_login', 'security'),
('risk_policy_dev_mode', 'block_login', 'security'),
('risk_policy_debugger', 'block_login', 'security'),
('risk_policy_tamper', 'block_login', 'security'),
('risk_policy_vpn', 'block_login', 'security'),
('risk_policy_mitm_cert', 'block_login', 'security'),
('risk_policy_emulator', 'warn', 'security'),
('risk_policy_play_integrity', 'warn', 'security'),
('risk_policy_integrity_fail', 'warn', 'security'),
('require_play_store_install', '0', 'security'),
('play_integrity_project_number', '', 'security'),
('play_integrity_service_account_json', '', 'security'),
('apk_expected_sha256', '', 'security'),
('enforce_device_session_binding', '1', 'security'),
('strict_anti_replay', '1', 'security'),
('enforce_cloudflare', '0', 'security'),
('risk_score_limit_threshold', '50', 'security'),
('risk_score_block_threshold', '80', 'security'),
('assetlinks_sha256_fingerprints', '', 'deeplink'),
('open_api_require_token', '0', 'api_tokens'),
('custom_page_default_footer', '', 'general'),
('receipt_header', 'SKYZZ PEDIA — STRUK RESMI', 'receipt'),
('receipt_footer', 'Terima kasih telah bertransaksi di Skyzz Pedia. Simpan struk ini sebagai bukti sah.', 'receipt'),
('receipt_paper_size', '58mm', 'receipt'),
('receipt_show_qr', '1', 'receipt'),
('receipt_support_text', 'Bantuan CS: WhatsApp 6281234567890', 'receipt'),
('payment_gateway_webhook_secret', '', 'api'),
('motazr_enabled', '0', 'payment'),
('motazr_api_key', '', 'payment'),
('motazr_webhook_secret', '', 'payment'),
('motazr_api_url', 'https://app.motazr.com/api/payment', 'payment'),
('motazr_min_amount', '10000', 'payment'),
('motazr_max_amount', '5000000', 'payment'),
('motazr_expiry_minutes', '60', 'payment');

INSERT IGNORE INTO `payment_methods` (`code`, `name`, `method_type`, `topup_mode`, `account_number`, `account_name`, `qris_image_url`, `admin_fee`, `min_amount`, `max_amount`, `requires_login`, `requires_proof`, `allow_topup`, `allow_checkout`, `instructions`, `sort_order`, `enabled`) VALUES
('motazr', 'MotaZR Direct Payment', 'gateway', 'auto', NULL, 'MotaZR Gateway', NULL, 0, 10000, 5000000, 1, 0, 1, 0, 'Pembayaran otomatis melalui MotaZR Direct Payment. Transfer tepat sesuai Total Bayar hingga digit kode unik.', 1, 0);

UPDATE `app_settings` SET `setting_value` = '0' WHERE `setting_key` IN ('guest_mode_enabled', 'guest_checkout_enabled');
UPDATE `app_settings` SET `setting_value` = 'block_login' WHERE `setting_key` IN ('risk_policy_root', 'risk_policy_debugger', 'risk_policy_dev_mode', 'risk_policy_tamper', 'risk_policy_vpn', 'risk_policy_mitm_cert');

ALTER TABLE `notifications`
    MODIFY COLUMN `target_type` ENUM('all','user','membership','device') NOT NULL DEFAULT 'all';

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@skyzz_db AND TABLE_NAME='notifications' AND COLUMN_NAME='target_device_uuid');
SET @q = IF(@c=0, 'ALTER TABLE `notifications` ADD COLUMN `target_device_uuid` VARCHAR(100) DEFAULT NULL AFTER `target_id`', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

UPDATE `custom_pages`
SET `unified_code` = '<style>:root{--p:{{warna_utama}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}@media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}.card{background:var(--card);border:1px solid var(--bd);border-radius:15px;padding:14px;margin-bottom:10px}.row{display:flex;justify-content:space-between;align-items:center}.mut{color:var(--mut);font-size:12px}.chips{display:flex;gap:6px;overflow-x:auto;margin-bottom:12px}.ch{padding:6px 12px;border-radius:99px;border:1px solid var(--bd);background:var(--card);color:var(--ink);font-size:12px;font-weight:700}</style><h3 style="margin:0 0 10px">Riwayat Transaksi</h3><div class="chips"><button class="ch" onclick="loadTrx(\'all\')">Semua</button><button class="ch" onclick="loadTrx(\'success\')">Sukses</button><button class="ch" onclick="loadTrx(\'pending\')">Proses</button><button class="ch" onclick="loadTrx(\'failed\')">Gagal</button></div><div id="tlist"><div class="card mut">Memuat riwayat transaksi...</div></div><script>function loadTrx(st){Skyzz.api("GET","/transactions?status="+st,"","onTrx");}window.onTrx=function(raw){var r=JSON.parse(raw),l=(r.success&&r.data)?r.data:[];tlist.innerHTML=l.length?l.map(function(t){return "<div class=card style=cursor:pointer onclick=Skyzz.openNative(\'trx_detail\',\'"+t.ref_id+"\')><div class=row><b>"+t.product_name+"</b><span style=font-size:11px;font-weight:700;color:var(--p)>"+t.status.toUpperCase()+"</span></div><div class=row style=margin-top:6px><span class=mut>"+t.ref_id+" • "+t.destination+"</span><b>Rp "+Number(t.total_amount).toLocaleString("id-ID")+"</b></div>"+(t.serial_number?"<div style=margin-top:5px;font-family:monospace;font-size:12px;color:#10B981>SN: "+t.serial_number+"</div>":"")+"<div class=row style=margin-top:8px;padding-top:6px;border-top:1px dashed var(--bd)><span class=mut>"+(t.created_at||"")+"</span><span style=font-size:11.5px;font-weight:700;color:var(--p)>Detail &amp; Cetak Struk ›</span></div></div>"}).join(""):"<div class=card style=text-align:center;padding:24px><b>Belum ada transaksi</b><p class=mut>Transaksi Anda akan tampil otomatis di sini.</p></div>";};loadTrx("all");</script>',
    `version` = `version` + 1,
    `cache_id` = 'page-riwayat-v3'
WHERE `page_id` = 'riwayat' AND (`cache_id` LIKE 'page-riwayat-v1%' OR `cache_id` LIKE 'page-riwayat-v2%');

INSERT IGNORE INTO `custom_pages` (`page_id`, `name`, `page_type`, `unified_code`, `version`, `cache_id`, `requires_login`, `api_permissions_json`) VALUES
(
  'mutasi', 'Mutasi Saldo', 'unified_code',
  '<style>:root{--p:{{warna_utama}};--pd:{{warna_gelap}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}@media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}.hero{background:linear-gradient(135deg,var(--p),var(--pd));color:#fff;border-radius:18px;padding:16px;margin-bottom:12px}.card{background:var(--card);border:1px solid var(--bd);border-radius:14px;padding:13px;margin-bottom:9px}.row{display:flex;justify-content:space-between;align-items:center;gap:8px}.mut{color:var(--mut);font-size:12px}.chips{display:flex;gap:6px;overflow-x:auto;margin-bottom:12px}.ch{padding:6px 12px;border-radius:99px;border:1px solid var(--bd);background:var(--card);color:var(--ink);font-size:12px;font-weight:700;white-space:nowrap}</style><div class="hero"><div style="font-size:12px;opacity:.85">Saldo Aktif Dompet</div><h2 id="bal" style="margin:4px 0">Rp {{saldo_user}}</h2><div id="pts" style="font-size:12px;opacity:.9">{{nama_poin}}: {{poin_member}}</div></div><div class="chips"><button class="ch" onclick="loadMut(\'all\')">Semua</button><button class="ch" onclick="loadMut(\'credit\')">Masuk (+)</button><button class="ch" onclick="loadMut(\'debit\')">Keluar (-)</button><button class="ch" onclick="loadMut(\'topup\')">Top Up</button><button class="ch" onclick="loadMut(\'debit_trx\')">Transaksi</button><button class="ch" onclick="loadMut(\'refund\')">Refund</button></div><div id="mlist"><div class="card mut">Memuat mutasi saldo...</div></div><script>function loadMut(tp){Skyzz.api("GET","/wallet/history?type="+encodeURIComponent(tp),"","onMut");}window.onMut=function(raw){var r=JSON.parse(raw);if(!r.success||!r.data){mlist.innerHTML="<div class=card mut>"+(r.message||"Silakan login untuk melihat mutasi saldo.")+"</div>";return;}bal.textContent="Rp "+Number(r.data.balance||0).toLocaleString("id-ID");pts.textContent="{{nama_poin}}: "+Number(r.data.points||0).toLocaleString("id-ID");var l=r.data.ledgers||[];mlist.innerHTML=l.length?l.map(function(x){var plus=Number(x.amount)>=0;var clk=(x.reference_id&&x.reference_id.indexOf("TRX")===0)?" onclick=Skyzz.openNative(\'trx_detail\',\'"+x.reference_id+"\') style=cursor:pointer":"";return "<div class=card"+clk+"><div class=row><b>"+(x.description||x.type)+"</b><b style=color:"+(plus?"#10B981":"#EF4444")+">"+(plus?"+":"-")+"Rp "+Math.abs(Number(x.amount)).toLocaleString("id-ID")+"</b></div><div class=row style=margin-top:5px><span class=mut>"+(x.reference_id||x.type)+" • "+x.created_at+"</span><span class=mut>Rp "+Number(x.balance_before).toLocaleString("id-ID")+" → Rp "+Number(x.balance_after).toLocaleString("id-ID")+"</span></div></div>"}).join(""):"<div class=card style=text-align:center;padding:24px><b>Belum ada mutasi saldo</b><p class=mut>Mutasi saldo masuk &amp; keluar akan tampil otomatis di sini.</p></div>";};loadMut("all");</script>',
  1, 'page-mutasi-v1', 1, '["wallet.topup"]'
);
