-- Requires mobile.sql and upgrades 42–44 already applied.
INSERT IGNORE INTO ap_features(feature,enabled) VALUES ('app_devices',1),('app_device_rename',1),('app_notice',1),('app_activation',1);
