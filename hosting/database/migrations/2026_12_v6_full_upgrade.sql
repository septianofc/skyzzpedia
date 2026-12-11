-- ============================================================================
-- SKYZZ PEDIA - MIGRATION V6 (Granular Blocks, Device Appeals, Dual Push
-- FCM + OneSignal, Email OTP SMTP, Membership Subscriptions, Public Daget,
-- Custom Page Modes, Loading Overlay)
-- ============================================================================

ALTER TABLE custom_pages
    ADD COLUMN IF NOT EXISTS page_mode ENUM('unified_code','webview_url','kotlin_spec') NOT NULL DEFAULT 'unified_code' AFTER page_type,
    ADD COLUMN IF NOT EXISTS external_url VARCHAR(500) DEFAULT NULL AFTER page_mode,
    ADD COLUMN IF NOT EXISTS kotlin_spec MEDIUMTEXT DEFAULT NULL AFTER external_url;

ALTER TABLE memberships
    ADD COLUMN IF NOT EXISTS billing_cycle ENUM('lifetime','daily','weekly','monthly','yearly') NOT NULL DEFAULT 'lifetime' AFTER upgrade_price,
    ADD COLUMN IF NOT EXISTS duration_days INT UNSIGNED NOT NULL DEFAULT 0 AFTER billing_cycle,
    ADD COLUMN IF NOT EXISTS benefits_json TEXT DEFAULT NULL AFTER points_multiplier,
    ADD COLUMN IF NOT EXISTS voucher_code VARCHAR(40) DEFAULT NULL AFTER benefits_json;

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS membership_expires_at DATETIME DEFAULT NULL AFTER membership_id,
    ADD COLUMN IF NOT EXISTS email_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER membership_expires_at;

ALTER TABLE categories
    ADD COLUMN IF NOT EXISTS is_blocked TINYINT(1) NOT NULL DEFAULT 0 AFTER processing_mode,
    ADD COLUMN IF NOT EXISTS block_reason VARCHAR(255) DEFAULT NULL AFTER is_blocked;

ALTER TABLE products
    ADD COLUMN IF NOT EXISTS is_blocked TINYINT(1) NOT NULL DEFAULT 0 AFTER processing_mode,
    ADD COLUMN IF NOT EXISTS block_reason VARCHAR(255) DEFAULT NULL AFTER is_blocked;

ALTER TABLE payment_methods
    ADD COLUMN IF NOT EXISTS topup_block_reason VARCHAR(255) DEFAULT NULL AFTER allow_topup;

ALTER TABLE dagets
    ADD COLUMN IF NOT EXISTS visibility ENUM('public','private') NOT NULL DEFAULT 'private' AFTER custom_style;

CREATE TABLE IF NOT EXISTS device_appeals (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_queue (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_otps (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    email VARCHAR(160) NOT NULL,
    purpose ENUM('login','register','reset','verify') NOT NULL DEFAULT 'login',
    otp_hash CHAR(64) NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    verified_at DATETIME DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_otp_email_purpose (email, purpose, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS membership_subscriptions (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO app_settings (setting_key, setting_value, setting_group) VALUES
('fcm_service_account_path', '', 'firebase'),
('notification_provider', 'fcm', 'notifications'),
('onesignal_enabled', '0', 'notifications'),
('onesignal_app_id', '69b537e3-dfd6-48d3-a677-19331c3f6f89', 'notifications'),
('onesignal_rest_api_key', '', 'notifications'),
('notif_event_trx_success', '1', 'notifications'),
('notif_event_trx_failed', '1', 'notifications'),
('notif_event_trx_pending', '1', 'notifications'),
('notif_event_topup_created', '1', 'notifications'),
('notif_event_topup_pending', '1', 'notifications'),
('notif_event_topup_success', '1', 'notifications'),
('notif_event_topup_failed', '1', 'notifications'),
('notif_event_qris_transfer', '1', 'notifications'),
('notif_event_daget', '1', 'notifications'),
('notif_event_membership', '1', 'notifications'),
('notif_event_admin', '1', 'notifications'),
('otp_login_enabled', '0', 'auth'),
('otp_register_enabled', '0', 'auth'),
('otp_expiry_minutes', '10', 'auth'),
('smtp_host', 'smtp.gmail.com', 'smtp'),
('smtp_port', '587', 'smtp'),
('smtp_encryption', 'tls', 'smtp'),
('smtp_user', '', 'smtp'),
('smtp_app_password', '', 'smtp'),
('smtp_from_name', 'Skyzz Pedia', 'smtp'),
('app_loading_type', 'default', 'general'),
('app_loading_media_url', '', 'general'),
('app_loading_text', 'Memuat...', 'general'),
('apk_download_url', '', 'general');
