-- Email OTP for registration + forgot password (with rate limits).
-- Run on your existing database (select it first in phpMyAdmin). Safe: only adds a table.
-- The code itself is never stored — only its password_hash().

CREATE TABLE IF NOT EXISTS email_otps (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email            VARCHAR(150) NOT NULL,
  purpose          ENUM('register','reset') NOT NULL,
  otp_hash         VARCHAR(255) NOT NULL,              -- password_hash() of the 6-digit code
  payload          TEXT         NULL,                  -- register: JSON {name, phone, password (hashed)} until verified
  attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,-- wrong guesses (max 5)
  ip               VARCHAR(45)  NOT NULL,              -- who asked (per-IP rate limit)
  expires_at       DATETIME     NOT NULL,              -- code valid 10 minutes
  verified_at      DATETIME     NULL,
  used_at          DATETIME     NULL,                  -- used, replaced by a newer code, or locked
  reset_token_hash CHAR(64)     NULL,                  -- reset: sha256 of the one-time token given after the code is verified
  reset_expires_at DATETIME     NULL,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_otp_email (email, purpose, created_at),
  INDEX idx_otp_ip (ip, created_at),
  INDEX idx_otp_created (created_at)
) ENGINE=InnoDB;
