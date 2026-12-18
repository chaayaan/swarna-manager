# Swarna Manager — REST API (for the mobile app)

A JSON API over the same database and the same business rules as the web app. Every web page has a matching
endpoint, so the Flutter app can do everything the website does.

- **Base URL:** `http://<host>/jewellery_shop/api/`
  - Android emulator → `http://10.0.2.2/jewellery_shop/api/`
  - Real phone on the same Wi-Fi → `http://<PC LAN IP>/jewellery_shop/api/`
- **Format:** JSON in, JSON out (UTF-8). File uploads use `multipart/form-data`.
- **Auth:** a Bearer token per device. The API uses no session cookie and no CSRF token.
- **Health check:** `GET /api/` lists the endpoints.

---

## 1. Setup

1. The API lives in `jewellery_shop/api/`. No extra install is needed (PHP 8.2+ with `mysqli` and `fileinfo`).
2. Run the migration once on your database (phpMyAdmin → select `jewellery_db` → Import):
   `migrations/2026_12_17_api_tokens.sql`. It adds `api_tokens` and `api_login_attempts`.
   Also run `migrations/2026_12_18_email_otp.sql` (adds `email_otps` for registration / forgot-password codes).
   A fresh install from `database.sql` already includes them.
3. DB credentials are in `api/core/bootstrap.php`. **Keep them in sync with `config.php`.** The same applies to the
   app lists (`KARATS`, `PAY_METHODS`, `ORDER_STATUSES` and the others).
4. Email: copy `mail_config.example.php` to `mail_config.php` and fill in the SMTP settings (it is git-ignored).
   For local testing set `MAIL_DEV_LOG = true`: codes are then written to the server's PHP error log
   (XAMPP: `apache/logs/error.log`) instead of being emailed.
5. On Android, plain HTTP needs `android:usesCleartextTraffic="true"` in `AndroidManifest.xml`. Use HTTPS in production.

`api/.htaccess` forwards the `Authorization` header (Apache drops it by default) and blocks directory listing.
`api/core/` is not reachable from the web.

---

## 2. Conventions

### Response envelope
Success:
```json
{ "success": true, "message": "Order #12 created.", "data": { ... } }
```
Error:
```json
{ "success": false, "message": "Item 1: enter price per vori.", "code": "VALIDATION",
  "errors": ["Item 1: enter price per vori.", "Enter a valid phone number."] }
```
`message` is always safe to show to the user. For validation errors it is the first entry of `errors`.

### HTTP status & error codes
| HTTP | `code` | Meaning |
|---|---|---|
| 400 | `BAD_JSON` | The body is not valid JSON |
| 401 | `UNAUTHENTICATED` | No token, wrong token or expired token. Send the user to Login |
| 401 | `INVALID_CREDENTIALS` | Wrong email or password |
| 404 | `NOT_FOUND` | The record doesn't exist or belongs to another shop |
| 405 | `METHOD_NOT_ALLOWED` | Wrong HTTP method (see the `Allow` header) |
| 409 | `SHOP_REQUIRED` | The user has no shop yet. Open shop setup |
| 409 | `EMAIL_TAKEN` | Registration with an existing email |
| 409 | `LOCKED` | The order or sale is fully paid and can't be edited |
| 409 | `STATUS_LOCKED` | The order is delivered, so its status can't change |
| 409 | `HAS_SALES` | A stock item with sales can't be deleted |
| 413 | `TOO_LARGE` | The upload is bigger than PHP's `post_max_size` |
| 422 | `VALIDATION` | See `errors[]` |
| 429 | `TOO_MANY_ATTEMPTS` | Too many wrong logins (see the `Retry-After` header) |
| 404 | `OTP_NOT_FOUND` | Resend for a sign-up that no longer exists (older than a day). Start registration again |
| 410 | `OTP_EXPIRED` | The code expired, was used, or was replaced by a newer one. Offer "Resend code" |
| 410 | `RESET_EXPIRED` | The reset token expired or was already used. Start forgot-password again |
| 422 | `OTP_WRONG` | Wrong code. `message` says how many attempts are left |
| 429 | `OTP_LOCKED` | 5 wrong codes: this code is dead. Ask for a new one |
| 429 | `OTP_COOLDOWN` | Asked for a new code too soon. Body has `retry_after` (seconds), also in the `Retry-After` header |
| 429 | `OTP_LIMIT` | Too many codes this hour (5 per email, 20 per IP). Body has `retry_after` |
| 503 | `MAIL_FAILED` | The email could not be sent. Try again after `retry_after` |
| 500 | `SERVER_ERROR` / `DB_ERROR` / `UPLOAD_FAILED` | Server problem (details go to the PHP error log, never to the client) |

