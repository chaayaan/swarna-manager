# Flutter update: email OTP registration + forgot password

Copy everything below the line into your AI assistant (Claude Code, Gemini in Android Studio, etc.)
inside the **existing** Swarna Manager Flutter project (the one built from `FLUTTER_APP_PROMPT.md`).

---

You are updating the existing **Swarna Manager** Flutter app (Dio + Provider, Material 3, primary `#F2675A`, Poppins).
The PHP backend has changed: **registration now needs an email code (OTP)**, and **forgot password** has been added.
Change only what this document describes. Keep the existing structure (`core/`, `models/`, `services/`, `providers/`,
`screens/`, `widgets/`), the existing `ApiClient`, and the existing error handling. Do not invent endpoints or fields.

## 0. The backend is now live — switch the API URL

The API is deployed at **`https://swarna-manager.brinto.top/api/`** (checked: `GET /api/` answers
`"API is running."`, the OTP endpoints are there, and the `Authorization: Bearer` header reaches the server).

### 0.1 `core/config.dart`
Keep the local XAMPP URLs for development, and use the live URL for release builds. The base URL **must end with `/`**.
```dart
import 'package:flutter/foundation.dart';

class AppConfig {
  /// Live server (release builds).
  static const String liveBaseUrl = 'https://swarna-manager.brinto.top/api/';

  /// Local XAMPP (debug builds). Emulator: 10.0.2.2. Real phone on Wi-Fi: http://<PC LAN IP>/jewellery_shop/api/
  static const String localBaseUrl = 'http://10.0.2.2/jewellery_shop/api/';

  /// Force the live server even in debug: flutter run --dart-define=USE_LIVE=true
  static const bool _useLive = bool.fromEnvironment('USE_LIVE', defaultValue: false);

  static String get baseUrl => (kReleaseMode || _useLive) ? liveBaseUrl : localBaseUrl;
}
```
Make sure `ApiClient` builds Dio with `BaseOptions(baseUrl: AppConfig.baseUrl, ...)`, and that no other file hard-codes
`10.0.2.2`, `localhost` or `jewellery_shop`. Search the project and replace every hit with `AppConfig.baseUrl`.
Image and document URLs (`profile_image_url`, `shop_logo_url`, `image_url`, `file_url`, `download_url`) arrive as full
`https://swarna-manager.brinto.top/...` URLs from the server. Use them as they are; don't build them from the base URL.

### 0.2 `android/app/src/main/AndroidManifest.xml`
- Keep `<uses-permission android:name="android.permission.INTERNET"/>` (directly under `<manifest>`, outside `<application>`).
  Release builds have no internet without it.
- The live server is HTTPS, so release builds don't need cleartext. Keep `android:usesCleartextTraffic="true"` only
  while you still test against local XAMPP over `http://`. For the final Play Store / APK release, remove it, or move it
  to `android/app/src/debug/AndroidManifest.xml` so that only debug builds allow `http://`:
  ```xml
  <!-- android/app/src/debug/AndroidManifest.xml -->
  <manifest xmlns:android="http://schemas.android.com/apk/res/android">
      <application android:usesCleartextTraffic="true" />
  </manifest>
  ```

### 0.3 After switching
- Users and data are the server's now. Tokens saved on a test phone from local XAMPP are not valid on the live server:
  the app gets `401 UNAUTHENTICATED` once and goes to Login. That's expected.
- Emails with the code are real now. Codes come from `no-reply@swarna-manager.brinto.top`. Tell testers to check **Spam**.
- Build: `flutter build apk --release` (or `appbundle`). Test the release APK on a real phone using mobile data, not only Wi-Fi.

## 1. What changed on the server

| | Before | Now |
|---|---|---|
| `POST auth/register.php` | Created the account and returned a token (201) | **Step 1 only**: checks the form and emails a 6-digit code. **No token, no account yet** (200) |
| Account creation | — | `POST auth/register_verify.php` with the code returns the token (201) |
| Forgot password | Did not exist | `auth/forgot_password.php` → `auth/verify_reset_otp.php` → `auth/reset_password.php` |
| Resend a code | — | `POST auth/resend_otp.php` |
| `GET meta.php` | — | New `otp` object with the rules |

