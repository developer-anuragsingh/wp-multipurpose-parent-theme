# 01. Security & Data Privacy Standards

**File:** `docs/06-security-and-i18n/01-security-and-data.md`  
**Module:** Security & i18n  

## 1. Zero-Trust Data Architecture
Enterprise and NGO websites handle sensitive user data. The theme enforces a strict "Zero-Trust" policy for any dynamic data rendering to guarantee user personal data security.

The order of operations for any dynamic data flow is fixed:
1. **Authorize** — confirm the current user is allowed to perform the action (`current_user_can()`).
2. **Verify intent** — confirm the request is deliberate, not forged (nonce / CSRF check).
3. **Sanitize on input** — clean raw data as it enters the system.
4. **Escape on output** — encode data at the exact point it is written to the DOM.

A failure at any one of these stages is a vulnerability, even when the other three are correct. In particular, a nonce is NOT authorization and escaping is NOT input validation.

## 2. Authorization (Capability Checks) — Primary Access Control
Capability checks are the primary access-control primitive and are **mandatory** for any privileged action. A valid nonce only proves a request was intentional; it says nothing about whether the user is *allowed* to make it.
* Gate every state-changing operation and every non-public data read with `current_user_can( 'capability' )` (e.g. `edit_posts`, `manage_options`, `manage_woocommerce`).
* Never rely on a nonce, a hidden field, or UI visibility as a substitute for a capability check — those are trivially bypassed.
* Check the most specific capability available for the resource (e.g. `edit_post` with a post ID), not a broad role check.

## 3. Input Sanitization & Prepared Statements
All incoming data is untrusted until proven otherwise. Sanitize at the boundary, as data enters the system.
* **Unslash first:** WordPress adds slashes to superglobals — call `wp_unslash()` before sanitizing values from `$_POST`, `$_GET`, `$_REQUEST`, or `$_SERVER`.
* **Sanitize by type:** `sanitize_text_field()`, `sanitize_email()`, `sanitize_textarea_field()`, `absint()` / `intval()` for integers, `sanitize_key()` for keys/slugs, `esc_url_raw()` for stored URLs.
* **Validate, don't just clean:** reject values outside an expected set (allow-lists for enums, bounds checks for numbers) rather than silently coercing them.
* **Prepared statements:** any unavoidable `$wpdb` query containing dynamic values MUST use `$wpdb->prepare()`. Never interpolate variables directly into SQL. Prefer core APIs (`WP_Query`, meta/option functions) and the Block Bindings API over raw queries wherever they suffice.

## 4. Output Escaping
All dynamic data, regardless of its source (database, API, or user input), must be escaped at the point of output to the DOM. Escape as late as possible.
* **HTML & Text:** `esc_html()` for standard text, `wp_kses_post()` for rich text blocks.
* **Attributes:** `esc_attr()` for IDs, classes, and ARIA labels.
* **URLs:** `esc_url()` for all links, image sources, and API endpoints.
* **Translations:** prefer the combined escaping+translation variants (`esc_html__()`, `esc_attr_e()`) so a single call both translates and escapes.

## 5. CSRF Protection (Nonces) — Intent, Not Authorization
Nonces confirm a request was deliberately initiated by the user; they are strictly CSRF protection and must never stand in for the capability check in §2.
* **Forms / admin-post:** `wp_nonce_field()` on output, `check_admin_referer()` on receipt.
* **AJAX (`admin-ajax.php`):** `check_ajax_referer()` on receipt.
* **Manual verification:** `wp_create_nonce()` / `wp_verify_nonce()` when the helpers above do not fit.

## 6. REST API Endpoints
Every state mutation or non-public read in the theme that is reachable over HTTP should be a properly guarded REST route.
* Every `register_rest_route()` MUST declare an explicit `permission_callback` that performs a capability check. Never use `__return_true` for anything that is not genuinely public.
* Validate and sanitize every argument through the `args` schema (`validate_callback` and `sanitize_callback`), so bad input is rejected before the handler runs.
* For logged-in requests, nonce handling uses the `X-WP-Nonce` header (the `wp_rest` action) and is handled by core — do not hand-roll it.

