-- ============================================================================
-- Skyzz Pedia — Migrasi v5 (Desember 2026)
-- Fitur:
--   1. Dual Payment Gateway: MotaZR Direct Payment + MotaZR Pay (Tagihan & WebView)
--   2. MotaZR Pay Disbursement (Cek Merchant QRIS & Bayar QRIS dari Saldo)
--   3. Pemisahan Core Feature Templates vs Custom Pages + Perbaikan Tombol Auth
-- Kompatibel MySQL 5.7, MySQL 8.0 & MariaDB (100% Idempoten)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tambah kolom baru pada `payment_invoices` untuk mendukung MotaZR Pay (method, channel, fee, description)
SET @db_name := DATABASE();

SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'payment_invoices' AND COLUMN_NAME = 'gateway_fee');
SET @sql := IF(@c1 = 0, 'ALTER TABLE `payment_invoices` ADD COLUMN `gateway_fee` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `total`', 'SELECT 1');
PREPARE s1 FROM @sql; EXECUTE s1; DEALLOCATE PREPARE s1;

SET @c2 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'payment_invoices' AND COLUMN_NAME = 'payment_method');
SET @sql := IF(@c2 = 0, 'ALTER TABLE `payment_invoices` ADD COLUMN `payment_method` VARCHAR(40) DEFAULT NULL AFTER `gateway`', 'SELECT 1');
PREPARE s2 FROM @sql; EXECUTE s2; DEALLOCATE PREPARE s2;

SET @c3 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'payment_invoices' AND COLUMN_NAME = 'payment_channel');
SET @sql := IF(@c3 = 0, 'ALTER TABLE `payment_invoices` ADD COLUMN `payment_channel` VARCHAR(40) DEFAULT NULL AFTER `payment_method`', 'SELECT 1');
PREPARE s3 FROM @sql; EXECUTE s3; DEALLOCATE PREPARE s3;

SET @c4 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'payment_invoices' AND COLUMN_NAME = 'description');
SET @sql := IF(@c4 = 0, 'ALTER TABLE `payment_invoices` ADD COLUMN `description` VARCHAR(255) DEFAULT NULL AFTER `payment_url`', 'SELECT 1');
PREPARE s4 FROM @sql; EXECUTE s4; DEALLOCATE PREPARE s4;

-- 2. Perluas ENUM `wallet_ledgers`.`type` untuk mutasi Bayar QRIS Saldo & Refund QRIS
ALTER TABLE `wallet_ledgers`
  MODIFY COLUMN `type` ENUM(
    'topup','debit_trx','refund','transfer_in','transfer_out',
    'point_convert','referral_bonus','admin_credit','admin_debit',
    'daget_create','daget_claim','qris_disbursement','qris_refund'
  ) NOT NULL;