**This breaks the current register screen.** It expects a token from `auth/register.php`, which no longer sends one.

The code is generated, stored and checked **only on the server**. The app never creates, receives or stores a
code. It only sends what the user typed. No response ever contains the code.

## 2. New flows

```
REGISTER
  RegisterScreen ── POST auth/register.php ──► OtpVerifyScreen(purpose: register, email)
  OtpVerifyScreen ── POST auth/register_verify.php ──► save token ──► Shop Setup (has_shop is always false)

FORGOT PASSWORD  (link "Forgot password?" on LoginScreen)
  ForgotPasswordScreen ── POST auth/forgot_password.php ──► OtpVerifyScreen(purpose: reset, email)
  OtpVerifyScreen ── POST auth/verify_reset_otp.php ──► ResetPasswordScreen(email, resetToken)
  ResetPasswordScreen ── POST auth/reset_password.php ──► LoginScreen (SnackBar: message), email pre-filled

BOTH  "Resend code" on OtpVerifyScreen ── POST auth/resend_otp.php {email, purpose}
```

## 3. API contract (base `.../jewellery_shop/api/`, JSON bodies, **no** Authorization header on any of these)

All responses use the usual envelope: `{success, message, data}` or `{success:false, message, code, errors?, retry_after?}`.

### 3.1 `POST auth/register.php` — step 1
Request:
```json
{ "name": "Rahim", "email": "rahim@shop.com", "phone": "01700000000", "password": "secret1", "confirm": "secret1" }
```
`name*`, `email*`, `password*` (≥ 6), `confirm*` are required. `phone` is optional (`^\+?[0-9]{10,15}$`).
No `device_name` here (it goes to step 2).

Success `200`:
```json
{ "success": true, "message": "We sent a 6-digit code to rahim@shop.com.",
  "data": { "email": "rahim@shop.com", "purpose": "register", "otp_length": 6, "expires_in": 600, "resend_in": 60 } }
```
Errors: `422 VALIDATION` (with `errors[]`), `409 EMAIL_TAKEN`, `429 OTP_COOLDOWN` / `OTP_LIMIT`, `503 MAIL_FAILED`.
**On `429 OTP_COOLDOWN`, still open the OTP screen** (a code was sent seconds ago), with the resend countdown = `retry_after`.
The server keeps the latest form data, so a corrected password is used.

### 3.2 `POST auth/register_verify.php` — step 2
Request:
```json
{ "email": "rahim@shop.com", "otp": "123456", "device_name": "Android - Pixel 8" }
```
Success `201` (same shape as login):
```json
{ "success": true, "message": "Email verified. Welcome, Rahim! Now set up your shop.",
  "data": { "token": "<64 hex>", "token_type": "Bearer", "expires_at": "2027-03-18 12:30:00",
            "user": { "id": 7, "name": "Rahim", "email": "rahim@shop.com", "phone": "01700000000", "address": null,
                      "role": "user", "profile_image_url": null, "created_at": "2026-12-18 12:30:00" },
            "shop": null, "has_shop": false } }
```
Errors: `422 OTP_WRONG` ("Incorrect code. 3 attempts left."), `422 VALIDATION` (not 6 digits), `410 OTP_EXPIRED`,
`429 OTP_LOCKED`, `409 EMAIL_TAKEN`, `404 OTP_NOT_FOUND`.

### 3.3 `POST auth/resend_otp.php`
Request: `{ "email": "rahim@shop.com", "purpose": "register" }` (`purpose` = `register` or `reset`).
Success `200`: same `data` as 3.1 (`email, purpose, otp_length, expires_in, resend_in`). Older codes stop working.
Errors: `429 OTP_COOLDOWN` / `OTP_LIMIT` (with `retry_after`), `503 MAIL_FAILED`, `409 EMAIL_TAKEN` (register),
`404 OTP_NOT_FOUND` (register: sign-up older than a day), `422 VALIDATION`.