### Data types
- Money is a JSON number with 2 decimals (for example `156000.0`). Parse it as `num`.
- Dates are `YYYY-MM-DD`. Datetimes are `YYYY-MM-DD HH:MM:SS`, Asia/Dhaka (+06:00).
- Optional strings can be `null`.
- **Weight object.** Every weight the API returns looks like this:
  ```json
  { "gram": 17.496, "vori": 1, "ana": 8, "roti": 0, "point": 0, "text": "1 Vori 8 Ana" }
  ```
- **Sending a weight.** Use one of these forms:
  - `"weight": {"vori": 1, "ana": 8, "roti": 0, "point": 0}`: JSON only.
  - `"vori": 1, "ana": 8, "roti": 0, "point": 0`: flat fields, which also work in multipart (`w_vori` etc. are accepted too).
  - `"weight_gram": 17.496`

### Passing ids, paging and partial updates
- The record id goes in the query string (`?id=5`). The body is also accepted.
- Lists that page take `?p=<page>&per=<size>` (default 20, max 100) and return
  `"pagination": {"page":1, "per_page":20, "total":57, "pages":3, "has_more":true}`.
- **Partial updates:** on `PUT`, a key you leave out keeps its current value. A key sent as `""` clears an optional field.
- `PUT` can't carry files in PHP. Uploads always use `POST` with multipart.

---

## 3. Business rules (same as the web app)

| Rule | Detail |
|---|---|
| Weight | 1 Vori = 16 Ana, 1 Ana = 6 Roti, 1 Roti = 10 Point, 1 Vori = 11.664 g. Stored in gram, `DECIMAL(12,5)` |
| Gold price | `gram ÷ 11.664 × price_per_vori` (2 decimals) |
| Line total | `gold_price + making_charge` |
| Order or sale total | `Σ gold_price + Σ making_charge − discount` (never below 0) |
| Paid | `paid_amount` is always recalculated from the payment tables |
| Payment limit | One payment can't exceed the current due. An advance can't exceed the total |
| Edit an order or sale | The new total can't go below what's already paid |
| Fully paid | Locked (`is_locked: true`). For orders, only the status can still change |
| Delivered order | Status is final. `delivery_date` is set to the day it was marked delivered |
| Sale lines | Name, karat and weight come from stock. Weight = stock weight per piece × quantity |
| Stock while selling | Stock rows are locked (`SELECT … FOR UPDATE`), so two phones can't sell the last piece |
| Editing a sale | Old quantities go back to stock first, then the new ones are taken |
| Stock delete | Refused when the item has sales. Lower the quantity instead |
| Documents | Delete = move to trash. Purged for good after 7 days. Restorable until then |
| Customer delete | Their orders and sales are kept (the `customer_id` link is cleared) |

---

## 4. Endpoints

`*` = required. Every endpoint except the `auth/` sign-up, password-reset and login ones, `meta.php` and `/api/` needs
`Authorization: Bearer <token>`. Every endpoint except the auth, meta, profile, shop and document ones also needs
the user to have a shop (otherwise `409 SHOP_REQUIRED`).

