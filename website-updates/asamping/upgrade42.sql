CREATE TABLE IF NOT EXISTS ap_features (feature VARCHAR(64) PRIMARY KEY, enabled TINYINT NOT NULL DEFAULT 0);
INSERT IGNORE INTO ap_features VALUES ('unlimited',0),('device_remove',0);
CREATE TABLE IF NOT EXISTS ap_unlimited_plans (id INT AUTO_INCREMENT PRIMARY KEY,seats INT NOT NULL,months INT NOT NULL,price BIGINT NOT NULL,enabled TINYINT NOT NULL DEFAULT 0,UNIQUE KEY(seats,months));
CREATE TABLE IF NOT EXISTS ap_unlimited (service_code VARCHAR(100) PRIMARY KEY,seats INT NOT NULL);
-- Run once, after mobile.sql. Existing single-device tokens are retained.
ALTER TABLE ap_purchase_devices DROP INDEX service_id, ADD INDEX ap_service_id(service_id), ADD COLUMN device_os VARCHAR(80) NOT NULL DEFAULT '', ADD COLUMN app_version VARCHAR(40) NOT NULL DEFAULT '';
