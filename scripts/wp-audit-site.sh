#!/usr/bin/env bash
#
# wp-audit-site.sh — start a throw-away REAL WordPress site with this theme and
# sample content, for the axe and Lighthouse audits (CI job "wp-audits").
#
# No Docker and no extra downloads: WordPress core comes from Composer
# (vendor/roots/wordpress-no-content), the content is seeded by
# scripts/wp-audit-seed.php through core's own APIs, and PHP's built-in server
# serves it.
#
# Database: MySQL when WP_AUDIT_DB_HOST is set (CI), otherwise SQLite through
# the SQLite integration plugin that WordPress Studio ships (local runs; set
# WP_AUDIT_SQLITE_PLUGIN or let the script find it). Your Studio site is never
# opened or modified.
#
# USAGE:   scripts/wp-audit-site.sh start   # prints the URL, keeps running in the background
#          scripts/wp-audit-site.sh stop
#
# Env: WP_AUDIT_PORT (8890), WP_AUDIT_DIR (temp dir), WP_AUDIT_DB_HOST/_NAME/_USER/_PASSWORD.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
PORT="${WP_AUDIT_PORT:-8890}"
SITE="${WP_AUDIT_DIR:-${TMPDIR:-/tmp}/atlas-wp-audit-site}"
SITE="${SITE%/}"
PID_FILE="${SITE}.pid"
URL="http://127.0.0.1:${PORT}"
CORE="${REPO_ROOT}/vendor/roots/wordpress-no-content"

stop() {
	if [[ -f "${PID_FILE}" ]]; then
		kill "$(cat "${PID_FILE}")" 2>/dev/null || true
		rm -f "${PID_FILE}"
	fi
}

if [[ "${1:-start}" == "stop" ]]; then
	stop
	echo "Stopped ${URL}"
	exit 0
fi

[[ -f "${CORE}/wp-includes/version.php" ]] || { echo "ERROR: run composer install first (no ${CORE})." >&2; exit 1; }
[[ -f "${REPO_ROOT}/theme/build/navigation.js" ]] || { echo "ERROR: run npm run build first (no theme/build)." >&2; exit 1; }

stop
rm -rf "${SITE}"
mkdir -p "${SITE}"
cp -R "${CORE}/." "${SITE}/"
mkdir -p "${SITE}/wp-content/themes" "${SITE}/wp-content/plugins" "${SITE}/wp-content/uploads"
ln -s "${REPO_ROOT}/theme" "${SITE}/wp-content/themes/atlas-theme"

if [[ -n "${WP_AUDIT_DB_HOST:-}" ]]; then
	DB_SETUP="define( 'DB_NAME', '${WP_AUDIT_DB_NAME:-wordpress_audit}' );
define( 'DB_USER', '${WP_AUDIT_DB_USER:-root}' );
define( 'DB_PASSWORD', '${WP_AUDIT_DB_PASSWORD:-}' );
define( 'DB_HOST', '${WP_AUDIT_DB_HOST}' );"
	echo "Database: MySQL at ${WP_AUDIT_DB_HOST}"
else
	PLUGIN="${WP_AUDIT_SQLITE_PLUGIN:-}"
	if [[ -z "${PLUGIN}" ]]; then
		for base in "${HOME}/Studio" "${HOME}/Developer" "${HOME}/Sites"; do
			[[ -d "${base}" ]] || continue
			PLUGIN="$(find "${base}" -maxdepth 5 -type d -path '*wp-content/mu-plugins/sqlite-database-integration' 2>/dev/null | head -1)"
			[[ -n "${PLUGIN}" ]] && break
		done
	fi
	[[ -n "${PLUGIN}" && -f "${PLUGIN}/db.copy" ]] || { echo "ERROR: set WP_AUDIT_DB_HOST (MySQL) or WP_AUDIT_SQLITE_PLUGIN." >&2; exit 1; }
	mkdir -p "${SITE}/wp-content/mu-plugins" "${SITE}/wp-content/database"
	cp -R "${PLUGIN}" "${SITE}/wp-content/mu-plugins/sqlite-database-integration"
	sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#${SITE}/wp-content/mu-plugins/sqlite-database-integration#" \
		-e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
		"${PLUGIN}/db.copy" > "${SITE}/wp-content/db.php"
	DB_SETUP="define( 'DB_NAME', 'audit' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', '' );
define( 'DB_DIR', '${SITE}/wp-content/database/' );
define( 'DB_FILE', 'audit.sqlite' );"
	echo "Database: SQLite (${PLUGIN})"
fi

cat > "${SITE}/wp-config.php" <<PHP
<?php
${DB_SETUP}
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
\$table_prefix = 'wp_';
define( 'WP_HOME', '${URL}' );
define( 'WP_SITEURL', '${URL}' );
// Production-like: the theme enforces its CSP and serves minified modules.
define( 'WP_ENVIRONMENT_TYPE', 'production' );
define( 'WP_DEBUG', false );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'AUTH_KEY', 'audit' ); define( 'SECURE_AUTH_KEY', 'audit' ); define( 'LOGGED_IN_KEY', 'audit' ); define( 'NONCE_KEY', 'audit' );
define( 'AUTH_SALT', 'audit' ); define( 'SECURE_AUTH_SALT', 'audit' ); define( 'LOGGED_IN_SALT', 'audit' ); define( 'NONCE_SALT', 'audit' );
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
require_once ABSPATH . 'wp-settings.php';
PHP

# Pretty permalinks on the built-in server: real files are served as is,
# everything else goes to WordPress.
cat > "${SITE}/router.php" <<'PHP'
<?php
$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( '/' !== $path && is_file( __DIR__ . $path ) && ! str_ends_with( $path, '.php' ) ) {
	return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/index.php';
PHP

WP_AUDIT_URL="${URL}" php "${SCRIPT_DIR}/wp-audit-seed.php" "${SITE}"

# Several workers so Lighthouse's parallel asset requests are not queued.
PHP_CLI_SERVER_WORKERS=4 nohup php -S "127.0.0.1:${PORT}" -t "${SITE}" "${SITE}/router.php" > "${SITE}.log" 2>&1 &
echo $! > "${PID_FILE}"
for _ in $(seq 1 50); do
	curl -fs -o /dev/null "${URL}/" && { echo "WordPress audit site ready: ${URL}"; exit 0; }
	sleep 0.2
done
echo "ERROR: the site did not start; see ${SITE}.log" >&2
tail -20 "${SITE}.log" >&2 || true
exit 1
