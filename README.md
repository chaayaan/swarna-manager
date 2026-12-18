# Swarna Manager — Multi-shop Jewellery Shop Management

PHP 8.5 + MySQLi (prepared statements via `mysqli::execute_query`, so PHP 8.2+ also works).
One codebase for **PC** (sidebar, data tables, side summary panels, printable invoices) and **mobile** (native-app style with a bottom tab bar).

## Setup
1. Copy this folder into your web root (e.g. `htdocs/jewellery_shop`).
2. Import `database.sql` (phpMyAdmin → Import, or `mysql -u root -p < database.sql`).
3. Set `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME` in `config.php`.
4. Make `uploads/` writable (stock photos).
5. Open `http://localhost/jewellery_shop/`, register, then create your shop.

Registration is **direct** (no email OTP for now). The `SMTP_*` settings and the `send_mail()` function stay in `config.php` for when you add OTP later.

## Files
| File | Purpose |
|---|---|
| `config.php` | DB connection, session, auth guard, CSRF (auto-checked on every POST), flash messages, karat list, mailer for later |
| `weight_helper.php` | **The one helper**: Vori/Ana/Roti/Point ↔ gram, price, totals, due, payment status, weight input boxes |
| `navbar.php` | App shell: PC sidebar + top bar, mobile bottom tab bar |
| `style.css`, `app.js` | UI, add/remove item rows, live calculation (the JS mirrors the PHP math) |
| `register.php`, `login.php`, `logout.php` | Direct registration and login |
| `profile.php`, `shop.php` | Profile/password, and the user's single shop |
| `customers.php` | Customers: list, add, edit, delete |
| `order_create.php`, `order_list.php`, `order_update.php` | Orders with **many ornaments**: create, list, then edit items, status, payments, print, delete |
| `expense_create.php`, `expense_list.php`, `expense_update.php` | Expenses: create, list by month, then edit or delete |
| `stock.php` | Ready-made stock: list + create + update (karat, photo) |
| `sale_create.php`, `sale_list.php`, `sale_update.php` | Sales with **many stock items**: create, list, then edit items (stock adjusted), payments, print, delete (stock returned) |
| `dashboard.php`, `more.php` | Home summary and the mobile menu |

## Mobile app API
`api/` is a JSON REST API (Bearer tokens) with the same rules as the web pages, for the Flutter app.
Run `migrations/2026_12_17_api_tokens.sql` once, then see **`api/README.md`** for every endpoint.

## Tables
`users`, `shops`, `customers`, `orders` + **`order_items`** + `order_payments`, `expenses`,
`sales_items_stock`, `ready_made_sales` + **`sale_items`** + `sales_payments`.

- **order_items**: id, user_id, shop_id, order_id, ornament_name, karat, weight (g), price_per_vori, gold_price, making_charge, line_total, created_at, updated_at
- **sale_items**: id, user_id, shop_id, sale_id, sales_item_id (stock), ornament_name, karat, quantity, weight (g), price_per_vori, gold_price, making_charge, line_total, created_at, updated_at
- `orders` and `ready_made_sales` are now headers: customer, subtotal (sum of gold price), making_charge (sum), discount, total_amount, paid_amount, status, date, note.

## Calculation
`1 Vori = 16 Ana`, `1 Ana = 6 Roti`, `1 Roti = 10 Point`, `1 Vori = 11.664 g` (so `1 Point = 0.01215 g`).
Weights are stored in grams as `DECIMAL(12,5)`, which keeps every point value exact.
- Item gold price = `gram ÷ 11.664 × price per vori`
- Item line total = gold price + making charge
- Order or sale total = Σ gold price + Σ making charge − discount
- `paid_amount` is always recalculated from the payment tables.

## Security
Prepared statements everywhere · `password_hash` · CSRF tokens · session regeneration on login ·
every query is scoped to the logged-in user's `shop_id` · stock rows are locked (`FOR UPDATE`) while selling so you can't oversell ·
image uploads are checked by MIME type, and script execution is blocked in `uploads/.htaccess`.
