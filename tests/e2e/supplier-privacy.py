#!/usr/bin/env python3
"""LOCAL ONLY. Phase 6 step 0 regression check: a visitor must not be able to
find out who the suppliers are.

Anonymous GETs to every Dokan and WP user REST route, the author/store/store-list
URLs, oEmbed, feed and sitemaps, plus the public Dokan AJAX actions. A leak is a
2xx/3xx answer that names a test supplier, or a supplier URL that does not 404.
Expects the local stack seeded by docker/seed/phase5-test-setup.php.
Run: python3 -I tests/e2e/supplier-privacy.py
"""
import json
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE = "http://localhost:8080"
if urllib.parse.urlparse(BASE).hostname not in ("localhost", "127.0.0.1"):
    sys.exit("refusing: this probe is for the local stack only")

SUPPLIER_TEXT = re.compile(r"Alpha Test Supplier|Beta Test Supplier|test-supplier", re.I)
PRODUCT = "/product/android-smartphone-6-7-128gb/"


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


OPENER = urllib.request.build_opener(NoRedirect)


def fetch(path, data=None):
    req = urllib.request.Request(BASE + path, data=data, headers={"User-Agent": "supermall-privacy-probe"})
    try:
        r = OPENER.open(req, timeout=30)
        return r.status, r.headers.get("Location", ""), r.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        return e.code, e.headers.get("Location", ""), e.read().decode("utf-8", "replace")


def fetch_final(path):
    """Follows up to 3 redirects that stay on the local store (Yoast SEO sends the WordPress sitemap URLs to its own,
    Phase 8 step 1). Returns the last answer and the redirect chain."""
    chain = []
    code, loc, body = fetch(path)
    while 300 <= code < 400 and loc and len(chain) < 3:
        target = urllib.parse.urlparse(urllib.parse.urljoin(BASE + path, loc))
        if target.hostname not in ("localhost", "127.0.0.1"):
            break
        chain.append(loc)
        path = target.path + ("?" + target.query if target.query else "")
        code, loc, body = fetch(path)
    return code, loc, body, chain


failures = []


def check(label, ok, detail=""):
    if not ok:
        failures.append(f"{label} {detail}".strip())


# 1. Every GET route in the Dokan namespaces and the WP users routes.
routes = set()
_, _, body = fetch("/wp-json/")
for route, info in json.loads(body).get("routes", {}).items():
    if "GET" in info.get("methods", []) and re.match(r"^/(dokan/v\d|wp/v2/users)", route):
        routes.add(route)
check("route discovery", len(routes) > 50, f"only {len(routes)} routes found")
for route in sorted(routes):
    path = "/wp-json" + re.sub(r"\(\?P<[a-z_]+>[^)]*\)", "2", route)
    code, loc, body = fetch(path)
    check("REST " + path, not (code < 400 and SUPPLIER_TEXT.search(body + loc)), f"answered {code} with supplier data")

# 2. Supplier pages: real and invented suppliers must look the same (404).
for path in ("/?author=2", "/?author=999", "/author/test-supplier-alpha/", "/author/nobody-xyz/",
             "/store/test-supplier-alpha/", "/store/nobody-xyz/", "/store-listing/", "/store-list/",
             "/wp-sitemap-users-1.xml", "/author-sitemap.xml"):
    code, loc, _, chain = fetch_final(path)
    # Supplier names must not appear in a redirect either (e.g. /author/<login>/).
    check("page " + path, code == 404 and not SUPPLIER_TEXT.search(" ".join(chain)), f"answered {code} {loc} via {chain}")

# 3. Pages that stay public must not name a supplier.
for path in (PRODUCT, "/shop/", "/feed/?post_type=product", "/wp-sitemap.xml", "/sitemap_index.xml",
             "/product-sitemap.xml", "/page-sitemap.xml",
             "/wp-json/oembed/1.0/embed?url=" + urllib.parse.quote(BASE + PRODUCT, safe="")):
    code, loc, body, _ = fetch_final(path)
    check("public " + path, code == 200 and not SUPPLIER_TEXT.search(body), f"answered {code}")

# 4. Public Dokan AJAX actions are refused.
for action in ("dokan_seller_listing_search", "dokan_store_product_search_action",
               "dokan_contact_seller", "shop_url", "dokan_pageview"):
    code, _, _ = fetch("/wp-admin/admin-ajax.php", urllib.parse.urlencode({"action": action}).encode())
    check("ajax " + action, code == 403, f"answered {code}")

print(f"routes probed: {len(routes)}")
for f in failures:
    print("FAIL", f)
print("SUPPLIER PRIVACY:", "FAIL" if failures else "PASS")
sys.exit(1 if failures else 0)
