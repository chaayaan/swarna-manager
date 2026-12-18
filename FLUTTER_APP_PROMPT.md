# Prompt: build the "Swarna Manager" Flutter app (Dio + Provider)

Copy everything below the line into your AI assistant (Claude Code, Gemini in Android Studio, etc.)
inside a **fresh Flutter project** (`flutter create swarna_manager`).

---

You are building **Swarna Manager**, an Android app (Flutter, null-safe, Material 3) for a Bangladeshi jewellery
shop owner. A PHP backend with a JSON REST API already exists and is complete; your job is the mobile client only.
Do not invent endpoints or fields: use exactly the API contract at the end of this prompt.

## 1. Tech stack (use exactly these)
- **State management:** `provider` (ChangeNotifier + ChangeNotifierProvider / ProxyProvider). No Bloc, Riverpod or GetX.
- **HTTP:** `dio` with a single shared `Dio` instance and interceptors.
- `flutter_secure_storage`: store the auth token.
- `image_picker`: profile photo, shop logo and stock photos. `file_picker`: documents (PDF/DOC/DOCX/images).
- `cached_network_image`: images.
- `intl`: money and dates. `path_provider` + `open_filex`: open downloaded documents.
- `pdf` + `printing`: build and share or print the invoice (memo) for orders and sales.
- Optionally `shimmer` for loading states. Avoid other packages unless needed.

## 2. Project structure
```
lib/
  main.dart                      // MultiProvider + MaterialApp, theme, routes, AuthGate
  core/
    config.dart                  // baseUrl
    api_client.dart              // Dio setup + interceptors
    api_exception.dart           // ApiException(message, code, statusCode, errors)
    api_response.dart            // envelope parsing helper
    storage.dart                 // token in flutter_secure_storage
    formatters.dart              // money "৳ 1,23,456.00", dates, weight text
    weight.dart                  // Vori/Ana/Roti/Point <-> gram maths (mirror of the server)
  models/                        // plain Dart classes with fromJson / toJson (hand-written, no codegen)
    user.dart shop.dart weight.dart customer.dart order.dart order_item.dart payment.dart
    sale.dart sale_item.dart stock_item.dart expense.dart document.dart dashboard.dart meta.dart pagination.dart
  services/                      // one class per API area, calls ApiClient, returns models
    auth_service.dart shop_service.dart profile_service.dart customer_service.dart order_service.dart
    sale_service.dart stock_service.dart expense_service.dart document_service.dart dashboard_service.dart meta_service.dart
  providers/                     // ChangeNotifiers: state + loading/error flags, call services
    auth_provider.dart meta_provider.dart dashboard_provider.dart customer_provider.dart order_provider.dart
    sale_provider.dart stock_provider.dart expense_provider.dart document_provider.dart shop_provider.dart profile_provider.dart
  screens/
    auth/ (splash, login, register, otp_verify = shared code screen, forgot_password, reset_password)
    shop/ (shop_setup_screen = create + edit)
    home/ (home_shell with bottom nav, dashboard_screen)
    orders/ (order_list, order_form = create + edit, order_detail)
    sales/ (sale_list, sale_form = create + edit, sale_detail)
    stock/ (stock_list, stock_form)
    customers/ (customer_list, customer_form, customer_detail)
    expenses/ (expense_list (month view), expense_form)
    documents/ (document_list with Active/Trash tabs, upload sheet)
    profile/ (profile_screen, change_password, more_screen)
  widgets/
    weight_input.dart            // 4 boxes: Vori / Ana / Roti / Point + live "= 12.345 g"
    money_text.dart status_chip.dart payment_progress.dart empty_state.dart error_view.dart
    paged_list_view.dart         // infinite scroll using pagination.has_more
    confirm_dialog.dart
  invoice/
    invoice_pdf.dart             // builds the memo PDF from order/sale + shop
```

## 3. Networking rules (core/api_client.dart)
- `baseUrl` is in `core/config.dart`:
  - **Live server (release builds): `https://swarna-manager.brinto.top/api/`**. See section 0 of `FLUTTER_UPDATE_EMAIL_OTP.md`
    for the `AppConfig` class that picks the live URL in release mode and the local one in debug.
  - Android emulator: `http://10.0.2.2/jewellery_shop/api/`
  - Real phone on the same Wi-Fi: `http://<PC LAN IP>/jewellery_shop/api/` (for example `http://192.168.0.105/jewellery_shop/api/`)
  - Local XAMPP is plain HTTP, so for debug builds add `android:usesCleartextTraffic="true"` to `<application>`
    in `android/app/src/main/AndroidManifest.xml`, plus `<uses-permission android:name="android.permission.INTERNET"/>`.
