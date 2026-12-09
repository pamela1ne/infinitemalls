#!/usr/bin/env bash
# Local smoke test: key pages must return 200 and no new PHP fatal errors may appear.
set -uo pipefail
cd "$(dirname "$0")"
before=$(docker compose exec -T wordpress sh -c 'grep -c "PHP Fatal" /var/www/html/wp-content/debug.log 2>/dev/null || echo 0')
fail=0
for u in / /shop/ /cart/ /checkout/ /my-account/ /dashboard/ /wp-login.php; do
  code=$(curl -s -o /dev/null -w '%{http_code}' -L "http://localhost:8080$u")
  printf '%-14s %s\n' "$u" "$code"; [ "$code" = 200 ] || fail=1
done
after=$(docker compose exec -T wordpress sh -c 'grep -c "PHP Fatal" /var/www/html/wp-content/debug.log 2>/dev/null || echo 0')
[ "$after" = "$before" ] || { echo "NEW PHP FATAL ERRORS: $((after-before))"; fail=1; }
[ $fail = 0 ] && echo "SMOKE: PASS" || { echo "SMOKE: FAIL"; exit 1; }