### 4.1 Auth
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| POST | `auth/register.php` | `name*, email*, phone, password*` (≥ 6), `confirm*` | **Step 1** — no account yet. Emails a code. `{email, purpose:"register", otp_length, expires_in, resend_in}`. 409 `EMAIL_TAKEN` |
| POST | `auth/register_verify.php` | `email*, otp*, device_name` | **Step 2** — creates the account. `{token, token_type, expires_at, user, shop:null, has_shop:false}`. Status 201 |
| POST | `auth/resend_otp.php` | `email*, purpose*` (`register` or `reset`) | Same as step 1: `{email, purpose, otp_length, expires_in, resend_in}` |
| POST | `auth/forgot_password.php` | `email*` | `{email, purpose:"reset", otp_length, expires_in, resend_in}`. Same answer whether or not the email has an account |
| POST | `auth/verify_reset_otp.php` | `email*, otp*` | `{reset_token, expires_in}` (64 hex, valid 15 min, single use) |
| POST | `auth/reset_password.php` | `email*, reset_token*, password*` (≥ 6), `confirm*` | `null`. Every device is logged out. Go to Login |
| POST | `auth/login.php` | `email*, password*, device_name` | `{token, token_type, expires_at, user, shop, has_shop}` |
| POST | `auth/logout.php` | `all` (bool, true = every device) | `null` |
| GET | `auth/me.php` | none | `{user, shop, has_shop}`. Call this on app start to check the saved token |

- A token is 64 hex characters. It is valid for 90 days. Only its SHA-256 hash is stored in the database.
- Login is throttled after 5 wrong passwords per email, or 30 per IP, within 15 minutes.

#### Email OTP (registration + forgot password)
```
Register:  register.php ──► (email) ──► register_verify.php {email, otp} ──► token
Forgot:    forgot_password.php ──► (email) ──► verify_reset_otp.php {email, otp} ──► reset_token
           ──► reset_password.php {email, reset_token, password, confirm} ──► Login screen
Either:    resend_otp.php {email, purpose}  (button on the code screen)
```
- The 6-digit code is made **on the server** (`random_int`), emailed, and stored only as a `password_hash`.
  No response ever contains it, so it can't be seen in logs, the network tab or the app.
- The account is created only after the code is verified. Until then the form data waits in `email_otps`.
- A code is valid **10 minutes** and allows **5 wrong tries**. A new code makes the older ones useless.
- **Rate limits:** 60 s between codes for the same email (`OTP_COOLDOWN`), 5 codes per email per hour and
  20 per IP per hour (`OTP_LIMIT`). Both answer **429** with `retry_after` seconds in the body and the `Retry-After` header.
- Show a countdown on the "Resend" button from `resend_in` (or `retry_after`). The rules are in `meta.otp`.
- If step 1 answers `OTP_COOLDOWN`, a code was already sent a moment ago: still open the code screen.

`user`:
```json
{ "id": 1, "name": "…", "email": "…", "phone": "017…", "address": null, "role": "user",
  "profile_image_url": "http://…/uploads/profile/u1_….jpg", "created_at": "…" }
```

### 4.2 Meta (no login needed)
`GET meta.php` returns `{app_name, currency, karats[], pay_methods[], order_statuses[], sale_statuses[],
filters{orders[], sales[], stock[], documents[]}, expense_quick[], weight{gram_per_vori, ana_per_vori, roti_per_ana,
point_per_roti, point_per_vori, gram_per_point, max{vori:999, ana:15, roti:5, point:9}, formula},
uploads{image_types[], profile_photo_max, shop_logo_max, stock_image_max, document_types[], document_max,
document_trash_days}, token_ttl_days}`

Use it to build dropdowns and filter chips, so the app never hard-codes these lists.

### 4.3 Profile
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `profile.php` | none | `{user, shop, has_shop, documents}` (`documents` = count of active documents) |
| PUT / POST | `profile.php` | `name, phone, address` | same as GET |
| POST | `profile_photo.php` | multipart file `photo` (JPG/PNG/WEBP, ≤ 3 MB) | `{user}` |
| DELETE | `profile_photo.php` | none | `{user}` |
| POST | `profile_password.php` | `current*, new*` (≥ 6), `confirm*` | `null`. All other devices are logged out |

