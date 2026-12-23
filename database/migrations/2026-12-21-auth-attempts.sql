CREATE TABLE IF NOT EXISTS auth_attempt_windows (
    bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    attempts INT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    INDEX idx_auth_expiry (expires_at)
) ENGINE=InnoDB;
