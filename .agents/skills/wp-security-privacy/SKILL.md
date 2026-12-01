---
name: wp-security-privacy
description: >-
  Use this skill when designing, implementing, or reviewing WordPress PHP, REST API routes,
  Interactivity API server actions, forms, uploads, cookies, CSP/security headers, PII handling,
  or data-protection compliance in the Atlas WP Parent Theme.
---

# Atlas Security & Data Privacy Procedure

Follow `docs/06-security-and-i18n/01-security-and-data.md`, `03-data-protection.md`, and `04-hosting-agnostic-security-and-zero-trust.md`.

## Mandatory Checklist

1. **Zero-Trust Execution Order**
   - Authorize (`current_user_can()` with the most specific capability).
   - Verify CSRF intent (`wp_verify_nonce()` / `check_admin_referer()` / `check_ajax_referer()` / REST `X-WP-Nonce`). A nonce is NEVER authorization.
   - Sanitize on input (`wp_unslash()` before `sanitize_text_field()`, `sanitize_email()`, `absint()`, `sanitize_key()`, `esc_url_raw()`, plus allow-list/bounds validation).
   - Escape late on output (`esc_html()`, `esc_attr()`, `esc_url()`, `wp_kses_post()`).

2. **REST & Interactivity Server Routes**
   - Every `register_rest_route()` MUST define an explicit `permission_callback`.
   - Use `__return_true` ONLY for intentionally public read-only endpoints; for any privileged read or state mutation, require `current_user_can()`.
   - Declare `validate_callback` and `sanitize_callback` in `args` for every parameter.

3. **SQL & WP Studio Compatibility**
   - Prefer core APIs (`WP_Query`, options/meta APIs) over `$wpdb`.
   - Any `$wpdb` query with dynamic values MUST use `$wpdb->prepare()`.
   - Ensure SQL compatibility with production MySQL/MariaDB (local WP Studio uses SQLite as a dev shim).

4. **Secrets, PII, PCI & Consent**
   - Never hardcode secrets or expose server tokens/keys to JS, DOM attributes, `theme.json`, or `wp_interactivity_state()`.
   - Never touch raw cardholder data; delegate payment capture to WooCommerce payment blocks / PCI gateway.
   - Never log PII or raw payloads; keep `WP_DEBUG_DISPLAY` off in production and fail closed with generic messages.
   - Gate third-party embeds (e.g., Google Maps) behind click-to-load consent and URL host allow-listing (`Atlas\Contact_Settings`).
   - Validate external, redirect, or `$schema` URLs via `new URL()` (JS) or `wp_parse_url()` (PHP) checking exact `protocol`/`scheme` and `hostname`/`host` — NEVER substring matching (`includes()`, `indexOf()`, `str_contains()`), which triggers CodeQL `js/incomplete-url-substring-sanitization`.
   - Set `HttpOnly`, `SameSite`, and `Secure` (on HTTPS) on personal/preference cookies where JS does not need them (`Atlas\I18n`).

5. **Verification**
   - Run `composer lint`, `composer analyse`, `composer test` (verifying `Test_Contact_Form_Security`, `Test_Security_Headers`, `Test_Submissions`), and `gitleaks` (if available).