### 4.4 Shop
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `shop.php` | none | `{shop \| null, has_shop}` |
| POST | `shop.php` | JSON or multipart: `shop_name*, shop_tagline, shop_address, contact_email, contact_phone, contact_whatsapp, shop_website, invoice_terms` (one term per line), `remove_logo` (bool), file `shop_logo` (≤ 2 MB) | `{shop, has_shop:true}`. Creates the shop (201) if there is none, otherwise updates it |

`shop`:
```json
{ "id": 1, "shop_name": "…", "shop_logo_url": "…|null", "shop_tagline": "…", "shop_address": "…",
  "contact_email": "…", "contact_phone": "…", "contact_whatsapp": "…", "shop_website": "…",
  "invoice_terms": "No return\nKeep the memo", "invoice_terms_list": ["No return", "Keep the memo"],
  "created_at": "…", "updated_at": "…" }
```

### 4.5 Dashboard
`GET dashboard.php` returns:
```json
{ "greeting": "Good evening", "user": {…}, "shop": {…},
  "stats": { "today_sales": 0, "month_sales": 0, "month_orders": 0, "month_expense": 0, "month_collection": 0,
             "order_due": 0, "sale_due": 0, "total_due": 0, "active_orders": 0, "stock_pieces": 0 },
  "recent_orders": [{ "id", "customer_name", "total_amount", "paid_amount", "due", "status", "created_at", "item_names" }],
  "recent_sales":  [{ "id", "customer_name", "total_amount", "paid_amount", "due", "status", "sale_date", "item_names", "pcs" }] }
```
`month_collection` = all order payments + sale payments dated in the current month.

### 4.6 Customers
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `customers.php?q=&p=&per=` | none | `{items[customer], pagination}`. `q` searches name, phone and NID. Default `per` is 50 |
| GET | `customers.php?id=5` | none | `{customer, orders[], sales[]}` (latest 100 of each, with `due`) |
| POST | `customers.php` | `customer_name*, phone, address, nid, email` | `{customer}`. Status 201 |
| PUT | `customers.php?id=5` | same (partial) | `{customer}` |
| DELETE | `customers.php?id=5` | none | `null` |

`customer` = `{id, customer_name, phone, address, nid, email, order_count, sale_count, due, created_at, updated_at}`.
`due` is the open balance across non-cancelled orders and all sales.

### 4.7 Orders (custom-made, many ornaments)
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `orders.php?f=&q=&p=&per=` | none | `{filter, q, summary{count,total,due}, items[order], pagination}` |
| GET | `orders.php?id=5` | none | `{order, shop}`. The order includes `items[]` and `payments[]`. `shop` is for the printed memo |
| POST | `orders.php` | see below | `{order, shop}`. Status 201 |
| PUT | `orders.php?id=5` | `customer_name, phone, address, discount, delivery_date, note, items` (partial; `items` replaces every line, leave it out to keep them) | `{order, shop}`. 409 `LOCKED` if fully paid |
| POST | `order_status.php` | `id*, status*` | `{order, shop}`. 409 `STATUS_LOCKED` once delivered |
| GET | `order_payments.php?order_id=5` | none | `{payments[], total}` |
| POST | `order_payments.php` | `order_id*, amount*, pay_method, pay_date` | `{order, shop}`. Status 201 |

- Filters `f`: `all`, `due`, `pending`, `processing`, `ready`, `delivered`, `cancelled`.
- `q` matches the customer name, the phone, `#id` or an ornament name.

Create body:
```json
{
  "customer_id": 3,
  "save_customer": false,
  "customer_name": "Rahim",
  "phone": "01911111111",
  "address": "Dhaka",
  "discount": 1000,
  "paid_amount": 10000,
  "pay_method": "bKash",
  "status": "pending",
  "delivery_date": "2027-01-10",
  "note": "Urgent",
  "items": [
    { "ornament_name": "Necklace", "karat": "22K", "weight": {"vori": 1, "ana": 0, "roti": 0, "point": 0},
      "price_per_vori": 100000, "making_charge": 5000 },
    { "ornament_name": "Ring", "karat": "21K", "weight_gram": 5.832, "price_per_vori": 100000, "making_charge": 2000 }
  ]
}
```
- Send `customer_id` to link an existing customer. Otherwise `save_customer: true` creates a customer from the
  name, phone and address.