### 3.4 `POST auth/forgot_password.php`
Request: `{ "email": "rahim@shop.com" }`
Success `200`:
```json
{ "success": true, "message": "If an account exists for this email, a code is on its way.",
  "data": { "email": "rahim@shop.com", "purpose": "reset", "otp_length": 6, "expires_in": 600, "resend_in": 60 } }
```
The answer is the same whether or not the email has an account. **Never** tell the user "email not found".
Errors: `422 VALIDATION`, `429 OTP_COOLDOWN` (open the OTP screen anyway) / `OTP_LIMIT`, `503 MAIL_FAILED`.

### 3.5 `POST auth/verify_reset_otp.php`
Request: `{ "email": "rahim@shop.com", "otp": "123456" }`
Success `200`:
```json
{ "success": true, "message": "Code verified. Choose a new password.",
  "data": { "reset_token": "<64 hex>", "expires_in": 900 } }
```
`reset_token` is single-use and valid 15 minutes. Keep it **in memory only** (pass it to the next screen).
Do not write it to secure storage or logs.
Errors: `422 OTP_WRONG`, `422 VALIDATION`, `410 OTP_EXPIRED`, `429 OTP_LOCKED`.

### 3.6 `POST auth/reset_password.php`
Request: `{ "email": "rahim@shop.com", "reset_token": "<64 hex>", "password": "newpass1", "confirm": "newpass1" }`
Success `200`: `{ "success": true, "message": "Password changed. Please log in with your new password.", "data": null }`
**Every device is logged out** (all tokens deleted). Clear any saved token and go to Login.
Errors: `422 VALIDATION`, `410 RESET_EXPIRED` → SnackBar + back to ForgotPasswordScreen.

### 3.7 `GET meta.php` — new field
```json
"otp": { "length": 6, "ttl_seconds": 600, "resend_seconds": 60, "max_per_hour": 5, "max_attempts": 5, "reset_token_seconds": 900 }
```
Add `OtpRules` to the `Meta` model. If meta isn't loaded yet (auth screens can open before it loads), use these values as defaults.

### 3.8 New error codes

| HTTP | `code` | What the app does |
|---|---|---|
| 422 | `OTP_WRONG` | Show `message` under the code boxes, clear the boxes, focus the first box |
| 410 | `OTP_EXPIRED` | Show `message`, clear the boxes, enable "Resend code" right away |
| 429 | `OTP_LOCKED` | Show `message` (5 wrong codes), clear the boxes, enable "Resend code" |
| 429 | `OTP_COOLDOWN` | Show `message`, disable "Resend code" for `retry_after` seconds |
| 429 | `OTP_LIMIT` | Show `message` (5 codes/hour per email, 20/hour per IP), disable resend for `retry_after` |
| 503 | `MAIL_FAILED` | Show `message` ("couldn't send the email"), allow retry after `retry_after` |
| 404 | `OTP_NOT_FOUND` | Sign-up expired: SnackBar `message`, go back to RegisterScreen |
| 409 | `EMAIL_TAKEN` | SnackBar `message`, go to LoginScreen with the email pre-filled |
| 410 | `RESET_EXPIRED` | SnackBar `message`, go back to ForgotPasswordScreen |

`retry_after` (int seconds) is in the error body of every 429 / 503 here, and also in the `Retry-After` header.
The global handler must **not** treat these 429s like `TOO_MANY_ATTEMPTS`. Let the OTP screens handle them.

## 4. Code changes

### 4.1 `core/api_exception.dart` — add `retryAfter`
```dart
class ApiException implements Exception {
  final String message;
  final String? code;
  final int? statusCode;
  final List<String> errors;
  final int? retryAfter; // NEW: seconds, from body "retry_after" (OTP 429 / 503)

  ApiException(this.message, {this.code, this.statusCode, this.errors = const [], this.retryAfter});

  @override
  String toString() => message;
}
```
Where the error interceptor builds the exception, also read it:
```dart
retryAfter: (body['retry_after'] as num?)?.toInt()
    ?? int.tryParse(response.headers.value('retry-after') ?? ''),
```

