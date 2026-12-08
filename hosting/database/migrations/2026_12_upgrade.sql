-- ============================================================================
-- Skyzz Pedia — Incremental Production Migration (cPanel MySQL / MariaDB)
-- Safe to run on an existing Skyzz Pedia database to add v2 tables & columns
-- ============================================================================

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS suspension_reason VARCHAR(500) DEFAULT NULL AFTER status,
    ADD COLUMN IF NOT EXISTS suspension_type ENUM('temporary','permanent') DEFAULT 'temporary' AFTER suspension_reason,
    ADD COLUMN IF NOT EXISTS suspended_at DATETIME DEFAULT NULL AFTER suspension_type;

ALTER TABLE wallet_ledgers
    MODIFY COLUMN type ENUM('topup','debit_trx','refund','transfer_in','transfer_out','point_convert','referral_bonus','admin_credit','admin_debit','daget_create','daget_claim') NOT NULL;

ALTER TABLE user_devices
    ADD COLUMN IF NOT EXISTS os_version VARCHAR(40) DEFAULT NULL AFTER device_name,
    ADD COLUMN IF NOT EXISTS is_blocked TINYINT(1) NOT NULL DEFAULT 0 AFTER last_ip;

ALTER TABLE firebase_devices
    ADD COLUMN IF NOT EXISTS device_name VARCHAR(120) DEFAULT 'Android Device' AFTER device_uuid,
    ADD COLUMN IF NOT EXISTS os_version VARCHAR(40) DEFAULT NULL AFTER device_name,
    ADD COLUMN IF NOT EXISTS app_version VARCHAR(32) DEFAULT 'v1.0.0.0' AFTER os_version,
    ADD COLUMN IF NOT EXISTS last_ip VARCHAR(45) DEFAULT NULL AFTER fcm_token,
    MODIFY COLUMN fcm_token VARCHAR(255) NOT NULL DEFAULT '';

ALTER TABLE categories
    ADD COLUMN IF NOT EXISTS processing_mode ENUM('inherit','manual','auto') NOT NULL DEFAULT 'inherit' AFTER input_label;

ALTER TABLE providers
    ADD COLUMN IF NOT EXISTS processing_mode ENUM('inherit','manual','auto') NOT NULL DEFAULT 'inherit' AFTER sandbox_mode,
    ADD COLUMN IF NOT EXISTS maintenance_mode TINYINT(1) NOT NULL DEFAULT 0 AFTER processing_mode;

ALTER TABLE products
    ADD COLUMN IF NOT EXISTS processing_mode ENUM('inherit','manual','auto') NOT NULL DEFAULT 'inherit' AFTER stock;

ALTER TABLE payment_methods
    ADD COLUMN IF NOT EXISTS topup_mode ENUM('inherit','manual','auto') NOT NULL DEFAULT 'inherit' AFTER method_type;

ALTER TABLE transactions
    ADD COLUMN IF NOT EXISTS processing_mode ENUM('manual','auto') NOT NULL DEFAULT 'manual' AFTER payment_status,
    ADD COLUMN IF NOT EXISTS admin_note VARCHAR(255) DEFAULT NULL AFTER customer_message,
    ADD COLUMN IF NOT EXISTS refunded_at DATETIME DEFAULT NULL AFTER proof_image_url,
    MODIFY COLUMN status ENUM('waiting_payment','waiting_confirmation','processing','pending','pending_review','success','failed','cancelled','refunded','expired') NOT NULL DEFAULT 'waiting_payment';

ALTER TABLE topups
    ADD COLUMN IF NOT EXISTS processing_mode ENUM('manual','auto') NOT NULL DEFAULT 'manual' AFTER payment_method_code,
    ADD COLUMN IF NOT EXISTS payment_reference VARCHAR(120) DEFAULT NULL AFTER proof_image_url,
    MODIFY COLUMN status ENUM('pending','waiting_confirmation','processing','approved','rejected','expired') NOT NULL DEFAULT 'pending';

