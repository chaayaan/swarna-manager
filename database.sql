-- =========================================================
--  Jewellery Shop Management — database schema (MySQL 8 / MariaDB 10.6+)
--  All weights are stored in GRAM. The UI takes Vori/Ana/Roti/Point.
-- =========================================================
CREATE DATABASE IF NOT EXISTS jewellery_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE jewellery_db;

-- ---------- users ----------
CREATE TABLE IF NOT EXISTS users (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(100) NOT NULL,
  email          VARCHAR(150) NOT NULL UNIQUE,
  phone          VARCHAR(20)  NULL,
  address        VARCHAR(255) NULL,
  profile_image  VARCHAR(255) NULL,
  password       VARCHAR(255) NOT NULL,
  role           ENUM('user','admin') NOT NULL DEFAULT 'user',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------- shops (one shop per user) ----------
CREATE TABLE IF NOT EXISTS shops (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          INT UNSIGNED NOT NULL UNIQUE,
  shop_name        VARCHAR(150) NOT NULL,
  shop_logo        VARCHAR(255) NULL,
  shop_tagline     VARCHAR(150) NULL,
  shop_address     VARCHAR(255) NULL,
  contact_email    VARCHAR(150) NULL,
  contact_phone    VARCHAR(20)  NULL,
  contact_whatsapp VARCHAR(20)  NULL,
  shop_website     VARCHAR(150) NULL,
  invoice_terms    TEXT NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by       INT UNSIGNED NULL,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  updated_by       INT UNSIGNED NULL,
  CONSTRAINT fk_shop_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_cby  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_shop_uby  FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- customers ----------
CREATE TABLE IF NOT EXISTS customers (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  shop_id       INT UNSIGNED NOT NULL,
  customer_name VARCHAR(150) NOT NULL,
  phone         VARCHAR(20)  NULL,
  address       VARCHAR(255) NULL,
  nid           VARCHAR(30)  NULL,
  email         VARCHAR(150) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_cust_shop_phone (shop_id, phone),
  CONSTRAINT fk_cust_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_cust_shop FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- orders (custom-made, header) ----------
CREATE TABLE IF NOT EXISTS orders (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        INT UNSIGNED NOT NULL,
  shop_id        INT UNSIGNED NOT NULL,
  customer_id    INT UNSIGNED NULL,
  customer_name  VARCHAR(150) NOT NULL,
  address        VARCHAR(255) NULL,
  phone          VARCHAR(20)  NULL,
  subtotal       DECIMAL(12,2) NOT NULL DEFAULT 0,   -- sum of gold price of items
  making_charge  DECIMAL(12,2) NOT NULL DEFAULT 0,   -- sum of making charge of items
  discount       DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_amount   DECIMAL(12,2) NOT NULL DEFAULT 0,
  paid_amount    DECIMAL(12,2) NOT NULL DEFAULT 0,
  status         ENUM('pending','processing','ready','delivered','cancelled') NOT NULL DEFAULT 'pending',
  delivery_date  DATE NULL,
  note           VARCHAR(255) NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_order_shop (shop_id, status),
  CONSTRAINT fk_order_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_order_shop FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE,
  CONSTRAINT fk_order_cust FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- order_items (many ornaments per order) ----------
CREATE TABLE IF NOT EXISTS order_items (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        INT UNSIGNED NOT NULL,
  shop_id        INT UNSIGNED NOT NULL,
  order_id       INT UNSIGNED NOT NULL,
  ornament_name  VARCHAR(150) NOT NULL,
  karat          VARCHAR(20)  NOT NULL DEFAULT '22K',
  weight         DECIMAL(12,5) NOT NULL DEFAULT 0,   -- gram
  price_per_vori DECIMAL(12,2) NOT NULL DEFAULT 0,
  gold_price     DECIMAL(12,2) NOT NULL DEFAULT 0,   -- weight x price per vori
  making_charge  DECIMAL(12,2) NOT NULL DEFAULT 0,
  line_total     DECIMAL(12,2) NOT NULL DEFAULT 0,   -- gold_price + making_charge
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_oi_order (order_id),
  CONSTRAINT fk_oi_user  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_oi_shop  FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE,
  CONSTRAINT fk_oi_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- order_payments ----------
CREATE TABLE IF NOT EXISTS order_payments (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id   INT UNSIGNED NOT NULL,
  amount     DECIMAL(12,2) NOT NULL,
  pay_date   DATE NOT NULL,
  pay_method VARCHAR(30) NOT NULL DEFAULT 'Cash',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_opay_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- expenses ----------
CREATE TABLE IF NOT EXISTS expenses (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  shop_id         INT UNSIGNED NOT NULL,
  expense_details VARCHAR(255) NOT NULL,
  amount          DECIMAL(12,2) NOT NULL,
  expense_date    DATE NOT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_exp_shop_date (shop_id, expense_date),
  CONSTRAINT fk_exp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_exp_shop FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- sales_items_stock (ready-made stock) ----------
CREATE TABLE IF NOT EXISTS sales_items_stock (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        INT UNSIGNED NOT NULL,
  shop_id        INT UNSIGNED NOT NULL,
  ornament_name  VARCHAR(150) NOT NULL,
  karat          VARCHAR(20)  NOT NULL DEFAULT '22K',
  weight         DECIMAL(12,5) NOT NULL DEFAULT 0,  -- gram, per piece
  img_path       VARCHAR(255) NULL,
  total_quantity INT UNSIGNED NOT NULL DEFAULT 0,
  sale_qty       INT UNSIGNED NOT NULL DEFAULT 0,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_stock_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_stock_shop FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- ready_made_sales (header) ----------
CREATE TABLE IF NOT EXISTS ready_made_sales (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        INT UNSIGNED NOT NULL,
  shop_id        INT UNSIGNED NOT NULL,
  customer_id    INT UNSIGNED NULL,
  customer_name  VARCHAR(150) NULL,
  phone          VARCHAR(20)  NULL,
  subtotal       DECIMAL(12,2) NOT NULL DEFAULT 0,
  making_charge  DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount       DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_amount   DECIMAL(12,2) NOT NULL DEFAULT 0,
  paid_amount    DECIMAL(12,2) NOT NULL DEFAULT 0,
  status         ENUM('due','partial','paid') NOT NULL DEFAULT 'due',
  sale_date      DATE NOT NULL,
  note           VARCHAR(255) NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_sale_shop_date (shop_id, sale_date),
  CONSTRAINT fk_sale_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_sale_shop FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE,
  CONSTRAINT fk_sale_cust FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- sale_items (many stock pieces per sale) ----------
CREATE TABLE IF NOT EXISTS sale_items (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        INT UNSIGNED NOT NULL,
  shop_id        INT UNSIGNED NOT NULL,
  sale_id        INT UNSIGNED NOT NULL,
  sales_item_id  INT UNSIGNED NOT NULL,             -- stock item
  ornament_name  VARCHAR(150) NOT NULL,
  karat          VARCHAR(20)  NOT NULL DEFAULT '22K',
  quantity       INT UNSIGNED NOT NULL DEFAULT 1,
  weight         DECIMAL(12,5) NOT NULL DEFAULT 0,  -- gram, total for this line
  price_per_vori DECIMAL(12,2) NOT NULL DEFAULT 0,
  gold_price     DECIMAL(12,2) NOT NULL DEFAULT 0,
  making_charge  DECIMAL(12,2) NOT NULL DEFAULT 0,
  line_total     DECIMAL(12,2) NOT NULL DEFAULT 0,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_si_sale (sale_id),
  CONSTRAINT fk_si_user  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_si_shop  FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE,
  CONSTRAINT fk_si_sale  FOREIGN KEY (sale_id) REFERENCES ready_made_sales(id) ON DELETE CASCADE,
  CONSTRAINT fk_si_stock FOREIGN KEY (sales_item_id) REFERENCES sales_items_stock(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------- sales_payments ----------
CREATE TABLE IF NOT EXISTS sales_payments (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  sales_id   INT UNSIGNED NOT NULL,
  amount     DECIMAL(12,2) NOT NULL,
  pay_date   DATE NOT NULL,
  method     VARCHAR(30) NOT NULL DEFAULT 'Cash',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_spay_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_spay_sale FOREIGN KEY (sales_id) REFERENCES ready_made_sales(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- user_documents (licences etc. — soft delete, purged after 7 days) ----------
CREATE TABLE IF NOT EXISTS user_documents (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        INT UNSIGNED NOT NULL,
  document_name  VARCHAR(150) NOT NULL,
  document_path  VARCHAR(255) NOT NULL,
  original_name  VARCHAR(255) NULL,
  mime_type      VARCHAR(100) NULL,
  file_size      INT UNSIGNED NOT NULL DEFAULT 0,
  expiry_date    DATE NULL,
  deleted_at     DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_doc_user (user_id, deleted_at),
  INDEX idx_doc_deleted (deleted_at),
  CONSTRAINT fk_doc_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- api_tokens + api_login_attempts (mobile app API) ----------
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

-- ---------- email_otps (registration + forgot-password codes, rate limited) ----------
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

-- ---------- login_logs (every login attempt + logout: web, API, admin panel) ----------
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