-- 3. Tabel baru `qris_disbursements` (Bayar QRIS dari Saldo via MotaZR Pay Disbursement)
CREATE TABLE IF NOT EXISTS `qris_disbursements` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `client_ref` VARCHAR(100) NOT NULL UNIQUE,
    `uuid` VARCHAR(100) DEFAULT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `qr_string` MEDIUMTEXT NOT NULL,
    `qr_string_hash` CHAR(64) NOT NULL,
    `merchant_name` VARCHAR(160) DEFAULT '',
    `merchant_nmid` VARCHAR(80) DEFAULT '',
    `merchant_city` VARCHAR(100) DEFAULT '',
    `qris_type` VARCHAR(24) DEFAULT 'static',
    `amount` BIGINT UNSIGNED NOT NULL,
    `fee` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `total_deducted` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `rrn` VARCHAR(100) DEFAULT NULL,
    `reference_number` VARCHAR(100) DEFAULT NULL,
    `status` ENUM('processing','success','failed') NOT NULL DEFAULT 'processing',
    `failure_reason` VARCHAR(255) DEFAULT NULL,
    `hold_released` TINYINT(1) NOT NULL DEFAULT 0,
    `wallet_ledger_id` BIGINT UNSIGNED DEFAULT NULL,
    `refund_ledger_id` BIGINT UNSIGNED DEFAULT NULL,
    `raw_inquiry` MEDIUMTEXT,
    `raw_response` MEDIUMTEXT,
    `paid_at` DATETIME DEFAULT NULL,
    `failed_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_qd_uuid` (`uuid`),
    INDEX `idx_qd_user_status` (`user_id`, `status`, `created_at`),
    INDEX `idx_qd_qr_hash` (`qr_string_hash`),
    CONSTRAINT `fk_qd_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tambah kolom `page_category` pada `custom_pages` agar Template Fitur Inti terpisah dari Custom Pages khusus
SET @c5 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'custom_pages' AND COLUMN_NAME = 'page_category');
SET @sql := IF(@c5 = 0, "ALTER TABLE `custom_pages` ADD COLUMN `page_category` ENUM('core_template','custom_feature') NOT NULL DEFAULT 'custom_feature' AFTER `page_type`", 'SELECT 1');
PREPARE s5 FROM @sql; EXECUTE s5; DEALLOCATE PREPARE s5;

UPDATE `custom_pages`
SET `page_category` = 'core_template'
WHERE `page_id` IN ('beranda','riwayat','mutasi','qris','rekap','profil','produk','checkout','topup','login','register','notifikasi','privacy-policy','kebijakan-layanan','motazr_pay_detail');

-- 5. Pengaturan default Dual Payment & MotaZR Pay pada `app_settings`
INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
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
('motazr_pay_custom_template_id', 'motazr_pay_detail', 'payment');

-- 6. Seed metode pembayaran `motazr_pay` terpisah dari `motazr` Direct Payment
INSERT IGNORE INTO `payment_methods`
(`code`, `name`, `method_type`, `topup_mode`, `account_number`, `account_name`, `qris_image_url`, `admin_fee`, `min_amount`, `max_amount`, `requires_login`, `requires_proof`, `allow_topup`, `allow_checkout`, `instructions`, `sort_order`, `enabled`)
VALUES
('motazr_pay', 'MotaZR Pay (QRIS, VA & E-Wallet)', 'gateway', 'auto', NULL, 'MotaZR Pay Gateway', NULL, 0, 10000, 5000000, 1, 0, 1, 0, 'Pembayaran otomatis via MotaZR Pay (QRIS, Virtual Account, atau E-Wallet) langsung di WebView aplikasi.', 2, 0);

-- 7. Perbarui template inti `profil` agar tombol Masuk/Daftar hanya muncul saat logout dan Keluar/Hapus Akun hanya saat login
UPDATE `custom_pages`
SET `unified_code` = '<style>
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
    `version` = `version` + 1,
    `cache_id` = CONCAT('profil-v5-', SUBSTRING(MD5(NOW()), 1, 6)),
    `page_category` = 'core_template'
WHERE `page_id` = 'profil';

-- 8. Tambah contoh Core Feature Template `motazr_pay_detail` (dapat dipilih admin atau dikustomisasi)
INSERT IGNORE INTO `custom_pages`
(`page_id`, `name`, `page_type`, `page_category`, `unified_code`, `version`, `cache_id`, `requires_login`, `api_permissions_json`, `enabled`)
VALUES
(
  'motazr_pay_detail',
  'Template Detail Pembayaran MotaZR',
  'unified_code',
  'core_template',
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
    function pollNow(){
      if(!u)return;
      var ep=(gw==="motazr"?"/payments/motazr/":"/payments/motazr-pay/")+encodeURIComponent(u)+"/status";
      Skyzz.api("GET",ep,"","onInv");
    }
    window.onInv=function(raw){
      var r=JSON.parse(raw);if(!r.success||!r.data)return;var d=r.data.invoice||r.data;
      payUrl=d.payment_url||payUrl;
      invTitle.textContent=fmt(d.total||d.amount);
      invRef.textContent=(d.client_ref||d.uuid||"-")+" • "+(d.payment_channel||d.payment_method||d.gateway||gw);
      invStatus.textContent=String(d.status||"pending").toUpperCase();
      invGw.textContent=String(d.gateway||gw).toUpperCase();
      invAmt.textContent=fmt(d.amount);
      invFee.textContent=fmt(d.gateway_fee||d.unique_code||0);
      invExp.textContent=d.expires_at||"-";
      btnPay.style.display=(d.status==="pending"&&payUrl)?"block":"none";
    };
    function openPay(){if(payUrl)Skyzz.openNative("motazr_pay_webview",payUrl);}
    pollNow();
  </script>',
  1, 'motazr-pay-detail-v1', 1, '["wallet.topup"]', 1
);

-- Update `beranda` agar memiliki tombol cepat Bayar QRIS Saldo tanpa menghapus fitur lama
UPDATE `custom_pages`
SET `page_category` = 'core_template',
    `unified_code` = REPLACE(`unified_code`, 'Skyzz.openPage(\'produk\',\'{}\')">⚡<br>PPOB</button>', 'Skyzz.openNative(\'qris_scanner\',\'\')">▣<br>QRIS</button>'),
    `version` = `version` + 1
WHERE `page_id` = 'beranda' AND `unified_code` NOT LIKE '%qris_scanner%';

SET FOREIGN_KEY_CHECKS = 1;