## 7. Interactivity API Security
Because the theme uses the WordPress Interactivity API for dynamic frontend features (Click-to-Copy, infinite scroll, donation forms, add-to-cart), its server-side actions are REST routes under the hood and MUST follow the same rules as §6:
* An explicit `permission_callback` with a capability check gates every server action that mutates data or returns non-public data.
* Every argument is validated and sanitized via the route's `args` schema.
* CSRF intent is confirmed via the standard `wp_rest` nonce (`X-WP-Nonce`) that the Interactivity API attaches to store requests — in addition to, never instead of, the capability check.

## 8. Content Security Policy (CSP)
The theme **emits** security headers itself via `Atlas\Security_Headers` (`theme/inc/security/class-security-headers.php`, wired on the core `wp_headers` filter), preventing unauthorized third-party scripts from loading — critical for the E-Commerce (WooCommerce) checkout flows.

| Header | Default | Notes |
|---|---|---|
| `X-Content-Type-Options` | `nosniff` | |
| `X-Frame-Options` | `SAMEORIGIN` | Matches CSP `frame-ancestors 'self'`. |
| `Referrer-Policy` | `strict-origin-when-cross-origin` | |
| `Permissions-Policy` | `camera=(), microphone=(), geolocation=(), payment=(self)` | |
| `Strict-Transport-Security` | `max-age=31536000` | Sent **only over HTTPS**; no `includeSubDomains`/`preload` (opt-in). |
| `Content-Security-Policy` / `-Report-Only` | auto-detect | Enforced on production (`WP_DEBUG` false), Report-Only in dev/staging. |

Rules: a header already set by the server, CDN or a plugin is **never overwritten** (case-insensitive), and any filtered value containing CR/LF is dropped (no response splitting).

**Configuring**
* Mode — `define( 'ATLAS_CSP_MODE', 'enforce' );` in `wp-config.php`, or the `atlas_csp_mode` filter. Values: `off`, `report-only`, `enforce`. If unset, automatically detects: enforces on production when `WP_DEBUG` is false, and reports only in development/staging.
* Staging enforcement — `define( 'ATLAS_CSP_ENFORCE_ON_STAGING', true );` or `atlas_csp_enforced_environments` filter to enforce CSP on staging environments to ensure complete QA/testing parity before production releases.
* Report URI — `define( 'ATLAS_CSP_REPORT_URI', 'https://...' );` to route violation reports to an external monitoring endpoint.
* Directives — `atlas_csp_directives` filter (directive ⇒ list of sources), e.g. to allow a payment or analytics origin.
* Headers — `atlas_security_headers` filter (all added headers); `atlas_hsts_header` filter (return `''` to disable HSTS, or add `; includeSubDomains; preload`). Note: `preload` is permanent across browser vendors; test thoroughly before opting in.

