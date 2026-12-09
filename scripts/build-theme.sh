#!/usr/bin/env bash
# Builds the theme release ZIP: minifies CSS, then zips themes/supermall.
# Usage: scripts/build-theme.sh OUTPUT_DIR
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:?output directory required}"
THEME="$ROOT/themes/supermall"
VERSION="$(sed -n 's/^Version: //p' "$THEME/style.css")"
npx --yes lightningcss-cli@1.33.0 --minify --targets '>= 0.5%' "$THEME/assets/css/theme.css" -o "$THEME/assets/css/theme.min.css"
mkdir -p "$OUT"
rm -f "$OUT/supermall-theme-$VERSION.zip"
(cd "$ROOT/themes" && zip -qr "$OUT/supermall-theme-$VERSION.zip" supermall -x '*.DS_Store')
sha256sum "$OUT/supermall-theme-$VERSION.zip"
