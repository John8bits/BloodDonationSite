-- Apply once after the existing uinfo table is installed.
-- auth_version revokes every previously issued login session after a reset.
SET @auth_version_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'uinfo' AND COLUMN_NAME = 'auth_version'
);
SET @auth_version_sql = IF(@auth_version_exists = 0,
  'ALTER TABLE uinfo ADD COLUMN auth_version INT UNSIGNED NOT NULL DEFAULT 0',
  'SELECT 1');
PREPARE auth_version_statement FROM @auth_version_sql;
EXECUTE auth_version_statement;
DEALLOCATE PREPARE auth_version_statement;

CREATE TABLE IF NOT EXISTS password_resets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT(10) UNSIGNED NOT NULL,
  otp_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  verified_at DATETIME NULL,
  used_at DATETIME NULL,
  invalidated_at DATETIME NULL,
  sent_at DATETIME NOT NULL,
  resend_available_at DATETIME NOT NULL,
  grant_hash CHAR(64) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_password_resets_user_active (user_id, used_at, invalidated_at, expires_at),
  CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES uinfo(id) ON DELETE CASCADE,
  CONSTRAINT chk_password_resets_attempts CHECK (attempts <= 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS password_reset_rate_limits (
  scope_type ENUM('ip', 'email') NOT NULL,
  scope_hash CHAR(64) NOT NULL,
  window_started_at DATETIME NOT NULL,
  request_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (scope_type, scope_hash),
  KEY idx_password_reset_rate_window (window_started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
