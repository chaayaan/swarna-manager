-- Shop logo + extra details used on the printed memo (order / sale invoice)
-- Run on your existing database (select it first in phpMyAdmin). Safe: only adds columns.

ALTER TABLE shops
  ADD COLUMN shop_logo     VARCHAR(255) NULL AFTER shop_name,       -- uploads/shop/<file>
  ADD COLUMN shop_tagline  VARCHAR(150) NULL AFTER shop_logo,       -- small line above the name on the memo
  ADD COLUMN shop_website  VARCHAR(150) NULL AFTER contact_whatsapp,
  ADD COLUMN invoice_terms TEXT         NULL AFTER shop_website;    -- one term per line, printed on the memo
