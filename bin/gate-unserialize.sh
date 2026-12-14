#!/usr/bin/env bash
# CI gate (report §3 rule 11): plugin code never unserializes anything.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd -P)"
if grep -rnE '\b(maybe_)?unserialize[[:space:]]*\(' "$ROOT/src" "$ROOT/includes" "$ROOT/mg-multilang.php" "$ROOT/uninstall.php"; then
	echo "unserialize() found in plugin code." >&2
	exit 1
fi
echo "unserialize gate: clean"
