CREATE TABLE IF NOT EXISTS `ap_purchase_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `service_id` BIGINT UNSIGNED NOT NULL,
  UNIQUE KEY (`service_id`),
  `user_id` BIGINT UNSIGNED NOT NULL,
  `code_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mac_hash` (`code_hash`),
  KEY `idx_mac_user` (`user_id`),
  KEY `idx_mac_exp` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ap_purchase_devices` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `service_id` BIGINT UNSIGNED NOT NULL,
  UNIQUE KEY (`service_id`),
  `user_id` BIGINT UNSIGNED NOT NULL,
  `device_name` VARCHAR(120) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL,
  `last_seen_at` DATETIME NULL,
  `expires_at` DATETIME NOT NULL,
  `revoked_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_md_token` (`token_hash`),
  KEY `idx_md_user` (`user_id`),
  KEY `idx_md_exp` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asamping_mobile_settings (
 id TINYINT PRIMARY KEY, api_key VARCHAR(2048) NOT NULL DEFAULT '',
 sub_host VARCHAR(255) NOT NULL DEFAULT '', notice VARCHAR(220) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO asamping_mobile_settings (id) VALUES(1);
