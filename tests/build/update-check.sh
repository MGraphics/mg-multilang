#!/usr/bin/env bash
# Unpacks a built GitHub package into a fresh WordPress (SQLite, no database server) and runs its
# update check against a release fixture with a Markdown body (tests/build/update-check.php).
# Usage: tests/build/update-check.sh <mg-multilang-x.y.z.zip>
# SQLITE_ZIP may point at a downloaded sqlite-database-integration.zip; otherwise it is downloaded.
set -euo pipefail
ZIP="$(cd "$(dirname "$1")" && pwd)/$(basename "$1")"
HERE="$(cd "$(dirname "$0")" && pwd)"
WP="$(mktemp -d)"
trap 'rm -rf -- "$WP"' EXIT

LIST="$(unzip -l "$ZIP" | awk '{print $NF}')"
for f in lib/plugin-update-checker/vendor/Parsedown.php lib/plugin-update-checker/vendor/PucReadmeParser.php lib/plugin-update-checker/load-v5p7.php includes/class-updater.php readme.txt LICENSE languages/mg-multilang-pl_PL.mo; do
	grep -qx "mg-multilang/$f" <<<"$LIST" || { echo "FAIL $f is missing from $ZIP"; exit 1; }
done
for f in vendor/autoload.php tests/phpunit/bootstrap.php composer.json package.json .env.test bin/setup-test-env.sh; do
	if grep -qx "mg-multilang/$f" <<<"$LIST"; then echo "FAIL development file $f is in $ZIP"; exit 1; fi
done
if grep -q '^mg-multilang/\.test-env/' <<<"$LIST"; then echo "FAIL the test environment is in $ZIP"; exit 1; fi

wp core download --path="$WP" --quiet --skip-content
mkdir -p "$WP/wp-content/plugins" "$WP/wp-content/themes" "$WP/wp-content/database"
SQLITE="${SQLITE_ZIP:-$WP/sqlite.zip}"
[ -s "$SQLITE" ] || curl -sSLf -o "$SQLITE" https://downloads.wordpress.org/plugin/sqlite-database-integration.zip
unzip -q "$SQLITE" -d "$WP/wp-content/plugins"
IMPL="$WP/wp-content/plugins/sqlite-database-integration"
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#${IMPL}#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" "$IMPL/db.copy" > "$WP/wp-content/db.php"
wp config create --path="$WP" --dbname=build --dbuser=x --dbpass=x --skip-check --quiet \
	--extra-php <<<"define( 'DB_DIR', '$WP/wp-content/database/' ); define( 'DB_FILE', 'build.sqlite' );"
wp core install --path="$WP" --url=http://example.test --title=Build --admin_user=admin --admin_password=x --admin_email=a@example.test --skip-email --quiet
unzip -q "$ZIP" -d "$WP/wp-content/plugins"
wp plugin activate mg-multilang --path="$WP" --quiet
MGML_RELEASE_FIXTURE="$HERE/fixtures/github-release.json" wp eval-file "$HERE/update-check.php" --path="$WP"