### 4.2 `models/otp.dart` — new
```dart
/// data of register.php / resend_otp.php / forgot_password.php
class OtpSent {
  final String email;
  final String purpose; // 'register' | 'reset'
  final int otpLength;
  final int expiresIn;  // seconds
  final int resendIn;   // seconds

  OtpSent({required this.email, required this.purpose, required this.otpLength,
           required this.expiresIn, required this.resendIn});

  factory OtpSent.fromJson(Map<String, dynamic> j) => OtpSent(
        email: j['email'] as String,
        purpose: j['purpose'] as String,
        otpLength: (j['otp_length'] as num?)?.toInt() ?? 6,
        expiresIn: (j['expires_in'] as num?)?.toInt() ?? 600,
        resendIn: (j['resend_in'] as num?)?.toInt() ?? 60,
      );
}

/// meta.otp
class OtpRules {
  final int length, ttlSeconds, resendSeconds, maxPerHour, maxAttempts, resetTokenSeconds;

  const OtpRules({this.length = 6, this.ttlSeconds = 600, this.resendSeconds = 60,
                  this.maxPerHour = 5, this.maxAttempts = 5, this.resetTokenSeconds = 900});

  factory OtpRules.fromJson(Map<String, dynamic>? j) {
    if (j == null) return const OtpRules();
    int v(String k, int d) => (j[k] as num?)?.toInt() ?? d;
    return OtpRules(
      length: v('length', 6), ttlSeconds: v('ttl_seconds', 600), resendSeconds: v('resend_seconds', 60),
      maxPerHour: v('max_per_hour', 5), maxAttempts: v('max_attempts', 5),
      resetTokenSeconds: v('reset_token_seconds', 900),
    );
  }
}
```
In `models/meta.dart` add `final OtpRules otp;` and parse it with `otp: OtpRules.fromJson(json['otp'] as Map<String, dynamic>?)`.

### 4.3 `services/auth_service.dart` — replace `register`, add five methods
Use the existing ApiClient helpers. Below, `_api.post(path, data)` returns the envelope's `data` and throws `ApiException`.
Adapt the names to your ApiClient.
```dart
/// Step 1: no token is returned any more.
Future<OtpSent> register({required String name, required String email, String? phone,
                          required String password, required String confirm}) async {
  final d = await _api.post('auth/register.php', {
    'name': name, 'email': email, 'phone': phone ?? '', 'password': password, 'confirm': confirm,
  });
  return OtpSent.fromJson(d as Map<String, dynamic>);
}

/// Step 2: same result as login() → AuthResult (token, user, shop, hasShop).
Future<AuthResult> registerVerify({required String email, required String otp, required String deviceName}) async {
  final d = await _api.post('auth/register_verify.php', {'email': email, 'otp': otp, 'device_name': deviceName});
  return AuthResult.fromJson(d as Map<String, dynamic>); // reuse the class login() already uses
}

Future<OtpSent> resendOtp({required String email, required String purpose}) async {
  final d = await _api.post('auth/resend_otp.php', {'email': email, 'purpose': purpose});
  return OtpSent.fromJson(d as Map<String, dynamic>);
}

Future<OtpSent> forgotPassword(String email) async {
  final d = await _api.post('auth/forgot_password.php', {'email': email});
  return OtpSent.fromJson(d as Map<String, dynamic>);
}

/// Returns the one-time reset token. Keep it in memory only.
Future<String> verifyResetOtp({required String email, required String otp}) async {
  final d = await _api.post('auth/verify_reset_otp.php', {'email': email, 'otp': otp});
  return (d as Map<String, dynamic>)['reset_token'] as String;
}

/// Returns the server message. Every device is logged out afterwards.
Future<String> resetPassword({required String email, required String resetToken,
                              required String password, required String confirm}) async {
  final res = await _api.postEnvelope('auth/reset_password.php', {
    'email': email, 'reset_token': resetToken, 'password': password, 'confirm': confirm,
  });
  return res.message;
}
```

### 4.4 `providers/auth_provider.dart`
- `register(...)` now returns `OtpSent`. It must **not** save a token or change the logged-in state.
- New `registerVerify(email, otp)`: calls the service with the same `device_name` that login uses, then does exactly
  what a successful login does (save the token, set `user`/`shop`, `notifyListeners()`). Route: `has_shop` is false → Shop Setup.
- New `resendOtp`, `forgotPassword`, `verifyResetOtp` (pass-through, with `isLoading` handling).
- New `resetPassword(...)`: after success, **clear the saved token** and any logged-in state (the server deleted all
  tokens), then return the message.