- `paid_amount` is the advance. It is recorded as a payment dated today.
- An order created with `status: "delivered"` gets today's date as its `delivery_date`.

`order`:
```json
{ "id": 12, "customer_id": 3, "customer_name": "Rahim", "phone": "…", "address": "…",
  "subtotal": 150000.0, "making_charge": 7000.0, "discount": 1000.0, "total_amount": 156000.0,
  "paid_amount": 10000.0, "due": 146000.0, "paid_percent": 6, "payment_status": "partial",
  "status": "pending", "delivery_date": "2027-01-10", "note": "Urgent",
  "is_locked": false, "status_locked": false, "created_at": "…", "updated_at": "…",
  "item_count": 2, "total_weight": {Weight}, "item_names": "Necklace, Ring",
  "items": [{ "id", "ornament_name", "karat", "weight": {Weight}, "price_per_vori", "gold_price", "making_charge", "line_total" }],
  "payments": [{ "id", "amount", "pay_date", "pay_method", "created_at" }] }
```
`items` and `payments` appear only in the detail response and in responses to create, update, status and payment calls.

### 4.8 Sales (ready-made, from stock)
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `sales.php?f=&q=&from=&to=&p=&per=` | none | `{filter, q, from, to, summary{count,total,paid,due}, items[sale], pagination}` |
| GET | `sales.php?id=5` | none | `{sale, shop}` |
| POST | `sales.php` | see below | `{sale, shop}`. Status 201 |
| PUT | `sales.php?id=5` | `customer_name, phone, discount, sale_date, note, items` (partial; `items` replaces every line and adjusts stock) | `{sale, shop}`. 409 `LOCKED` if fully paid |
| GET | `sale_payments.php?sale_id=5` | none | `{payments[], total}` |
| POST | `sale_payments.php` | `sale_id*, amount*, pay_method, pay_date` | `{sale, shop}`. Status 201 |

- Filters `f`: `all`, `today`, `due` (= not fully paid), `partial`, `paid`.
- `from` and `to` take `YYYY-MM-DD`.

Create body:
```json
{
  "customer_name": "Karim",
  "phone": "01611111111",
  "save_customer": true,
  "discount": 0,
  "paid_amount": 50000,
  "pay_method": "Cash",
  "sale_date": "2026-12-17",
  "note": "",
  "items": [
    { "sales_item_id": 7, "quantity": 2, "price_per_vori": 100000, "making_charge": 1000 },
    { "sales_item_id": 9, "quantity": 1, "price_per_vori": 100000 }
  ]
}
```
- The customer is optional for a sale.
- If quantity is more than what's in stock, you get `422` with a message like "Bangle: only 3 piece(s) available."

`sale` has the same money fields as `order`, plus:
- `status` (`due`, `partial` or `paid`), `sale_date`, `pcs`, `item_names` ("Bangle ×2, Earring ×1") and `is_locked`.
- `items[]` with `sales_item_id`, `quantity` and `image_url`.

### 4.9 Stock
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `stock.php?f=all\|in\|out&q=` | none | `{filter, totals{pieces, weight}, items[stock]}` |
| GET | `stock.php?available=1` | none | `{items[stock]}`. Only items that can be sold, for the sale form |
| GET | `stock.php?available=1&for_sale=5` | none | Same, but pieces already in sale 5 count as available. Use this while editing that sale |
| GET | `stock.php?id=5` | none | `{item}` |
| POST | `stock.php` | `ornament_name*, karat`, weight*, `total_quantity*` (≥ 1), file `image` | `{item}`. Status 201 |
| POST | `stock.php?id=5` | `ornament_name, karat`, weight, `total_quantity, add_qty, remove_image`, file `image` (partial) | `{item}` |
| PUT | `stock.php?id=5` | same, without a file | `{item}` |
| DELETE | `stock.php?id=5` | none | `null`. 409 `HAS_SALES` |

