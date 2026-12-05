-- ============================================================================
-- SKYZZ PEDIA - COMPLETE MYSQL / MARIADB SCHEMA & SEEDER (SHARED HOSTING READY)
-- Package: com.skyzzpediapay.app.id | Initial Version: v1.0.0.0
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Applications & Dynamic Config
CREATE TABLE IF NOT EXISTS applications (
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
    settings_json LONGTEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. App Versions & APK Update Info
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
    INDEX idx_app_ver (app_id, version_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Dynamic Bottom Navigation (5 default menus, elevated circular center QRIS)
CREATE TABLE IF NOT EXISTS app_navigation (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nav_key VARCHAR(64) NOT NULL UNIQUE,
    label VARCHAR(60) NOT NULL,
    icon_name VARCHAR(80) NOT NULL DEFAULT 'home',
    icon_url VARCHAR(255) DEFAULT NULL,
    active_color VARCHAR(16) DEFAULT '#1B8EF2',
    inactive_color VARCHAR(16) DEFAULT '#7A869A',
    position VARCHAR(20) NOT NULL DEFAULT 'normal', -- normal | center
    shape VARCHAR(20) NOT NULL DEFAULT 'default',   -- default | circle_elevated
    nav_type VARCHAR(32) NOT NULL DEFAULT 'native', -- native | custom_page | url
    target VARCHAR(160) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    requires_login TINYINT(1) NOT NULL DEFAULT 0,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Dynamic Home Widgets & Banners
CREATE TABLE IF NOT EXISTS app_widgets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    widget_key VARCHAR(64) NOT NULL UNIQUE,
    title VARCHAR(120) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    widget_type VARCHAR(40) NOT NULL, -- balance | banner | categories | popular_products | custom_html | announcement
    image_url VARCHAR(255) DEFAULT NULL,
    target_url VARCHAR(255) DEFAULT NULL,
    category_id INT UNSIGNED DEFAULT NULL,
    config_json TEXT,
    sort_order INT NOT NULL DEFAULT 0,
    requires_login TINYINT(1) NOT NULL DEFAULT 0,
    enabled TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Unified Custom Pages (Single Code Field: HTML + CSS + JS combined!)
CREATE TABLE IF NOT EXISTS app_pages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    page_id VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    page_type VARCHAR(40) NOT NULL DEFAULT 'unified_code', -- unified_code | url | product | category | checkout | topup | qris | login | register | history | profile | legal
    unified_code LONGTEXT NOT NULL,
    external_url VARCHAR(255) DEFAULT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    cache_id VARCHAR(80) NOT NULL,
    requires_login TINYINT(1) NOT NULL DEFAULT 0,
    cache_enabled TINYINT(1) NOT NULL DEFAULT 1,
    api_permissions_json TEXT,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Custom Page Version History (Rollback support)
CREATE TABLE IF NOT EXISTS app_page_versions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    page_id VARCHAR(80) NOT NULL,
    version INT UNSIGNED NOT NULL,
    unified_code LONGTEXT NOT NULL,
    changed_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_page_ver (page_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Dynamic Deeplinks (Add without APK update)
CREATE TABLE IF NOT EXISTS app_deeplinks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    path_pattern VARCHAR(160) NOT NULL UNIQUE,
    scheme_url VARCHAR(200) NOT NULL,
    web_url VARCHAR(255) NOT NULL,
    target_type VARCHAR(40) NOT NULL DEFAULT 'custom_page', -- native | custom_page | category | product | transaction | topup | qris
    target_value VARCHAR(160) NOT NULL,
    requires_login TINYINT(1) NOT NULL DEFAULT 0,
    fallback_url VARCHAR(255) DEFAULT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Membership Levels
CREATE TABLE IF NOT EXISTS membership_levels (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE,
    badge_color VARCHAR(16) NOT NULL DEFAULT '#1B8EF2',
    min_transactions INT UNSIGNED NOT NULL DEFAULT 0,
    min_spend BIGINT UNSIGNED NOT NULL DEFAULT 0,
    upgrade_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    cashback_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    commission_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    points_multiplier DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    duration_days INT UNSIGNED DEFAULT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Members
CREATE TABLE IF NOT EXISTS members (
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
    membership_level_id INT UNSIGNED NOT NULL DEFAULT 1,
    membership_expires_at DATETIME DEFAULT NULL,
    balance BIGINT NOT NULL DEFAULT 0,
    pending_balance BIGINT NOT NULL DEFAULT 0,
    points INT NOT NULL DEFAULT 0,
    status ENUM('active','pending_moderation','suspended','deleted') NOT NULL DEFAULT 'active',
    email_verified TINYINT(1) NOT NULL DEFAULT 0,
    phone_verified TINYINT(1) NOT NULL DEFAULT 0,
    biometric_enabled TINYINT(1) NOT NULL DEFAULT 0,
    google_sub VARCHAR(128) DEFAULT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_member_status (status),
    FOREIGN KEY (membership_level_id) REFERENCES membership_levels(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Member Devices & Sessions (Access / Refresh Token + FCM Token)
CREATE TABLE IF NOT EXISTS member_devices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    member_id BIGINT UNSIGNED NOT NULL,
    device_uuid VARCHAR(100) NOT NULL,
    device_name VARCHAR(120) DEFAULT 'Android',
    platform VARCHAR(32) DEFAULT 'android',
    app_version VARCHAR(32) DEFAULT 'v1.0.0.0',
    fcm_token VARCHAR(255) DEFAULT NULL,
    last_ip VARCHAR(45) DEFAULT NULL,
    last_login_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_member_device (member_id, device_uuid),
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS member_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    member_id BIGINT UNSIGNED NOT NULL,
    device_uuid VARCHAR(100) NOT NULL,
    access_token_hash CHAR(64) NOT NULL UNIQUE,
    refresh_token_hash CHAR(64) NOT NULL UNIQUE,
    access_expires_at DATETIME NOT NULL,
    refresh_expires_at DATETIME NOT NULL,
    revoked TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_session_member (member_id, revoked),
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Product Categories & PPOB / Pulsa Products
CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    icon_name VARCHAR(60) DEFAULT 'smartphone',
    icon_url VARCHAR(255) DEFAULT NULL,
    input_type VARCHAR(40) NOT NULL DEFAULT 'phone', -- phone | meter_pln | game_id | customer_id
    input_label VARCHAR(80) NOT NULL DEFAULT 'Nomor Tujuan',
    sort_order INT NOT NULL DEFAULT 0,
    enabled TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    code VARCHAR(64) NOT NULL UNIQUE,
    name VARCHAR(160) NOT NULL,
    description TEXT,
    image_url VARCHAR(255) DEFAULT NULL,
    provider VARCHAR(40) NOT NULL DEFAULT 'okeconnect', -- okeconnect | digiflazz | manual
    provider_product_code VARCHAR(80) NOT NULL,
    backup_provider VARCHAR(40) DEFAULT NULL,
    backup_product_code VARCHAR(80) DEFAULT NULL,
    capital_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
    selling_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
    commission BIGINT UNSIGNED NOT NULL DEFAULT 0,
    stock INT NOT NULL DEFAULT 9999,
    min_qty INT UNSIGNED NOT NULL DEFAULT 1,
    max_qty INT UNSIGNED NOT NULL DEFAULT 1,
    is_popular TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('active','inactive','empty') NOT NULL DEFAULT 'active',
    metadata_json TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_prod_cat (category_id, status),
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Payment Methods (Saldo, QRIS, Bank Transfer, E-Wallet, Payment Gateway)
CREATE TABLE IF NOT EXISTS payment_methods (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    method_type ENUM('wallet','qris_static','qris_dynamic','bank_transfer','ewallet','virtual_account','gateway') NOT NULL,
    account_number VARCHAR(100) DEFAULT NULL,
    account_name VARCHAR(120) DEFAULT NULL,
    qris_image_url VARCHAR(255) DEFAULT NULL,
    logo_url VARCHAR(255) DEFAULT NULL,
    admin_fee BIGINT UNSIGNED NOT NULL DEFAULT 0,
    min_amount BIGINT UNSIGNED NOT NULL DEFAULT 10000,
    max_amount BIGINT UNSIGNED NOT NULL DEFAULT 10000000,
    requires_login TINYINT(1) NOT NULL DEFAULT 0,
    requires_proof TINYINT(1) NOT NULL DEFAULT 1,
    auto_confirm TINYINT(1) NOT NULL DEFAULT 0,
    allow_topup TINYINT(1) NOT NULL DEFAULT 1,
    allow_checkout TINYINT(1) NOT NULL DEFAULT 1,
    instructions TEXT,
    sort_order INT NOT NULL DEFAULT 0,
    enabled TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Transactions (Pulsa, PPOB, Game, Guest & Member)
CREATE TABLE IF NOT EXISTS transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref_id VARCHAR(64) NOT NULL UNIQUE,
    idempotency_key VARCHAR(100) DEFAULT NULL UNIQUE,
    member_id BIGINT UNSIGNED DEFAULT NULL,
    guest_token VARCHAR(100) DEFAULT NULL,
    device_uuid VARCHAR(100) DEFAULT NULL,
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
    provider VARCHAR(40) NOT NULL DEFAULT 'okeconnect',
    provider_trx_id VARCHAR(100) DEFAULT NULL,
    provider_status VARCHAR(40) DEFAULT NULL,
    status ENUM('draft','waiting_payment','waiting_confirmation','processing','pending','pending_review','success','failed','cancelled','refunded') NOT NULL DEFAULT 'waiting_payment',
    serial_number VARCHAR(255) DEFAULT NULL,
    customer_message VARCHAR(255) DEFAULT NULL,
    provider_raw_response TEXT,
    proof_image_url VARCHAR(255) DEFAULT NULL,
    retry_count INT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_trx_member (member_id, created_at),
    INDEX idx_trx_guest (guest_token),
    INDEX idx_trx_status (status, payment_status),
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

-- 14. Immutable Wallet Ledger & Topups (with linked auto-process transaction)
CREATE TABLE IF NOT EXISTS wallet_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    member_id BIGINT UNSIGNED NOT NULL,
    idempotency_key VARCHAR(120) NOT NULL UNIQUE,
    type ENUM('topup','debit_trx','refund','transfer_in','transfer_out','point_convert','referral_bonus','admin_credit','admin_debit') NOT NULL,
    amount BIGINT NOT NULL,
    balance_before BIGINT NOT NULL,
    balance_after BIGINT NOT NULL,
    reference_id VARCHAR(80) DEFAULT NULL,
    description VARCHAR(255) NOT NULL,
    actor VARCHAR(64) NOT NULL DEFAULT 'system',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_wallet_member (member_id, created_at),
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS topups (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    topup_code VARCHAR(64) NOT NULL UNIQUE,
    member_id BIGINT UNSIGNED NOT NULL,
    payment_method_code VARCHAR(40) NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    admin_fee BIGINT UNSIGNED NOT NULL DEFAULT 0,
    unique_code INT UNSIGNED NOT NULL DEFAULT 0,
    total_pay BIGINT UNSIGNED NOT NULL,
    status ENUM('pending','waiting_confirmation','approved','rejected','expired') NOT NULL DEFAULT 'pending',
    proof_image_url VARCHAR(255) DEFAULT NULL,
    linked_transaction_ref VARCHAR(64) DEFAULT NULL,
    admin_note VARCHAR(255) DEFAULT NULL,
    approved_by INT UNSIGNED DEFAULT NULL,
    approved_at DATETIME DEFAULT NULL,
    expires_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_topup_member (member_id, status),
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Points & Referral Logs
CREATE TABLE IF NOT EXISTS point_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    member_id BIGINT UNSIGNED NOT NULL,
    delta INT NOT NULL,
    points_before INT NOT NULL,
    points_after INT NOT NULL,
    reason VARCHAR(160) NOT NULL,
    reference_id VARCHAR(80) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. H2H Provider Configs & Logs (OkeConnect & Digiflazz - Secrets server-side only)
CREATE TABLE IF NOT EXISTS provider_configs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_code VARCHAR(40) NOT NULL UNIQUE, -- okeconnect | digiflazz
    display_name VARCHAR(80) NOT NULL,
    base_url VARCHAR(255) NOT NULL,
    auth_mode VARCHAR(32) NOT NULL DEFAULT 'sign', -- sign | pin_password | api_key
    member_id VARCHAR(120) DEFAULT '',
    username VARCHAR(120) DEFAULT '',
    api_key_or_sign VARCHAR(255) DEFAULT '',
    pin VARCHAR(64) DEFAULT '',
    password_val VARCHAR(255) DEFAULT '',
    webhook_secret VARCHAR(255) DEFAULT '',
    sandbox_mode TINYINT(1) NOT NULL DEFAULT 1,
    last_balance BIGINT DEFAULT NULL,
    connection_status VARCHAR(32) DEFAULT 'untested',
    last_checked_at DATETIME DEFAULT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS provider_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_code VARCHAR(40) NOT NULL,
    action VARCHAR(60) NOT NULL,
    ref_id VARCHAR(64) DEFAULT NULL,
    request_masked TEXT,
    response_raw TEXT,
    http_code INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_prov_log (provider_code, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Notifications (FCM HTTP v1 + In-App Inbox)
CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    target_type ENUM('all','member','membership') NOT NULL DEFAULT 'all',
    target_id BIGINT UNSIGNED DEFAULT NULL,
    title VARCHAR(160) NOT NULL,
    body TEXT NOT NULL,
    image_url VARCHAR(255) DEFAULT NULL,
    sound VARCHAR(64) DEFAULT 'default',
    importance ENUM('low','default','high') NOT NULL DEFAULT 'high',
    channel_id VARCHAR(40) NOT NULL DEFAULT 'general',
    deeplink VARCHAR(255) DEFAULT NULL,
    actions_json TEXT,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    fcm_status VARCHAR(32) DEFAULT 'queued',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notif_target (target_type, target_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Admin Users, Activity Logs, Cron Logs, Account Deletion Requests
CREATE TABLE IF NOT EXISTS admin_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    email VARCHAR(160) NOT NULL UNIQUE,
    full_name VARCHAR(120) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('super_admin','admin','operator','cs','finance','read_only') NOT NULL DEFAULT 'super_admin',
    api_token_hash CHAR(64) DEFAULT NULL,
    token_expires_at DATETIME DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED DEFAULT NULL,
    action VARCHAR(100) NOT NULL,
    details TEXT,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cron_job_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_name VARCHAR(80) NOT NULL,
    status VARCHAR(32) NOT NULL,
    summary TEXT,
    duration_ms INT UNSIGNED DEFAULT 0,
    executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS account_deletion_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    member_id BIGINT UNSIGNED DEFAULT NULL,
    email VARCHAR(160) NOT NULL,
    reason TEXT,
    status ENUM('pending','verified','completed','rejected') NOT NULL DEFAULT 'pending',
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processed_at DATETIME DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- INITIAL SEEDER DATA (SKYZZ PEDIA DEFAULT CONFIGURATION)
-- ============================================================================

INSERT IGNORE INTO applications (
    app_id, app_name, store_name, package_name, app_version, version_code, cache_id,
    theme_primary, theme_dark, theme_light, theme_accent,
    logo_url, icon_url, website_url, privacy_policy_url, terms_url, account_deletion_url,
    maintenance_mode, maintenance_message, settings_json
) VALUES (
    'APP-SKYZZ-001',
    'Skyzz Pedia',
    'Skyzz Pedia',
    'com.skyzzpediapay.app.id',
    'v1.0.0.0',
    1,
    'skyzzpedia-v1',
    '#1B8EF2',
    '#0B4D8C',
    '#E8F4FE',
    '#FF6B00',
    '/assets/img/logo.png',
    '/assets/img/logo.png',
    'https://app.septianfr.web.id',
    'https://app.septianfr.web.id/privacy-policy',
    'https://app.septianfr.web.id/kebijakan-layanan',
    'https://app.septianfr.web.id/akun/account-deletion',
    0,
    '',
    '{"require_login":false,"guest_mode":true,"guest_can_transact":true,"google_login":true,"email_login":true,"phone_login":true,"require_phone_verify":false,"require_email_verify":false,"manual_member_moderation":false,"allow_dropship":true,"wallet_enabled":true,"qris_enabled":true,"pin_lock_enabled":true,"biometric_enabled":true,"require_topup_proof":true,"prevent_double_topup":true,"unique_order_code":true,"auto_cancel_minutes":30,"show_topup_on_low_balance":true,"point_name":"Skyzz Coin","point_to_rupiah":10,"register_bonus_points":50,"require_referral":false,"require_token_for_custom_pages":false,"store_open_hours":"00:00 - 23:59 WIB"}'
);

INSERT IGNORE INTO app_versions (app_id, version_name, version_code, min_version_code, download_url, play_store_url, force_update, message, changelog_json)
VALUES ('APP-SKYZZ-001', 'v1.0.0.0', 1, 1, 'https://app.septianfr.web.id/downloads/skyzz-pedia-v1.0.0.0.apk', 'https://play.google.com/store/apps/details?id=com.skyzzpediapay.app.id', 0, 'Skyzz Pedia v1.0.0.0 siap digunakan.', '["Rilis perdana Skyzz Pedia","Dukungan Pulsa, PPOB, QRIS & Custom Halaman Dinamis"]');

INSERT IGNORE INTO app_navigation (nav_key, label, icon_name, position, shape, nav_type, target, sort_order, requires_login, enabled) VALUES
('nav_home',    'Beranda', 'home',    'normal', 'default',         'custom_page', 'beranda', 1, 0, 1),
('nav_history', 'Riwayat', 'history', 'normal', 'default',         'custom_page', 'riwayat', 2, 0, 1),
('nav_qris',    'QRIS',    'qris',    'center', 'circle_elevated', 'custom_page', 'qris',    3, 0, 1),
('nav_recap',   'Rekap',   'recap',   'normal', 'default',         'custom_page', 'rekap',   4, 0, 1),
('nav_profile', 'Profil',  'profile', 'normal', 'default',         'custom_page', 'profil',  5, 0, 1);

INSERT IGNORE INTO membership_levels (id, name, badge_color, min_transactions, min_spend, upgrade_price, discount_percent, cashback_percent, commission_percent, points_multiplier) VALUES
(1, 'Regular',  '#1B8EF2', 0,   0,        0,      0.00, 0.50, 0.50, 1.00),
(2, 'Silver',   '#607D8B', 20,  500000,   50000,  0.50, 1.00, 1.00, 1.25),
(3, 'Gold',     '#FF8F00', 75,  2500000,  150000, 1.00, 1.50, 1.50, 1.50),
(4, 'Platinum', '#00897B', 200, 10000000, 350000, 1.50, 2.00, 2.00, 2.00),
(5, 'Diamond',  '#FF6B00', 500, 30000000, 750000, 2.50, 3.00, 3.00, 3.00);

INSERT IGNORE INTO categories (id, name, slug, icon_name, input_type, input_label, sort_order) VALUES
(1, 'Pulsa Reguler',  'pulsa',       'smartphone',     'phone',       'Nomor HP', 1),
(2, 'Paket Data',     'paket-data',  'wifi',           'phone',       'Nomor HP', 2),
(3, 'Token PLN',      'token-pln',   'bolt',           'meter_pln',   'ID Pelanggan / No. Meter', 3),
(4, 'E-Wallet',       'ewallet',     'account_balance_wallet', 'phone', 'Nomor E-Wallet', 4),
(5, 'Top Up Game',    'topup-game',  'sports_esports', 'game_id',     'User ID & Zone ID', 5),
(6, 'Tagihan PPOB',   'ppob',        'receipt',        'customer_id', 'ID Pelanggan', 6);

INSERT IGNORE INTO products (category_id, code, name, description, provider, provider_product_code, capital_price, selling_price, commission, is_popular) VALUES
(1, 'T5',       'Pulsa Telkomsel 5.000',     'Pulsa reguler Telkomsel 5.000 menambah masa aktif', 'okeconnect', 'T5',      5350,  6200,  300, 1),
(1, 'T10',      'Pulsa Telkomsel 10.000',    'Pulsa reguler Telkomsel 10.000 proses cepat',       'okeconnect', 'T10',     10250, 11200, 400, 1),
(1, 'T25',      'Pulsa Telkomsel 25.000',    'Pulsa reguler Telkomsel 25.000 otomatis 24 jam',    'okeconnect', 'T25',     24900, 26000, 500, 0),
(1, 'XL10',     'Pulsa XL / Axis 10.000',    'Pulsa reguler XL & Axis 10.000',                    'digiflazz',  'xld10',   10300, 11300, 350, 0),
(2, 'DT3GB',    'Data Telkomsel 3GB 30H',    'Kuota utama nasional 3GB masa aktif 30 hari',       'okeconnect', 'DT3GB',   16500, 18500, 600, 1),
(2, 'DT10GB',   'Data Telkomsel 10GB 30H',   'Kuota utama 10GB full 24 jam',                      'digiflazz',  'td10gb',  38500, 42000, 900, 0),
(3, 'PLN20',    'Token PLN 20.000',          'Token listrik prabayar 20.000 SN otomatis',         'okeconnect', 'PLN20',   20100, 21500, 500, 1),
(3, 'PLN50',    'Token PLN 50.000',          'Token listrik prabayar 50.000 SN otomatis',         'okeconnect', 'PLN50',   50100, 51800, 600, 1),
(4, 'DANA25',   'Top Up DANA 25.000',        'Saldo DANA 25.000 masuk instan',                    'digiflazz',  'dana25',  25200, 26500, 400, 1),
(4, 'GOPAY50',  'Top Up GoPay 50.000',       'Saldo GoPay Customer 50.000',                       'digiflazz',  'gp50',    50300, 51800, 500, 0),
(5, 'ML86',     'Mobile Legends 86 Diamond', '86 Diamonds (78 + 8 Bonus) proses detik',           'digiflazz',  'ml86',    21500, 23500, 700, 1),
(5, 'FF140',    'Free Fire 140 Diamond',     '140 Diamonds Garena Free Fire resmi',               'digiflazz',  'ff140',   18900, 20800, 600, 1),
(6, 'BPJSKES',  'Tagihan BPJS Kesehatan',    'Pembayaran iuran BPJS Kesehatan bulanan',           'digiflazz',  'bpjs',    2500,  3500,  500, 0);

INSERT IGNORE INTO payment_methods (code, name, method_type, account_number, account_name, qris_image_url, admin_fee, min_amount, max_amount, requires_login, requires_proof, auto_confirm, allow_topup, allow_checkout, instructions, sort_order) VALUES
('SALDO',    'Saldo Skyzz Pedia',  'wallet',        NULL,             'Skyzz Pedia Wallet', NULL,                   0,    1000,  50000000, 1, 0, 1, 0, 1, 'Pembayaran instan langsung memotong saldo member Skyzz Pedia.', 1),
('QRIS',     'QRIS Skyzz Pedia',   'qris_static',   'ID102600001234', 'SKYZZ PEDIA',        '/assets/img/logo.png', 0,    5000,  10000000, 0, 1, 0, 1, 1, 'Scan QRIS, transfer sesuai nominal + kode unik, lalu upload bukti transfer untuk verifikasi admin.', 2),
('BCA',      'Transfer Bank BCA',  'bank_transfer', '1234567890',     'PT SKYZZ PEDIA',     NULL,                   0,    10000, 50000000, 0, 1, 0, 1, 1, 'Transfer ke rekening BCA sesuai total tagihan termasuk kode unik, lalu unggah bukti bayar.', 3),
('DANA_MAN', 'Transfer DANA',      'ewallet',       '081234567890',   'SKYZZ PEDIA',        NULL,                   500,  10000, 5000000,  0, 1, 0, 1, 1, 'Kirim ke nomor DANA resmi Skyzz Pedia lalu unggah screenshot bukti berhasil.', 4);

INSERT IGNORE INTO provider_configs (provider_code, display_name, base_url, auth_mode, sandbox_mode, enabled) VALUES
('okeconnect', 'OkeConnect H2H', 'https://h2h.okeconnect.com/trx', 'sign', 1, 1),
('digiflazz',  'Digiflazz H2H',  'https://api.digiflazz.com/v1',   'api_key', 1, 1);

INSERT IGNORE INTO app_deeplinks (name, path_pattern, scheme_url, web_url, target_type, target_value, requires_login) VALUES
('Beranda Custom', 'beranda',      'skyzzpedia://custom/beranda', 'https://app.septianfr.web.id/kustom/beranda', 'custom_page', 'beranda', 0),
('Promo Pulsa',    'pulsa',        'skyzzpedia://category/1',     'https://app.septianfr.web.id/open/category/1', 'category', '1', 0),
('Top Up Saldo',   'topup',        'skyzzpedia://topup',          'https://app.septianfr.web.id/open/topup',      'topup', 'topup', 1),
('Bayar QRIS',     'qris',         'skyzzpedia://qris',           'https://app.septianfr.web.id/open/qris',       'qris', 'qris', 0);

INSERT IGNORE INTO app_pages (page_id, name, page_type, unified_code, version, cache_id, requires_login, api_permissions_json) VALUES
(
    'beranda',
    'Beranda Kustom Skyzz Pedia',
    'unified_code',
    '<style>
      body{margin:0;padding:16px;font-family:system-ui,-apple-system,sans-serif;background:#F4F8FC;color:#102033}
      .hero{background:linear-gradient(135deg,{{warna_utama}},{{warna_gelap}});color:#fff;padding:20px;border-radius:18px;box-shadow:0 10px 24px rgba(27,142,242,.22)}
      .hero h2{margin:0 0 6px;font-size:20px}
      .pill{display:inline-block;background:rgba(255,255,255,.18);padding:4px 10px;border-radius:99px;font-size:12px;margin-bottom:10px}
      .grid{display:grid;grid-template-columns:repeat(2,1fr);gap:12px;margin-top:16px}
      .card{background:#fff;border-radius:14px;padding:14px;border:1px solid #E3ECF5;cursor:pointer}
      .card strong{display:block;font-size:14px;margin-bottom:4px;color:#102033}
      .card span{font-size:12px;color:#5C6F84}
      .cta{margin-top:14px;width:100%;padding:12px;border:none;border-radius:12px;background:#FF6B00;color:#fff;font-weight:700;font-size:14px}
    </style>
    <div class="hero">
      <div class="pill">{{nama_aplikasi}} • {{nama_membership}}</div>
      <h2>Halo, {{nama_user}}</h2>
      <div>Saldo Tersedia: <strong>Rp {{saldo_user}}</strong> • {{nama_poin}}: {{poin_member}}</div>
      <button class="cta" onclick="SkyzzBridge.openTopup()">Top Up Saldo Instan</button>
    </div>
    <div class="grid">
      <div class="card" onclick="SkyzzBridge.openCategory(1)"><strong>Pulsa Reguler</strong><span>Telkomsel, XL, Indosat</span></div>
      <div class="card" onclick="SkyzzBridge.openCategory(2)"><strong>Paket Data</strong><span>Kuota 24 Jam Murah</span></div>
      <div class="card" onclick="SkyzzBridge.openCategory(3)"><strong>Token PLN</strong><span>SN Otomatis Detik</span></div>
      <div class="card" onclick="SkyzzBridge.openCategory(5)"><strong>Top Up Game</strong><span>MLBB, Free Fire, PUBG</span></div>
    </div>
    <script>
      console.log("Skyzz Pedia custom page loaded:", "{{nama_aplikasi}}");
    </script>',
    1,
    'page-beranda-v1',
    0,
    '["categories.read","products.read"]'
),
(
    'riwayat',
    'Riwayat Transaksi Kustom',
    'unified_code',
    '<style>body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:#F4F8FC;color:#0F1F33}.card{background:#fff;border:1px solid #E3ECF5;border-radius:14px;padding:14px;margin-bottom:10px}.row{display:flex;justify-content:space-between;align-items:center}.badge{padding:3px 9px;border-radius:99px;font-size:11px;font-weight:700;background:#E8F4FE;color:#0B4D8C}</style>
    <h3 style="margin:0 0 12px">Riwayat Transaksi {{nama_aplikasi}}</h3>
    <div id="list"><div class="card">Memuat riwayat...</div></div>
    <script>
      window.onTrx=function(raw){var r=JSON.parse(raw),l=(r.success&&r.data)?r.data:[];document.getElementById("list").innerHTML=l.length?l.map(function(t){return "<div class=card><div class=row><b>"+t.product_name+"</b><span class=badge>"+t.status+"</span></div><div class=row style=margin-top:6px;font-size:13px;color:#5E7288><span>"+t.destination+"</span><b>Rp "+Number(t.total_amount).toLocaleString("id-ID")+"</b></div></div>"}).join(""):"<div class=card>Belum ada transaksi.</div>";};
      if(window.Skyzz)Skyzz.api("GET","/transactions","","onTrx");
    </script>',
    1,
    'page-riwayat-v1',
    0,
    '["transactions.read"]'
),
(
    'qris',
    'Halaman QRIS Kustom',
    'unified_code',
    '<style>body{margin:0;padding:16px;font-family:system-ui,sans-serif;background:#F4F8FC;color:#0F1F33;text-align:center}.card{background:#fff;border:1px solid #E3ECF5;border-radius:20px;padding:20px}.btn{width:100%;padding:13px;border:none;border-radius:12px;background:#FF6B00;color:#fff;font-weight:800;font-size:14px;margin-top:12px}</style>
    <div class="card">
      <h2 style="margin:0 0 6px;color:#0B4D8C">QRIS {{nama_toko}}</h2>
      <p style="font-size:13px;color:#5E7288">Scan QRIS lalu unggah bukti bayar untuk Top Up otomatis.</p>
      <img src="{{logo_aplikasi}}" style="width:160px;height:160px;object-fit:contain;border:2px solid #1B8EF2;border-radius:18px;padding:10px;margin:10px auto;display:block">
      <button class="btn" onclick="Skyzz.openPage(\'topup\',\'{}\')">Top Up Saldo via QRIS</button>
    </div>',
    1,
    'page-qris-v1',
    0,
    '["payment_methods.read"]'
),
(
    'rekap',
    'Halaman Rekap Kustom',
    'unified_code',
    '<style>body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:#F4F8FC;color:#0F1F33}.hero{background:linear-gradient(135deg,{{warna_utama}},{{warna_gelap}});color:#fff;padding:18px;border-radius:18px}.g3{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:12px}.st{background:#fff;border:1px solid #E3ECF5;border-radius:14px;padding:14px;text-align:center}</style>
    <div class="hero"><div>Rekap Bulanan • {{nama_membership}}</div><h2 id="tot" style="margin:6px 0">Rp 0</h2><div>Saldo: Rp {{saldo_user}} • {{nama_poin}}: {{poin_member}}</div></div>
    <div class="g3"><div class="st"><b id="ok">0</b><div style="font-size:12px">Sukses</div></div><div class="st"><b id="pd">0</b><div style="font-size:12px">Proses</div></div><div class="st"><b id="fl">0</b><div style="font-size:12px">Gagal</div></div></div>
    <script>
      window.onRecap=function(raw){var r=JSON.parse(raw);if(r.success&&r.data){tot.textContent="Rp "+Number(r.data.total_spent||0).toLocaleString("id-ID");ok.textContent=r.data.success_count||0;pd.textContent=r.data.pending_count||0;fl.textContent=r.data.failed_count||0;}};
      if(window.Skyzz)Skyzz.api("GET","/transactions/recap?period=month","","onRecap");
    </script>',
    1,
    'page-rekap-v1',
    0,
    '["transactions.read"]'
),
(
    'profil',
    'Halaman Profil Kustom',
    'unified_code',
    '<style>body{margin:0;padding:14px;font-family:system-ui,sans-serif;background:#F4F8FC;color:#0F1F33}.hero{background:linear-gradient(135deg,{{warna_utama}},{{warna_gelap}});color:#fff;padding:18px;border-radius:18px;margin-bottom:14px}.row{background:#fff;border:1px solid #E3ECF5;border-radius:14px;padding:14px;margin-bottom:8px;display:flex;justify-content:space-between;font-weight:700;font-size:14px}</style>
    <div class="hero"><div style="font-size:12px;opacity:.85">{{nama_membership}} • {{status_login}}</div><h2 style="margin:4px 0">{{nama_user}}</h2><div style="font-size:13px">Saldo: Rp {{saldo_user}} • {{nama_poin}}: {{poin_member}}</div></div>
    <div class="row" onclick="Skyzz.openPage(\'login\',\'{}\')"><span>Masuk / Daftar Member</span><span>›</span></div>
    <div class="row" onclick="Skyzz.openServerConfig()"><span>Pengaturan Server Hosting JSON</span><span>›</span></div>
    <div class="row" onclick="Skyzz.openPinSetup()"><span>Keamanan PIN &amp; Biometrik</span><span>›</span></div>
    <div class="row" onclick="Skyzz.openPage(\'privacy-policy\',\'{}\')"><span>Kebijakan Privasi</span><span>›</span></div>
    <div class="row" onclick="Skyzz.openPage(\'kebijakan-layanan\',\'{}\')"><span>Kebijakan Layanan</span><span>›</span></div>
    <div class="row" onclick="Skyzz.refreshConfig()"><span>Sinkron Ulang &amp; Hapus Cache</span><span>↻</span></div>',
    1,
    'page-profil-v1',
    0,
    '["member.read"]'
),
(
    'privacy-policy',
    'Kebijakan Privasi Skyzz Pedia',
    'legal',
    '<style>body{font-family:system-ui,sans-serif;padding:20px;line-height:1.65;color:#1E293B;max-width:780px;margin:auto}h1,h2{color:#0B4D8C}</style>
    <h1>Kebijakan Privasi {{nama_aplikasi}}</h1>
    <p><strong>{{nama_aplikasi}}</strong> berkomitmen melindungi privasi setiap pengguna aplikasi Android ({{package_aplikasi}}) maupun layanan web resmi kami.</p>
    <h2>1. Data yang Dikumpulkan</h2>
    <ul><li>Data akun: nama lengkap, alamat email, nomor telepon, kode referral, dan foto profil opsional.</li><li>Data transaksi: nomor tujuan pengisian pulsa/PPOB, nominal, metode pembayaran, dan riwayat mutasi saldo.</li><li>Data perangkat terbatas: UUID perangkat acak, versi aplikasi, serta token notifikasi FCM (tanpa IMEI atau pengenal perangkat keras permanen).</li></ul>
    <h2>2. Penggunaan & Keamanan Data</h2>
    <p>Seluruh lalu lintas data dienkripsi menggunakan HTTPS. Kata sandi dan PIN disimpan dalam bentuk hash terenkripsi dan tidak pernah dibagikan kepada pihak ketiga untuk iklan.</p>
    <h2>3. Penghapusan Akun</h2>
    <p>Anda dapat mengajukan penghapusan akun kapan saja melalui menu Profil di aplikasi atau halaman <a href="{{url_website}}/akun/account-deletion">Penghapusan Akun {{nama_aplikasi}}</a>. Catatan transaksi finansial tertentu dapat disimpan sesuai kewajiban hukum dan akuntansi yang berlaku.</p>
    <h2>4. Kontak Pengelola</h2>
    <p>Email: {{email_admin}} | WhatsApp: {{nomor_whatsapp_admin}}</p>',
    1,
    'page-privacy-v1',
    0,
    '[]'
),
(
    'kebijakan-layanan',
    'Kebijakan Layanan Skyzz Pedia',
    'legal',
    '<style>body{font-family:system-ui,sans-serif;padding:20px;line-height:1.65;color:#1E293B;max-width:780px;margin:auto}h1,h2{color:#0B4D8C}</style>
    <h1>Kebijakan Layanan {{nama_aplikasi}}</h1>
    <p>Dengan menggunakan aplikasi {{nama_aplikasi}}, Anda menyetujui ketentuan berikut:</p>
    <h2>1. Transaksi Produk Digital & PPOB</h2>
    <p>Pastikan nomor tujuan dan kode produk benar sebelum konfirmasi. Transaksi yang telah berstatus Sukses dari provider tidak dapat dibatalkan.</p>
    <h2>2. Saldo, Top Up & Refund</h2>
    <p>Top up manual wajib melampirkan bukti transfer asli. Apabila transaksi gagal oleh provider, saldo dikembalikan ke dompet member sesuai aturan rekonsiliasi server.</p>
    <h2>3. Penyalahgunaan</h2>
    <p>{{nama_aplikasi}} berhak membatasi atau menangguhkan akun yang terindikasi melakukan penipuan, bukti transfer palsu, atau penyalahgunaan sistem.</p>',
    1,
    'page-terms-v1',
    0,
    '[]'
);

SET FOREIGN_KEY_CHECKS = 1;