- Dio options: connect/receive timeout 20 s, `Accept: application/json`. Send JSON bodies for normal requests and `FormData` for uploads.
- **Auth interceptor:** if a token is saved, add `Authorization: Bearer <token>` to every request.
- **Error interceptor / parsing:** every response is an envelope:
  - success: `{ "success": true, "message": "...", "data": ... }`
  - error:   `{ "success": false, "message": "...", "code": "VALIDATION", "errors": ["...", "..."] }`
  Turn every non-2xx response into `ApiException(message, code, statusCode, errors)`. On network or timeout
  errors, use the message "No internet connection / server not reachable".
- Global handling:
  - `401` with code `UNAUTHENTICATED`: clear the token, and AuthProvider sends the user to Login (use a navigatorKey or an AuthProvider listener).
  - `409` with code `SHOP_REQUIRED`: open the Shop Setup screen.
  - `422` with code `VALIDATION`: show `errors` as a list (SnackBar or under the form).
  - `409` with code `LOCKED` / `STATUS_LOCKED` / `HAS_SALES`, and `429` `TOO_MANY_ATTEMPTS`: show `message`.
- Show the server's `message` in a SnackBar after successful create, update and delete calls.
- Numbers can arrive as int or double: always parse with `(json['x'] as num?)?.toDouble() ?? 0`.
  Dates are `YYYY-MM-DD`. Datetimes are `YYYY-MM-DD HH:MM:SS` (Asia/Dhaka). Nullable strings can be `null`.

## 4. App flow
1. **Splash/AuthGate:** read the token. If there is none, go to Login. If there is one, call `GET auth/me.php`. On 401, go to Login.
   If `has_shop == false`, go to Shop Setup. Otherwise go to Home. Load `GET meta.php` once and keep it in MetaProvider
   (karats, pay methods, statuses, filters, expense quick-picks, upload limits).
2. **Login / Register:** after success, save `data.token`, put `user` and `shop` in AuthProvider and route by `has_shop`.
   Registration is two steps: `auth/register.php` emails a 6-digit code (no token yet) → OTP screen →
   `auth/register_verify.php` returns the token. Forgot password (link on Login): `auth/forgot_password.php` → OTP screen →
   `auth/verify_reset_otp.php` gives `reset_token` → new-password screen → `auth/reset_password.php` → back to Login.
   One reusable OTP screen (purpose `register` or `reset`): 6 boxes (`meta.otp.length`), auto-submit when full,
   "Resend code" disabled with a countdown from `resend_in` / `retry_after`, calls `auth/resend_otp.php`.
   The app never creates or sees the code — it only sends what the user types. On `OTP_COOLDOWN` from step 1, still open the OTP screen.
   Send `device_name` (for example "Android - <model>").
3. **Home shell:** bottom navigation with 5 tabs: **Home (dashboard) · Orders · Sale (new sale) · Stock · More**.
   More contains: Sales history, Customers, Expenses, My Shop, Profile, Documents, Logout.
4. Pull-to-refresh on every list, infinite scroll where the API paginates, search boxes debounced by 400 ms, and
   filter chips from `meta.filters`.
5. After any create, update or payment, refresh the affected providers (for example a sale changes Stock and Dashboard).

## 5. Business rules the UI must respect
- **Traditional weight:** 1 Vori = 16 Ana, 1 Ana = 6 Roti, 1 Roti = 10 Point, 1 Vori = 11.664 g (1 Point = 0.01215 g).
  Input boxes are limited to Vori ≤ 999, Ana ≤ 15, Roti ≤ 5 and Point ≤ 9. Always show weights like
  "2 Vori 3 Ana 4 Roti (25.432 g)". The server returns every weight as
  `{gram, vori, ana, roti, point, text}`. Send weights as `"weight": {"vori":1,"ana":8,"roti":0,"point":0}`
  in JSON, or as flat `vori`, `ana`, `roti`, `point` fields (or `weight_gram`) in multipart.
- **Live calculation (preview only; the server recalculates and is the source of truth):**
  `gold_price = gram / 11.664 × price_per_vori` (rounded to 2 decimals),
  `line_total = gold_price + making_charge`,
  `total = Σ gold_price + Σ making_charge − discount` (never below 0), `due = total − paid`.
- **Orders** (custom-made): many ornaments per order. Statuses are pending → processing → ready → delivered, or cancelled.
  - `is_locked == true` (fully paid): hide Edit and show a lock banner. Only the status can change.
  - `status_locked == true` (delivered): the status can never change again. Confirm with a dialog before marking delivered.
  - Advance payment at creation cannot exceed the total. A payment cannot exceed `due`.
