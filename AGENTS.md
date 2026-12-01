# Atlas WP Parent Theme — Antigravity Workspace Rules

You are working on **Atlas Multipurpose**, an enterprise-grade WordPress 6.8+ (PHP 8.1+) Full-Site Editing (FSE) parent theme.
The shippable theme lives in `theme/`. Child themes live in `child-themes/`. Authoritative specs live in `docs/` (index: `docs/README.md`), and the full rulebook lives in `agent-rules.md`.

## 1. Architecture & Stack Defaults
- **FSE-first:** Markup belongs in `theme/templates/` and `theme/parts/`. Design tokens and layout settings belong in `theme/theme.json` (schema v3). Reusable dynamic or translatable sections belong in `theme/patterns/`.
- **PHP organization (`theme/inc/`):** Autoloaded `Atlas\` namespace via `theme/functions.php` using WordPress class-file naming (`class-{lowercased-hyphenated}.php`) under `core/`, `seo/`, `forms/`, and `security/`.
- **Zero-PHP Child Themes:** Child themes in `child-themes/<slug>/` use only `style.css` (with `Requires at least: 6.8`, `Requires PHP: 8.1`, `Tags`, `License URI`), `theme.json`, `screenshot.png`, `readme.txt`, and HTML overrides. Never add `functions.php` just to enqueue parent styles.
- **Navigation & Parts:** Use the native Navigation block (`wp_navigation`), never classic `Appearance -> Menus`. Keep `parts/notifications.html` included once per page (in `parts/header.html` before the flex group, never in `footer.html`).

## 2. Security & Data Protection (Non-Negotiable)
- **Fixed Zero-Trust Order:** Authorize (`current_user_can()`) -> Verify intent (nonce) -> Sanitize on input (`wp_unslash()` + typed sanitizers) -> Escape late on output (`esc_html()`, `esc_attr()`, `esc_url()`, `wp_kses_post()`).
- **Nonces Are Not Authorization:** A valid nonce proves CSRF intent only; every privileged action or non-public read MUST enforce `current_user_can()`.
- **REST & Interactivity Endpoints:** Every `register_rest_route()` MUST declare an explicit `permission_callback` (never `__return_true` for non-public operations) and validate/sanitize every parameter via its `args` schema.
- **Database & WP Studio:** Use WordPress core APIs or Block Bindings first; any unavoidable `$wpdb` query with dynamic values MUST use `$wpdb->prepare()`. Local WordPress Studio runs SQLite (dev-only shim); all shipped SQL must be valid on production MySQL/MariaDB — warn explicitly on engine differences.
- **Data Governance:** Minimize PII; never hardcode or expose secrets to client JS/Interactivity state/`theme.json`; never touch raw cardholder data (delegate to WooCommerce/PCI gateway); never log PII or stack traces (`WP_DEBUG_DISPLAY` off in production); consent-gate non-essential collection and third-party embeds; validate uploads via `wp_handle_upload()`.
- **URL & Host Validation (CodeQL-safe):** Never validate URLs, domains, or `$schema` links via substring checks (`includes()`, `indexOf()`, `startsWith()`, `str_contains()`); always parse with `new URL()` (JS) or `wp_parse_url()` (PHP) and verify exact `protocol`/`scheme`, `hostname`/`host`, and path.

## 3. Frontend, Performance & UX
- **Zero-KB JS Baseline:** Use the native WordPress Interactivity API (`@wordpress/interactivity`) only. Do NOT add jQuery, React, Vue, Zod, Yup, or Bootstrap.
- **Modern CSS & Tokens:** Author CSS in `theme/src/css/` (compiled) or `theme/assets/css/` (runtime) using `theme.json` preset variables (`var(--wp--preset--...)`) and logical properties (`margin-inline`, `padding-block`) for RTL safety.
- **Form Validation (Two Layers):** HTML5 + Interactivity API for UX (inline feedback, `aria-live`, `aria-describedby`, `aria-invalid`, `:user-invalid`), backed by independent server-side REST `args` validation and sanitization.
- **Accessibility (WCAG 2.2 AA):** Visible `:focus-visible` focus rings, keyboard operability, `prefers-reduced-motion: reduce` support, AA contrast in both light and dark mode (`tests/test-colors.php`), and zero horizontal overflow at `320px`.

## 4. Internationalization (i18n) — Mandatory
- **Zero Hardcoded UI Strings:** Every user-facing string (including `aria-label` and `title`) MUST use gettext (`esc_html__()`, `esc_attr__()`, `__()` with `printf()`/`sprintf()` and translator comments) with the literal `'atlas-theme'` text domain.
- **No Raw Text in `.html` Templates/Parts:** Because WordPress `.html` files do not run PHP gettext, extract any translatable markup in `templates/` or `parts/` into PHP files in `theme/patterns/`.

## 5. Coding Principles & Workflow
- **Principles:** Apply KISS, DRY, YAGNI, and SOLID (SOLID scoped to `theme/inc/` OOP classes). Centralize semantic/repeated strings (meta keys, options, hooks, nonces, REST namespaces, capabilities) as constants; keep user-facing strings and `'atlas-theme'` literal in gettext.
- **Grill-First Scoping:** For new features or architectural changes, challenge assumptions and ask targeted prerequisite questions before writing large implementations.
- **Never Bypass Quality Gates:** Never run `git commit --no-verify` or skip hooks/CI checks.

## 6. Verification & Definition of Done
Before reporting a task complete, run the gates relevant to your changes and report honestly what ran and passed:
- **PHP:** `composer lint` (PHPCS WPCS + PHPCompatibility 8.1+), `composer analyse` (PHPStan level 5), `composer test` (unit tests incl. `Test_Colors`, `Test_Icons`, `Test_Fixtures`, `Test_I18n`), and `composer test:wp` when WP integration is affected.
- **JS/CSS & Build:** `npm run lint:js`, `npm run lint:css`, `npm test`, `npm run build` (when `theme/src/` changes), `npm run validate:theme-json` (when `theme/theme.json` or `theme/styles/*.json` changes).
- **E2E & Security:** `npm run test:e2e` (Playwright + axe-core + visual checks), secret scan (`gitleaks`), and `scripts/build-release.sh` for packaging changes.

## 7. Modular Workspace Skills
Activate the matching skill in `.agents/skills/` when working in its domain:
- `wp-security-privacy` — security reviews, REST/Interactivity routes, CSP, PII, uploads, compliance.
- `wp-fse-interactivity` — FSE templates/parts/patterns, `theme.json`, Interactivity API, Block Bindings, Speculation Rules, child themes.
- `wp-ui-ux-qa` — WCAG 2.2 AA accessibility, light/dark contrast, 320px responsive, i18n, Playwright/axe, Lighthouse.
- `wp-release-devops` — local WordPress Studio setup, CI gates, PHPStan/PHPCS, Conventional Commits, release zip verification.
