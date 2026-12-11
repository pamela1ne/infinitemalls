#!/usr/bin/env bash
# Builds the supermall-core release ZIP (runtime files only: no vendor/ or tests/).
# Usage: scripts/build-plugin.sh OUTPUT_DIR
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:?output directory required}"
VERSION="$(sed -n "s/.*define( 'SUPERMALL_CORE_VERSION', '\(.*\)' );/\1/p" "$ROOT/plugins/supermall-core/supermall-core.php")"
mkdir -p "$OUT"
rm -f "$OUT/supermall-core-$VERSION.zip"
(cd "$ROOT/plugins" && zip -qr "$OUT/supermall-core-$VERSION.zip" supermall-core/supermall-core.php supermall-core/src supermall-core/templates supermall-core/assets supermall-core/readme.txt)
sha256sum "$OUT/supermall-core-$VERSION.zip"
