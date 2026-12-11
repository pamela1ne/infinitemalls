#!/usr/bin/env bash
# End-to-end checks (Phase 5 checkout, Phase 6 supplier privacy) on the LOCAL Docker store (docker/compose.yml). Never touches the live site.
# Prepares test data (two suppliers, COD, test delivery fees), installs the local mail catcher, then runs
# tests/e2e/phase5.js with the system Playwright.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
WP="docker compose -f $ROOT/docker/compose.yml run --rm -q -v $ROOT/docker/seed:/seed:ro --entrypoint php cli -d memory_limit=1024M /usr/local/bin/wp"

docker exec supermall-wordpress-1 mkdir -p wp-content/mu-plugins
docker cp "$ROOT/docker/seed/mail-capture.php" supermall-wordpress-1:/var/www/html/wp-content/mu-plugins/mail-capture.php
docker exec supermall-wordpress-1 chown -R www-data: wp-content/mu-plugins

$WP eval-file /seed/checkout-test-setup.php >/dev/null
PRODUCTS="$($WP eval-file /seed/phase5-test-setup.php | tail -1)"
echo "Test products: $PRODUCTS"

SM_PRODUCTS="$PRODUCTS" SM_WP="$WP" node "$ROOT/tests/e2e/phase5.js"

# Phase 6 step 0: visitors must not be able to find out who the suppliers are.
python3 -I "$ROOT/tests/e2e/supplier-privacy.py"