- Rethrow `ApiException` so the screens can read `code` and `retryAfter`.

### 4.5 `screens/auth/otp_verify_screen.dart` — new, shared by both flows
Constructor: `OtpVerifyScreen({required String email, required String purpose, int resendIn = 60, int otpLength = 6, String? notice})`.
`purpose` is `'register'` or `'reset'`.

UI (same style as Login: coral gradient header, white rounded card):
- Header icon `Icons.mark_email_read_outlined` (register) or `Icons.key_outlined` (reset).
  Title: "Verify your email" / "Enter reset code".
- Text: "We sent a 6-digit code to **<email>**". Hint: "Expires in 10 minutes. Check your spam folder."
- `widgets/otp_input.dart` (new): `otpLength` boxes, digits only (`FilteringTextInputFormatter.digitsOnly`),
  auto-advance, backspace goes back, paste of a full code fills every box, `autofillHints: [AutofillHints.oneTimeCode]`,
  `keyboardType: TextInputType.number`. Exposes `onCompleted(String code)` and a `clear()` method (GlobalKey or controller).
- When all boxes are filled → submit automatically. The "Verify" button does the same. Show a spinner and lock input while submitting.
- An error line under the boxes (red) for `OTP_WRONG` / `OTP_EXPIRED` / `OTP_LOCKED`.
- "Didn't get it? **Resend code**": a `Timer.periodic` countdown starts from `resendIn`. While it runs, show
  "Resend in 42s" (disabled). On tap → `resendOtp` → SnackBar `message`, restart the countdown with `data.resend_in`,
  clear the boxes. On 429 / 503 → SnackBar `message`, countdown = `e.retryAfter ?? 60`. Cancel the timer in `dispose()`.
- Footer link: "Wrong email? Go back" → `Navigator.pop`.
- On `OTP_EXPIRED` and `OTP_LOCKED`: set the countdown to 0 so Resend is enabled right away.

Submit logic:
```dart
Future<void> _submit(String code) async {
  if (_busy) return;
  setState(() { _busy = true; _error = null; });
  final auth = context.read<AuthProvider>();
  try {
    if (widget.purpose == 'register') {
      final hasShop = await auth.registerVerify(email: widget.email, otp: code);
      if (!mounted) return;
      Navigator.of(context).pushNamedAndRemoveUntil(hasShop ? '/home' : '/shop-setup', (_) => false);
    } else {
      final token = await auth.verifyResetOtp(email: widget.email, otp: code);
      if (!mounted) return;
      Navigator.of(context).pushReplacement(MaterialPageRoute(
        builder: (_) => ResetPasswordScreen(email: widget.email, resetToken: token)));
    }
  } on ApiException catch (e) {
    if (!mounted) return;
    switch (e.code) {
      case 'EMAIL_TAKEN':
        _snack(e.message);
        Navigator.of(context).pushNamedAndRemoveUntil('/login', (_) => false, arguments: widget.email);
        return;
      case 'OTP_NOT_FOUND':
        _snack(e.message);
        Navigator.of(context).pop(); // back to RegisterScreen
        return;
      case 'OTP_EXPIRED':
      case 'OTP_LOCKED':
        _startCountdown(0);
        break;
    }
    _otpKey.currentState?.clear();
    setState(() => _error = e.message);
  } finally {
    if (mounted) setState(() => _busy = false);
  }
}
```
Adapt the route names to the app's existing ones.

### 4.6 `screens/auth/register_screen.dart` — change
- Keep the same fields and client-side checks (name required, valid email, optional phone, password ≥ 6, confirm matches).
- Button label: **"Continue — verify email"**.
- On submit → `auth.register(...)` → `Navigator.push(OtpVerifyScreen(email: sent.email, purpose: 'register', resendIn: sent.resendIn, otpLength: sent.otpLength))`.
  Use `push` (not replace), so "Wrong email? Go back" returns to the filled form.
- On `ApiException` with code `OTP_COOLDOWN` → still push the OTP screen with `resendIn: e.retryAfter ?? 60` and show `e.message` as a SnackBar.
- `VALIDATION` → show `errors` under the form (as now). `EMAIL_TAKEN` → SnackBar plus a "Log in" action.
  `OTP_LIMIT` / `MAIL_FAILED` → SnackBar `message`.
