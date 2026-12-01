---
name: wp-ui-ux-qa
description: >-
  Use this skill when creating or changing any UI, CSS, template, pattern, interactive state,
  i18n translation catalog, or accessibility feature to verify WCAG 2.2 AA compliance, light/dark
  contrast, 320px responsiveness, reduced motion, and Playwright/axe/Lighthouse gates.
---

# Atlas UI/UX, Accessibility & i18n Verification

Consult `docs/02-frontend-and-styles/04-accessibility.md`, `06-icons.md`, and `docs/07-performance-and-qa/`.

## UX & Accessibility Gates

1. **Internationalization (i18n)**
   - Every visible string, `aria-label`, and `title` MUST use gettext with the literal `'atlas-theme'` text domain (`esc_html__()`, `esc_attr__()`).
   - Do NOT put raw human-readable text in `.html` `parts/` or `templates/`; extract to `theme/patterns/*.php`.
   - Use `Atlas\Icons::get()` for inline decorative SVGs (`aria-hidden="true"`, `focusable="false"`), never copy-paste SVG markup manually or use Unicode symbol glyphs.

2. **WCAG 2.2 AA & Visual Standards**
   - Verify light and dark mode (`data-theme="dark"`) colour pairs via `composer test` (`Test_Colors`).
   - Ensure visible `:focus-visible` outlines, logical landmark/heading hierarchy (single `<main id="atlas-main">`), and `prefers-reduced-motion: reduce` support.
   - Verify no horizontal overflow at `320px` viewport width and zero layout shift (reserve dimensions for skeletons/maps).
   - Keep E2E fixture harness (`tests/e2e/fixtures/interactive-harness.html`) in sync with `parts/header.html` and its rendered patterns (`Test_Fixtures`).

3. **Automated & Browser Verification**
   - Run `composer test` (covers `Test_Colors`, `Test_Icons`, `Test_Fixtures`, `Test_I18n`).
   - Run `npm run build && npm run test:e2e` (Playwright desktop/mobile + `@axe-core/playwright` light/dark scans).
   - For real WordPress site audits, use `scripts/wp-audit-site.sh` and `scripts/lighthouse.sh` (or the `browser` subagent against local WordPress Studio).