- **Sales** (ready-made, from stock): the item picker uses `GET stock.php?available=1`
  (while editing a sale use `&for_sale=<saleId>`). Quantity cannot exceed `available`. Name, karat and weight come from stock;
  weight = stock weight × quantity. Status is due/partial/paid. `is_locked` (fully paid) means the sale cannot be edited.
- **Stock:** cannot delete an item that has sales (`HAS_SALES`). On edit, allow "add quantity" (`add_qty`), and the total
  cannot go below the sold quantity.
- **Documents:** delete moves the file to Trash, which is purged after `trash_days` days. The Trash tab has Restore.
  Opening a file needs the Bearer header: download with Dio to a temp file, then `open_filex`.
  Show expiry badges (expired, or expiring within 30 days, from `days_to_expiry`).
- **Customers:** when creating an order or sale, either pick an existing customer (`customer_id`) or type a name/phone
  and tick "Save as customer" (`save_customer: true`).
- **Invoice / memo:** on order and sale detail, a Print/Share button builds a PDF with the `pdf` package using
  `data.shop` (logo, name, tagline, address, phone, email, website, `invoice_terms_list`) plus the items table,
  subtotal, making, discount, total, paid, due and payments. Then use `Printing.layoutPdf` / `Printing.sharePdf`.
- Currency is `৳`. Format money as `৳ 1,23,456.00` (use the Indian grouping `NumberFormat('#,##,##0.00')`).