**Default policy:** `default-src 'self'`; `script-src 'self' 'nonce-…' 'sha256-…'`; `style-src 'self' 'unsafe-inline'`; `style-src-attr 'unsafe-inline'`; `img-src 'self' data: https:`; `font-src 'self' data:`; `connect-src 'self'`; `object-src 'none'`; `base-uri 'self'`; `form-action 'self'`; `frame-ancestors 'self'`.
* **No blanket `unsafe-inline`:** a strict policy forbids inline scripts, which collides with the inline dark-mode head script (see `02-frontend-and-styles/03-dark-light-mode.md`). Reconcile this by emitting a per-request CSP nonce and attaching it to that single inline script (`<script nonce="...">` + `script-src 'nonce-...'`), or by hashing the script and allowing it via `'sha256-...'`. Never relax the whole policy to `unsafe-inline` to make one script work.
* **No blanket `unsafe-inline` for scripts:** the theme's dark-mode script is allowed by its SHA-256 hash (computed at runtime from `Atlas\Assets::theme_mode_script()`, so it can never drift from the printed script). Core and plugin inline scripts that go through `wp_inline_script_attributes` / `wp_script_attributes` automatically receive the per-request nonce. `style-src` keeps `'self' 'unsafe-inline'` (without a `'nonce-'` source, because WordPress core emits `global-styles`, `block-supports`, and `@font-face` `<style>` tags without a nonce filter and browsers ignore `'unsafe-inline'` whenever a `'nonce-'` is present), with `style-src-attr` retaining `'unsafe-inline'` for block HTML style attributes. Plugins that print raw `<script>` tags will be reported and must be allow-listed via `atlas_csp_directives`.
* **Report before enforce:** the theme ships `Content-Security-Policy-Report-Only` by default. Browse the site (including checkout) with the browser console open, fix or allow-list violations, then set `ATLAS_CSP_MODE` to `enforce`.
* **Page caches:** a cached page freezes the nonce in HTML. The theme script is unaffected (hash), but cached nonce-based inline scripts from other plugins will break in `enforce` mode. See `04-hosting-agnostic-security-and-zero-trust.md` §4.

## 9. Privacy & Data Retention (GDPR)
NGO and commerce niches collect personal data, so privacy is a first-class security concern, not an afterthought.
* **Consent before collection:** gate non-essential cookies and third-party embeds behind explicit consent.
* **Local-first assets:** self-host fonts via the Font Library API (no third-party `<link>` beacons) — see `01-architecture/01-fse-overview.md` §6.
* **Core privacy hooks:** integrate with WordPress personal-data export/erasure hooks for any custom data the theme stores, and document retention periods for form submissions.
* **Google Maps embed is click-to-load:** the Contact Us pattern's map (`atlas_contact_show_map`, on by default, but shown only once a map URL or coordinates are set; there is no sample location) renders no `<iframe>` on the server. `Atlas\Contact_Settings::render_map()` prints a notice ("Showing it sends your IP address to Google, which may also set cookies"), a **Show map** button and an **Open in Google Maps** link (new tab, works without JavaScript). The `atlas/map` module (`theme/src/js/map.js`, enqueued only where a map renders) reveals the button and creates the iframe after the click, with `referrerpolicy="strict-origin-when-cross-origin"` (origin only), then moves focus to it. The placeholder has the map's 22rem box, so loading it shifts nothing. CSP `frame-src` still lists `https://www.google.com` and `https://maps.google.com` for the iframe that loads after the click. Guards: `tests/test-contact-settings.php` (no iframe, context, notice, hidden button, link, escaping), `tests/integration/test-templates-and-patterns.php` (the real pattern) and `tests/e2e/contact-map.spec.js` (zero Google requests before the click and with JS off). The consent is per page view: nothing is stored, so the map asks again on the next visit. **Only HTTPS Google Maps URLs** (`www.google.com`, `google.com`, `maps.google.com`, path `/maps...`) can become the iframe `src`: `Contact_Settings::is_allowed_map_url()` rejects other or look-alike hosts, `http:`, credentials, ports and `javascript:`, both when the Customizer saves the URL (`sanitize_map_url()`, a rejected URL is stored as empty) and when an already-stored option is used. To embed another provider, add its host with `atlas_contact_map_hosts` **and** allow it in CSP `frame-src` (`atlas_csp_directives`).

## 10. Vulnerability Disclosure
[`SECURITY.md`](../../SECURITY.md) at the repository root is the policy: supported versions (the latest minor line of the parent, the latest release of each child), private reporting through GitHub's **Report a vulnerability** form (never a public issue), response targets, scope and coordinated disclosure through a GitHub Security Advisory. GitHub shows it on the repository's Security tab. Private vulnerability reporting must be switched on in **Settings -> Code security -> Private vulnerability reporting** for that form to appear. `tests/test-readme.php` fails if `SECURITY.md` disappears or stops asking for private reporting, and if the theme `readme.txt` stops pointing to it.