CREATE TABLE IF NOT EXISTS topup_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    topup_id BIGINT UNSIGNED NOT NULL,
    status_from VARCHAR(40) DEFAULT NULL,
    status_to VARCHAR(40) NOT NULL,
    note TEXT,
    actor VARCHAR(64) DEFAULT 'system',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (topup_id) REFERENCES topups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS account_deletion_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    original_user_id BIGINT UNSIGNED NOT NULL,
    email_hash CHAR(64) NOT NULL,
    reason TEXT,
    source ENUM('app_auto','web_auto','admin') NOT NULL DEFAULT 'app_auto',
    ip_address VARCHAR(45) DEFAULT NULL,
    deleted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS account_appeals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    email VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    admin_note VARCHAR(500) DEFAULT NULL,
    reviewed_by INT UNSIGNED DEFAULT NULL,
    reviewed_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS deeplinks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    alias_code VARCHAR(64) NOT NULL UNIQUE,
    title VARCHAR(140) NOT NULL,
    link_type ENUM('static','dynamic','temporary','one_time','expiring','campaign','referral','claim','custom_page') NOT NULL DEFAULT 'dynamic',
    target_type ENUM('home','product','category','transaction','profile','custom_page','topup','daget') NOT NULL DEFAULT 'home',
    target_value VARCHAR(160) NOT NULL DEFAULT '',
    params_json TEXT,
    max_uses INT UNSIGNED DEFAULT NULL,
    use_count INT UNSIGNED NOT NULL DEFAULT 0,
    claim_count INT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS deeplink_clicks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    deeplink_id BIGINT UNSIGNED NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent VARCHAR(255) DEFAULT NULL,
    opened_in_app TINYINT(1) NOT NULL DEFAULT 0,
    clicked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (deeplink_id) REFERENCES deeplinks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dagets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(32) NOT NULL UNIQUE,
    creator_type ENUM('admin','user') NOT NULL DEFAULT 'admin',
    creator_user_id BIGINT UNSIGNED DEFAULT NULL,
    creator_admin_id INT UNSIGNED DEFAULT NULL,
    title VARCHAR(140) NOT NULL,
    description VARCHAR(500) DEFAULT '',
    total_amount BIGINT UNSIGNED NOT NULL,
    remaining_amount BIGINT UNSIGNED NOT NULL,
    max_recipients INT UNSIGNED NOT NULL,
    claimed_count INT UNSIGNED NOT NULL DEFAULT 0,
    split_mode ENUM('equal','random') NOT NULL DEFAULT 'random',
    pin_hash VARCHAR(255) DEFAULT NULL,
    min_membership_id INT UNSIGNED DEFAULT NULL,
    expires_at DATETIME DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS daget_claims (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    daget_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    idempotency_key VARCHAR(120) NOT NULL UNIQUE,
    amount BIGINT UNSIGNED NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    claimed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_daget_user (daget_id, user_id),
    FOREIGN KEY (daget_id) REFERENCES dagets(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS security_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    device_uuid VARCHAR(100) DEFAULT NULL,
    event_type VARCHAR(80) NOT NULL,
    action_taken VARCHAR(40) NOT NULL DEFAULT 'warn',
    ip_address VARCHAR(45) DEFAULT NULL,
    meta_json TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO app_settings (setting_key, setting_value, setting_group) VALUES
('default_topup_mode', 'manual', 'payment'),
('default_transaction_mode', 'manual', 'payment'),
('registration_enabled', '1', 'auth'),
('max_devices_per_user', '5', 'auth'),
('max_login_attempts', '10', 'auth'),
('risk_policy_root', 'block_login', 'security'),
('risk_policy_dev_mode', 'block_login', 'security'),
('risk_policy_debugger', 'block_login', 'security'),
('risk_policy_tamper', 'block_login', 'security'),
('risk_policy_emulator', 'warn', 'security'),
('risk_policy_play_integrity', 'warn', 'security'),
('risk_policy_integrity_fail', 'warn', 'security'),
('require_play_store_install', '0', 'security'),
('play_integrity_project_number', '', 'security'),
('apk_expected_sha256', '', 'security'),
('assetlinks_sha256_fingerprints', '', 'deeplink'),
('receipt_header', 'SKYZZ PEDIA — STRUK RESMI', 'receipt'),
('receipt_footer', 'Terima kasih telah bertransaksi di Skyzz Pedia. Simpan struk ini sebagai bukti sah.', 'receipt'),
('receipt_paper_size', '58mm', 'receipt'),
('receipt_show_qr', '1', 'receipt'),
('receipt_support_text', 'Bantuan CS: WhatsApp 6281234567890', 'receipt'),
('payment_gateway_webhook_secret', '', 'api');

UPDATE app_settings SET setting_value = '0' WHERE setting_key IN ('guest_mode_enabled', 'guest_checkout_enabled');
UPDATE app_settings SET setting_value = 'block_login' WHERE setting_key IN ('risk_policy_root', 'risk_policy_debugger', 'risk_policy_dev_mode', 'risk_policy_tamper');

ALTER TABLE notifications
    MODIFY COLUMN target_type ENUM('all','user','membership','device') NOT NULL DEFAULT 'all',
    ADD COLUMN IF NOT EXISTS target_device_uuid VARCHAR(100) DEFAULT NULL AFTER target_id;
