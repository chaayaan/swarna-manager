# Swarna Manager — Multi-shop Jewellery Shop Management

PHP 8.5 + MySQLi (prepared statements via `mysqli::execute_query`, so PHP 8.2+ also works).
One codebase for **PC** (sidebar, data tables, side summary panels, printable invoices) and **mobile** (native-app style with a bottom tab bar).

## Setup
1. Copy this folder into your web root (e.g. `htdocs/jewellery_shop`).
2. Import `database.sql` (phpMyAdmin → Import, or `mysql -u root -p < database.sql`).
3. Set `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME` in `config.php`.
4. Make `uploads/` writable (stock photos).
5. Copy `mail_config.example.php` to `mail_config.php` and fill in your SMTP mailbox (git-ignored, never committed).
   Local testing without SMTP: set `MAIL_DEV_LOG = true` — codes go to `C:\xampp\apache\logs\error.log`, never to the browser.
6. Existing database: run `migrations/2026_12_18_email_otp.sql` (adds `email_otps`) and `migrations/2026_12_19_login_logs.sql` (adds `login_logs`).
7. Open `http://localhost/jewellery_shop/`, register (a 6-digit code is emailed), then create your shop.

## Email OTP
Registration and forgot-password use a 6-digit email code. It is generated on the server, stored only as a hash
in `email_otps`, valid 10 minutes, 5 wrong tries max. Rate limits: 60 s between codes, 5 codes per email per hour,
20 per IP per hour. The account is created only after the code is verified.
Rules: `otp_helper.php` (shared by the web pages and the API). Email: `mailer.php` (raw SMTP, same layout as facultyreview).

## Files
| File | Purpose |
|---|---|
| `config.php` | DB connection, session, auth guard, CSRF (auto-checked on every POST), flash messages, karat list |
| `weight_helper.php` | **The one helper**: Vori/Ana/Roti/Point ↔ gram, price, totals, due, payment status, weight input boxes |
| `navbar.php` | App shell: PC sidebar + top bar, mobile bottom tab bar |
| `style.css`, `app.js` | UI, add/remove item rows, live calculation (the JS mirrors the PHP math) |
| `register.php` → `verify_otp.php` | Registration with email code (`resend_otp.php` sends a new one) |
| `forgot_password.php` → `verify_reset_otp.php` → `reset_password.php` | Forgot password with email code |
| `login.php`, `logout.php` | Login (with "Forgot password?" link) and logout |
| `login_log.php` | `log_login()`: records every login attempt and logout (web, API, admin) in `login_logs` |
| `otp_helper.php`, `mailer.php`, `otp_form.php` | OTP rules + rate limits, SMTP mailer, shared code-entry screen |
| `profile.php`, `shop.php` | Profile/password, and the user's single shop |
| `customers.php` | Customers: list, add, edit, delete |
| `order_create.php`, `order_list.php`, `order_update.php` | Orders with **many ornaments**: create, list, then edit items, status, payments, print, delete |
| `expense_create.php`, `expense_list.php`, `expense_update.php` | Expenses: create, list by month, then edit or delete |
| `stock.php` | Ready-made stock: list + create + update (karat, photo) |
| `sale_create.php`, `sale_list.php`, `sale_update.php` | Sales with **many stock items**: create, list, then edit items (stock adjusted), payments, print, delete (stock returned) |
| `dashboard.php`, `more.php` | Home summary and the mobile menu |

## Admin panel
`administrator/` is a separate panel for users with `role = 'admin'` (open `http://localhost/jewellery_shop/administrator/`).
Create the first admin from the command line: `php administrator/make_admin.php you@example.com` (`--remove` takes it away).
Admin logins are written to `login_logs` with channel `admin`; 5 failed tries from one IP in 15 minutes blocks that IP for the rest of the window.

## Mobile app API
`api/` is a JSON REST API (Bearer tokens) with the same rules as the web pages, for the Flutter app.
Run `migrations/2026_12_17_api_tokens.sql` once, then see **`api/README.md`** for every endpoint.

## Tables
`users`, `shops`, `customers`, `orders` + **`order_items`** + `order_payments`, `expenses`,
`sales_items_stock`, `ready_made_sales` + **`sale_items`** + `sales_payments`, `email_otps`, `login_logs`.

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
