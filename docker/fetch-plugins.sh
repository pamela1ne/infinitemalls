#!/usr/bin/env bash
# Downloads the plugin versions that run on the live site into docker/plugins-cache.
set -euo pipefail
cd "$(dirname "$0")"
mkdir -p plugins-cache
for p in woocommerce:11.3.2 dokan-lite:5.3.8 two-factor:0.17.0 wordpress-seo:29.1 wp-consent-api:2.1.0 complianz-gdpr:7.5.9 woocommerce-google-analytics-integration:2.5.1; do
  slug=${p%%:*}; ver=${p##*:}
  [ -d "plugins-cache/$slug" ] && continue
  curl -fsS -o "plugins-cache/$slug.zip" "https://downloads.wordpress.org/plugin/$slug.$ver.zip"
  unzip -q "plugins-cache/$slug.zip" -d plugins-cache && rm "plugins-cache/$slug.zip"
done
