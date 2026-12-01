---
name: wp-fse-interactivity
description: >-
  Use this skill when building or modifying WordPress FSE templates, template parts, block patterns,
  theme.json tokens, child themes, Block Bindings, Speculation Rules, modern CSS, or WordPress
  Interactivity API JavaScript modules in the Atlas WP Parent Theme.
---

# Atlas FSE & Interactivity Architecture Guide

Consult `docs/01-architecture/`, `docs/02-frontend-and-styles/`, and `docs/04-modern-wp-features/`.

## Architectural Rules

1. **Full-Site Editing & Separation of Concerns**
   - `theme/templates/` and `theme/parts/`: semantic HTML block markup only (no inline PHP; delegate translatable markup to `theme/patterns/*.php`).
   - `theme/theme.json` (v3) & `theme/styles/`: design tokens (colors, spacing, typography, layout).
   - `theme/inc/{core,seo,forms,security}/`: OOP PHP classes autoloaded via `Atlas\` (`class-{lowercased-hyphenated}.php`).
   - `theme/src/js/` & `theme/src/css/`: compiled via `@wordpress/scripts` (`npm run build`). Hand-authored runtime CSS belongs in `theme/assets/css/`.

2. **Zero-KB JS & Modern CSS**
   - Use `@wordpress/interactivity` (`store`, `getContext`, `getElement`) only — no jQuery, React, Vue, Zod, Yup, or Bootstrap.
   - Seed server config and pre-translated labels into JS via `wp_interactivity_state()` in PHP, never custom globals.
   - Use `theme.json` preset variables (`var(--wp--preset--...)`) and logical CSS properties (`margin-inline`, `padding-block`).
   - Debounce only async/expensive work; throttle continuous scroll/resize events.

3. **Zero-PHP Child Themes**
   - Place child themes in `child-themes/<slug>/` with `style.css` (`Template: atlas-theme`, `Requires at least: 6.8`, `Requires PHP: 8.1`), `theme.json`, `screenshot.png`, `readme.txt`, and HTML overrides. Never add `functions.php` solely to enqueue parent stylesheets.

4. **Verification**
   - Run `npm run lint:js`, `npm run lint:css`, `npm run build`, `npm test`, `npm run validate:theme-json`, and `composer test`.
