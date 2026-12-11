-- ============================================================================
-- SKYZZ PEDIA - FULL PRODUCTION MYSQL / MARIADB SCHEMA & SEEDER (cPanel READY)
-- Package: com.skyzzpediapay.app.id | Version: v1.0.0.0 | Zero Deep Links
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Admin Roles, Admins & Admin Audit Logs
CREATE TABLE IF NOT EXISTS admin_roles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_key VARCHAR(40) NOT NULL UNIQUE,
    display_name VARCHAR(80) NOT NULL,
    permissions_json TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_id INT UNSIGNED NOT NULL DEFAULT 1,
    username VARCHAR(64) NOT NULL UNIQUE,
    email VARCHAR(160) NOT NULL UNIQUE,
    full_name VARCHAR(120) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    api_token_hash CHAR(64) DEFAULT NULL UNIQUE,
    csrf_token CHAR(64) DEFAULT NULL,
    token_expires_at DATETIME DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES admin_roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED DEFAULT NULL,
    action VARCHAR(100) NOT NULL,
    details TEXT,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_admin_logs_time (created_at),
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Application Dynamic Config, Settings & Versions
CREATE TABLE IF NOT EXISTS app_configs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    app_id VARCHAR(64) NOT NULL UNIQUE,
    app_name VARCHAR(120) NOT NULL DEFAULT 'Skyzz Pedia',
    store_name VARCHAR(120) NOT NULL DEFAULT 'Skyzz Pedia',
    package_name VARCHAR(150) NOT NULL UNIQUE,
    app_version VARCHAR(32) NOT NULL DEFAULT 'v1.0.0.0',
    version_code INT UNSIGNED NOT NULL DEFAULT 1,
    cache_id VARCHAR(64) NOT NULL DEFAULT 'skyzzpedia-v1',
    theme_primary VARCHAR(16) NOT NULL DEFAULT '#1B8EF2',
    theme_dark VARCHAR(16) NOT NULL DEFAULT '#0B4D8C',
    theme_light VARCHAR(16) NOT NULL DEFAULT '#E8F4FE',
    theme_accent VARCHAR(16) NOT NULL DEFAULT '#FF6B00',
    logo_url VARCHAR(255) DEFAULT '/assets/img/logo.png',
    icon_url VARCHAR(255) DEFAULT '/assets/img/logo.png',
    website_url VARCHAR(255) DEFAULT 'https://app.septianfr.web.id',
    privacy_policy_url VARCHAR(255) DEFAULT 'https://app.septianfr.web.id/privacy-policy',
    terms_url VARCHAR(255) DEFAULT 'https://app.septianfr.web.id/kebijakan-layanan',
    account_deletion_url VARCHAR(255) DEFAULT 'https://app.septianfr.web.id/akun/account-deletion',
    admin_whatsapp VARCHAR(40) DEFAULT '6281234567890',
    admin_email VARCHAR(120) DEFAULT 'support@septianfr.web.id',
    maintenance_mode TINYINT(1) NOT NULL DEFAULT 0,
    maintenance_message TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(80) NOT NULL UNIQUE,
    setting_value TEXT,
    setting_group VARCHAR(40) NOT NULL DEFAULT 'general',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_versions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    app_id VARCHAR(64) NOT NULL,
    version_name VARCHAR(32) NOT NULL,
    version_code INT UNSIGNED NOT NULL,
    min_version_code INT UNSIGNED NOT NULL DEFAULT 1,
    download_url VARCHAR(255) NOT NULL,
    play_store_url VARCHAR(255) DEFAULT NULL,
    force_update TINYINT(1) NOT NULL DEFAULT 0,
    message VARCHAR(255) DEFAULT 'Tersedia pembaruan Skyzz Pedia',
    changelog_json TEXT,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    published_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ver_app (app_id, version_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Custom Navigation & Unified Custom Pages
CREATE TABLE IF NOT EXISTS custom_navigation (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nav_key VARCHAR(64) NOT NULL UNIQUE,
    label VARCHAR(60) NOT NULL,
    icon_name VARCHAR(80) NOT NULL DEFAULT 'fa-house',
    icon_url VARCHAR(255) DEFAULT NULL,
    active_color VARCHAR(16) DEFAULT '#1B8EF2',
    inactive_color VARCHAR(16) DEFAULT '#7A869A',
    position ENUM('normal','center') NOT NULL DEFAULT 'normal',
    shape ENUM('default','circle_elevated') NOT NULL DEFAULT 'default',
    page_type ENUM('custom_page','url') NOT NULL DEFAULT 'custom_page',
    target VARCHAR(160) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    requires_login TINYINT(1) NOT NULL DEFAULT 0,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS custom_pages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    page_id VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    page_type VARCHAR(40) NOT NULL DEFAULT 'unified_code',
    page_mode ENUM('unified_code','webview_url','kotlin_spec') NOT NULL DEFAULT 'unified_code',
    external_url VARCHAR(500) DEFAULT NULL,
    kotlin_spec MEDIUMTEXT DEFAULT NULL,
    page_category ENUM('core_template','custom_feature') NOT NULL DEFAULT 'custom_feature',
    unified_code LONGTEXT NOT NULL,
    footer_html MEDIUMTEXT DEFAULT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    cache_id VARCHAR(80) NOT NULL,
    requires_login TINYINT(1) NOT NULL DEFAULT 0,
    cache_enabled TINYINT(1) NOT NULL DEFAULT 1,
    api_permissions_json TEXT,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS custom_page_versions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    page_id VARCHAR(80) NOT NULL,
    version INT UNSIGNED NOT NULL,
    unified_code LONGTEXT NOT NULL,
    changed_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cpv_page (page_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Memberships, Users, Sessions, Devices, Firebase Devices, Referrals, Points
CREATE TABLE IF NOT EXISTS memberships (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE,
    badge_color VARCHAR(16) NOT NULL DEFAULT '#1B8EF2',
    min_transactions INT UNSIGNED NOT NULL DEFAULT 0,
    min_spend BIGINT UNSIGNED NOT NULL DEFAULT 0,
    upgrade_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
    billing_cycle ENUM('lifetime','daily','weekly','monthly','yearly') NOT NULL DEFAULT 'lifetime',
    duration_days INT UNSIGNED NOT NULL DEFAULT 0,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    cashback_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    commission_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    points_multiplier DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    benefits_json TEXT DEFAULT NULL,
    voucher_code VARCHAR(40) DEFAULT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL UNIQUE,
    phone VARCHAR(30) DEFAULT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    app_pin_hash VARCHAR(255) DEFAULT NULL,
    trx_pin_hash VARCHAR(255) DEFAULT NULL,
    photo_url VARCHAR(255) DEFAULT NULL,
    referral_code VARCHAR(32) NOT NULL UNIQUE,
    referred_by BIGINT UNSIGNED DEFAULT NULL,
    membership_id INT UNSIGNED NOT NULL DEFAULT 1,
    membership_expires_at DATETIME DEFAULT NULL,
    email_verified TINYINT(1) NOT NULL DEFAULT 0,
    google_sub VARCHAR(128) DEFAULT NULL UNIQUE,
    biometric_enabled TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('active','pending_moderation','suspended','deleted') NOT NULL DEFAULT 'active',
    suspension_reason VARCHAR(500) DEFAULT NULL,
    suspension_type ENUM('temporary','permanent') DEFAULT 'temporary',
    suspended_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_status (status),
    FOREIGN KEY (membership_id) REFERENCES memberships(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wallets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    balance BIGINT NOT NULL DEFAULT 0,
    pending_balance BIGINT NOT NULL DEFAULT 0,
    points INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wallet_ledgers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    wallet_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    idempotency_key VARCHAR(120) NOT NULL UNIQUE,
    type ENUM('topup','debit_trx','refund','transfer_in','transfer_out','point_convert','referral_bonus','admin_credit','admin_debit','daget_create','daget_claim','qris_disbursement','qris_refund') NOT NULL,
    amount BIGINT NOT NULL,
    balance_before BIGINT NOT NULL,
    balance_after BIGINT NOT NULL,
    reference_id VARCHAR(80) DEFAULT NULL,
    description VARCHAR(255) NOT NULL,
    actor VARCHAR(64) NOT NULL DEFAULT 'system',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_wl_user (user_id, created_at),
    FOREIGN KEY (wallet_id) REFERENCES wallets(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS points (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    delta INT NOT NULL,
    points_before INT NOT NULL,
    points_after INT NOT NULL,
    reason VARCHAR(160) NOT NULL,
    reference_id VARCHAR(80) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_points_user (user_id, created_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS referrals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    referrer_user_id BIGINT UNSIGNED NOT NULL,
    referred_user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    bonus_points INT UNSIGNED NOT NULL DEFAULT 25,
    bonus_balance BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('pending','credited') NOT NULL DEFAULT 'credited',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (referrer_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (referred_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    device_uuid VARCHAR(100) NOT NULL,
    access_token_hash CHAR(64) NOT NULL UNIQUE,
    refresh_token_hash CHAR(64) NOT NULL UNIQUE,
    access_expires_at DATETIME NOT NULL,
    refresh_expires_at DATETIME NOT NULL,
    revoked TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_us_user (user_id, revoked),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_devices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    device_uuid VARCHAR(100) NOT NULL,
    device_name VARCHAR(120) DEFAULT 'Android',
    os_version VARCHAR(40) DEFAULT NULL,
    app_version VARCHAR(32) DEFAULT 'v1.0.0.0',
    last_ip VARCHAR(45) DEFAULT NULL,
    is_blocked TINYINT(1) NOT NULL DEFAULT 0,
    last_seen_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_dev (user_id, device_uuid),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS firebase_devices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    device_uuid VARCHAR(100) NOT NULL UNIQUE,
    device_name VARCHAR(120) DEFAULT 'Android Device',
    os_version VARCHAR(40) DEFAULT NULL,
    app_version VARCHAR(32) DEFAULT 'v1.0.0.0',
    fcm_token VARCHAR(255) NOT NULL DEFAULT '',
    last_ip VARCHAR(45) DEFAULT NULL,
    notif_trx_enabled TINYINT(1) NOT NULL DEFAULT 1,
    notif_promo_enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_fcm_user (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Categories, Products, H2H Providers & Provider Products
CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    icon_name VARCHAR(80) DEFAULT 'fa-mobile-screen',
    icon_url VARCHAR(255) DEFAULT NULL,
    input_type VARCHAR(40) NOT NULL DEFAULT 'phone',
    input_label VARCHAR(80) NOT NULL DEFAULT 'Nomor Tujuan',
    processing_mode ENUM('inherit','manual','auto') NOT NULL DEFAULT 'inherit',
    is_blocked TINYINT(1) NOT NULL DEFAULT 0,
    block_reason VARCHAR(255) DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    enabled TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS providers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_code VARCHAR(40) NOT NULL UNIQUE,
    display_name VARCHAR(80) NOT NULL,
    base_url VARCHAR(255) NOT NULL,
    auth_mode VARCHAR(32) NOT NULL DEFAULT 'sign',
    member_id VARCHAR(120) DEFAULT '',
    username VARCHAR(120) DEFAULT '',
    api_key_or_sign VARCHAR(255) DEFAULT '',
    pin VARCHAR(64) DEFAULT '',
    password_val VARCHAR(255) DEFAULT '',
    webhook_secret VARCHAR(255) DEFAULT '',
    sandbox_mode TINYINT(1) NOT NULL DEFAULT 1,
    processing_mode ENUM('inherit','manual','auto') NOT NULL DEFAULT 'inherit',
    maintenance_mode TINYINT(1) NOT NULL DEFAULT 0,
    last_balance BIGINT DEFAULT NULL,
    connection_status VARCHAR(32) DEFAULT 'untested',
    last_checked_at DATETIME DEFAULT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    provider_id INT UNSIGNED DEFAULT NULL,
    code VARCHAR(64) NOT NULL UNIQUE,
    name VARCHAR(160) NOT NULL,
    description TEXT,
    image_url VARCHAR(255) DEFAULT NULL,
    provider_code VARCHAR(40) NOT NULL DEFAULT 'okeconnect',
    provider_sku VARCHAR(80) NOT NULL,
    capital_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
    selling_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
    commission BIGINT UNSIGNED NOT NULL DEFAULT 0,
    stock INT NOT NULL DEFAULT 9999,
    processing_mode ENUM('inherit','manual','auto') NOT NULL DEFAULT 'inherit',
    is_blocked TINYINT(1) NOT NULL DEFAULT 0,
    block_reason VARCHAR(255) DEFAULT NULL,
    is_popular TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('active','inactive','empty') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_prod_cat (category_id, status),
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE,
    FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS provider_products (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id INT UNSIGNED NOT NULL,
    provider_sku VARCHAR(80) NOT NULL,
    product_name VARCHAR(160) NOT NULL,
    category_label VARCHAR(80) DEFAULT '',
    brand_label VARCHAR(80) DEFAULT '',
    capital_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
    seller_status ENUM('active','empty') NOT NULL DEFAULT 'active',
    raw_json TEXT,
    synced_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_prov_sku (provider_id, provider_sku),
    FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Payment Methods, Transactions, Transaction Logs, Topups
CREATE TABLE IF NOT EXISTS payment_methods (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    method_type ENUM('wallet','qris_static','qris_dynamic','bank_transfer','ewallet','virtual_account','gateway') NOT NULL,
    topup_mode ENUM('inherit','manual','auto') NOT NULL DEFAULT 'inherit',
    account_number VARCHAR(100) DEFAULT NULL,
    account_name VARCHAR(120) DEFAULT NULL,
    qris_image_url VARCHAR(255) DEFAULT NULL,
    logo_url VARCHAR(255) DEFAULT NULL,
    admin_fee BIGINT UNSIGNED NOT NULL DEFAULT 0,
    min_amount BIGINT UNSIGNED NOT NULL DEFAULT 10000,
    max_amount BIGINT UNSIGNED NOT NULL DEFAULT 10000000,
    requires_login TINYINT(1) NOT NULL DEFAULT 1,
    requires_proof TINYINT(1) NOT NULL DEFAULT 1,
    allow_topup TINYINT(1) NOT NULL DEFAULT 1,
    topup_block_reason VARCHAR(255) DEFAULT NULL,
    allow_checkout TINYINT(1) NOT NULL DEFAULT 1,
    instructions TEXT,
    sort_order INT NOT NULL DEFAULT 0,
    enabled TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref_id VARCHAR(64) NOT NULL UNIQUE,
    idempotency_key VARCHAR(120) DEFAULT NULL UNIQUE,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    guest_token VARCHAR(100) DEFAULT NULL,
    device_uuid VARCHAR(100) DEFAULT NULL,
    category_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    product_code VARCHAR(64) NOT NULL,
    product_name VARCHAR(160) NOT NULL,
    destination VARCHAR(100) NOT NULL,
    capital_price BIGINT UNSIGNED NOT NULL,
    selling_price BIGINT UNSIGNED NOT NULL,
    discount_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
    admin_fee BIGINT UNSIGNED NOT NULL DEFAULT 0,
    unique_code INT UNSIGNED NOT NULL DEFAULT 0,
    total_amount BIGINT UNSIGNED NOT NULL,
    payment_method_code VARCHAR(40) NOT NULL,
    payment_status ENUM('unpaid','waiting_confirmation','paid','refunded','expired') NOT NULL DEFAULT 'unpaid',
    processing_mode ENUM('manual','auto') NOT NULL DEFAULT 'manual',
    provider_code VARCHAR(40) NOT NULL DEFAULT 'okeconnect',
    provider_trx_id VARCHAR(100) DEFAULT NULL,
    provider_status VARCHAR(40) DEFAULT NULL,
    status ENUM('waiting_payment','waiting_confirmation','processing','pending','pending_review','success','failed','cancelled','refunded','expired') NOT NULL DEFAULT 'waiting_payment',
    serial_number VARCHAR(255) DEFAULT NULL,
    customer_message VARCHAR(255) DEFAULT NULL,
    admin_note VARCHAR(255) DEFAULT NULL,
    provider_raw_response TEXT,
    proof_image_url VARCHAR(255) DEFAULT NULL,
    refunded_at DATETIME DEFAULT NULL,
    expires_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_trx_user (user_id, created_at),
    INDEX idx_trx_mode_status (processing_mode, status),
    INDEX idx_trx_cat_status (category_id, status),
    FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transaction_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transaction_id BIGINT UNSIGNED NOT NULL,
    status_from VARCHAR(40) DEFAULT NULL,
    status_to VARCHAR(40) NOT NULL,
    note TEXT,
    actor VARCHAR(64) DEFAULT 'system',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS topups (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    topup_code VARCHAR(64) NOT NULL UNIQUE,
    user_id BIGINT UNSIGNED NOT NULL,
    payment_method_code VARCHAR(40) NOT NULL,
    processing_mode ENUM('manual','auto') NOT NULL DEFAULT 'manual',
    amount BIGINT UNSIGNED NOT NULL,
    admin_fee BIGINT UNSIGNED NOT NULL DEFAULT 0,
    unique_code INT UNSIGNED NOT NULL DEFAULT 0,
    total_pay BIGINT UNSIGNED NOT NULL,
    status ENUM('pending','waiting_confirmation','processing','approved','rejected','expired') NOT NULL DEFAULT 'pending',
    proof_image_url VARCHAR(255) DEFAULT NULL,
    payment_reference VARCHAR(120) DEFAULT NULL,
    linked_transaction_ref VARCHAR(64) DEFAULT NULL,
    admin_note VARCHAR(255) DEFAULT NULL,
    approved_by INT UNSIGNED DEFAULT NULL,
    approved_at DATETIME DEFAULT NULL,
    expires_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_topup_user (user_id, status),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS payment_invoices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid VARCHAR(100) NOT NULL UNIQUE,
    client_ref VARCHAR(100) NOT NULL UNIQUE,
    topup_id BIGINT UNSIGNED DEFAULT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    gateway VARCHAR(40) NOT NULL DEFAULT 'motazr',
    payment_method VARCHAR(40) DEFAULT NULL,
    payment_channel VARCHAR(40) DEFAULT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    unique_code INT UNSIGNED NOT NULL DEFAULT 0,
    total BIGINT UNSIGNED NOT NULL,
    gateway_fee BIGINT UNSIGNED NOT NULL DEFAULT 0,
    duplicate_flag TINYINT(1) NOT NULL DEFAULT 0,
    payment_url VARCHAR(500) NOT NULL DEFAULT '',
    description VARCHAR(255) DEFAULT NULL,
    status ENUM('pending','paid','expired','cancelled','failed') NOT NULL DEFAULT 'pending',
    expires_at DATETIME DEFAULT NULL,
    paid_at DATETIME DEFAULT NULL,
    cancelled_at DATETIME DEFAULT NULL,
    raw_response MEDIUMTEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_pinv_user_status (user_id, status, created_at),
    INDEX idx_pinv_topup (topup_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (topup_id) REFERENCES topups(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS qris_disbursements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_ref VARCHAR(100) NOT NULL UNIQUE,
    uuid VARCHAR(100) DEFAULT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    qr_string MEDIUMTEXT NOT NULL,
    qr_string_hash CHAR(64) NOT NULL,
    merchant_name VARCHAR(160) DEFAULT '',
    merchant_nmid VARCHAR(80) DEFAULT '',
    merchant_city VARCHAR(100) DEFAULT '',
    qris_type VARCHAR(24) DEFAULT 'static',
    amount BIGINT UNSIGNED NOT NULL,
    fee BIGINT UNSIGNED NOT NULL DEFAULT 0,
    total_deducted BIGINT UNSIGNED NOT NULL DEFAULT 0,
    rrn VARCHAR(100) DEFAULT NULL,
    reference_number VARCHAR(100) DEFAULT NULL,
    status ENUM('processing','success','failed') NOT NULL DEFAULT 'processing',
    failure_reason VARCHAR(255) DEFAULT NULL,
    hold_released TINYINT(1) NOT NULL DEFAULT 0,
    wallet_ledger_id BIGINT UNSIGNED DEFAULT NULL,
    refund_ledger_id BIGINT UNSIGNED DEFAULT NULL,
    raw_inquiry MEDIUMTEXT,
    raw_response MEDIUMTEXT,
    paid_at DATETIME DEFAULT NULL,
    failed_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_qd_uuid (uuid),
    INDEX idx_qd_user_status (user_id, status, created_at),
    INDEX idx_qd_qr_hash (qr_string_hash),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_webhook_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gateway VARCHAR(40) NOT NULL DEFAULT 'motazr',
    event_name VARCHAR(64) NOT NULL DEFAULT 'unknown',
    delivery_id VARCHAR(120) DEFAULT '',
    uuid VARCHAR(100) DEFAULT '',
    client_ref VARCHAR(100) DEFAULT '',
    signature_valid TINYINT(1) NOT NULL DEFAULT 0,
    process_status VARCHAR(40) NOT NULL DEFAULT 'received',
    headers_json TEXT,
    payload_json MEDIUMTEXT,
    error_message VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pwl_time (created_at),
    INDEX idx_pwl_uuid (uuid),
    INDEX idx_pwl_gateway_delivery (gateway, delivery_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Notifications, Notification Logs, Announcements, API Logs, Error Logs, Rate Limits, Account Deletion
CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    target_type ENUM('all','user','membership','device') NOT NULL DEFAULT 'all',
    target_id BIGINT UNSIGNED DEFAULT NULL,
    target_device_uuid VARCHAR(100) DEFAULT NULL,
    title VARCHAR(160) NOT NULL,
    body TEXT NOT NULL,
    image_url VARCHAR(255) DEFAULT NULL,
    sound VARCHAR(64) DEFAULT 'default',
    importance ENUM('low','default','high') NOT NULL DEFAULT 'high',
    channel_id VARCHAR(40) NOT NULL DEFAULT 'transactions',
    target_page_id VARCHAR(80) DEFAULT 'beranda',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    fcm_status VARCHAR(32) DEFAULT 'queued',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notif_target (target_type, target_id, created_at),
    INDEX idx_notif_device (target_device_uuid, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    notification_id BIGINT UNSIGNED NOT NULL,
    device_uuid VARCHAR(100) DEFAULT NULL,
    http_code INT DEFAULT NULL,
    response_body TEXT,
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS announcements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(160) NOT NULL,
    body TEXT NOT NULL,
    badge VARCHAR(40) DEFAULT 'INFO',
    target_page_id VARCHAR(80) DEFAULT 'beranda',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id VARCHAR(40) NOT NULL,
    method VARCHAR(10) NOT NULL,
    route VARCHAR(160) NOT NULL,
    http_code INT NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    app_id VARCHAR(64) DEFAULT NULL,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    duration_ms INT UNSIGNED DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_apilog_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS error_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(60) NOT NULL,
    level VARCHAR(20) NOT NULL DEFAULT 'ERROR',
    message TEXT NOT NULL,
    context_json TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_errlog_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
    bucket_key VARCHAR(120) NOT NULL PRIMARY KEY,
    hit_count INT UNSIGNED NOT NULL DEFAULT 1,
    window_start TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS account_deletion_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    email VARCHAR(160) NOT NULL,
    reason TEXT,
    status ENUM('pending','verified','completed','rejected') NOT NULL DEFAULT 'pending',
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processed_at DATETIME DEFAULT NULL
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
    INDEX idx_appeals_status (status),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Deep Links & Android App Links Builder + Analytics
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
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_dl_active (is_active, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS deeplink_clicks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    deeplink_id BIGINT UNSIGNED NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent VARCHAR(255) DEFAULT NULL,
    opened_in_app TINYINT(1) NOT NULL DEFAULT 0,
    clicked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_dlc_link (deeplink_id, clicked_at),
    FOREIGN KEY (deeplink_id) REFERENCES deeplinks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- 9. SKYZZ DAGET (Atomic Claimable Balance Links)
CREATE TABLE IF NOT EXISTS dagets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(32) NOT NULL UNIQUE,
    creator_type ENUM('admin','user') NOT NULL DEFAULT 'admin',
    creator_user_id BIGINT UNSIGNED DEFAULT NULL,
    creator_admin_id INT UNSIGNED DEFAULT NULL,
    title VARCHAR(140) NOT NULL,
    description VARCHAR(500) DEFAULT '',
    custom_style VARCHAR(64) NOT NULL DEFAULT 'ocean',
    visibility ENUM('public','private') NOT NULL DEFAULT 'private',
    total_amount BIGINT UNSIGNED NOT NULL,
    remaining_amount BIGINT UNSIGNED NOT NULL,
    max_recipients INT UNSIGNED NOT NULL,
    claimed_count INT UNSIGNED NOT NULL DEFAULT 0,
    split_mode ENUM('equal','random') NOT NULL DEFAULT 'random',
    pin_hash VARCHAR(255) DEFAULT NULL,
    min_membership_id INT UNSIGNED DEFAULT NULL,
    expires_at DATETIME DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_daget_active (is_active, visibility, expires_at),
    FOREIGN KEY (creator_user_id) REFERENCES users(id) ON DELETE SET NULL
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

-- 10. Multi-Layer Security Events Audit Table
CREATE TABLE IF NOT EXISTS security_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    device_uuid VARCHAR(100) DEFAULT NULL,
    event_type VARCHAR(80) NOT NULL,
    action_taken VARCHAR(40) NOT NULL DEFAULT 'warn',
    ip_address VARCHAR(45) DEFAULT NULL,
    endpoint VARCHAR(120) DEFAULT NULL,
    package_claimed VARCHAR(100) DEFAULT NULL,
    cert_status VARCHAR(32) NOT NULL DEFAULT 'unchecked',
    integrity_verdict VARCHAR(32) NOT NULL DEFAULT 'not_configured',
    risk_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
    session_id BIGINT UNSIGNED DEFAULT NULL,
    decision VARCHAR(24) NOT NULL DEFAULT 'allow',
    meta_json TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sec_time (created_at),
    INDEX idx_sec_decision (decision, created_at),
    INDEX idx_sec_device (device_uuid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cron_job_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_name VARCHAR(80) NOT NULL,
    status VARCHAR(32) NOT NULL,
    summary TEXT,
    duration_ms INT UNSIGNED DEFAULT 0,
    executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS device_keys (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- INITIAL SEEDER DATA (SKYZZ PEDIA PRODUCTION DEFAULTS — ZERO DUMMY USERS)
-- ============================================================================

INSERT IGNORE INTO admin_roles (id, role_key, display_name, permissions_json) VALUES
(1, 'super_admin', 'Super Administrator', '["*"]'),
(2, 'admin',       'Administrator',       '["dashboard","products","transactions","topups","users","pages","navigation","notifications","daget","deeplinks"]'),
(3, 'finance',     'Finance & Verifikasi','["dashboard","topups","transactions","wallets","payment_methods","daget"]'),
(4, 'operator',    'Operator Produk H2H', '["dashboard","products","categories","providers","transactions"]'),
(5, 'cs',          'Customer Service',    '["dashboard","users","appeals","transactions","notifications","account_deletions"]');

-- Default Super Admin (Username: admin | Password: SkyzzAdmin2026! — segera ganti setelah login)
INSERT IGNORE INTO admins (id, role_id, username, email, full_name, password_hash, is_active) VALUES
(1, 1, 'admin', 'admin@septianfr.web.id', 'Super Administrator', '$2y$12$9cZAf4w/laz/ebQr8iODU.ACS6nOeF/6sGe8si5tSGZwYSp6is54S', 1);

INSERT IGNORE INTO app_configs (
    app_id, app_name, store_name, package_name, app_version, version_code, cache_id,
    theme_primary, theme_dark, theme_light, theme_accent,
    logo_url, icon_url, website_url, privacy_policy_url, terms_url, account_deletion_url,
    admin_whatsapp, admin_email, maintenance_mode, maintenance_message
) VALUES (
    'APP-SKYZZ-001', 'Skyzz Pedia', 'Skyzz Pedia', 'com.skyzzpediapay.app.id',
    'v1.0.0.0', 1, 'skyzzpedia-v2',
    '#1B8EF2', '#0A2540', '#EAF4FF', '#0EA5E9',
    '/assets/img/logo.png', '/assets/img/logo.png',
    'https://app.septianfr.web.id',
    'https://app.septianfr.web.id/privacy-policy',
    'https://app.septianfr.web.id/kebijakan-layanan',
    'https://app.septianfr.web.id/akun/account-deletion',
    '6281234567890', 'support@septianfr.web.id', 0, ''
);

INSERT IGNORE INTO app_settings (setting_key, setting_value, setting_group) VALUES
('guest_mode_enabled', '0', 'auth'),
('guest_checkout_enabled', '0', 'auth'),
('registration_enabled', '1', 'auth'),
('google_login_enabled', '1', 'auth'),
('google_web_client_id', '', 'auth'),
('registration_moderation', '0', 'auth'),
('max_devices_per_user', '5', 'auth'),
('max_login_attempts', '10', 'auth'),
('default_topup_mode', 'manual', 'payment'),
('default_transaction_mode', 'manual', 'payment'),
('pin_app_enabled', '1', 'security'),
('pin_trx_enabled', '1', 'security'),
('biometric_enabled', '1', 'security'),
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
('require_device_key_signing', '1', 'security'),
('strict_register_play_integrity', '0', 'security'),
('enforce_cloudflare', '0', 'security'),
('turnstile_enabled', '0', 'auth'),
('turnstile_site_key', '', 'auth'),
('turnstile_secret_key', '', 'auth'),
('turnstile_gate_slug', 'turnstile-gate', 'auth'),
('turnstile_gate_strict', '1', 'auth'),
('recaptcha_v3_enabled', '0', 'auth'),
('recaptcha_v3_site_key', '', 'auth'),
('recaptcha_v3_secret_key', '', 'auth'),
('recaptcha_v3_all_forms', '0', 'auth'),
('recaptcha_v3_min_score', '0.5', 'auth'),
('recaptcha_v3_require_apk', '0', 'auth'),
('risk_score_limit_threshold', '50', 'security'),
('risk_score_block_threshold', '80', 'security'),
('assetlinks_sha256_fingerprints', '', 'deeplink'),
('cache_enabled', '1', 'api'),
('open_api_require_token', '0', 'api_tokens'),
('theme_mode', 'system', 'theme'),
('home_page_id', 'beranda', 'api'),
('custom_page_default_footer', '', 'general'),
('point_name', 'Skyzz Coin', 'api'),
('point_to_idr_rate', '10', 'api'),
('referral_bonus_points', '25', 'api'),
('store_open_hours', '00:00 - 23:59 WIB', 'api'),
('payment_gateway_webhook_secret', '', 'api'),
('motazr_enabled', '0', 'payment'),
('motazr_api_key', '', 'payment'),
('motazr_webhook_secret', '', 'payment'),
('motazr_api_url', 'https://app.motazr.com/api/payment', 'payment'),
('motazr_allowed_ips', '', 'payment'),
('motazr_min_amount', '10000', 'payment'),
('motazr_max_amount', '5000000', 'payment'),
('motazr_expiry_minutes', '60', 'payment'),
('direct_payment_enabled', '0', 'payment'),
('motazr_pay_enabled', '0', 'payment'),
('default_payment_gateway', 'motazr', 'payment'),
('motazr_pay_api_key', '', 'payment'),
('motazr_pay_disbursement_api_key', '', 'payment'),
('motazr_pay_webhook_secret', '', 'payment'),
('motazr_pay_api_base', 'https://app.motazr.com/api/motazr-pay', 'payment'),
('motazr_pay_allowed_ips', '', 'payment'),
('motazr_pay_allowed_methods', 'all', 'payment'),
('motazr_pay_allowed_channels', '', 'payment'),
('motazr_pay_min_amount', '10000', 'payment'),
('motazr_pay_max_amount', '5000000', 'payment'),
('motazr_pay_expiry_minutes', '60', 'payment'),
('motazr_pay_qris_enabled', '1', 'payment'),
('motazr_pay_qris_min_amount', '1000', 'payment'),
('motazr_pay_qris_max_amount', '2000000', 'payment'),
('motazr_pay_qris_daily_limit', '5000000', 'payment'),
('motazr_pay_detail_mode', 'native', 'payment'),
('motazr_pay_custom_template_id', 'motazr_pay_detail', 'payment'),
('receipt_header', 'SKYZZ PEDIA — STRUK RESMI', 'receipt'),
('receipt_footer', 'Terima kasih telah bertransaksi di Skyzz Pedia. Simpan struk ini sebagai bukti sah.', 'receipt'),
('receipt_paper_size', '58mm', 'receipt'),
('receipt_show_qr', '1', 'receipt'),
('receipt_support_text', 'Bantuan CS: WhatsApp 6281234567890', 'receipt'),
('firebase_enabled', '0', 'firebase'),
('fcm_project_id', '', 'firebase'),
('fcm_service_account_path', '', 'firebase'),
('fcm_service_account_json', '', 'firebase'),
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

INSERT IGNORE INTO app_versions (app_id, version_name, version_code, min_version_code, download_url, play_store_url, force_update, message, changelog_json)
VALUES ('APP-SKYZZ-001', 'v1.0.0.0', 1, 1, 'https://app.septianfr.web.id/downloads/skyzz-pedia-v1.0.0.0.apk', 'https://play.google.com/store/apps/details?id=com.skyzzpediapay.app.id', 0, 'Skyzz Pedia v1.0.0.0 siap digunakan.', '["Full Dynamic JSON App Engine","Integrasi H2H OkeConnect & Digiflazz","Custom Halaman HTML/CSS/JS + Shortcode"]');

INSERT IGNORE INTO custom_navigation (nav_key, label, icon_name, position, shape, page_type, target, sort_order, requires_login, enabled) VALUES
('nav_home',    'Beranda', 'fa-house',        'normal', 'default',         'custom_page', 'beranda', 1, 0, 1),
('nav_history', 'Riwayat', 'fa-receipt',      'normal', 'default',         'custom_page', 'riwayat', 2, 0, 1),
('nav_qris',    'QRIS',    'fa-qrcode',       'center', 'circle_elevated', 'custom_page', 'qris',    3, 0, 1),
('nav_recap',   'Rekap',   'fa-chart-column', 'normal', 'default',         'custom_page', 'rekap',   4, 0, 1),
('nav_profile', 'Profil',  'fa-user',         'normal', 'default',         'custom_page', 'profil',  5, 0, 1);

INSERT IGNORE INTO memberships (id, name, badge_color, min_transactions, min_spend, upgrade_price, discount_percent, cashback_percent, commission_percent, points_multiplier) VALUES
(1, 'Regular',  '#1B8EF2', 0,   0,        0,      0.00, 0.50, 0.50, 1.00),
(2, 'Silver',   '#607D8B', 20,  500000,   50000,  0.50, 1.00, 1.00, 1.25),
(3, 'Gold',     '#FF8F00', 75,  2500000,  150000, 1.00, 1.50, 1.50, 1.50),
(4, 'Platinum', '#00897B', 200, 10000000, 350000, 1.50, 2.00, 2.00, 2.00),
(5, 'Diamond',  '#FF6B00', 500, 30000000, 750000, 2.50, 3.00, 3.00, 3.00);

INSERT IGNORE INTO providers (id, provider_code, display_name, base_url, auth_mode, sandbox_mode, enabled) VALUES
(1, 'okeconnect', 'OkeConnect H2H', 'https://h2h.okeconnect.com',    'sign',    1, 1),
(2, 'digiflazz',  'Digiflazz H2H',  'https://api.digiflazz.com/v1',  'api_key', 1, 1);

INSERT IGNORE INTO categories (id, name, slug, icon_name, input_type, input_label, sort_order) VALUES
(1, 'Pulsa',          'pulsa',          'fa-mobile-screen', 'phone',       'Nomor HP', 1),
(2, 'Paket Data',     'paket-data',     'fa-wifi',          'phone',       'Nomor HP', 2),
(3, 'Token Listrik',  'token-listrik',  'fa-bolt',          'meter_pln',   'No. Meter / ID Pelanggan', 3),
(4, 'Tagihan Listrik','tagihan-listrik','fa-plug',          'meter_pln',   'ID Pelanggan PLN', 4),
(5, 'PDAM',           'pdam',           'fa-droplet',       'customer_id', 'Nomor Pelanggan PDAM', 5),
(6, 'BPJS',           'bpjs',           'fa-heart-pulse',   'customer_id', 'Nomor VA BPJS', 6),
(7, 'E-Wallet',       'ewallet',        'fa-wallet',        'phone',       'Nomor E-Wallet', 7),
(8, 'Voucher Game',   'voucher-game',   'fa-gamepad',       'game_id',     'User ID & Zone ID', 8);

INSERT IGNORE INTO products (category_id, provider_id, code, name, description, provider_code, provider_sku, capital_price, selling_price, commission, is_popular) VALUES
(1, 1, 'T5',      'Pulsa Telkomsel 5.000',     'Pulsa reguler Telkomsel 5.000 otomatis 24 jam', 'okeconnect', 'T5',     5350,  6200,  300, 1),
(1, 1, 'T10',     'Pulsa Telkomsel 10.000',    'Pulsa reguler Telkomsel 10.000 proses cepat',   'okeconnect', 'T10',    10250, 11200, 400, 1),
(1, 2, 'XL10',    'Pulsa XL / Axis 10.000',    'Pulsa reguler XL & Axis 10.000',                'digiflazz',  'xld10',  10300, 11300, 350, 0),
(2, 1, 'DT3GB',   'Data Telkomsel 3GB 30H',    'Kuota utama nasional 3GB masa aktif 30 hari',   'okeconnect', 'DT3GB',  16500, 18500, 600, 1),
(3, 1, 'PLN20',   'Token PLN 20.000',          'Token listrik prabayar 20.000 SN instan',       'okeconnect', 'PLN20',  20100, 21500, 500, 1),
(3, 1, 'PLN50',   'Token PLN 50.000',          'Token listrik prabayar 50.000 SN instan',       'okeconnect', 'PLN50',  50100, 51800, 600, 0),
(4, 2, 'PLNPASC', 'Tagihan Listrik Pascabayar','Pembayaran tagihan PLN bulanan resmi',          'digiflazz',  'pln',    2500,  3500,  500, 0),
(5, 2, 'PDAMALL', 'Tagihan PDAM Nusantara',    'Pembayaran tagihan air PDAM bulanan',           'digiflazz',  'pdam',   2500,  3500,  500, 0),
(6, 2, 'BPJSKES', 'Tagihan BPJS Kesehatan',    'Pembayaran iuran BPJS Kesehatan bulanan',       'digiflazz',  'bpjs',   2500,  3500,  500, 0),
(7, 2, 'DANA25',  'Top Up DANA 25.000',        'Saldo DANA 25.000 masuk cepat',                 'digiflazz',  'dana25', 25200, 26500, 400, 1),
(8, 2, 'ML86',    'Mobile Legends 86 Diamond', '86 Diamonds (78 + 8 Bonus) resmi',              'digiflazz',  'ml86',   21500, 23500, 700, 1),
(8, 2, 'FF140',   'Free Fire 140 Diamond',     '140 Diamonds Garena Free Fire resmi',           'digiflazz',  'ff140',  18900, 20800, 600, 1);

INSERT IGNORE INTO payment_methods (code, name, method_type, account_number, account_name, qris_image_url, admin_fee, min_amount, max_amount, requires_login, requires_proof, allow_topup, allow_checkout, instructions, sort_order) VALUES
('SALDO',    'Saldo Skyzz Pedia',  'wallet',        NULL,             'Skyzz Pedia Wallet', NULL,                   0,    1000,  50000000, 1, 0, 0, 1, 'Pembayaran instan langsung memotong saldo member Skyzz Pedia.', 1),
('QRIS',     'QRIS Skyzz Pedia',   'qris_static',   'ID102600001234', 'SKYZZ PEDIA',        '/assets/img/logo.png', 0,    5000,  10000000, 0, 1, 1, 1, 'Scan QRIS, bayar sesuai total + kode unik, lalu unggah bukti bayar.', 2),
('BCA',      'Transfer Bank BCA',  'bank_transfer', '1234567890',     'PT SKYZZ PEDIA',     NULL,                   0,    10000, 50000000, 0, 1, 1, 1, 'Transfer ke rekening BCA sesuai total tagihan termasuk kode unik, lalu unggah bukti transfer.', 3),
('DANA_MAN', 'Transfer DANA',      'ewallet',       '081234567890',   'SKYZZ PEDIA',        NULL,                   500,  10000, 5000000,  0, 1, 1, 1, 'Kirim ke akun DANA resmi Skyzz Pedia lalu unggah screenshot bukti berhasil.', 4);

INSERT IGNORE INTO payment_methods (code, name, method_type, topup_mode, account_number, account_name, qris_image_url, admin_fee, min_amount, max_amount, requires_login, requires_proof, allow_topup, allow_checkout, instructions, sort_order, enabled) VALUES
('motazr', 'MotaZR Direct Payment', 'gateway', 'auto', NULL, 'MotaZR Gateway', NULL, 0, 10000, 5000000, 1, 0, 1, 0, 'Pembayaran otomatis melalui MotaZR Direct Payment. Transfer tepat sesuai Total Bayar hingga digit kode unik.', 1, 0),
('motazr_pay', 'MotaZR Pay (QRIS, VA & E-Wallet)', 'gateway', 'auto', NULL, 'MotaZR Pay Gateway', NULL, 0, 10000, 5000000, 1, 0, 1, 0, 'Pembayaran otomatis via MotaZR Pay (QRIS, Virtual Account, atau E-Wallet) langsung di WebView aplikasi.', 2, 0);

INSERT IGNORE INTO announcements (title, body, badge, target_page_id) VALUES
('Selamat Datang di Skyzz Pedia', 'Transaksi Pulsa, Paket Data, Token PLN, PDAM, BPJS, E-Wallet & Game cepat 24 jam dengan harga agen.', 'PROMO', 'produk');

-- Full Custom Unified HTML+CSS+JS Pages (100% server-driven, dark/light aware via prefers-color-scheme!)
INSERT IGNORE INTO custom_pages (page_id, name, page_type, unified_code, version, cache_id, requires_login, api_permissions_json) VALUES
(
  'beranda', 'Beranda Skyzz Pedia', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--pd:{{warna_gelap}};--a:{{warna_aksen}};--bg:#F4F8FC;--card:#FFFFFF;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    *{box-sizing:border-box}body{margin:0;padding:14px 14px 28px;font-family:system-ui,-apple-system,sans-serif;background:var(--bg);color:var(--ink)}
    .hero{background:linear-gradient(135deg,var(--p),var(--pd));color:#fff;border-radius:20px;padding:18px;box-shadow:0 12px 24px rgba(11,77,140,.22)}
    .row{display:flex;justify-content:space-between;align-items:center;gap:8px}
    .pill{background:rgba(255,255,255,.18);padding:4px 10px;border-radius:99px;font-size:11.5px;font-weight:700}.pill.o{background:var(--a)}
    .sal{font-size:26px;font-weight:800;margin:6px 0 2px}.qa{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:14px;background:rgba(255,255,255,.14);padding:10px;border-radius:14px}
    .qa button{background:none;border:none;color:#fff;font:inherit;font-size:11.5px;font-weight:700;display:flex;flex-direction:column;align-items:center;gap:4px}
    .sec{font-size:14.5px;font-weight:800;margin:18px 0 10px;display:flex;justify-content:space-between}.g4{display:grid;grid-template-columns:repeat(4,1fr);gap:9px}
    .cat,.card{background:var(--card);border:1px solid var(--bd);border-radius:15px;padding:12px}.cat{text-align:center;font-size:11.5px;font-weight:700;padding:12px 6px}
    .card{margin-bottom:9px}.mut{color:var(--mut);font-size:12px}
  </style>
  <div class="hero">
    <div class="row"><div><span class="pill">{{nama_aplikasi}}</span><div class="sal">Rp {{saldo_user}}</div><div style="font-size:12.5px;opacity:.9">Halo, {{nama_user}} • {{nama_poin}}: {{poin_member}}</div></div><span class="pill o">{{nama_membership}}</span></div>
    <div class="qa">
      <button onclick="Skyzz.openPage(\'topup\',\'{}\')">＋<br>Top Up</button>
      <button onclick="Skyzz.openPage(\'mutasi\',\'{}\')">⇅<br>Mutasi</button>
      <button onclick="Skyzz.switchTab(\'riwayat\')">≡<br>Riwayat</button>
      <button onclick="Skyzz.openNative(\'qris_scanner\',\'\')">▣<br>QRIS</button>
    </div>
  </div>
  <div class="sec"><span>Layanan PPOB &amp; Pulsa</span><a href="#" onclick="Skyzz.openPage(\'produk\',\'{}\');return false" style="color:var(--p);text-decoration:none;font-size:12px">Semua ›</a></div>
  <div id="catGrid" class="g4"><div class="cat">Memuat...</div></div>
  <div class="sec"><span>Produk Populer</span></div>
  <div id="popList"><div class="card mut">Memuat produk populer...</div></div>
  <script>
    window.onCats=function(raw){var r=JSON.parse(raw),l=(r.success&&r.data)?r.data:[];catGrid.innerHTML=l.map(function(c){return "<div class=cat onclick=Skyzz.openPage(\'produk\',JSON.stringify({category_id:"+c.id+",category_name:\'"+c.name+"\'}))><div style=font-size:18px;margin-bottom:4px>⚡</div>"+c.name+"</div>"}).join("")||"<div class=mut>Kategori kosong</div>";};
    window.onPop=function(raw){var r=JSON.parse(raw),l=(r.success&&r.data)?r.data:[];popList.innerHTML=l.map(function(p){return "<div class=card onclick=Skyzz.openPage(\'checkout\',JSON.stringify({product_id:"+p.id+"}))><div class=row><b>"+p.name+"</b><b style=color:var(--p)>Rp "+Number(p.selling_price).toLocaleString("id-ID")+"</b></div><div class=mut>"+(p.description||p.code)+"</div></div>"}).join("")||"<div class=card mut>Belum ada produk populer.</div>";};
    Skyzz.api("GET","/categories","","onCats");Skyzz.api("GET","/products?popular=1","","onPop");
  </script>',
  1, 'page-beranda-v1', 0, '["categories.read","products.read"]'
),
(
  'riwayat', 'Riwayat Transaksi', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
    .card{background:var(--card);border:1px solid var(--bd);border-radius:15px;padding:14px;margin-bottom:10px}
    .row{display:flex;justify-content:space-between;align-items:center}.mut{color:var(--mut);font-size:12px}
    .chips{display:flex;gap:6px;overflow-x:auto;margin-bottom:12px}.ch{padding:6px 12px;border-radius:99px;border:1px solid var(--bd);background:var(--card);color:var(--ink);font-size:12px;font-weight:700}
  </style>
  <h3 style="margin:0 0 10px">Riwayat Transaksi</h3>
  <div class="chips"><button class="ch" onclick="loadTrx(\'all\')">Semua</button><button class="ch" onclick="loadTrx(\'success\')">Sukses</button><button class="ch" onclick="loadTrx(\'pending\')">Proses</button><button class="ch" onclick="loadTrx(\'failed\')">Gagal</button></div>
  <div id="tlist"><div class="card mut">Memuat riwayat transaksi...</div></div>
  <script>
    function loadTrx(st){Skyzz.api("GET","/transactions?status="+st,"","onTrx");}
    window.onTrx=function(raw){var r=JSON.parse(raw),l=(r.success&&r.data)?r.data:[];tlist.innerHTML=l.length?l.map(function(t){return "<div class=card style=cursor:pointer onclick=Skyzz.openNative(\'trx_detail\',\'"+t.ref_id+"\')><div class=row><b>"+t.product_name+"</b><span style=font-size:11px;font-weight:700;color:var(--p)>"+t.status.toUpperCase()+"</span></div><div class=row style=margin-top:6px><span class=mut>"+t.ref_id+" • "+t.destination+"</span><b>Rp "+Number(t.total_amount).toLocaleString("id-ID")+"</b></div>"+(t.serial_number?"<div style=margin-top:5px;font-family:monospace;font-size:12px;color:#10B981>SN: "+t.serial_number+"</div>":"")+"<div class=row style=margin-top:8px;padding-top:6px;border-top:1px dashed var(--bd)><span class=mut>"+(t.created_at||"")+"</span><span style=font-size:11.5px;font-weight:700;color:var(--p)>Detail &amp; Cetak Struk ›</span></div></div>"}).join(""):"<div class=card style=text-align:center;padding:24px><b>Belum ada transaksi</b><p class=mut>Transaksi Anda akan tampil otomatis di sini.</p></div>";};
    loadTrx("all");
  </script>',
  1, 'page-riwayat-v3', 0, '["transactions.read"]'
),
(
  'qris', 'QRIS Skyzz Pedia', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--a:{{warna_aksen}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    body{margin:0;padding:16px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink);text-align:center}
    .card{background:var(--card);border:1px solid var(--bd);border-radius:20px;padding:20px}
    .btn{width:100%;padding:13px;border:none;border-radius:12px;background:var(--a);color:#fff;font-weight:800;font-size:14px;margin-top:12px}
  </style>
  <div class="card">
    <h2 style="margin:0 0 6px;color:var(--p)">QRIS {{nama_toko}}</h2>
    <p style="font-size:13px;color:var(--mut)">Scan QRIS merchant resmi lalu unggah bukti transfer melalui menu Top Up.</p>
    <div id="qrWrap" style="margin:14px auto"><img src="{{logo_aplikasi}}" style="width:180px;height:180px;object-fit:contain;border:2px solid var(--p);border-radius:18px;padding:10px;background:#fff"></div>
    <button class="btn" onclick="Skyzz.openPage(\'topup\',\'{}\')">Top Up Saldo via QRIS</button>
  </div>',
  1, 'page-qris-v1', 0, '["payment_methods.read"]'
),
(
  'rekap', 'Rekap Transaksi', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--pd:{{warna_gelap}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
    .hero{background:linear-gradient(135deg,var(--p),var(--pd));color:#fff;padding:18px;border-radius:18px}
    .g3{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:12px}.st{background:var(--card);border:1px solid var(--bd);border-radius:14px;padding:14px;text-align:center}
    .chips{display:flex;gap:8px;margin-bottom:12px}.ch{flex:1;padding:8px;border-radius:10px;border:1px solid var(--bd);background:var(--card);color:var(--ink);font-weight:700}
  </style>
  <div class="chips"><button class="ch" onclick="loadRecap(\'today\')">Hari Ini</button><button class="ch" onclick="loadRecap(\'month\')">Bulan Ini</button><button class="ch" onclick="loadRecap(\'all\')">Semua</button></div>
  <div class="hero"><div style="font-size:12px;opacity:.85">Total Transaksi Sukses</div><h2 id="tot" style="margin:6px 0">Rp 0</h2><div style="font-size:12.5px">Saldo: Rp {{saldo_user}} • {{nama_poin}}: {{poin_member}}</div></div>
  <div class="g3"><div class="st"><b id="ok" style="color:#10B981;font-size:22px">0</b><div style="font-size:12px">Sukses</div></div><div class="st"><b id="pd" style="color:#F59E0B;font-size:22px">0</b><div style="font-size:12px">Proses</div></div><div class="st"><b id="fl" style="color:#EF4444;font-size:22px">0</b><div style="font-size:12px">Gagal</div></div></div>
  <script>
    function loadRecap(p){Skyzz.api("GET","/transactions/recap?period="+p,"","onRecap");}
    window.onRecap=function(raw){var r=JSON.parse(raw);if(r.success&&r.data){tot.textContent="Rp "+Number(r.data.total_spent||0).toLocaleString("id-ID");ok.textContent=r.data.success_count||0;pd.textContent=r.data.pending_count||0;fl.textContent=r.data.failed_count||0;}};
    loadRecap("month");
  </script>',
  1, 'page-rekap-v1', 0, '["transactions.read"]'
),
(
  'profil', 'Profil & Pengaturan Member', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--pd:{{warna_gelap}};--a:{{warna_aksen}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
    .hero{background:linear-gradient(135deg,var(--p),var(--pd));color:#fff;padding:18px;border-radius:18px;margin-bottom:14px}
    .row{background:var(--card);border:1px solid var(--bd);border-radius:14px;padding:14px;margin-bottom:8px;display:flex;justify-content:space-between;align-items:center;font-weight:700;font-size:14px;cursor:pointer}
    .hide{display:none!important}
  </style>
  <div class="hero"><div style="font-size:12px;opacity:.85">{{nama_membership}} • {{status_login}}</div><h2 style="margin:4px 0">{{nama_user}}</h2><div style="font-size:13px">Saldo: Rp {{saldo_user}} • {{nama_poin}}: {{poin_member}} • Ref: {{kode_referral}}</div></div>
  <div id="rowLogin" class="row" onclick="Skyzz.openPage(\'login\',\'{}\')"><span>Masuk Akun Member</span><span>›</span></div>
  <div id="rowRegister" class="row" onclick="Skyzz.openPage(\'register\',\'{}\')"><span>Daftar Member Baru</span><span>›</span></div>
  <div class="row" onclick="Skyzz.openNative(\'topup\',\'\')"><span>Top Up Saldo Otomatis</span><span>›</span></div>
  <div class="row" onclick="Skyzz.openNative(\'qris_scanner\',\'\')"><span>Bayar QRIS dari Saldo</span><span>›</span></div>
  <div class="row" onclick="Skyzz.openNative(\'qris_history\',\'\')"><span>Riwayat Bayar QRIS Saldo</span><span>›</span></div>
  <div class="row" onclick="Skyzz.openPage(\'mutasi\',\'{}\')"><span>Mutasi Saldo (Ledger Dompet)</span><span>›</span></div>
  <div id="rowPin" class="row" onclick="Skyzz.openPinSetup()"><span>PIN Aplikasi, PIN Transaksi &amp; Biometrik</span><span>›</span></div>
  <div class="row" onclick="Skyzz.openPage(\'notifikasi\',\'{}\')"><span>Notifikasi &amp; Pengumuman</span><span>›</span></div>
  <div class="row" onclick="Skyzz.openPage(\'privacy-policy\',\'{}\')"><span>Kebijakan Privasi</span><span>›</span></div>
  <div class="row" onclick="Skyzz.openPage(\'kebijakan-layanan\',\'{}\')"><span>Kebijakan Layanan</span><span>›</span></div>
  <div id="rowDelete" class="row" style="color:#DC2626" onclick="Skyzz.openAccountDeletion()"><span>Ajukan Penghapusan Akun</span><span>›</span></div>
  <div id="rowLogout" class="row" onclick="Skyzz.logout()"><span>Keluar Akun</span><span>›</span></div>
  <script>
    (function(){
      var feat=window.SKYZZ_FEATURES||{};
      var logged=Boolean(feat.is_logged_in)||Number("{{id_user}}")>0||String("{{status_login}}").toUpperCase()==="MEMBER";
      rowLogin.classList.toggle("hide",logged);
      rowRegister.classList.toggle("hide",logged);
      rowPin.classList.toggle("hide",!logged);
      rowDelete.classList.toggle("hide",!logged);
      rowLogout.classList.toggle("hide",!logged);
    })();
  </script>',
  2, 'page-profil-v2', 0, '["member.read"]'
),
(
  'produk', 'Katalog Produk PPOB', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    *{box-sizing:border-box}body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
    .inp{width:100%;padding:12px;border:1px solid var(--bd);border-radius:12px;background:var(--card);color:var(--ink);font:inherit;margin-bottom:12px}
    .card{background:var(--card);border:1px solid var(--bd);border-radius:14px;padding:14px;margin-bottom:9px}.row{display:flex;justify-content:space-between}.mut{color:var(--mut);font-size:12px}
  </style>
  <input id="q" class="inp" placeholder="Cari pulsa, kuota, PLN, PDAM, BPJS, game..." oninput="loadProds()">
  <div id="plist"><div class="card mut">Memuat daftar produk...</div></div>
  <script>
    function loadProds(){
      var p=window.SKYZZ_PARAMS||{};var cid=p.category_id||0;var qs=q.value.trim();
      var path=cid?("/categories/"+cid+"/products"+(qs?("?q="+encodeURIComponent(qs)):"")):("/products"+(qs?("?q="+encodeURIComponent(qs)):""));
      Skyzz.api("GET",path,"","onProds");
    }
    window.onProds=function(raw){var r=JSON.parse(raw),l=(r.success&&r.data)?r.data:[];plist.innerHTML=l.length?l.map(function(p){return "<div class=card onclick=Skyzz.openPage(\'checkout\',JSON.stringify({product_id:"+p.id+"}))><div class=row><b>"+p.name+"</b><b style=color:var(--p)>Rp "+Number(p.selling_price).toLocaleString("id-ID")+"</b></div><div class=mut>"+(p.description||p.code)+"</div></div>"}).join(""):"<div class=card mut>Produk tidak ditemukan.</div>";};
    loadProds();
  </script>',
  1, 'page-produk-v1', 0, '["products.read"]'
),
(
  'checkout', 'Checkout Transaksi', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--a:{{warna_aksen}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    *{box-sizing:border-box}body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
    .card{background:var(--card);border:1px solid var(--bd);border-radius:16px;padding:16px;margin-bottom:12px}
    .inp{width:100%;padding:12px;border:1px solid var(--bd);border-radius:12px;background:var(--card);color:var(--ink);font:inherit;margin:6px 0 12px}
    .btn{width:100%;padding:13px;border:none;border-radius:12px;background:var(--p);color:#fff;font-weight:800;font-size:14px}
    .btn.o{background:var(--a)}.mut{color:var(--mut);font-size:12.5px}
  </style>
  <div class="card"><div class="mut">Detail Produk</div><h3 id="pname" style="margin:4px 0">Memuat...</h3><div id="pprice" style="font-size:20px;font-weight:800;color:var(--p)"></div></div>
  <div class="card">
    <label class="mut">Nomor Tujuan / ID Pelanggan</label><input id="dest" class="inp" placeholder="Masukkan nomor tujuan">
    <label class="mut">Metode Pembayaran</label><select id="pm" class="inp"></select>
    <button class="btn" onclick="submitOrder()">Konfirmasi &amp; Bayar</button>
  </div>
  <div id="out"></div>
  <script>
    var pid=(window.SKYZZ_PARAMS&&window.SKYZZ_PARAMS.product_id)?window.SKYZZ_PARAMS.product_id:1;
    window.onProd=function(raw){var r=JSON.parse(raw),l=(r.success&&r.data)?r.data:[];var f=l.find(function(x){return x.id==pid})||l[0];if(f){pid=f.id;pname.textContent=f.name;pprice.textContent="Rp "+Number(f.selling_price).toLocaleString("id-ID");}};
    window.onPm=function(raw){var r=JSON.parse(raw),l=(r.success&&r.data)?r.data:[];pm.innerHTML=l.map(function(m){return "<option value="+m.code+">"+m.name+(m.admin_fee?(" (+Rp "+m.admin_fee+")"):"")+"</option>"}).join("");};
    function submitOrder(){if(!dest.value.trim()){Skyzz.showToast("Isi nomor tujuan");return;}Skyzz.verifyTrxPinAndRun("execOrder");}
    window.execOrder=function(){Skyzz.api("POST","/transactions",JSON.stringify({product_id:pid,destination:dest.value.trim(),payment_method_code:pm.value}),"onOrder");};
    window.onOrder=function(raw){var r=JSON.parse(raw);if(r.success&&r.data&&r.data.insufficient_balance){out.innerHTML="<div class=card><b>Saldo Kurang Rp "+Number(r.data.shortfall).toLocaleString("id-ID")+"</b><p class=mut>Top Up sekarang agar transaksi diproses otomatis saat ACC.</p><button class=\'btn o\' onclick=Skyzz.openPage(\'topup\',JSON.stringify({linked_ref:\'"+r.data.linked_transaction_ref+"\',amount:"+r.data.shortfall+"}))>Top Up &amp; Proses Otomatis</button></div>";return;}if(r.success){out.innerHTML="<div class=card><b>Transaksi "+r.data.ref_id+"</b><p class=mut>Status: "+r.data.status+" — "+(r.data.customer_message||"")+"</p>"+(r.data.serial_number?"<div style=font-family:monospace;color:#10B981>SN: "+r.data.serial_number+"</div>":"")+"</div>";}else{Skyzz.showToast(r.message||"Gagal memproses transaksi");}};
    Skyzz.api("GET","/products","","onProd");Skyzz.api("GET","/payment-methods?mode=checkout","","onPm");
  </script>',
  1, 'page-checkout-v1', 0, '["products.read","transactions.create"]'
),
(
  'topup', 'Top Up Saldo', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--a:{{warna_aksen}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    *{box-sizing:border-box}body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
    .card{background:var(--card);border:1px solid var(--bd);border-radius:16px;padding:16px;margin-bottom:12px}
    .inp{width:100%;padding:12px;border:1px solid var(--bd);border-radius:12px;background:var(--card);color:var(--ink);font:inherit;margin:6px 0 12px}
    .btn{width:100%;padding:13px;border:none;border-radius:12px;background:var(--a);color:#fff;font-weight:800;font-size:14px}
  </style>
  <div class="card">
    <h3 style="margin:0 0 8px">Top Up Saldo {{nama_aplikasi}}</h3>
    <input id="amt" type="number" class="inp" value="50000" placeholder="Nominal Top Up">
    <select id="pm" class="inp"><option value="QRIS">QRIS Skyzz Pedia</option><option value="BCA">Transfer Bank BCA</option><option value="DANA_MAN">Transfer DANA</option></select>
    <button class="btn" onclick="mkTopup()">Buat Invoice Top Up</button>
  </div>
  <div id="inv"></div>
  <script>
    var p=window.SKYZZ_PARAMS||{};if(p.amount)amt.value=Math.max(10000,Number(p.amount));
    function mkTopup(){Skyzz.api("POST","/wallet/topup",JSON.stringify({amount:Number(amt.value),payment_method_code:pm.value,linked_transaction_ref:p.linked_ref||""}),"onTop");}
    window.onTop=function(raw){var r=JSON.parse(raw);if(!r.success){Skyzz.showToast(r.message||"Silakan login terlebih dahulu");return;}var t=r.data;inv.innerHTML="<div class=card><b>Invoice "+t.topup_code+"</b><h2 style=color:var(--p);margin:6px 0>Rp "+Number(t.total_pay).toLocaleString("id-ID")+"</h2><p style=font-size:12.5px>Kode unik: "+t.unique_code+". Unggah bukti transfer lewat Photo Picker:</p><button class=btn style=background:var(--p) onclick=Skyzz.pickProof("+t.id+",\'onProof\')>Unggah Bukti Bayar</button></div>";};
    window.onProof=function(raw){var r=JSON.parse(raw);Skyzz.showToast(r.message||"Bukti dikirim");};
  </script>',
  1, 'page-topup-v1', 0, '["wallet.topup"]'
),
(
  'login', 'Masuk Member', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--a:{{warna_aksen}};--bg:#F2F2F7;--card:#FFFFFF;--ink:#1C1C1E;--mut:#6E6E73;--bd:rgba(60,60,67,.14)}
    @media(prefers-color-scheme:dark){:root{--bg:#000000;--card:#1C1C1E;--ink:#F5F5F7;--mut:#98989D;--bd:rgba(255,255,255,.16)}}
    *{box-sizing:border-box}body{margin:0;padding:18px;font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text",system-ui,sans-serif;background:var(--bg);color:var(--ink);-webkit-font-smoothing:antialiased}
    .wrap{max-width:440px;margin:0 auto}
    .card{background:var(--card);border:0.5px solid var(--bd);border-radius:20px;padding:22px;box-shadow:0 4px 20px rgba(0,0,0,.04)}
    .pill{display:inline-block;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;background:rgba(0,122,255,.12);color:#007AFF;margin-bottom:10px}
    h2{margin:0 0 4px;font-size:22px;letter-spacing:-.02em}
    .sub{margin:0 0 18px;font-size:13px;color:var(--mut)}
    .inp{width:100%;height:48px;padding:0 14px;border:0.5px solid var(--bd);border-radius:12px;background:var(--bg);color:var(--ink);font:inherit;font-size:15px;margin:0 0 12px;outline:none}
    .inp:focus{border-color:#007AFF}
    .btn{width:100%;height:48px;border:none;border-radius:14px;background:#007AFF;color:#fff;font-weight:700;font-size:15px;cursor:pointer}
    .btn:disabled{opacity:.55;cursor:not-allowed}
    .btn-alt{width:100%;height:44px;margin-top:8px;border:0.5px solid var(--bd);border-radius:12px;background:transparent;color:#007AFF;font-weight:600;font-size:13px;cursor:pointer}
    .btn-google{display:none;width:100%;height:48px;margin-top:10px;border:0.5px solid var(--bd);border-radius:14px;background:var(--bg);color:var(--ink);font-weight:700;font-size:14px;cursor:pointer;align-items:center;justify-content:center;gap:8px}
    .cf-box{display:none;border:0.5px solid var(--bd);border-radius:14px;padding:10px;margin:2px 0 14px;background:var(--bg)}
    .cf-lbl{font-size:11.5px;font-weight:600;color:var(--mut);margin-bottom:4px;display:flex;justify-content:space-between;align-items:center}
    iframe#cfFrame{width:100%;height:82px;border:0;display:block;background:transparent}
  </style>
  <div class="wrap"><div class="card">
    <span class="pill">Akses Aman</span>
    <h2>Masuk {{nama_aplikasi}}</h2>
    <p class="sub">Gunakan email atau nomor HP terdaftar.</p>
    <input id="idn" class="inp" placeholder="Email atau Nomor HP" autocomplete="username">
    <input id="pwd" type="password" class="inp" placeholder="Kata Sandi" autocomplete="current-password">
    <div id="cfWrap" class="cf-box">
      <div class="cf-lbl"><span>Verifikasi Keamanan</span><span id="cfState" style="color:#007AFF">Menunggu</span></div>
      <iframe id="cfFrame" title="Verifikasi Keamanan"></iframe>
      <button type="button" class="btn-alt" onclick="openStandaloneGate()">Buka Halaman Verifikasi</button>
    </div>
    <button id="btnLog" class="btn" onclick="doLogin()">Masuk</button>
    <button id="btnGoogle" type="button" class="btn-google" onclick="doGoogleLogin()"><span>G</span><span>Masuk dengan Google</span></button>
    <div id="err" style="color:#FF3B30;font-size:13px;margin-top:10px;min-height:18px"></div>
    <p style="text-align:center;margin:14px 0 0;font-size:13px;color:var(--mut)">Belum punya akun? <a href="#" onclick="Skyzz.openPage(\'register\',\'{}\');return false" style="color:#007AFF;font-weight:700;text-decoration:none">Daftar sekarang</a></p>
  </div></div>
  <script>
    var feat=window.SKYZZ_FEATURES||{};
    var gateBase=feat.turnstile_gate_url||"{{url_website}}/turnstile-gate/?mode=widget&purpose=login";
    var cfEnabled=Boolean(feat.turnstile_enabled),cfToken="",gateTicket="";
    if(cfEnabled){cfWrap.style.display="block";cfFrame.src=gateBase+(gateBase.indexOf("?")>-1?"&":"?")+"mode=widget&purpose=login";}
    if(feat.google_login_enabled&&feat.google_web_client_id&&window.Skyzz&&typeof window.Skyzz.signInWithGoogle==="function"){btnGoogle.style.display="flex";}
    window.addEventListener("message",function(ev){
      var d=ev&&ev.data;if(!d)return;
      if(d.source==="skyzz_turnstile_gate"&&d.event==="auth_success"&&d.data&&d.data.access_token){
        Skyzz.showToast("Login berhasil!");Skyzz.refreshConfig();Skyzz.switchTab("beranda");return;
      }
      if(d.source!=="skyzz_turnstile"||d.purpose!=="login")return;
      if(d.event==="success"&&(d.gate_ticket||d.token)){
        cfToken=d.token||"";gateTicket=d.gate_ticket||"";
        cfState.textContent="Terverifikasi ✓";cfState.style.color="#34C759";err.textContent="";
      }else if(d.event==="disabled"){cfEnabled=false;cfWrap.style.display="none";}
      else{cfToken="";gateTicket="";cfState.textContent="Perlu Verifikasi";cfState.style.color="#FF3B30";}
    });
    function openStandaloneGate(){Skyzz.openExternalUrl("{{url_website}}/turnstile-gate/?mode=login");}
    function resetCf(){cfToken="";gateTicket="";if(cfEnabled&&cfFrame.contentWindow){try{cfFrame.contentWindow.postMessage({source:"skyzz_turnstile_cmd",cmd:"reset"},"*");}catch(_){}}}
    function doGoogleLogin(){
      err.textContent="";
      if(!window.Skyzz||typeof window.Skyzz.signInWithGoogle!=="function"){err.textContent="Fitur masuk dengan Google belum tersedia.";return;}
      btnGoogle.disabled=true;
      Skyzz.signInWithGoogle("onGoogleLog");
    }
    window.onGoogleLog=function(raw){
      btnGoogle.disabled=false;
      try{
        var r=JSON.parse(raw);
        if(r.success){Skyzz.showToast("Login Google berhasil!");Skyzz.switchTab("beranda");}
        else{err.textContent=r.message||"Gagal masuk dengan Google";}
      }catch(_){err.textContent="Gagal memproses respons Google";}
    };
    async function doLogin(){
      err.textContent="";
      if(cfEnabled&&!gateTicket&&!cfToken){err.textContent="Selesaikan verifikasi keamanan terlebih dahulu.";return;}
      btnLog.disabled=true;
      var rcToken="";
      if(feat.recaptcha_v3_enabled&&window.SkyzzRecaptcha&&typeof window.SkyzzRecaptcha.execute==="function"){
        try{rcToken=await window.SkyzzRecaptcha.execute("login");}catch(_){}
      }
      Skyzz.api("POST","/auth/login",JSON.stringify({
        identifier:idn.value.trim(),
        password:pwd.value,
        cf_turnstile_response:cfToken,
        gate_ticket:gateTicket,
        recaptcha_v3_token:rcToken
      }),"onLog");
    }
    window.onLog=function(raw){
      btnLog.disabled=false;
      var r=JSON.parse(raw);
      if(r.success){Skyzz.showToast("Login berhasil!");Skyzz.switchTab("beranda");}
      else{err.textContent=r.message||"Login gagal";resetCf();}
    };
  </script>',
  5, 'page-login-v6', 0, '["auth.login"]'
),
(
  'register', 'Daftar Member', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--a:{{warna_aksen}};--bg:#F2F2F7;--card:#FFFFFF;--ink:#1C1C1E;--mut:#6E6E73;--bd:rgba(60,60,67,.14)}
    @media(prefers-color-scheme:dark){:root{--bg:#000000;--card:#1C1C1E;--ink:#F5F5F7;--mut:#98989D;--bd:rgba(255,255,255,.16)}}
    *{box-sizing:border-box}body{margin:0;padding:18px;font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text",system-ui,sans-serif;background:var(--bg);color:var(--ink);-webkit-font-smoothing:antialiased}
    .wrap{max-width:440px;margin:0 auto}
    .card{background:var(--card);border:0.5px solid var(--bd);border-radius:20px;padding:22px;box-shadow:0 4px 20px rgba(0,0,0,.04)}
    .pill{display:inline-block;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;background:rgba(52,199,89,.12);color:#248A3D;margin-bottom:10px}
    h2{margin:0 0 4px;font-size:22px;letter-spacing:-.02em}
    .sub{margin:0 0 18px;font-size:13px;color:var(--mut)}
    .inp{width:100%;height:48px;padding:0 14px;border:0.5px solid var(--bd);border-radius:12px;background:var(--bg);color:var(--ink);font:inherit;font-size:15px;margin:0 0 10px;outline:none}
    .inp:focus{border-color:#007AFF}
    .btn{width:100%;height:48px;border:none;border-radius:14px;background:#007AFF;color:#fff;font-weight:700;font-size:15px;cursor:pointer}
    .btn:disabled{opacity:.55;cursor:not-allowed}
    .btn-alt{width:100%;height:44px;margin-top:8px;border:0.5px solid var(--bd);border-radius:12px;background:transparent;color:#007AFF;font-weight:600;font-size:13px;cursor:pointer}
    .btn-google{display:none;width:100%;height:48px;margin-top:10px;border:0.5px solid var(--bd);border-radius:14px;background:var(--bg);color:var(--ink);font-weight:700;font-size:14px;cursor:pointer;align-items:center;justify-content:center;gap:8px}
    .cf-box{display:none;border:0.5px solid var(--bd);border-radius:14px;padding:10px;margin:4px 0 14px;background:var(--bg)}
    .cf-lbl{font-size:11.5px;font-weight:600;color:var(--mut);margin-bottom:4px;display:flex;justify-content:space-between;align-items:center}
    iframe#cfFrame{width:100%;height:82px;border:0;display:block;background:transparent}
  </style>
  <div class="wrap"><div class="card">
    <span class="pill">Akun Resmi</span>
    <h2>Daftar Member Baru</h2>
    <p class="sub">Lengkapi data akun {{nama_aplikasi}} dengan aman.</p>
    <input id="fn" class="inp" placeholder="Nama Lengkap" autocomplete="name">
    <input id="em" class="inp" placeholder="Email Aktif" autocomplete="email">
    <input id="ph" class="inp" placeholder="Nomor WhatsApp" autocomplete="tel">
    <input id="pw" type="password" class="inp" placeholder="Kata Sandi (min. 6 karakter)" autocomplete="new-password">
    <input id="rf" class="inp" placeholder="Kode Referral (Opsional)">
    <div id="cfWrap" class="cf-box">
      <div class="cf-lbl"><span>Verifikasi Keamanan</span><span id="cfState" style="color:#007AFF">Menunggu</span></div>
      <iframe id="cfFrame" title="Verifikasi Keamanan"></iframe>
      <button type="button" class="btn-alt" onclick="openStandaloneGate()">Buka Halaman Verifikasi</button>
    </div>
    <button id="btnReg" class="btn" onclick="doReg()">Daftar Sekarang</button>
    <button id="btnGoogleReg" type="button" class="btn-google" onclick="doGoogleReg()"><span>G</span><span>Daftar Cepat dengan Google</span></button>
    <div id="err" style="color:#FF3B30;font-size:13px;margin-top:10px;min-height:18px"></div>
    <p style="text-align:center;margin:14px 0 0;font-size:13px;color:var(--mut)">Sudah punya akun? <a href="#" onclick="Skyzz.openPage(\'login\',\'{}\');return false" style="color:#007AFF;font-weight:700;text-decoration:none">Masuk di sini</a></p>
  </div></div>
  <script>
    var feat=window.SKYZZ_FEATURES||{};
    var gateBase=feat.turnstile_gate_url||"{{url_website}}/turnstile-gate/?mode=widget&purpose=register";
    var cfEnabled=Boolean(feat.turnstile_enabled),cfToken="",gateTicket="";
    if(cfEnabled){cfWrap.style.display="block";cfFrame.src=gateBase+(gateBase.indexOf("?")>-1?"&":"?")+"mode=widget&purpose=register";}
    if(feat.google_login_enabled&&feat.google_web_client_id&&window.Skyzz&&typeof window.Skyzz.signInWithGoogle==="function"){btnGoogleReg.style.display="flex";}
    window.addEventListener("message",function(ev){
      var d=ev&&ev.data;if(!d)return;
      if(d.source==="skyzz_turnstile_gate"&&d.event==="auth_success"&&d.data&&d.data.access_token){
        Skyzz.showToast("Pendaftaran berhasil!");Skyzz.refreshConfig();Skyzz.switchTab("beranda");return;
      }
      if(d.source!=="skyzz_turnstile"||d.purpose!=="register")return;
      if(d.event==="success"&&(d.gate_ticket||d.token)){
        cfToken=d.token||"";gateTicket=d.gate_ticket||"";
        cfState.textContent="Terverifikasi ✓";cfState.style.color="#34C759";err.textContent="";
      }else if(d.event==="disabled"){cfEnabled=false;cfWrap.style.display="none";}
      else{cfToken="";gateTicket="";cfState.textContent="Perlu Verifikasi";cfState.style.color="#FF3B30";}
    });
    function openStandaloneGate(){Skyzz.openExternalUrl("{{url_website}}/turnstile-gate/?mode=register");}
    function resetCf(){cfToken="";gateTicket="";if(cfEnabled&&cfFrame.contentWindow){try{cfFrame.contentWindow.postMessage({source:"skyzz_turnstile_cmd",cmd:"reset"},"*");}catch(_){}}}
    function doGoogleReg(){
      err.textContent="";
      if(!window.Skyzz||typeof window.Skyzz.signInWithGoogle!=="function"){err.textContent="Fitur daftar dengan Google belum tersedia.";return;}
      btnGoogleReg.disabled=true;
      Skyzz.signInWithGoogle("onGoogleReg");
    }
    window.onGoogleReg=function(raw){
      btnGoogleReg.disabled=false;
      try{
        var r=JSON.parse(raw);
        if(r.success){Skyzz.showToast("Akun Google terhubung!");Skyzz.switchTab("beranda");}
        else{err.textContent=r.message||"Gagal masuk dengan Google";}
      }catch(_){err.textContent="Gagal memproses respons Google";}
    };
    async function doReg(){
      err.textContent="";
      if(cfEnabled&&!gateTicket&&!cfToken){err.textContent="Selesaikan verifikasi keamanan terlebih dahulu.";return;}
      btnReg.disabled=true;
      var rcToken="";
      if(feat.recaptcha_v3_enabled&&window.SkyzzRecaptcha&&typeof window.SkyzzRecaptcha.execute==="function"){
        try{rcToken=await window.SkyzzRecaptcha.execute("register");}catch(_){}
      }
      Skyzz.api("POST","/auth/register",JSON.stringify({
        full_name:fn.value,
        email:em.value,
        phone:ph.value,
        password:pw.value,
        referral_code:rf.value,
        cf_turnstile_response:cfToken,
        gate_ticket:gateTicket,
        recaptcha_v3_token:rcToken
      }),"onReg");
    }
    window.onReg=function(raw){
      btnReg.disabled=false;
      var r=JSON.parse(raw);
      if(r.success){Skyzz.showToast(r.message||"Akun berhasil dibuat!");Skyzz.switchTab("beranda");}
      else{err.textContent=r.message||"Registrasi gagal";resetCf();}
    };
  </script>',
  5, 'page-register-v6', 0, '["auth.register"]'
),
(
  'notifikasi', 'Notifikasi & Pengumuman', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
    .card{background:var(--card);border:1px solid var(--bd);border-radius:14px;padding:14px;margin-bottom:9px}.mut{color:var(--mut);font-size:12px}
  </style>
  <h3 style="margin:0 0 12px">Notifikasi &amp; Pengumuman</h3>
  <div id="nlist"><div class="card mut">Memuat notifikasi...</div></div>
  <script>
    window.onNotif=function(raw){var r=JSON.parse(raw),l=(r.success&&r.data)?r.data:[];nlist.innerHTML=l.length?l.map(function(n){return "<div class=card><b>"+n.title+"</b><p style=margin:6px 0;font-size:13px>"+n.body+"</p><div class=mut>"+n.created_at+"</div></div>"}).join(""):"<div class=card mut>Belum ada notifikasi.</div>";};
    Skyzz.api("GET","/notifications","","onNotif");
  </script>',
  1, 'page-notifikasi-v1', 0, '["notifications.read"]'
),
(
  'privacy-policy', 'Kebijakan Privasi Skyzz Pedia', 'legal',
  '<style>body{font-family:system-ui,sans-serif;padding:20px;line-height:1.65;color:#1E293B;max-width:780px;margin:auto}h1,h2{color:#0B4D8C}@media(prefers-color-scheme:dark){body{background:#091422;color:#E2E8F0}h1,h2{color:#60A5FA}}</style>
  <h1>Kebijakan Privasi {{nama_aplikasi}}</h1>
  <p><strong>{{nama_aplikasi}}</strong> ({{package_aplikasi}}) melindungi privasi dan keamanan data transaksi Anda menggunakan enkripsi HTTPS serta token sesi berbatas waktu.</p>
  <h2>1. Data yang Dikumpulkan</h2>
  <ul><li>Informasi akun: nama lengkap, email, nomor HP, foto profil opsional, kode referral.</li><li>Data transaksi PPOB/pulsa, nomor tujuan, metode pembayaran, dan mutasi saldo.</li><li>UUID perangkat acak dan token notifikasi FCM (tanpa IMEI permanen).</li></ul>
  <h2>2. Penghapusan Akun</h2>
  <p>Anda dapat mengajukan penghapusan akun langsung dari menu Profil di aplikasi atau melalui halaman web resmi {{url_hapus_akun}}.</p>
  <h2>3. Kontak Support</h2>
  <p>Email: {{email_admin}} | WhatsApp: {{nomor_whatsapp_admin}}</p>',
  1, 'page-privacy-v1', 0, '[]'
),
(
  'kebijakan-layanan', 'Kebijakan Layanan Skyzz Pedia', 'legal',
  '<style>body{font-family:system-ui,sans-serif;padding:20px;line-height:1.65;color:#1E293B;max-width:780px;margin:auto}h1,h2{color:#0B4D8C}@media(prefers-color-scheme:dark){body{background:#091422;color:#E2E8F0}h1,h2{color:#60A5FA}}</style>
  <h1>Kebijakan Layanan {{nama_aplikasi}}</h1>
  <p>Pastikan nomor tujuan dan nominal produk benar sebelum konfirmasi. Transaksi gagal dari provider H2H dikembalikan otomatis ke saldo member sesuai aturan rekonsiliasi server.</p>',
  1, 'page-terms-v1', 0, '[]'
),
(
  'mutasi', 'Mutasi Saldo', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--pd:{{warna_gelap}};--bg:#F4F8FC;--card:#fff;--ink:#0F1F33;--mut:#5D7086;--bd:#E2EBF4}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    *{box-sizing:border-box}body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
    .hero{background:linear-gradient(135deg,var(--p),var(--pd));color:#fff;border-radius:18px;padding:16px;margin-bottom:12px}
    .sum{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px}
    .sbox{background:rgba(255,255,255,.14);border-radius:12px;padding:8px 10px;font-size:11.5px}
    .card{background:var(--card);border:1px solid var(--bd);border-radius:14px;padding:13px;margin-bottom:9px}
    .row{display:flex;justify-content:space-between;align-items:center;gap:8px}.mut{color:var(--mut);font-size:12px}
    .fgrid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:8px}
    .inp{width:100%;padding:9px 11px;border:1px solid var(--bd);border-radius:11px;background:var(--card);color:var(--ink);font:inherit;font-size:12.5px}
    .chips{display:flex;gap:6px;overflow-x:auto;margin-bottom:10px;padding-bottom:2px}
    .ch{padding:6px 12px;border-radius:99px;border:1px solid var(--bd);background:var(--card);color:var(--ink);font-size:12px;font-weight:700;white-space:nowrap;cursor:pointer}
    .ch.on{background:var(--p);color:#fff;border-color:var(--p)}
    .btn{padding:9px 12px;border-radius:11px;border:1px solid var(--bd);background:var(--card);color:var(--ink);font-weight:700;font-size:12px;cursor:pointer}
    .btnp{padding:9px 12px;border-radius:11px;border:1px solid var(--p);background:var(--p);color:#fff;font-weight:700;font-size:12px;cursor:pointer}
    .pg{display:flex;justify-content:space-between;align-items:center;margin:10px 0 4px}
    .mdl{position:fixed;inset:0;background:rgba(0,0,0,.55);display:none;align-items:flex-end;justify-content:center;z-index:99;padding:12px}
    .mdl.on{display:flex}.sheet{background:var(--card);color:var(--ink);width:100%;max-width:520px;border-radius:20px;padding:18px;border:1px solid var(--bd)}
    .kv{display:flex;justify-content:space-between;padding:7px 0;border-bottom:1px dashed var(--bd);font-size:13px}
  </style>
  <div class="hero">
    <div class="row"><div style="font-size:12px;opacity:.88">Saldo Aktif Dompet</div><button class="btn" style="padding:5px 10px;background:rgba(255,255,255,.18);color:#fff;border-color:rgba(255,255,255,.25)" onclick="exportCsv()">Bagikan CSV</button></div>
    <h2 id="bal" style="margin:4px 0">Rp {{saldo_user}}</h2>
    <div id="pts" style="font-size:12px;opacity:.9">{{nama_poin}}: {{poin_member}}</div>
    <div class="sum">
      <div class="sbox"><div style="opacity:.8">Masuk (Filter)</div><b id="sumIn">Rp 0</b></div>
      <div class="sbox"><div style="opacity:.8">Keluar (Filter)</div><b id="sumOut">Rp 0</b></div>
    </div>
  </div>
  <div class="card" style="padding:10px">
    <div class="fgrid">
      <input id="df" type="date" class="inp" onchange="loadMut(curType,1)">
      <input id="dt" type="date" class="inp" onchange="loadMut(curType,1)">
    </div>
    <div class="row">
      <input id="sq" class="inp" placeholder="Cari referensi / keterangan..." onkeydown="if(event.key===\'Enter\')loadMut(curType,1)">
      <button class="btnp" onclick="loadMut(curType,1)">Cari</button>
    </div>
  </div>
  <div id="chipBar" class="chips">
    <button class="ch on" data-t="all" onclick="loadMut(\'all\',1)">Semua</button>
    <button class="ch" data-t="credit" onclick="loadMut(\'credit\',1)">Masuk (+)</button>
    <button class="ch" data-t="debit" onclick="loadMut(\'debit\',1)">Keluar (-)</button>
    <button class="ch" data-t="topup" onclick="loadMut(\'topup\',1)">Top Up</button>
    <button class="ch" data-t="debit_trx" onclick="loadMut(\'debit_trx\',1)">Transaksi</button>
    <button class="ch" data-t="refund" onclick="loadMut(\'refund\',1)">Refund</button>
    <button class="ch" data-t="daget_claim" onclick="loadMut(\'daget_claim\',1)">Daget</button>
  </div>
  <div id="mlist"><div class="card mut">Memuat mutasi saldo...</div></div>
  <div id="pgBar" class="pg" style="display:none">
    <button id="btnPrev" class="btn" onclick="loadMut(curType,curPage-1)">‹ Sebelumnya</button>
    <span id="pgInfo" class="mut">Hal 1 / 1</span>
    <button id="btnNext" class="btn" onclick="loadMut(curType,curPage+1)">Berikutnya ›</button>
  </div>
  <div id="mdl" class="mdl" onclick="if(event.target===this)this.classList.remove(\'on\')">
    <div class="sheet">
      <div class="row" style="margin-bottom:10px"><h3 style="margin:0">Detail Mutasi Saldo</h3><button class="btn" onclick="mdl.classList.remove(\'on\')">Tutup</button></div>
      <div id="mdlBody"></div>
    </div>
  </div>
  <script>
    var curType="all",curPage=1,lastRows=[],curDetIdx=-1;
    function esc(s){return String(s||"").replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").split(String.fromCharCode(34)).join("&quot;").split(String.fromCharCode(39)).join("&#39;");}
    function loadMut(tp,pg){
      curType=tp||"all";curPage=Math.max(1,pg||1);
      Array.prototype.forEach.call(chipBar.querySelectorAll(".ch"),function(b){b.classList.toggle("on",b.getAttribute("data-t")===curType);});
      var qs="/wallet/history?type="+encodeURIComponent(curType)+"&page="+curPage+"&limit=25";
      if(df.value)qs+="&date_from="+encodeURIComponent(df.value);
      if(dt.value)qs+="&date_to="+encodeURIComponent(dt.value);
      if(sq.value.trim())qs+="&q="+encodeURIComponent(sq.value.trim());
      mlist.innerHTML="<div class=\'card mut\'>Memuat mutasi saldo...</div>";
      Skyzz.api("GET",qs,"","onMut");
    }
    window.onMut=function(raw){
      var r=JSON.parse(raw);
      if(!r.success||!r.data){mlist.innerHTML="<div class=\'card mut\'>"+esc(r.message||"Silakan login untuk melihat mutasi saldo.")+"</div>";pgBar.style.display="none";return;}
      bal.textContent="Rp "+Number(r.data.balance||0).toLocaleString("id-ID");
      pts.textContent="{{nama_poin}}: "+Number(r.data.points||0).toLocaleString("id-ID");
      var sm=r.data.summary||{};
      sumIn.textContent="+Rp "+Number(sm.total_credit||0).toLocaleString("id-ID");
      sumOut.textContent="-Rp "+Number(sm.total_debit||0).toLocaleString("id-ID");
      var l=r.data.ledgers||[];lastRows=l;
      mlist.innerHTML=l.length?l.map(function(x,idx){
        var plus=Number(x.amount)>=0;
        return "<div class=\'card\' style=\'cursor:pointer\' onclick=\'showDet("+idx+")\'><div class=\'row\'><b>"+esc(x.description||x.type)+"</b><b style=\'color:"+(plus?"#10B981":"#EF4444")+"\'>"+(plus?"+":"-")+"Rp "+Math.abs(Number(x.amount)).toLocaleString("id-ID")+"</b></div><div class=\'row\' style=\'margin-top:5px\'><span class=\'mut\'>"+esc(x.reference_id||x.type)+" • "+esc(x.created_at)+"</span><span class=\'mut\'>Rp "+Number(x.balance_before).toLocaleString("id-ID")+" → Rp "+Number(x.balance_after).toLocaleString("id-ID")+"</span></div></div>";
      }).join(""):"<div class=\'card\' style=\'text-align:center;padding:24px\'><b>Tidak ada mutasi</b><p class=\'mut\'>Coba ubah filter tanggal, tipe, atau kata kunci pencarian.</p></div>";
      var pg=r.data.pagination||{page:1,total_pages:1,total:l.length};
      curPage=Number(pg.page||1);var tp=Number(pg.total_pages||1);
      pgBar.style.display=tp>1?"flex":"none";
      pgInfo.textContent="Hal "+curPage+" / "+tp+" ("+(pg.total||0)+" data)";
      btnPrev.disabled=curPage<=1;btnNext.disabled=curPage>=tp;
    };
    window.copyCurRef=function(){var x=lastRows[curDetIdx];if(x)Skyzz.copy(String(x.reference_id||x.id||""));};
    window.openCurTrx=function(){var x=lastRows[curDetIdx];if(x&&x.reference_id)Skyzz.openNative("trx_detail",String(x.reference_id));};
    window.showDet=function(i){
      var x=lastRows[i];if(!x)return;curDetIdx=i;var plus=Number(x.amount)>=0;
      var h="<div class=\'kv\'><span class=\'mut\'>Referensi</span><b>"+esc(x.reference_id||"-")+"</b></div>"
        +"<div class=\'kv\'><span class=\'mut\'>Tipe Mutasi</span><b>"+esc(x.type)+"</b></div>"
        +"<div class=\'kv\'><span class=\'mut\'>Nominal</span><b style=\'color:"+(plus?"#10B981":"#EF4444")+"\'>"+(plus?"+":"-")+"Rp "+Math.abs(Number(x.amount)).toLocaleString("id-ID")+"</b></div>"
        +"<div class=\'kv\'><span class=\'mut\'>Saldo Sebelum</span><span>Rp "+Number(x.balance_before).toLocaleString("id-ID")+"</span></div>"
        +"<div class=\'kv\'><span class=\'mut\'>Saldo Sesudah</span><b>Rp "+Number(x.balance_after).toLocaleString("id-ID")+"</b></div>"
        +"<div class=\'kv\'><span class=\'mut\'>Keterangan</span><span style=\'text-align:right;max-width:60%\'>"+esc(x.description||"-")+"</span></div>"
        +"<div class=\'kv\' style=\'border:0\'><span class=\'mut\'>Waktu</span><span>"+esc(x.created_at)+"</span></div>"
        +"<div class=\'row\' style=\'margin-top:14px\'><button class=\'btn\' onclick=\'copyCurRef()\'>Salin Ref</button>"
        +((x.reference_id&&String(x.reference_id).indexOf("TRX")===0)?"<button class=\'btnp\' onclick=\'openCurTrx()\'>Buka Detail Transaksi</button>":"")
        +"</div>";
      mdlBody.innerHTML=h;mdl.classList.add("on");
    };
    window.exportCsv=function(){
      if(!lastRows.length){Skyzz.showToast("Belum ada data mutasi untuk dibagikan.");return;}
      var lines=["Waktu,Tipe,Referensi,Nominal,Saldo Sebelum,Saldo Sesudah,Keterangan"];
      lastRows.forEach(function(x){lines.push([x.created_at,x.type,x.reference_id||"",x.amount,x.balance_before,x.balance_after,String(x.description||"").replace(/,/g," ")].join(","));});
      Skyzz.share("Laporan Mutasi Saldo {{nama_aplikasi}}\\n"+lines.join("\\n"));
    };
    loadMut("all",1);
  </script>',
  1, 'page-mutasi-v2', 1, '["wallet.topup"]'
),
(
  'motazr_pay_detail', 'Template Detail Pembayaran MotaZR', 'unified_code',
  '<style>
    :root{--p:{{warna_utama}};--pd:{{warna_gelap}};--a:{{warna_aksen}};--bg:#F2F4F8;--card:#fff;--ink:#0F1F33;--mut:#64748B;--bd:#E2E8F0}
    @media(prefers-color-scheme:dark){:root{--bg:#091422;--card:#102236;--ink:#F1F6FC;--mut:#9CB0C5;--bd:#1E3650}}
    *{box-sizing:border-box}body{margin:0;padding:16px;font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text",system-ui,sans-serif;background:var(--bg);color:var(--ink)}
    .hero{background:linear-gradient(135deg,var(--p),var(--pd));color:#fff;border-radius:20px;padding:18px;margin-bottom:12px}
    .card{background:var(--card);border:1px solid var(--bd);border-radius:16px;padding:16px;margin-bottom:12px}
    .kv{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px dashed var(--bd);font-size:13px;gap:10px}
    .btn{width:100%;height:48px;border:none;border-radius:13px;background:var(--p);color:#fff;font-weight:700;font-size:14px;cursor:pointer;margin-top:8px}
    .btn-sec{width:100%;height:44px;border:1px solid var(--bd);border-radius:13px;background:transparent;color:var(--ink);font-weight:700;font-size:13px;cursor:pointer;margin-top:8px}
  </style>
  <div class="hero">
    <div style="font-size:12px;opacity:.85">Detail Tagihan Otomatis</div>
    <h2 id="invTitle" style="margin:4px 0">Rp 0</h2>
    <div id="invRef" style="font-size:12.5px;opacity:.9">Memuat tagihan...</div>
  </div>
  <div class="card">
    <div class="kv"><span>Status</span><b id="invStatus">-</b></div>
    <div class="kv"><span>Gateway</span><b id="invGw">-</b></div>
    <div class="kv"><span>Nominal</span><span id="invAmt">Rp 0</span></div>
    <div class="kv"><span>Biaya / Kode Unik</span><span id="invFee">Rp 0</span></div>
    <div class="kv" style="border:0"><span>Kedaluwarsa</span><span id="invExp">-</span></div>
    <button id="btnPay" class="btn" onclick="openPay()">Lanjutkan Pembayaran</button>
    <button class="btn-sec" onclick="pollNow()">Periksa Status Sekarang</button>
  </div>
  <script>
    var p=window.SKYZZ_PARAMS||{};var u=p.uuid||"";var payUrl=p.payment_url||"";var gw=p.gateway||"motazr_pay";
    function fmt(n){return "Rp "+Number(n||0).toLocaleString("id-ID");}
    function pollNow(){if(!u)return;var ep=(gw==="motazr"?"/payments/motazr/":"/payments/motazr-pay/")+encodeURIComponent(u)+"/status";Skyzz.api("GET",ep,"","onInv");}
    window.onInv=function(raw){var r=JSON.parse(raw);if(!r.success||!r.data)return;var d=r.data.invoice||r.data;payUrl=d.payment_url||payUrl;invTitle.textContent=fmt(d.total||d.amount);invRef.textContent=(d.client_ref||d.uuid||"-")+" • "+(d.payment_channel||d.payment_method||d.gateway||gw);invStatus.textContent=String(d.status||"pending").toUpperCase();invGw.textContent=String(d.gateway||gw).toUpperCase();invAmt.textContent=fmt(d.amount);invFee.textContent=fmt(d.gateway_fee||d.unique_code||0);invExp.textContent=d.expires_at||"-";btnPay.style.display=(d.status==="pending"&&payUrl)?"block":"none";};
    function openPay(){if(payUrl)Skyzz.openNative("motazr_pay_webview",payUrl);}
    pollNow();
  </script>',
  1, 'motazr-pay-detail-v1', 1, '["wallet.topup"]'
);

UPDATE custom_pages
SET page_category = 'core_template'
WHERE page_id IN ('beranda','riwayat','mutasi','qris','rekap','profil','produk','checkout','topup','login','register','notifikasi','privacy-policy','kebijakan-layanan','motazr_pay_detail');

SET FOREIGN_KEY_CHECKS = 1;
