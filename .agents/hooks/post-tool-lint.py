#!/usr/bin/env python3
"""Antigravity PostToolUse hook: runs scoped PHPCS, JS/CSS lint, and JSON checks."""

import json
import shutil
import subprocess
import sys
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parents[2]


def run_check(cmd: list[str]) -> tuple[int, str]:
    proc = subprocess.run(
        cmd,
        cwd=str(REPO_ROOT),
        stdout=subprocess.PIPE,
        stderr=subprocess.STDOUT,
        text=True,
        check=False,
    )
    return proc.returncode, proc.stdout.strip()


def main() -> None:
    try:
        payload = json.load(sys.stdin)
    except Exception:
        print("{}")
        return

    args = (payload.get("toolCall") or {}).get("args") or {}
    raw_path = str(args.get("Path") or "")
    if not raw_path:
        print("{}")
        return

    file_path = Path(raw_path)
    if not file_path.is_file():
        print("{}")
        return

    try:
        rel = file_path.resolve().relative_to(REPO_ROOT).as_posix()
    except ValueError:
        print("{}")
        return

    messages: list[str] = []

    if rel.startswith("theme/") and not rel.startswith("theme/build/") and rel.endswith(".php"):
        if shutil.which("php"):
            rc, out = run_check(["php", "-l", rel])
            if rc != 0 and out:
                messages.append(f"[php -l] {out}")
        phpcs = REPO_ROOT / "vendor" / "bin" / "phpcs"
        if phpcs.is_file():
            rc, out = run_check([str(phpcs), "--standard=.phpcs.xml.dist", rel])
            if rc != 0 and out:
                messages.append(f"[phpcs] {out}")

    elif rel.startswith("theme/src/js/") and rel.endswith(".js"):
        wp_scripts = REPO_ROOT / "node_modules" / ".bin" / "wp-scripts"
        if wp_scripts.is_file():
            rc, out = run_check([str(wp_scripts), "lint-js", rel])
            if rc != 0 and out:
                messages.append(f"[lint-js] {out}")

    elif (rel.startswith("theme/src/css/") or rel.startswith("theme/assets/css/")) and rel.endswith(".css"):
        wp_scripts = REPO_ROOT / "node_modules" / ".bin" / "wp-scripts"
        if wp_scripts.is_file():
            rc, out = run_check([str(wp_scripts), "lint-style", rel])
            if rc != 0 and out:
                messages.append(f"[lint-style] {out}")

    elif rel in ("theme/theme.json",) or (rel.startswith("theme/styles/") and rel.endswith(".json")):
        validator = REPO_ROOT / "scripts" / "validate-theme-json.mjs"
        if validator.is_file() and shutil.which("node"):
            rc, out = run_check(["node", str(validator)])
            if rc != 0 and out:
                messages.append(f"[validate-theme-json] {out}")
        else:
            try:
                data = json.loads(file_path.read_text(encoding="utf-8"))
                if rel == "theme/theme.json" and data.get("version") != 3:
                    messages.append("[theme.json] Expected top-level version: 3")
            except json.JSONDecodeError as exc:
                messages.append(f"[json] Invalid JSON in {rel}: {exc}")

    if messages:
        print("\n".join(messages), file=sys.stderr)

    print("{}")


if __name__ == "__main__":
    main()
