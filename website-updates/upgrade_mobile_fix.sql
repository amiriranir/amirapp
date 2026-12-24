-- AsamPing Pro v0.3 — Idempotent database repair for mobile activation & multi-device support
-- Run once in phpMyAdmin after backing up your database.

-- 1) Ensure required feature flags exist and are enabled
CREATE TABLE IF NOT EXISTS ap_features (
  feature VARCHAR(64) PRIMARY KEY,
  enabled TINYINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO ap_features (feature, enabled) VALUES
  ('app_activation', 1),
  ('app_devices', 1),
  ('app_device_rename', 1),
  ('app_notice', 1),
  ('device_remove', 1),
  ('unlimited', 1)
ON DUPLICATE KEY UPDATE enabled = IF(feature IN ('app_activation', 'device_remove'), 1, enabled);

CREATE TABLE IF NOT EXISTS ap_unlimited_plans (
  id INT AUTO_INCREMENT PRIMARY KEY,
  seats INT NOT NULL,
  months INT NOT NULL,
  price BIGINT NOT NULL,
  enabled TINYINT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_ap_ul_plan (seats, months)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ap_unlimited (
  service_code VARCHAR(100) PRIMARY KEY,
  seats INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2) Remove the legacy UNIQUE constraint on ap_purchase_devices.service_id
--    that blocked re-activation after revoking/expiring a device or using multi-seat plans.
--    Note: run only if SHOW INDEX FROM ap_purchase_devices shows a UNIQUE index named service_id.
SET @has_unique := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ap_purchase_devices'
    AND INDEX_NAME = 'service_id'
    AND NON_UNIQUE = 0
);
SET @sql_drop := IF(@has_unique > 0,
  'ALTER TABLE ap_purchase_devices DROP INDEX service_id, ADD INDEX ap_service_id (service_id)',
  'SELECT "ap_purchase_devices index already fixed"'
);
PREPARE stmt FROM @sql_drop;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3) Add device_os column if missing
SET @has_os := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ap_purchase_devices'
    AND COLUMN_NAME = 'device_os'
);
SET @sql_os := IF(@has_os = 0,
  'ALTER TABLE ap_purchase_devices ADD COLUMN device_os VARCHAR(80) NOT NULL DEFAULT ""',
  'SELECT "device_os exists"'
);
PREPARE stmt FROM @sql_os;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 4) Add app_version column if missing
SET @has_ver := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ap_purchase_devices'
    AND COLUMN_NAME = 'app_version'
);
SET @sql_ver := IF(@has_ver = 0,
  'ALTER TABLE ap_purchase_devices ADD COLUMN app_version VARCHAR(40) NOT NULL DEFAULT ""',
  'SELECT "app_version exists"'
);
PREPARE stmt FROM @sql_ver;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 5) Purge expired unused activation codes so fresh codes generate cleanly
DELETE FROM ap_purchase_codes WHERE expires_at <= NOW() AND used_at IS NULL;
