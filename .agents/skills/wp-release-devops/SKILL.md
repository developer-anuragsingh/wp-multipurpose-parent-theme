---
name: wp-release-devops
description: >-
  Use this skill when running CI-equivalent checks, setting up local WordPress Studio symlinks,
  fixing PHPCS/PHPStan/lint failures, checking Conventional Commits, or building and verifying
  distribution zips.
---

# Atlas Release, Local DevOps & CI Verification

Consult `CONTRIBUTING.md` and `docs/07-performance-and-qa/06-automation-setup.md`.

## Procedures

1. **Local WordPress Studio Preview**
   - Link `theme/` into a Studio site: `scripts/link-to-studio.sh /path/to/studio-site`.
   - Never copy `theme/` manually into `wp-content/themes/`; always use the symlink (`atlas-theme`).

2. **Full Local CI Parity Gate**
   - PHP standards & compatibility: `composer lint`
   - PHP static analysis (level 5): `composer analyse`
   - PHP fast unit suite: `composer test`
   - JS/CSS lint & build: `npm run lint:js && npm run lint:css && npm run build && npm test`
   - `theme.json` validation: `npm run validate:theme-json`
   - Playwright E2E & axe: `npm run test:e2e`
   - Secret scan (when installed): `gitleaks protect --staged --redact --config .gitleaks.toml`

3. **Release Packaging**
   - Always package via `scripts/build-release.sh` (verifies matching versions across `package.json`, `theme/style.css`, and `theme/functions.php`, builds assets, stamps `readme.txt` Stable tag, excludes `src/js/`, and generates `.zip` + `.sha256`).
   - Follow Conventional Commits (`feat:`, `fix:`, `docs:`, `refactor:`, `test:`, `chore:`) for commit messages and PR titles. Never bypass git hooks (`--no-verify`).
