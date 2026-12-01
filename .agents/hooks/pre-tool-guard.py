#!/usr/bin/env python3
"""Antigravity PreToolUse guard for security, architecture, and hook integrity."""

import json
import re
import sys
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parents[2]

SECRET_PATTERNS = [
    re.compile(r"AKIA[0-9A-Z]{16}"),
    re.compile(r"sk_live_[0-9a-zA-Z]{16,}"),
    re.compile(r"ghp_[0-9a-zA-Z]{20,}"),
    re.compile(r"-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----"),
    re.compile(r"WP_DEBUG_DISPLAY\s*,\s*true", re.IGNORECASE),
]

FORBIDDEN_JS_IMPORTS = re.compile(
    r"""(?:from\s+['"]|require\(\s*['"])(?:jquery|react|react-dom|vue|zod|yup)(?:['"/])""",
    re.IGNORECASE,
)

URL_SUBSTRING_CHECK = re.compile(
    r"""(?:\burl\b|\$schema|\bhref\b|\bredirect|\borigin\b|\bendpoint\b).*"""
    r"""\.(?:includes|indexOf)\(\s*['"][^'"]*(?:://|\.)[^'"]+['"]\)"""
    r"""|\.(?:includes|indexOf)\(\s*['"](?:https?://|[a-z0-9-]+\.(?:com|org|net|io|dev|gov|edu|co|uk|in)\b)""",
    re.IGNORECASE,
)


def emit(decision: str, reason: str = "") -> None:
    payload = {"decision": decision}
    if reason:
        payload["reason"] = reason
    print(json.dumps(payload))


def check_command(args: dict) -> None:
    cmd = str(args.get("CommandLine") or "")
    if re.search(r"\bgit\s+(?:commit|push|merge)\b.*--no-verify\b", cmd):
        emit(
            "deny",
            "Blocked: bypassing git hooks with --no-verify violates Atlas quality gates (AGENTS.md §5).",
        )
        return
    if re.search(r"\b(?:DROP\s+(?:DATABASE|TABLE)|TRUNCATE\s+TABLE)\b", cmd, re.IGNORECASE):
        emit(
            "ask",
            "Confirmation required: destructive SQL operation detected in command.",
        )
        return
    emit("allow")


def check_file_edit(args: dict) -> None:
    raw_path = str(args.get("Path") or "")
    content = str(args.get("Content") or args.get("Replacement") or "")
    if not raw_path:
        emit("allow")
        return

    try:
        rel = Path(raw_path).resolve().relative_to(REPO_ROOT)
        rel_posix = rel.as_posix()
    except ValueError:
        emit("allow")
        return

    for pat in SECRET_PATTERNS:
        if pat.search(content):
            emit(
                "deny",
                "Security block: potential hardcoded secret, private key, or WP_DEBUG_DISPLAY=true detected.",
            )
            return

    if rel_posix.startswith("theme/") and rel_posix.endswith(".php"):
        if re.search(r"""['"]permission_callback['"]\s*=>\s*['"]__return_true['"]""", content):
            emit(
                "ask",
                "Security check: permission_callback => '__return_true' detected. Confirm this endpoint is intentionally public read-only (AGENTS.md §2).",
            )
            return
        if re.search(r"\$wpdb->query\s*\(\s*[\"'].*\$(?!wpdb)", content):
            emit(
                "ask",
                "Security check: possible un-prepared $wpdb->query() interpolation detected. Use $wpdb->prepare() (AGENTS.md §2).",
            )
            return

    if rel_posix.endswith((".js", ".mjs", ".cjs")):
        if rel_posix.startswith("theme/src/js/") and FORBIDDEN_JS_IMPORTS.search(content):
            emit(
                "deny",
                "Architecture block: Zero-KB JS baseline forbids jQuery/React/Vue/Zod/Yup (AGENTS.md §3).",
            )
            return
        if URL_SUBSTRING_CHECK.search(content):
            emit(
                "ask",
                "Security check (CodeQL): avoid substring matching (.includes/.indexOf) on URLs or hosts. Parse with new URL() and check exact protocol/hostname (AGENTS.md §2).",
            )
            return

    if (rel_posix.startswith("theme/parts/") or rel_posix.startswith("theme/templates/")) and rel_posix.endswith(".html"):
        if "<!-- wp:html -->" in content:
            emit(
                "ask",
                "i18n check: raw <!-- wp:html --> blocks in .html parts/templates cannot run gettext. Extract translatable UI into theme/patterns/*.php (AGENTS.md §4).",
            )
            return

    emit("allow")


def main() -> None:
    try:
        payload = json.load(sys.stdin)
    except Exception:
        emit("allow")
        return

    tool_call = payload.get("toolCall") or {}
    name = str(tool_call.get("name") or "")
    args = tool_call.get("args") or {}

    if name == "run_command":
        check_command(args)
    elif name in ("write_file", "edit_file"):
        check_file_edit(args)
    else:
        emit("allow")


if __name__ == "__main__":
    main()