- `add_qty` is added on top of `total_quantity`. The total can never go below `sale_qty`.
- The image must be JPG, PNG or WEBP, ≤ 3 MB.

`stock` = `{id, ornament_name, karat, weight {Weight, per piece}, image_url, total_quantity, sale_qty, available,
in_stock, created_at, updated_at}`

### 4.10 Expenses
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `expenses.php?m=2026-12&q=` | none | `{month, month_name, prev, next, total, count, days[{date, total, items[]}], items[expense]}`. The default month is the current one |
| GET | `expenses.php?id=5` | none | `{expense}` |
| POST | `expenses.php` | `expense_details*, amount*, expense_date` (default today) | `{expense}`. Status 201 |
| PUT | `expenses.php?id=5` | same (partial) | `{expense}` |
| DELETE | `expenses.php?id=5` | none | `null` |

`expense` = `{id, expense_details, amount, expense_date, created_at, updated_at}`.
`meta.expense_quick` holds the quick-pick labels.

### 4.11 Documents (licences etc. — private to the user)
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `documents.php?view=active\|trash` | none | `{view, trash_count, trash_days, items[document]}` |
| POST | `documents.php` | multipart: `document_name*, expiry_date`, file `file*` | `{document}`. Status 201 |
| DELETE | `documents.php?id=5` | none | `null`. Moves the document to the trash |
| POST | `document_restore.php` | `id*` | `null` |
| GET | `document_file.php?id=5[&download=1]` | none | The raw file. **Bearer token required** |

- Allowed file types: PDF, JPG, PNG, WEBP, DOC, DOCX. Max 10 MB.
- The file type is checked from the file's content, not its name.
- `document_file.php` sends PDFs and images `inline` and Word files as an attachment. `download=1` forces an attachment.
  The `uploads/documents/` folder itself is blocked from the web.

`document` = `{id, document_name, original_name, mime_type, file_type, is_image, file_size, file_size_text,
expiry_date, days_to_expiry (negative = expired), is_expired, deleted_at, purge_at, file_url, download_url, created_at}`

---

## 5. Examples (curl)

```bash
API=http://localhost/jewellery_shop/api

# register: step 1 sends a code to the email, step 2 checks it and returns the token
curl -s -X POST $API/auth/register.php -H "Content-Type: application/json" \
     -d '{"name":"Rahim","email":"me@shop.com","phone":"01700000000","password":"secret","confirm":"secret"}'
curl -s -X POST $API/auth/register_verify.php -H "Content-Type: application/json" \
     -d '{"email":"me@shop.com","otp":"123456","device_name":"Pixel 8"}'

# forgot password: code → reset_token → new password
curl -s -X POST $API/auth/forgot_password.php -H "Content-Type: application/json" -d '{"email":"me@shop.com"}'
curl -s -X POST $API/auth/verify_reset_otp.php -H "Content-Type: application/json" -d '{"email":"me@shop.com","otp":"123456"}'
curl -s -X POST $API/auth/reset_password.php -H "Content-Type: application/json" \
     -d '{"email":"me@shop.com","reset_token":"<data.reset_token>","password":"newpass","confirm":"newpass"}'

# log in and keep the token
curl -s -X POST $API/auth/login.php -H "Content-Type: application/json" \
     -d '{"email":"me@shop.com","password":"secret","device_name":"Pixel 8"}'
TOKEN=<data.token>

# dashboard
curl -s $API/dashboard.php -H "Authorization: Bearer $TOKEN"

# take a payment on order 12
curl -s -X POST $API/order_payments.php -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
     -d '{"order_id":12,"amount":5000,"pay_method":"bKash"}'

# add stock with a photo (multipart: flat weight fields)
curl -s -X POST $API/stock.php -H "Authorization: Bearer $TOKEN" \
     -F ornament_name=Bangle -F karat=22K -F vori=2 -F total_quantity=3 -F image=@bangle.jpg

# upload a document
curl -s -X POST $API/documents.php -H "Authorization: Bearer $TOKEN" \
     -F "document_name=Trade licence 2026" -F expiry_date=2027-06-30 -F file=@licence.pdf
```

