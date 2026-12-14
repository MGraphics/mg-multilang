#!/usr/bin/env bash
# Builds a disposable WordPress test environment without Docker or MySQL:
# WordPress core + the SQLite Database Integration drop-in.
#
#   bin/setup-test-env.sh [--reset] [env-dir] [wp-version]
#
# env-dir defaults to .test-env/ in the plugin folder (ignored by git). It must be a
# folder named .test-env or mg-multilang-env, so a typo can never point --reset at a
# real directory. --reset deletes only the WordPress copies inside it (tests/, site/)
# and keeps the downloads.
#
# Creates:
#   <env-dir>/tests/wordpress      core for the PHPUnit WP test suite
#   <env-dir>/wp-tests-config.php  config used by tests/phpunit/bootstrap.php
#   <env-dir>/site/                core for Playwright, served by bin/serve-e2e.sh
# and records the path in .env.test (ignored by git).
set -euo pipefail

RESET=0
if [ "${1:-}" = "--reset" ]; then
	RESET=1
	shift
fi
PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd -P)"
ENV_DIR="${1:-$PLUGIN_DIR/.test-env}"
WP_VERSION="${2:-7.2}"

case "$(basename "$ENV_DIR")" in
	.test-env | mg-multilang-env) ;;
	*)
		echo "Refusing: the environment folder must be named .test-env or mg-multilang-env (got $ENV_DIR)." >&2
		exit 2
		;;
esac
mkdir -p "$ENV_DIR"
ENV_DIR="$(cd "$ENV_DIR" && pwd -P)"

if [ "$RESET" = 1 ]; then
	HERE="$(pwd -P)"
	case "$HERE/" in
		"$ENV_DIR"/tests/* | "$ENV_DIR"/site/*)
			echo "Refusing to reset: the current directory is inside the environment." >&2
			exit 2
			;;
	esac
	for sub in tests site; do
		target="$ENV_DIR/$sub"
		# Delete only real directories directly inside the environment, never a link.
		if [ -d "$target" ] && [ ! -L "$target" ] && [ "$(dirname "$target")" = "$ENV_DIR" ]; then
			rm -rf -- "$target"
		fi
	done
fi
DL="$ENV_DIR/downloads"
mkdir -p "$DL"

fetch() { [ -s "$2" ] || curl -sSLf -o "$2" "$1"; }
fetch "https://downloads.wordpress.org/release/wordpress-${WP_VERSION}.zip" "$DL/wordpress-${WP_VERSION}.zip"
fetch "https://downloads.wordpress.org/plugin/sqlite-database-integration.zip" "$DL/sqlite.zip"

install_core() { # $1 = target dir
	local target="$1"
	if [ ! -f "$target/wp-settings.php" ]; then
		local tmp
		tmp="$(mktemp -d "$DL/unz.XXXXXX")"
		unzip -q "$DL/wordpress-${WP_VERSION}.zip" -d "$tmp"
		mkdir -p "$(dirname "$target")"
		mv "$tmp/wordpress" "$target"
		rmdir "$tmp"
	fi
	if [ ! -d "$target/wp-content/plugins/sqlite-database-integration" ]; then
		unzip -q "$DL/sqlite.zip" -d "$target/wp-content/plugins"
	fi
	local impl="$target/wp-content/plugins/sqlite-database-integration"
	sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#${impl}#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
		"$impl/db.copy" > "$target/wp-content/db.php"
	mkdir -p "$target/wp-content/database"
}

# PHPUnit core.
install_core "$ENV_DIR/tests/wordpress"
cat > "$ENV_DIR/wp-tests-config.php" <<PHP
<?php
define( 'ABSPATH', '$ENV_DIR/tests/wordpress/' );
define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );
define( 'DB_NAME', 'wp_tests' );
define( 'DB_USER', 'root' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', 'localhost' );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );
define( 'DB_DIR', '$ENV_DIR/tests/wordpress/wp-content/database/' );
define( 'DB_FILE', 'tests.sqlite' );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
\$table_prefix = 'wptests_';
PHP

# Playwright site.
install_core "$ENV_DIR/site"
ln -sfn "$PLUGIN_DIR" "$ENV_DIR/site/wp-content/plugins/mg-multilang"
echo "MG_MULTILANG_TEST_ENV=$ENV_DIR" > "$PLUGIN_DIR/.env.test"
echo "Test environment ready in $ENV_DIR"
