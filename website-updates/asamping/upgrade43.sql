CREATE TABLE IF NOT EXISTS ap_features (feature VARCHAR(64) PRIMARY KEY, enabled TINYINT NOT NULL DEFAULT 0);
INSERT IGNORE INTO ap_features VALUES ('renew',1),('support',1),('representative',1);
CREATE TABLE IF NOT EXISTS ap_feature_users (feature VARCHAR(64) NOT NULL,user_id BIGINT NOT NULL,enabled TINYINT NOT NULL,PRIMARY KEY(feature,user_id));
