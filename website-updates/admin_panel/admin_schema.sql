-- ASAM PING Professional VPN Management Admin Panel
-- Idempotent MySQL Schema Migration (Safe to run multiple times)
-- Preserves all existing tables and data. Run after backing up your database.

CREATE TABLE IF NOT EXISTS `ap_admins` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(64) NOT NULL,
  `display_name` VARCHAR(120) NOT NULL DEFAULT '',
  `email` VARCHAR(190) NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` VARCHAR(32) NOT NULL DEFAULT 'operator',
  `permissions_json` TEXT NULL,
  `totp_secret_enc` TEXT NULL,
  `totp_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `backup_codes_json` TEXT NULL,
  `disabled` TINYINT(1) NOT NULL DEFAULT 0,
  `last_login_at` DATETIME NULL,
  `last_login_ip` VARCHAR(45) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ap_admin_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_admin_sessions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_hash` CHAR(64) NOT NULL,
  `admin_actor` VARCHAR(80) NOT NULL,
  `admin_id` BIGINT UNSIGNED NULL,
  `role` VARCHAR(32) NOT NULL DEFAULT 'super_admin',
  `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
  `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_seen_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `revoked_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ap_adm_sess_hash` (`session_hash`),
  KEY `idx_ap_adm_sess_actor` (`admin_actor`),
  KEY `idx_ap_adm_sess_revoked` (`revoked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_admin_login_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(80) NOT NULL DEFAULT '',
  `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
  `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
  `status` VARCHAR(24) NOT NULL,
  `detail` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ap_adm_login_time` (`created_at`),
  KEY `idx_ap_adm_login_ip` (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_admin_rate_limits` (
  `bucket_key` VARCHAR(120) NOT NULL,
  `hits` INT UNSIGNED NOT NULL DEFAULT 1,
  `window_start` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`bucket_key`),
  KEY `idx_ap_rl_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_admin_settings` (
  `setting_key` VARCHAR(64) NOT NULL,
  `setting_value` MEDIUMTEXT NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_vpn_servers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `slug` VARCHAR(64) NOT NULL,
  `region` VARCHAR(80) NOT NULL DEFAULT '',
  `server_type` VARCHAR(32) NOT NULL DEFAULT 'pasarguard',
  `base_url` VARCHAR(255) NOT NULL,
  `api_key_enc` TEXT NULL,
  `group_id` INT NOT NULL DEFAULT 1,
  `capacity` INT NOT NULL DEFAULT 0,
  `priority` INT NOT NULL DEFAULT 10,
  `sales_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `protocols_json` TEXT NULL,
  `last_status` VARCHAR(24) NOT NULL DEFAULT 'unknown',
  `last_latency_ms` INT NULL,
  `last_checked_at` DATETIME NULL,
  `last_error` VARCHAR(500) NULL,
  `system_info_json` MEDIUMTEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ap_srv_slug` (`slug`),
  KEY `idx_ap_srv_active` (`is_active`, `priority`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_server_api_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `server_id` BIGINT UNSIGNED NULL,
  `method` VARCHAR(10) NOT NULL DEFAULT 'GET',
  `endpoint` VARCHAR(255) NOT NULL DEFAULT '',
  `http_code` INT NULL,
  `ok` TINYINT(1) NOT NULL DEFAULT 0,
  `latency_ms` INT NULL,
  `error_message` VARCHAR(500) NULL,
  `actor` VARCHAR(80) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ap_srv_log_srv` (`server_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_vpn_configs_meta` (
  `service_code` VARCHAR(100) NOT NULL,
  `server_id` BIGINT UNSIGNED NULL,
  `protocol` VARCHAR(32) NOT NULL DEFAULT '',
  `uuid` VARCHAR(120) NOT NULL DEFAULT '',
  `device_limit` INT NOT NULL DEFAULT 0,
  `is_free` TINYINT(1) NOT NULL DEFAULT 0,
  `auto_renew` TINYINT(1) NOT NULL DEFAULT 0,
  `used_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `data_limit_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `remote_status` VARCHAR(32) NOT NULL DEFAULT 'unknown',
  `last_sync_at` DATETIME NULL,
  `admin_notes` TEXT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`service_code`),
  KEY `idx_ap_cfg_uuid` (`uuid`),
  KEY `idx_ap_cfg_srv` (`server_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_config_history` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `service_code` VARCHAR(100) NOT NULL,
  `vpn_username` VARCHAR(120) NOT NULL DEFAULT '',
  `action` VARCHAR(48) NOT NULL,
  `detail` VARCHAR(500) NOT NULL DEFAULT '',
  `actor` VARCHAR(80) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ap_cfgh_code` (`service_code`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_traffic_snapshots` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `snapshot_date` DATE NOT NULL,
  `service_code` VARCHAR(100) NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `used_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `limit_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ap_traf_day_svc` (`snapshot_date`, `service_code`),
  KEY `idx_ap_traf_date` (`snapshot_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_user_notes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `note` TEXT NOT NULL,
  `actor` VARCHAR(80) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ap_unote_user` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_wallet_tx_idempotency` (
  `idempotency_key` VARCHAR(96) NOT NULL,
  `tx_code` VARCHAR(64) NOT NULL DEFAULT '',
  `user_id` BIGINT UNSIGNED NOT NULL,
  `amount` BIGINT NOT NULL,
  `tx_type` VARCHAR(32) NOT NULL,
  `actor` VARCHAR(80) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`idempotency_key`),
  KEY `idx_ap_wtx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_plans` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(150) NOT NULL,
  `plan_type` VARCHAR(32) NOT NULL DEFAULT 'monthly',
  `duration_days` INT NOT NULL DEFAULT 30,
  `traffic_gb` INT NOT NULL DEFAULT 0,
  `device_limit` INT NOT NULL DEFAULT 0,
  `price` BIGINT NOT NULL DEFAULT 0,
  `promo_price` BIGINT NULL,
  `is_unlimited` TINYINT(1) NOT NULL DEFAULT 0,
  `auto_renew` TINYINT(1) NOT NULL DEFAULT 0,
  `server_id` BIGINT UNSIGNED NULL,
  `description` VARCHAR(500) NOT NULL DEFAULT '',
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ap_plans_active` (`enabled`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_promo_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(48) NOT NULL,
  `discount_type` VARCHAR(16) NOT NULL DEFAULT 'percent',
  `discount_value` BIGINT NOT NULL DEFAULT 0,
  `min_amount` BIGINT NOT NULL DEFAULT 0,
  `max_uses` INT NOT NULL DEFAULT 0,
  `used_count` INT NOT NULL DEFAULT 0,
  `expires_at` DATETIME NULL,
  `note` VARCHAR(200) NOT NULL DEFAULT '',
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ap_promo_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_reseller_meta` (
  `user_id` BIGINT UNSIGNED NOT NULL,
  `commission_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `wholesale_price_per_gb` BIGINT NULL,
  `allowed_servers_json` TEXT NULL,
  `permissions_json` TEXT NULL,
  `suspended` TINYINT(1) NOT NULL DEFAULT 0,
  `notes` TEXT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_ticket_meta` (
  `ticket_id` BIGINT UNSIGNED NOT NULL,
  `priority` VARCHAR(16) NOT NULL DEFAULT 'normal',
  `assigned_admin` VARCHAR(80) NOT NULL DEFAULT '',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_ticket_notes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_id` BIGINT UNSIGNED NOT NULL,
  `note` TEXT NOT NULL,
  `actor` VARCHAR(80) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ap_tkn_tid` (`ticket_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ensure core audit table exists (from upgrade47.sql)
CREATE TABLE IF NOT EXISTS `ap_admin_audit47` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor` VARCHAR(64) NOT NULL,
  `action` VARCHAR(64) NOT NULL,
  `detail` VARCHAR(255) NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_wallet_audit44` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `amount` INT NOT NULL,
  `reason` VARCHAR(200) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
