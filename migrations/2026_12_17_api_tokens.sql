-- Mobile app API: login tokens (one per device) + login throttling.
-- Run on your existing database (select it first in phpMyAdmin). Safe: only adds tables.

CREATE TABLE IF NOT EXISTS api_tokens (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  token_hash    CHAR(64)     NOT NULL UNIQUE,          -- sha256 of the token; the token itself is never stored
  device_name   VARCHAR(100) NULL,
  last_used_at  DATETIME     NULL,
  expires_at    DATETIME     NOT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_tok_user (user_id),
  CONSTRAINT fk_tok_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS api_login_attempts (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email         VARCHAR(150) NOT NULL,
  ip            VARCHAR(45)  NOT NULL,
  attempted_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_att_email (email, attempted_at),
  INDEX idx_att_ip (ip, attempted_at)
) ENGINE=InnoDB;
