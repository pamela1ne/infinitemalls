#!/usr/bin/env bash
# Builds the theme release ZIP: minifies CSS, then zips themes/supermall.
# Usage: scripts/build-theme.sh OUTPUT_DIR
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:?output directory required}"
THEME="$ROOT/themes/supermall"
VERSION="$(sed -n 's/^Version: //p' "$THEME/style.css")"
for NAME in theme product commerce; do
	npx --yes lightningcss-cli@1.33.0 --minify --targets '>= 0.5%' "$THEME/assets/css/$NAME.css" -o "$THEME/assets/css/$NAME.min.css"
done
mkdir -p "$OUT"
rm -f "$OUT/supermall-theme-$VERSION.zip"
(cd "$ROOT/themes" && zip -qr "$OUT/supermall-theme-$VERSION.zip" supermall -x '*.DS_Store')
sha256sum "$OUT/supermall-theme-$VERSION.zip"
