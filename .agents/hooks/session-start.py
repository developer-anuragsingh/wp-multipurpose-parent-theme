#!/usr/bin/env python3
"""Antigravity SessionStart hook: injects concise Atlas workspace guardrails."""

import json


def main() -> None:
    message = (
        "Atlas WP Parent Theme active rules (AGENTS.md): "
        "(1) Zero-Trust order: current_user_can() -> nonce -> sanitize -> escape late; "
        "REST/Interactivity routes require explicit permission_callback + args schema. "
        "(2) SQLite in WP Studio is dev-only; all queries must target MySQL/MariaDB. "
        "(3) Zero-KB JS baseline: native @wordpress/interactivity only (no jQuery/React/Vue/Zod/Yup/Bootstrap). "
        "(4) Mandatory i18n: literal 'atlas-theme' text domain; no raw UI strings in .html parts/templates. "
        "(5) Never bypass hooks (--no-verify); run composer lint, composer analyse, composer test, "
        "npm lint/test/build/validate:theme-json, and Playwright E2E/axe before claiming done."
    )
    print(
        json.dumps(
            {
                "injectSteps": [
                    {
                        "systemMessage": {
                            "systemMessage": message,
                        }
                    }
                ]
            }
        )
    )


if __name__ == "__main__":
    main()
