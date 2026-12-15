#!/usr/bin/env bash
# End-to-end checks (Phase 5 checkout, Phase 6 supplier privacy, accounts and isolation) on the LOCAL Docker store (docker/compose.yml). Never touches the live site.
# Prepares test data (two suppliers, COD, test delivery fees), installs the local mail catcher, then runs
# tests/e2e/phase5.js with the system Playwright.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
WP="docker compose -f $ROOT/docker/compose.yml run --rm -q -v $ROOT/docker/seed:/seed:ro --entrypoint php cli -d memory_limit=1024M /usr/local/bin/wp"

# Suites before the consent step run without the cookie banner (as before Phase 8 step 2); consent.js turns it on.
$WP plugin deactivate wp-consent-api woocommerce-google-analytics-integration mailpoet >/dev/null 2>&1 || true

docker exec supermall-wordpress-1 mkdir -p wp-content/mu-plugins
docker cp "$ROOT/docker/seed/mail-capture.php" supermall-wordpress-1:/var/www/html/wp-content/mu-plugins/mail-capture.php
docker exec supermall-wordpress-1 chown -R www-data: wp-content/mu-plugins

$WP eval-file /seed/checkout-test-setup.php >/dev/null
PRODUCTS="$($WP eval-file /seed/phase5-test-setup.php | tail -1)"
echo "Test products: $PRODUCTS"

SM_PRODUCTS="$PRODUCTS" SM_WP="$WP" node "$ROOT/tests/e2e/phase5.js"

# Phase 6 step 0: visitors must not be able to find out who the suppliers are.
python3 -I "$ROOT/tests/e2e/supplier-privacy.py"

# Phase 6: supplier accounts. Fresh random passwords for the local test users on every run.
SM_SUP_PASS="$(openssl rand -hex 16)"
SM_CUS_PASS="$(openssl rand -hex 16)"
SM_CUS_LOGIN="e2e-customer"
$WP user get "$SM_CUS_LOGIN" --field=ID >/dev/null 2>&1 || $WP user create "$SM_CUS_LOGIN" e2e-customer@example.test --role=customer >/dev/null
$WP user update test-supplier-alpha --user_pass="$SM_SUP_PASS" --skip-email >/dev/null
$WP user update "$SM_CUS_LOGIN" --user_pass="$SM_CUS_PASS" --skip-email >/dev/null
SM_SIZED="$($WP eval-file /seed/phase6-test-setup.php | tail -1)"
SM_SIZED="$SM_SIZED" SM_SUP_PASS="$SM_SUP_PASS" SM_CUS_LOGIN="$SM_CUS_LOGIN" SM_CUS_PASS="$SM_CUS_PASS" SM_WP="$WP" node "$ROOT/tests/e2e/phase6.js"

# Phase 6 step 7: two suppliers try to reach each other's products, photos, orders, customers and earnings.
SM_WP="$WP" node "$ROOT/tests/e2e/isolation.js"

# Phase 7: shipping (parcels, tracking, packing slip, delivered), on a fresh two-supplier order each run.
SM_WP="$WP" node "$ROOT/tests/e2e/phase7.js"

# Phase 7 step 4a: refund copies to supplier parts; customer cancellation requests.
SM_WP="$WP" node "$ROOT/tests/e2e/refunds.js"

# Phase 7 step 4b: customer returns with photos, item received, refund.
SM_WP="$WP" node "$ROOT/tests/e2e/returns.js"

# Phase 7 step 5: weekly supplier statements, payouts, deductions, carry-forward, CSV, COD amount on the slip.
SM_WP="$WP" node "$ROOT/tests/e2e/settlements.js"

# Phase 7 step 6: one two-supplier COD order through its whole life (ship, deliver, return, cancel, settle, pay,
# refund after payout), amounts exact to the centavo, every email checked for leaks.
SM_WP="$WP" node "$ROOT/tests/e2e/journey.js"

# Phase 8 step 1: SEO output (titles, descriptions, robots, canonicals, structured data, sitemaps) with Yoast SEO
# active, and a supplier-leak scan of every page, sitemap and structured-data block.
$WP plugin activate wordpress-seo >/dev/null
SM_WP="$WP" node "$ROOT/tests/e2e/seo.js"

# Phase 8 step 2: cookie consent (nothing from Google and no tracking cookie before "Accept"), GA4 events and
# purchase value, withdrawal, checkout after "Reject". Requests leaving localhost are blocked by the test browser.
$WP plugin activate wp-consent-api woocommerce-google-analytics-integration >/dev/null
CONSENT="$($WP eval-file /seed/consent-setup.php | tail -1)"
SM_CONSENT="$CONSENT" SM_WP="$WP" node "$ROOT/tests/e2e/consent.js"

# Phase 8 step 3: marketing emails (MailPoet). Opt-in boxes unticked, confirmation email only after ticking, suppliers
# and admins never subscribed, automations that would skip consent refused, supplier locked out, cookies only with
# consent. MailPoet sends to the local Mailpit catcher (docker compose service "mailpit").
docker compose -f "$ROOT/docker/compose.yml" up -d mailpit >/dev/null 2>&1
$WP plugin activate mailpoet >/dev/null
$WP eval-file /seed/marketing-automations.php >/dev/null
MARKETING="$($WP eval-file /seed/marketing-setup.php | tail -1)"
SM_MARKETING="$MARKETING" SM_WP="$WP" node "$ROOT/tests/e2e/marketing.js"
