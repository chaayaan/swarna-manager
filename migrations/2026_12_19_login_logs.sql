-- Login log: every login attempt (web, mobile API, admin panel) and every logout.
-- Run on your existing database (select it first in phpMyAdmin). Safe: only adds a table.

CREATE TABLE IF NOT EXISTS login_logs (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NULL,                                  -- NULL when the email matches no account
  email       VARCHAR(150) NOT NULL,                              -- what was typed
  status      ENUM('success','failed','blocked','logout') NOT NULL,
  reason      VARCHAR(50)  NULL,                                  -- wrong_password, unknown_email, too_many_attempts, not_admin, registered
  channel     ENUM('web','api','admin') NOT NULL DEFAULT 'web',
  ip          VARCHAR(45)  NOT NULL,
  user_agent  VARCHAR(255) NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ll_user (user_id, created_at),
  INDEX idx_ll_email (email, created_at),
  INDEX idx_ll_ip (ip, created_at),
  INDEX idx_ll_created (created_at),
  CONSTRAINT fk_ll_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
