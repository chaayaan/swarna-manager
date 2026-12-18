-- Profile image + user documents (soft delete, purged after 7 days)
USE jewellery_db;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) NULL AFTER address;

CREATE TABLE IF NOT EXISTS user_documents (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        INT UNSIGNED NOT NULL,
  document_name  VARCHAR(150) NOT NULL,           -- e.g. "Trade licence 2026"
  document_path  VARCHAR(255) NOT NULL,           -- uploads/documents/<random>.<ext>
  original_name  VARCHAR(255) NULL,               -- file name as uploaded
  mime_type      VARCHAR(100) NULL,
  file_size      INT UNSIGNED NOT NULL DEFAULT 0, -- bytes
  expiry_date    DATE NULL,                       -- optional, for licences etc.
  deleted_at     DATETIME NULL,                   -- soft delete; purged 7 days later
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_doc_user (user_id, deleted_at),
  INDEX idx_doc_deleted (deleted_at),
  CONSTRAINT fk_doc_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
