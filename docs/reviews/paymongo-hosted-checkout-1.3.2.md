# Code review: PayMongo Hosted Checkout for WooCommerce 1.3.2

Date: 2026-12-11 · Reviewer: Claude · Source: downloads.wordpress.org, the version active on live
(zip sha256 `afd17cfd22e3333401d23ad3d7cd9ae48d2fbee8e431ee3ce93b5484e16cc2a8`). Read-only review plus local
tests on the Docker store with dummy test keys and a made-up webhook secret. No PayMongo account was used, and
nothing was changed on the live site.

## Verdict
Fit to use **in test mode**, with our Checkout-block connector (core 0.14.0). The money-handling code is careful.
One blocking gap (no block checkout support) is fixed on our side; three minor points are recorded below.

## What was checked
| Area | Finding |
|---|---|
| Card data | Hosted page: the customer pays on PayMongo's site, and no card fields are on our site. ✅ |
| Webhook authenticity | HMAC-SHA256 over `timestamp.body` with the webhook secret, compared with `hash_equals`; test/live signature chosen by mode; empty secret → refuse. ✅ Local: wrong secret → 401, order unchanged. |
| Event belongs to the order | Requires the order's own checkout session / payment intent, or our agent + order ID (+ site URL when present); ignores orders paid with another method. ✅ Local: signed event naming a COD order → ignored. |
| Amount and currency | Paid amount below the order total, or not PHP → order put **on hold** with a note, never completed. ✅ Local: ₱1,000 paid on ₱1,592 → on-hold, not paid. |
| Duplicates / races | Per-order lock for paid events; event IDs stored on the order; replay ignored; busy lock → 503 so PayMongo retries. ✅ Local: same event twice → one status change, no duplicate emails. |
| Failed payments | Never downgrades processing / completed / on-hold / cancelled orders. ✅ |
| Secrets | Keys can come from `wp-config.php` constants (preferred for live keys); masked in settings; "reveal" needs `manage_woocommerce` + nonce; signature values and payloads not logged. ✅ Local: dummy secret key not found in any log. |
| Admin actions | Verify payment / full refund order actions check `edit_shop_order` + nonce. ✅ |
| SQL | Lock helpers use `$wpdb->prepare`. ✅ |
| HPOS | Uses WooCommerce order APIs only (no post meta), but does not declare HPOS compatibility; WooCommerce 11.3.1 reports no conflict. ⚠️ minor |
| **Checkout block** | **No Checkout block integration** → the gateway is available on the server but cannot be shown in the block checkout this store uses (Store API cart: `cod, paymongo_hcp`; block registry: `cod`). ❌ → fixed by `Supermall\Payments\PayMongoBlocks` (registers the method; payment still runs the plugin's own `process_payment()` via WooCommerce's legacy-gateway path). |

## Minor points (no action now)
1. `payment.failed` handling does not take the per-order lock (paid events do). A failed and a paid event for the
   same order arriving at the same moment could, in theory, leave a paid order marked failed. Very unlikely;
   the admin "Verify payment" action can repair it. Report to the plugin authors if seen.
2. No HPOS compatibility declaration (see above). Cosmetic today.
3. Settings to leave **off**: "Pass on Fees" (adds PayMongo's fee to the customer's total; a pricing decision for
   the owner) and "Send Email Receipt" (PayMongo would send a second receipt besides ours).

## Not tested (needs the owner's PayMongo test keys)
Creating a real checkout session, the redirect to PayMongo's page, a real GCash/card test payment and PayMongo's
own webhook delivery to the live site (which is in Coming Soon mode; to be checked first).

## Found while testing (for Phase 7)
An underpaid order put on hold still sends the suppliers their "new order" email (Dokan sends it on
pending → on-hold). Suppliers must only fulfil orders in "Processing"; Phase 7 should make that explicit.