- Remove the old code that saved a token after register.

### 4.7 `screens/auth/forgot_password_screen.dart` — new
- Header icon `Icons.key_outlined`. Title "Forgot password?". Subtitle "We'll email you a 6-digit code".
- One email field (pre-filled from the Login email field if one was typed) and the button **"Send reset code"**.
- On submit → `auth.forgotPassword(email)` → SnackBar `message` → push `OtpVerifyScreen(purpose: 'reset', ...)`.
- `OTP_COOLDOWN` → push the OTP screen anyway with `resendIn: e.retryAfter`. `OTP_LIMIT` / `MAIL_FAILED` / `VALIDATION` → show `message`.
- Footer: "Remembered it? Back to log in".

### 4.8 `screens/auth/reset_password_screen.dart` — new
- Constructor `ResetPasswordScreen({required String email, required String resetToken})`.
- Title "Set a new password", subtitle = email. Fields: New password (eye toggle, ≥ 6) and Confirm.
  Note: "You'll be logged out on every device."
- On submit → `auth.resetPassword(...)` → `pushNamedAndRemoveUntil('/login', (_) => false, arguments: email)` + SnackBar `message`.
- `RESET_EXPIRED` → SnackBar `message` → back to ForgotPasswordScreen (pop until it, or replace with it).
- `VALIDATION` → show `errors`.
- A back press asks "Cancel password reset?" (the token is lost when leaving).

### 4.9 `screens/auth/login_screen.dart` — change
- Add a right-aligned **"Forgot password?"** text button under the password field → ForgotPasswordScreen
  (pass the typed email).
- Accept an optional email argument (from reset / EMAIL_TAKEN) to pre-fill the email field.

### 4.10 Routes (`main.dart`)
Register `/forgot-password`. `OtpVerifyScreen` and `ResetPasswordScreen` take constructor arguments, so open them
with `MaterialPageRoute` (or named routes with an arguments class). The AuthGate stays the same.

### 4.11 Error interceptor
Keep global handling for `UNAUTHENTICATED`, `SHOP_REQUIRED` and the others. For the auth endpoints of this document,
do **not** auto-show a SnackBar for 429 / 410 / 503 in the interceptor. Throw the `ApiException` (with `retryAfter`)
and let the screen decide. The simplest way: skip global UI for any request path starting with `auth/` except `auth/me.php`.

## 5. Security rules for the app
- Never log request bodies of these calls (they contain the password, code and reset token). Disable or redact
  Dio `LogInterceptor` body logging for paths under `auth/`.
- Keep `reset_token` in memory only. Never save the code or the reset token.
- Do not add any "debug code" display or fake OTP. For local testing, the backend writes codes to the server log
  (`MAIL_DEV_LOG` in `mail_config.php`), not to the app.

## 6. Test checklist
Run it against the **live server** (`--dart-define=USE_LIVE=true` or a release build) with a real email inbox.
Against local XAMPP with `MAIL_DEV_LOG = true`, the codes are in `C:\xampp\apache\logs\error.log` instead.
1. Register with a new email → the OTP screen shows that email, and the resend countdown starts at 60.
2. Wrong code → "Incorrect code. 4 attempts left.", the boxes are cleared.
3. Right code → logged in → Shop Setup.
4. Register again with the same email → `EMAIL_TAKEN` → Login with the email pre-filled.
5. Tap Resend before 60 s (or quickly submit Register twice) → `OTP_COOLDOWN`, the countdown uses `retry_after`.
6. 5 wrong codes → `OTP_LOCKED`, Resend is enabled, the new code works.
7. Forgot password with an unknown email → the same success message, the OTP screen opens (no code will ever match).
8. Forgot password → code → new password → Login. The old password fails, the new one works. Another phone that was
   logged in gets 401 on its next call and goes to Login.
9. Wait 15 min on the new-password screen, then submit → `RESET_EXPIRED` → back to Forgot password.
10. Paste a 6-digit code from the clipboard → every box fills and it submits.
11. `flutter analyze` is clean.