## 6. UI style
Material 3, primary color `#F2675A` (coral), font Poppins (google_fonts allowed), rounded cards (radius 16),
a clean "native app" feel. Use colored status chips (pending = amber, processing = blue, ready = purple,
delivered/paid = green, partial = orange, due/cancelled = red) and a progress bar for paid %. Dashboard shows stat tiles
(Today's sales, Month sales, Month orders, Month expense, Month collection, Total due, Active orders, Stock pieces)
and the recent 5 orders and sales.

## 7. How to work
Build it in phases and make sure the app runs (`flutter analyze` clean) after each phase:
1. Core (config, Dio client, exceptions, storage, models for user/shop/meta), auth screens, AuthGate, Shop setup.
2. Home shell + Dashboard.
3. Customers.
4. Stock (with image upload).
5. Orders (list, form with dynamic ornament rows + WeightInput, detail, status change, payments, invoice PDF).
6. Sales (list, form with stock picker, detail, payments, invoice PDF).
7. Expenses (month navigator, grouped by day, quick-pick chips).
8. Profile, photo, password change, Documents, More, Logout.
Write complete files, with no "TODO" placeholders. Keep widgets small, and keep business logic in providers and services, not in widgets.

---

## 8. API CONTRACT (base: `https://swarna-manager.brinto.top/api/`, local: `.../jewellery_shop/api/`)

Auth header on every call except the auth sign-up / OTP / password-reset / login calls and meta: `Authorization: Bearer <64-hex token>`.
Pagination query: `p` (page, from 1), `per` (max 100). Pagination object: `{page, per_page, total, pages, has_more}`.
`Weight` object: `{gram, vori, ana, roti, point, text}`.

### Auth
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| POST | `auth/register.php` | `{name*, email*, phone, password*, confirm*}` | Step 1, no token yet: `{email, purpose:"register", otp_length, expires_in, resend_in}`. 409 `EMAIL_TAKEN` |
| POST | `auth/register_verify.php` | `{email*, otp*, device_name}` | `{token, token_type, expires_at, user, shop:null, has_shop:false}` (201) |
| POST | `auth/resend_otp.php` | `{email*, purpose*: "register"\|"reset"}` | `{email, purpose, otp_length, expires_in, resend_in}` |
| POST | `auth/forgot_password.php` | `{email*}` | `{email, purpose:"reset", otp_length, expires_in, resend_in}` (same answer for unknown emails) |
| POST | `auth/verify_reset_otp.php` | `{email*, otp*}` | `{reset_token, expires_in}` |
| POST | `auth/reset_password.php` | `{email*, reset_token*, password*, confirm*}` | `null` — every device logged out, go to Login |
| POST | `auth/login.php` | `{email*, password*, device_name}` | `{token, token_type, expires_at, user, shop, has_shop}`. 401 `INVALID_CREDENTIALS`, 429 `TOO_MANY_ATTEMPTS` |
| POST | `auth/logout.php` | `{all: bool}` (true = every device) | `null` |
| GET | `auth/me.php` | none | `{user, shop, has_shop}` |
| GET | `meta.php` (no auth) | none | `{app_name, currency, karats[], pay_methods[], order_statuses[], sale_statuses[], filters{orders[],sales[],stock[],documents[]}, expense_quick[], weight{gram_per_vori,…,max{vori,ana,roti,point}}, uploads{image_types[], profile_photo_max, shop_logo_max, stock_image_max, document_types[], document_max, document_trash_days}, token_ttl_days, otp{length, ttl_seconds, resend_seconds, max_per_hour, max_attempts, reset_token_seconds}}` |

`user` = `{id, name, email, phone, address, role, profile_image_url, created_at}`
`shop` = `{id, shop_name, shop_logo_url, shop_tagline, shop_address, contact_email, contact_phone, contact_whatsapp, shop_website, invoice_terms, invoice_terms_list[], created_at, updated_at}`

### Profile & Shop
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `profile.php` | none | `{user, shop, has_shop, documents (count)}` |
| PUT | `profile.php` | `{name, phone, address}` (omitted = unchanged) | same as GET |
| POST | `profile_photo.php` | multipart file `photo` (jpg/png/webp ≤ 3 MB) | `{user}` |
| DELETE | `profile_photo.php` | none | `{user}` |
| POST | `profile_password.php` | `{current, new, confirm}` | `null` (other devices are logged out) |
| GET | `shop.php` | none | `{shop or null, has_shop}` |
| POST | `shop.php` | JSON or multipart: `{shop_name*, shop_tagline, shop_address, contact_email, contact_phone, contact_whatsapp, shop_website, invoice_terms (lines), remove_logo}` + file `shop_logo` (≤ 2 MB). Creates if none (201), else updates (omitted = unchanged) | `{shop, has_shop:true}` |

### Dashboard
`GET dashboard.php` → `{greeting, user, shop, stats{today_sales, month_sales, month_orders, month_expense, month_collection, order_due, sale_due, total_due, active_orders, stock_pieces}, recent_orders[{id, customer_name, total_amount, paid_amount, due, status, created_at, item_names}], recent_sales[{id, customer_name, total_amount, paid_amount, due, status, sale_date, item_names, pcs}]}`

### Customers
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `customers.php?q=&p=&per=` | none | `{items[customer], pagination}` |
| GET | `customers.php?id=` | none | `{customer, orders[{id,total_amount,paid_amount,due,status,delivery_date,created_at,item_names}], sales[{id,total_amount,paid_amount,due,status,sale_date,created_at,item_names}]}` |
| POST | `customers.php` | `{customer_name*, phone, address, nid, email}` | `{customer}` (201) |
| PUT | `customers.php?id=` | same (omitted = unchanged) | `{customer}` |
| DELETE | `customers.php?id=` | none | `null` |

`customer` = `{id, customer_name, phone, address, nid, email, order_count, sale_count, due, created_at, updated_at}`

### Orders
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `orders.php?f=all\|due\|pending\|processing\|ready\|delivered\|cancelled&q=&p=&per=` | none | `{filter, q, summary{count,total,due}, items[order], pagination}` |
| GET | `orders.php?id=` | none | `{order (with items + payments), shop}` |
| POST | `orders.php` | `{customer_id, save_customer, customer_name*, phone, address, discount, paid_amount, pay_method, status, delivery_date, note, items*[{ornament_name*, karat, weight{vori,ana,roti,point} or weight_gram, price_per_vori*, making_charge}]}` | `{order, shop}` (201) |
| PUT | `orders.php?id=` | `{customer_name, phone, address, discount, delivery_date, note, items}` (items replace all; omit to keep). 409 `LOCKED` if fully paid | `{order, shop}` |
| POST | `order_status.php` | `{id, status}`. 409 `STATUS_LOCKED` if delivered | `{order, shop}` |
| GET | `order_payments.php?order_id=` | none | `{payments[], total}` |
| POST | `order_payments.php` | `{order_id, amount*, pay_method, pay_date}` (amount ≤ due) | `{order, shop}` (201) |

`order` = `{id, customer_id, customer_name, phone, address, subtotal, making_charge, discount, total_amount, paid_amount, due, paid_percent, payment_status (paid|partial|due), status, delivery_date, note, is_locked, status_locked, created_at, updated_at, item_count, total_weight(Weight), item_names, items?[{id, ornament_name, karat, weight(Weight), price_per_vori, gold_price, making_charge, line_total}], payments?[payment]}`
`payment` = `{id, amount, pay_date, pay_method, created_at}`

### Sales (ready-made)
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `sales.php?f=all\|today\|due\|partial\|paid&q=&from=&to=&p=&per=` | none | `{filter, q, from, to, summary{count,total,paid,due}, items[sale], pagination}` |
| GET | `sales.php?id=` | none | `{sale (with items + payments), shop}` |
| POST | `sales.php` | `{customer_id, save_customer, customer_name, phone, discount, paid_amount, pay_method, sale_date, note, items*[{sales_item_id*, quantity, price_per_vori*, making_charge}]}` | `{sale, shop}` (201) |
| PUT | `sales.php?id=` | `{customer_name, phone, discount, sale_date, note, items}` (items replace all, stock re-adjusted; omit to keep). 409 `LOCKED` | `{sale, shop}` |
| GET | `sale_payments.php?sale_id=` | none | `{payments[], total}` |
| POST | `sale_payments.php` | `{sale_id, amount*, pay_method, pay_date}` | `{sale, shop}` (201) |

`sale` = `{id, customer_id, customer_name, phone, subtotal, making_charge, discount, total_amount, paid_amount, due, paid_percent, status (due|partial|paid), sale_date, note, is_locked, created_at, updated_at, pcs, total_weight(Weight), item_names, items?[{id, sales_item_id, ornament_name, karat, quantity, weight(Weight), price_per_vori, gold_price, making_charge, line_total, image_url}], payments?[payment]}`

### Stock
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `stock.php?f=all\|in\|out&q=` | none | `{filter, totals{pieces, weight(Weight)}, items[stock]}` |
| GET | `stock.php?available=1[&for_sale=ID]` | none | `{items[stock]}` (only sellable, `available` adjusted) |
| GET | `stock.php?id=` | none | `{item}` |
| POST | `stock.php` | multipart or JSON: `{ornament_name*, karat, vori/ana/roti/point or weight_gram*, total_quantity*}` + file `image` (≤ 3 MB) | `{item}` (201) |
| POST | `stock.php?id=` | update (multipart allowed): `{ornament_name, karat, weight…, total_quantity, add_qty, remove_image}` (omitted = unchanged) | `{item}` |
| DELETE | `stock.php?id=` | none. 409 `HAS_SALES` | `null` |

`stock` = `{id, ornament_name, karat, weight(Weight, per piece), image_url, total_quantity, sale_qty, available, in_stock, created_at, updated_at}`

### Expenses
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `expenses.php?m=YYYY-MM&q=` | none | `{month, month_name, prev, next, total, count, days[{date, total, items[expense]}], items[expense]}` |
| GET | `expenses.php?id=` | none | `{expense}` |
| POST | `expenses.php` | `{expense_details*, amount*, expense_date}` | `{expense}` (201) |
| PUT | `expenses.php?id=` | same (omitted = unchanged) | `{expense}` |
| DELETE | `expenses.php?id=` | none | `null` |

`expense` = `{id, expense_details, amount, expense_date, created_at, updated_at}`

### Documents
| Method | Endpoint | Body | `data` |
|---|---|---|---|
| GET | `documents.php?view=active\|trash` | none | `{view, trash_count, trash_days, items[document]}` |
| POST | `documents.php` | multipart: `document_name*`, `expiry_date`, file `file*` (pdf/jpg/png/webp/doc/docx ≤ 10 MB) | `{document}` (201) |
| DELETE | `documents.php?id=` | none (moves to trash) | `null` |
| POST | `document_restore.php` | `{id}` | `null` |
| GET | `document_file.php?id=[&download=1]` | none (binary file, Bearer required) | raw bytes |

`document` = `{id, document_name, original_name, mime_type, file_type, is_image, file_size, file_size_text, expiry_date, days_to_expiry, is_expired, deleted_at, purge_at, file_url, download_url, created_at}`

### Error codes
`UNAUTHENTICATED` 401 · `INVALID_CREDENTIALS` 401 · `SHOP_REQUIRED` 409 · `EMAIL_TAKEN` 409 · `LOCKED` 409 ·
`STATUS_LOCKED` 409 · `HAS_SALES` 409 · `VALIDATION` 422 · `NOT_FOUND` 404 · `TOO_MANY_ATTEMPTS` 429 ·
`TOO_LARGE` 413 · `METHOD_NOT_ALLOWED` 405 · `BAD_JSON` 400 · `SERVER_ERROR` / `DB_ERROR` 500
Email OTP: `OTP_WRONG` 422 · `OTP_EXPIRED` 410 · `RESET_EXPIRED` 410 · `OTP_NOT_FOUND` 404 · `OTP_LOCKED` 429 ·
`OTP_COOLDOWN` 429 · `OTP_LIMIT` 429 · `MAIL_FAILED` 503. The 429 / 503 bodies carry `retry_after` (seconds).
