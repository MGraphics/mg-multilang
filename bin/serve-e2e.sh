#!/usr/bin/env bash
# Serves a fresh WordPress (SQLite, no Docker) with the plugin for Playwright.
#
#   bin/serve-e2e.sh [port]
#
# Needs the environment from bin/setup-test-env.sh. Every start recreates the site
# database (one file inside the environment) and seeds it with tests/e2e/seed.php.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd -P)"
PORT="${1:-${E2E_PORT:-8899}}"
ENV_DIR="${MG_MULTILANG_TEST_ENV:-}"
if [ -z "$ENV_DIR" ] && [ -f "$ROOT/.env.test" ]; then
	ENV_DIR="$(sed -n 's/^MG_MULTILANG_TEST_ENV=//p' "$ROOT/.env.test")"
fi
SITE="$ENV_DIR/site"
if [ ! -f "$SITE/wp-settings.php" ]; then
	echo "No test environment: run bin/setup-test-env.sh first." >&2
	exit 1
fi
URL="http://127.0.0.1:$PORT"
DB_DIR="$SITE/wp-content/database"
mkdir -p "$DB_DIR"

cat > "$SITE/wp-config.php" <<PHP
<?php
define( 'DB_NAME', 'e2e' );
define( 'DB_USER', 'root' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', 'localhost' );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );
define( 'DB_DIR', '$DB_DIR/' );
define( 'DB_FILE', 'e2e.sqlite' );
define( 'WP_HOME', '$URL' );
define( 'WP_SITEURL', '$URL' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_DEBUG_LOG', '$ENV_DIR/e2e-debug.log' );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
\$table_prefix = 'wp_';
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
PHP

# A fresh database file on every start (only this one file is removed).
rm -f -- "$DB_DIR/e2e.sqlite"
WP=(wp --path="$SITE" --url="$URL" --skip-themes=ipsum)
"${WP[@]}" core install --title="HBGO" --admin_user=admin --admin_password=admin --admin_email=admin@example.org --skip-email >/dev/null 2>&1
"${WP[@]}" theme activate twentytwentyfive >/dev/null 2>&1
"${WP[@]}" rewrite structure '/%postname%/' >/dev/null 2>&1
"${WP[@]}" plugin activate mg-multilang >/dev/null 2>&1
"${WP[@]}" eval-file "$ROOT/tests/e2e/seed.php" 2>/dev/null
mkdir -p "$SITE/.well-known"
printf '[{"relation":["delegate_permission/common.handle_all_urls"]}]\n' > "$SITE/.well-known/assetlinks.json"

echo "Serving $URL"
exec php -S "127.0.0.1:$PORT" -t "$SITE" "$ROOT/tests/e2e/router.php"
