#!/usr/bin/env bash
# Builds the release packages into build/:
#   mg-multilang-<version>.zip         GitHub release (with the update checker, Update URI header)
#   mg-multilang-<version>-wporg.zip   WordPress.org (no update checker, no Update URI)
# Both unpack to a folder named mg-multilang/.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
VERSION="$(sed -n 's/^ \* Version: *//p' "$ROOT/mg-multilang.php" | head -1 | tr -d '[:space:]')"
STABLE="$(sed -n 's/^Stable tag: *//p' "$ROOT/readme.txt" | head -1 | tr -d '[:space:]')"
CONST="$(sed -n "s/^define( 'MG_MULTILANG_VERSION', '\([^']*\)' );/\1/p" "$ROOT/mg-multilang.php")"
if [ "$VERSION" != "$STABLE" ] || [ "$VERSION" != "$CONST" ]; then
	echo "Version mismatch: header $VERSION, readme Stable tag $STABLE, MG_MULTILANG_VERSION $CONST" >&2
	exit 1
fi
OUT="$ROOT/build"
# Only the build/ folder inside this checkout is ever removed.
if [ -d "$OUT" ] && [ ! -L "$OUT" ]; then
	rm -rf -- "$OUT"
fi
mkdir -p "$OUT/github" "$OUT/wporg"

rsync -a --exclude-from="$ROOT/.distignore" "$ROOT/" "$OUT/github/mg-multilang/"
rsync -a "$OUT/github/mg-multilang/" "$OUT/wporg/mg-multilang/"

# WordPress.org: updates come from WordPress.org itself.
WP="$OUT/wporg/mg-multilang"
rm -rf "$WP/lib" "$WP/includes"
sed -i.bak -e '/^ \* Update URI:/d' -e '/github-build:start/,/github-build:end/d' "$WP/mg-multilang.php"
rm -f "$WP/mg-multilang.php.bak"
if grep -R -n -i -E 'update uri|plugin-update-checker|PucFactory|github-build' "$WP" --include='*.php'; then
	echo "The WordPress.org build still contains update-checker code." >&2
	exit 1
fi

# Nothing from a developer machine may ship.
if grep -R -n -E '/Users/|/home/[a-z]|\.test-env|MG_MULTILANG_TEST_ENV' "$OUT/github" "$OUT/wporg" --include='*.php' --include='*.js' --include='*.json' --include='*.txt'; then
	echo "The package contains local paths." >&2
	exit 1
fi

( cd "$OUT/github" && zip -qr "../mg-multilang-$VERSION.zip" mg-multilang )
( cd "$OUT/wporg" && zip -qr "../mg-multilang-$VERSION-wporg.zip" mg-multilang )
echo "$OUT/mg-multilang-$VERSION.zip"
echo "$OUT/mg-multilang-$VERSION-wporg.zip"