Flutter (Dio):
```dart
final dio = Dio(BaseOptions(baseUrl: 'http://10.0.2.2/jewellery_shop/api/'));
dio.interceptors.add(InterceptorsWrapper(onRequest: (o, h) async {
  final t = await storage.read(key: 'token');
  if (t != null) o.headers['Authorization'] = 'Bearer $t';
  h.next(o);
}));

// multipart upload
await dio.post('stock.php', data: FormData.fromMap({
  'ornament_name': 'Bangle', 'karat': '22K', 'vori': 2, 'total_quantity': 3,
  'image': await MultipartFile.fromFile(path),
}));
```

---

## 6. Security
- Prepared statements everywhere. Every query is scoped to the token owner's `shop_id` or `user_id`, so another
  user's id returns `404`.
- Passwords use `password_hash`. Tokens are 256-bit random values, and only their SHA-256 hash is stored. Tokens
  expire after 90 days, can be revoked per device or on all devices, and are revoked on other devices after a
  password change.
- Login is throttled per email and per IP.
- Email codes: server-generated, stored hashed, 10 min, 5 tries, rate limited per email and per IP. Forgot-password
  answers the same for unknown emails. A password reset logs out every device.
- Uploads are checked by content (finfo + `getimagesize`) and saved with random names. `uploads/.htaccess`
  blocks script execution, and `uploads/documents/` is never served directly.
- PHP errors are never printed into responses (`display_errors` off). They go to the error log.
- CORS allows `*`. That's safe because auth is a header, not a cookie.
- **Production:** serve the API over HTTPS only, and change the DB credentials in both `config.php` and `api/core/bootstrap.php`.

---

## 7. Files
```
api/
  .htaccess              Authorization header pass-through, no listing, hides this README
  index.php              GET /api/ — health check + endpoint list
  core/                  (blocked from the web)
    bootstrap.php        config, DB, JSON responses, input, validation, auth, uploads, formatters
    orders.php           order item parsing/pricing + output shape
    sales.php            sale line parsing/pricing (from stock) + output shape
  core/otp.php         email-OTP glue (rules in ../otp_helper.php, shared with the web pages)
  auth/register.php  auth/register_verify.php  auth/resend_otp.php
  auth/forgot_password.php  auth/verify_reset_otp.php  auth/reset_password.php
  auth/login.php  auth/logout.php  auth/me.php
  meta.php  dashboard.php
  profile.php  profile_photo.php  profile_password.php  shop.php
  customers.php
  orders.php  order_status.php  order_payments.php
  sales.php   sale_payments.php
  stock.php   expenses.php
  documents.php  document_restore.php  document_file.php
```
The weight and price maths is not duplicated: the API includes the web app's `weight_helper.php`.

| Web page | API endpoint |
|---|---|
| `register.php`, `verify_otp.php`, `resend_otp.php`, `forgot_password.php`, `verify_reset_otp.php`, `reset_password.php`, `login.php`, `logout.php` | `auth/*.php` |
| `profile.php` | `profile.php`, `profile_photo.php`, `profile_password.php` |
| `shop.php` | `shop.php` |
| `dashboard.php` | `dashboard.php` |
| `customers.php` | `customers.php` |
| `order_create.php`, `order_list.php`, `order_update.php` | `orders.php`, `order_status.php`, `order_payments.php` |
| `sale_create.php`, `sale_list.php`, `sale_update.php` | `sales.php`, `sale_payments.php` |
| `stock.php` | `stock.php` |
| `expense_create.php`, `expense_list.php`, `expense_update.php` | `expenses.php` |
| `documents.php`, `document_file.php` | `documents.php`, `document_restore.php`, `document_file.php` |
| `invoice_print.php` | detail responses include `shop`, and the app builds the memo PDF |
