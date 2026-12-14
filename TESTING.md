# TESTING.md: test strategy, cases and results

## Strategy
| Layer | Tool | Runs |
|---|---|---|
| Static analysis | PHPCS (WordPress standard), PHPStan L6+, ESLint/Stylelint | Every commit (CI) |
| Unit | PHPUnit (pure logic: pricing, rates, settlements, ETA) | Every commit |
| Integration | PHPUnit + WordPress test suite with WooCommerce + Dokan in Docker | Every PR |
| **Supplier isolation** | PHPUnit + REST/HTTP tests: supplier A vs supplier B for every supplier-facing endpoint/screen | Every PR, mandatory |
| End-to-end | Playwright: browse → cart → checkout (sandbox) → supplier ships → customer tracks → return → settlement | Before each deploy |
| Payments | PayMongo **sandbox**: success, failure, expiry, duplicate webhook, bad signature, partial refund | Phase 5, before live |
| Accessibility | axe-core in Playwright + manual keyboard/screen-reader pass | Phases 3–4, 9 |
| Performance | Lighthouse CI (mobile), WebPageTest, query monitor on seeded catalogue (500 → 20,000 products) | Phases 4, 9 |
| Security | Isolation suite, nonce/capability audit, dependency audit, WPScan-style review, OWASP checklist | Phase 9 |

Seed data: generated catalogue (500 and 20,000 products, 5–50 suppliers, variations,
images) and synthetic customers/orders. **No real customer data in test environments.**

## Standing test cases (grow each phase)
| ID | Case | Expected |
|---|---|---|
| ISO-1 | Supplier A requests supplier B's product/order/shipment/settlement by ID (UI, REST, AJAX) | 403/404, nothing leaked |
| ISO-2 | Supplier edits retail price via form tampering or REST | Rejected server-side, audit-logged |
| ISO-3 | Supplier views order | Sees name, phone, shipping address only; no email/payment |
| PAY-1 | Same webhook delivered twice | Processed once |
| PAY-2 | Webhook with invalid signature | Rejected, logged |
| ORD-1 | Cart with 3 suppliers | 1 payment, 1 customer order, 3 sub-orders, 3 shipments |
| ORD-2 | One of 3 shipments cancelled | Partial refund, others unaffected, settlement excludes it |

## Results
### Phase 1: 2026-12-09
| Check | Result |
|---|---|
| Site status via connector | ✅ Premium monthly, Simple, Coming Soon, WP 7.2, PHP 8.4.28 |
| Plugin management | ⛔ Requires Atomic transfer (pending, owner action) |
| Docker daemon in container | ✅ Starts; `wordpress:php8.3-apache` pulled |
| GitHub via git | ✅ (`git ls-remote` to getdokan/dokan) |
| Packagist / npm | ✅ |
| WordPress.org downloads | ⛔ Blocked by network policy |
| PayMongo / Xendit API from container | ⛔ Blocked (sandbox tests will run from the site) |
No application code exists yet, so there are no functional tests.

### Phase 2: 2026-12-09
| Check | Where | Result |
|---|---|---|
| Unit tests (runner order/once, failure stop + retry, lock + stale lock, duplicate IDs, Woo baseline diff/idempotent, Dokan key merge) | local | ✅ 6 tests, 28 assertions |
| PHPCS (WordPress standard) | local | ✅ clean |
| PHPStan | — | ⛔ not run (package blocked; planned in CI) |
| Activation applies both migrations; values read back via WooCommerce/Dokan APIs (₱1,234.50, PH only, manual supplier approval, vendor email/phone hidden) | local Docker | ✅ |
| Re-run is a no-op; owner's later manual change is preserved | local Docker | ✅ |
| Status page renders with change history | local Docker | ✅ |
| Smoke: /, shop, cart, checkout, my-account, dashboard, login = 200, no new fatals | local Docker | ✅ |
| 0.1.1 first build | local Docker | ❌ fatal (undefined method). Fixed before deploy, smoke test added |
| Live: migrations applied, no failures; HPOS on; limits recorded | live PHP log | ✅ |
| Live: no PHP errors after deploy | live PHP log | ✅ |
| Live storefront visual check | — | Not possible: site is Coming Soon to signed-out visitors and blocked from Claude's workspace |

### Phase 3: 2026-12-09
| Check | Where | Result |
|---|---|---|
| Homepage sections (hero, promos, categories, Flash Deals + countdown, Featured, Best Sellers, New Arrivals) | local Docker, 40 demo products | ✅ |
| Empty sections hide themselves (no products) | local Docker | ✅ |
| Mega menu keyboard: opens, focus inside, Esc closes, focus returns, aria-expanded resets (375 px & 1280 px) | local, Playwright | ✅ (after fix: desktop focused a hidden close button) |
| No horizontal overflow; sticky header; bottom nav on mobile only | local, Playwright | ✅ |
| Add to cart updates mini-cart badge | local, Playwright | ✅ |
| Shop, category, product, search (`post_type=product`, 2 hits for "fan"), cart, 404 render, no JS errors | local, Playwright | ✅ |
| Contrast: text pairs ≥ 4.5:1 (lowest 5.07); focus indicator ≥ 3:1 on light & dark | computed | ✅ (focus ring failed at 1.9:1 → fixed in theme 0.1.1, re-tested) |
| Asset budget: storefront JS 3.3 KB, CSS 16.6 KB, 0 font files | local | ✅ |
| Smoke test, PHPCS (plugin + theme), unit tests | local | ✅ |
| Live: plugin 0.2.0 + theme 0.1.0/0.1.1 deployed; no PHP errors, no 5xx; owner's `/` = 200 | live logs | ✅ |
| Live visual check | — | Not possible from Claude's workspace (Coming Soon, host blocked). Owner to preview |
| Live version status line | live PHP log | ⚠️ not logged for 0.1.1/0.2.0 (host filters notices); Phase 9 |
| Theme 0.2.0 redesign: menu keyboard test (375/1280), no overflow, no JS errors, sticky header, Urbanist loads (`document.fonts.check`) | local, Playwright | ✅ |
| Theme 0.2.0 contrast: white/violet 5.36, violet/white 5.36, violet/light-violet 4.63, muted/white 5.17, muted/grey 4.72, red/white 5.29, ink/yellow 15.9 | computed | ✅ |
| Theme 0.2.0 live: no PHP errors, no 404/5xx | live logs | ✅ |

### Phase 4: 2026-12-09
| Check | Where | Result |
|---|---|---|
| Shop, category, search use the new listing template (200, products shown, filters present, no overflow, no JS errors) at 375 & 1280 px | local, Playwright | ✅ |
| Category filter by keyboard (Space): 40 → 8 results, URL `?categories=…`, active chip + Clear filters shown | local, Playwright | ✅ |
| Desktop: "Filter products" overlay button hidden, sidebar sticky; mobile: overlay button shown | local, Playwright | ✅ (after fix: our button style had overridden WooCommerce's hide rule) |
| Smoke, PHPCS | local | ✅ |
| Live after theme 0.3.0: no PHP errors, no 404/5xx | live logs | ✅ |
| Unit: category tree valid & unique slugs, every department has an icon, creates full tree with parents/order, idempotent, never modifies existing terms, failure stops + rerun completes | local PHPUnit | ✅ 12 tests, 210 assertions |
| Migration 0003 on local site (with old demo categories present): adds missing, leaves existing untouched | local Docker | ✅ |
| Theme 0.4.0 (colourful): menu keyboard test 375/1280, no overflow, no JS errors, filters (34 → 4), listing pages, minified CSS renders identically, smoke | local, Playwright | ✅ (fixed: add-to-cart button overflowed card) |
| Theme 0.4.0 contrast: white on gradient stops ≥ 4.72, white/flame 5.05, ink/amber 9.45, flame-dark/peach 5.6, teal title/mint 5.67, muted/white 5.73 | computed | ✅ |
| Product page at 375 & 1280 px: no overflow, no JS errors; tabs, sale badge, stars, stepper styled | local, Playwright | ✅ (fixed: WooCommerce tab styles overrode ours; duplicate "Sale!" bubble on gallery) |
| Keyboard: + twice → qty 3, Enter on Add to cart → "3 in cart"; Store API cart item has empty `item_data` (no Vendor); cart page has no vendor/store text | local, Playwright | ✅ |
| Guard: with Dokan `enabled_more_products_tab` and `show_vendor_info` forced on, product page shows only Description/Reviews tabs; `dokan_product_seller_info` and `dokan_attach_vendor_name` are unhooked after init | local Docker | ✅ (settings restored to off) |
| Unit: supplier tabs removed, others kept; migration 0004 sets both keys, keeps other `dokan_general` keys, second run changes nothing | local PHPUnit | ✅ 15 tests, 215 assertions |
| Pages return expected codes (/, shop, category, search, product, cart, checkout→302 when empty, my-account, 404); PHPCS clean | local | ✅ |
| Live after core 0.4.0 + theme 0.5.0: both active, no PHP errors from our code, no 404/5xx | live logs | ✅ (one platform "buffer check-in" notice with no file/plugin) |
| Poultry (local): migrations 0005/0006 created department (order 17) + 5 subs, 3 attributes, 8 terms, brand B-MEG | local Docker | ✅ |
| Filters: Brand/Bird stage/Feed form hidden on Electronics, shown on Poultry; stages in order Chick → Adult; "Grower" → 1 result (Integra 2000) | local, Playwright | ✅ (fixed: Feed form showed Bird stage options because WooCommerce re-renders filters from raw block data) |
| Variable product: keyboard selects 25 kg → price ₱1,950, Add to cart → cart line "Bag Size=25 kg", no vendor data | local, Playwright | ✅ |
| Regression after step 3: listing filter test, product page add-to-cart, page status codes, PHPCS, PHPUnit 24/246 | local | ✅ |
| Phase 6 step 4, before (local, test supplier, Dokan classic Orders): list showed retail totals, Earning, customer email, unpaid orders, customer search, CSV export; status dropdown allowed any status; notes and tracking; Dokan orders REST readable; new-order email had retail prices, totals, payment method, customer email | local, Playwright | ❌ → fixed |
| Phase 6 step 4 unit tests: visibility by status and paid stamp (11 cases), tabs, mark-delivered only when paid, net quantity and amounts, delivery contact (no email/company), supplier REST rules (10 routes), email template mapping | PHPUnit (178 tests, 896 assertions) | ✅ |
| Phase 6 e2e after step 4: 21/21. New/changed: mark own paid order delivered, other supplier's order and cross-order nonce refused, Dokan order AJAX answer the guard's "not allowed"; list without retail totals/email/export/search, unpaid order not listed or viewable, export POST 403; order view cost recorded at checkout (unchanged after cost edit), name/mobile/address, no email or payment; supplier email trimmed; phone no sideways scrolling | local, Playwright | ✅ |
| Negative run, `SupplierOrders` switched off: 4 order checks fail (Dokan status AJAX answered without the guard, orders REST readable, order view, customer email in supplier email) | local, Playwright | ✅ (tests prove the server rules) |
| Caught in review: a PHPCS fix using `sanitize_key` on the request method would have lowercased it and silently turned off the export/bulk guard; corrected and covered by the export POST check | review | ✅ |
| Regression after step 4: Phase 5 e2e 10/10, privacy probe PASS, smoke PASS, PHPCS clean | local | ✅ |
| Live after core 0.19.0 (owner "proceed" 2026-12-11): ZIP sha256 64b56b73…, installed and active; no PHP errors, no 404/429/5xx (15-min window). No supplier accounts or orders on live, so supplier order screens are not exercised there yet | live, logs | ✅ |
| Phase 6 step 5 unit tests: delivered/being-prepared/other statuses, month grouping (newest first), missing costs, month validation (10 inputs incl. script and SQL text), Manila month boundary, month table, paging, amount text, menu entry, query var, migration 0016 | PHPUnit (207 tests, 948 assertions) | ✅ |
| Phase 6 e2e after step 5: 24/24. New: Earnings in the menu; ₱700 × 3 appears under Being prepared, then under Delivered this month and all time; another supplier's delivered order not counted or listed; month view lists the order with ₱2,100.00; refund of 1 → +₱1,400.00; refunded order → nothing; no retail amounts or email; odd `month`/`pagenum` values ignored and not echoed; phone no sideways scrolling | local, Playwright | ✅ |
| Negative run, step 5 cache refresh off: amounts check fails ("being prepared did not rise") | local, Playwright | ✅ (test proves the refresh) |
| Regression after step 5: Phase 5 e2e 10/10, privacy probe PASS, smoke PASS, PHPCS clean | local | ✅ |
| Live after core 0.20.0 (owner "yes" 2026-12-12): ZIP sha256 6e3600bc…, installed and active; no PHP errors, no 404/429/5xx (15-min window). Migration 0016 runs on the next site request (not readable via the connector). No supplier accounts on live, so the Earnings page is not exercised there yet | live, logs | ✅ |
| Phase 6 step 6 unit tests: page filters whitelisted (tabs, margin filter, log action incl. SQL/markup text), every logged action has a label, supplier username rules (7), import row rules (13 cases: cost on sized product, supplier on size, ₱/comma/3 decimals/negative/zero/too high), import mapping; checker: Supplier/Supplier cost columns, hidden price/cost/supplier `Meta:` columns refused (7 headers), template still valid | PHPUnit (232 tests, 1015 assertions) | ✅ |
| Phase 6 e2e after step 6: 27/27. New: approve and reject a waiting cost from the Supplier review list (applies / keeps approved, nothing left waiting); request without a valid nonce → 403 and nothing changed; supplier's request → nothing changed; supplier can't open the page; change log shows both with who, before and after; margins list puts missing costs first, "Selling below cost" flags a cost above retail (−₱50.00), supplier filter shows only that supplier, unknown filter values not echoed; WooCommerce's own importer with Supplier/Supplier cost: simple → alpha with cost 120.00, sized → beta and both sizes follow, size cost 150.00, unknown supplier and "12abc" cost rows refused with plain messages, supplier and cost changes logged (note "import"), export gives both columns | local, Playwright + WP-CLI | ✅ |
| Negative run, step 6 nonce check removed: approval check fails ("request without a valid nonce not refused") | local, Playwright | ✅ (test proves the check) |
| Found in testing (step 6): `pagenum=-3` opened page 3 (`absint`), also on supplier Orders and Earnings → page 1 now | local | ❌ → fixed |
| Regression after step 6 (after the last fixes, run after a container restart): Phase 5 e2e 10/10, privacy probe PASS, Phase 6 27/27, smoke PASS, PHPCS clean | local | ✅ |
| Live after core 0.21.0 (owner "go" 2026-12-12): ZIP sha256 85c63abf…, installed and active; no PHP errors, no 404/429/5xx (15-min window). WooCommerce → Supplier review not opened on live yet (connector can't view wp-admin) | live, logs | ✅ |
| Phase 6 step 7, before fix (local, as each test supplier): Dokan product search (`dokan_json_search_products_and_variations`) listed the other supplier's product, with and without `user_ids[]=<other>` | local, isolation.js | ❌ → fixed |
| Phase 6 step 7, found during the run: a supplier's partial WooCommerce "save sizes" request on their own product (prices kept) hid size 2296 and cleared its label; test setup then added a duplicate size. Repaired locally; size requests now 403 for suppliers | local, isolation.js | ❌ → fixed |
| Phase 6 step 7 unit tests: product search keeps own products and sizes only (signed-out and unknown owner get nothing); 6 size/attribute AJAX writes refused, size list/photo/search AJAX still allowed | PHPUnit (234 tests, 1029 assertions) | ✅ |
| Phase 6 isolation suite `tests/e2e/isolation.js`: 29/29 (ISO-1 products, photos, sizes, orders, customers, earnings both ways; ISO-2 price by form kept + logged, size AJAX and REST 403; ISO-3 delivery contact only). Each probe proven on own data first | local, Node + WP-CLI | ✅ |
| Negative runs, step 7: search filter off → exactly the 2 product-search checks fail; size AJAX block off → the size check fails (`woocommerce_save_variations answered 200`) | local | ✅ (tests prove the fixes) |
| Regression after step 7 (`tests/e2e/run.sh`): Phase 5 e2e 10/10, privacy probe PASS, Phase 6 27/27, isolation 29/29, smoke PASS; PHPUnit 234/1029, PHPCS clean; test product sizes intact afterwards | local | ✅ |
| Live after core 0.22.0 (owner "yes" 2026-12-12): ZIP sha256 3389a139…, installed and active; no PHP errors, no 404/429/5xx (15-min window). No migrations | live, logs | ✅ |
| Phase 7 step 0 experiment (local order 2498, alpha ×2 + beta ×1, COD): refund ₱199 on main order → sub-orders 0 refunded (❌ F1, fix in step 4); unknown status on main order → copied to both sub-orders (F2, fix in step 1); main → Processing reverts sub-orders; main completes only after both sub-orders complete; emails: received, partially refunded, completed ("on its way"), supplier new/complete per sub-order | local, WP-CLI + mail capture | ✅ findings recorded |
| Phase 7 step 1 unit tests: tracking numbers (normalised; 9 bad inputs incl. markup, quote, SQL text, full-width digits), couriers and "other" names (6 bad), new/corrected/duplicate/too many/unknown parcel, stored parcels cleaned, status steps (add only while To prepare, correct until delivered, shipped only on last parcel), delivered only after shipped, Dokan status list (main shipped/processing never overwrites a part; complete/cancel/refund still pass), status order | PHPUnit (242 tests, 1105 assertions) | ✅ |
| Phase 7 e2e `tests/e2e/phase7.js` (fresh two-supplier COD order each run): status registered + paid; panel, no delivered before shipping; 5 bad inputs refused with messages, nothing saved; first parcel (more to follow) saved, logged, order note, duplicate refused; last parcel → Shipped, tabs, no new parcel after; other part and main order untouched; main shipped/processing doesn't overwrite parts; correction logged, unknown parcel refused; packing slip content, no ₱/email/payment/cost/supplier login; other supplier 403 (add, correct, slip), customer no slip, no parcel; admin Parcels box; earnings label; phone no sideways scrolling; delivered → tracking locked, main order not completed while other part open | local, Node + Playwright | ✅ 14/14 |
| Found in testing (step 1): `sanitize_text_field` turned `<script>1234567` into a valid-looking `1234567` and saved it → tracking and courier names are now checked as typed | local | ❌ → fixed |
| Negative run, step 1 Dokan status fix off: F2 check fails ("main shipped copied to the part not yet sent") | local | ✅ (test proves the fix) |
| Regression after Phase 7 step 1 (`tests/e2e/run.sh`): Phase 5 10/10, privacy PASS, Phase 6 27/27, isolation 29/29, Phase 7 13/13 (screenshots off), smoke PASS; PHPUnit 242/1105, PHPCS clean | local | ✅ |
| Live after core 0.23.0 (owner "yes" 2026-12-12): ZIP sha256 8103ef94…, installed and active; no PHP errors, no 404/429/5xx (15-min window). No migrations | live, logs | ✅ |
| Phase 7 step 2 unit tests (`TrackingRulesTest`): parcels of all parts numbered in sending order with courier labels, no supplier fields; cancelled/refunded parts and broken parcel data left out; progress for every mix of part statuses; more to follow; tracking links only for configured couriers, never for bad numbers | PHPUnit (247 tests, 1131 assertions) | ✅ |
| Phase 7 e2e step 2 additions: customer page "Being prepared" before sending; one "parcel on its way" email per parcel (order number, courier, tracking, "more than one parcel"; no one else gets it); page "Partly shipped"; last part sent → email "Parcel 3 of 3", last parcel, page "Shipped" with all three parcels; everything delivered → main order completed, page "Delivered", completed email subject/body say delivered; owner-saved subject/heading kept; no supplier name, store slug, "Sold by", "Ref." or sub-order number on the page or in emails; phone layout | local, Node + Playwright, mail capture | ✅ 21/21 (with screenshots) |
| Negative run, step 2 `supermall_parcel_added` action off: both parcel-email checks fail ("0 customer emails"); restored, OFF count 0 | local | ✅ failed as intended |
| Regression after Phase 7 step 2 (`tests/e2e/run.sh`): Phase 5 10/10, privacy PASS, Phase 6 27/27, isolation 29/29, Phase 7 19/19 (screenshots off), smoke PASS; PHPUnit 247/1131, PHPCS clean | local | ✅ |
| Live after core 0.24.0 (owner "go" 2026-12-12): ZIP sha256 05c6a0de…, installed and active; no PHP errors, no 404/429/5xx in the 15 minutes after. "Parcel on its way" listed in WooCommerce → Settings → Emails: owner to confirm (not readable through the connector) | live, WordPress.com logs | ✅ |
| Phase 7 step 3 unit tests (`FulfilmentRulesTest`): main-order status for 18 part mixes (sent, delivered, back to preparing, cancelled/refunded parts ignored, main statuses never touched, unknown part statuses ignored); days and late thresholds at the edges; problem keys (5 bad values refused), when a problem can be set; parcels keep known problems and drop unknown ones; customer view of problems, a returned parcel never counts as delivered | PHPUnit (252 tests, 1184 assertions) | ✅ |
| Phase 7 e2e step 3 additions: Fulfilment lists beta's part waiting and alpha's on the way (order number, supplier, parcels; not late); suppliers and customer cannot see the page or set a problem, unknown problem/parcel refused; admin sets failed attempt → logged, one plain-words email, shown to customer and supplier, on Delivery problems; returned → email; clearing (and no-op) sends nothing, tab empties; customer order → Shipped (also in My Account list) when every part is sent; part back to Processing → order back and forward; second order: 3 days unpaid-to-ship shown "Late", one part cancelled, delivering the other completes the order (Dokan alone would not) with exactly one "delivered" email | local, Node + Playwright, mail capture | ✅ 27/27 (with screenshots) |
| Found in testing (step 3): customer order page fatal error once a parcel had a problem (`WC_Email` not loaded there); fixed before release, no fatal errors in the log after the fix | local | ✅ fixed |
| Negative run, step 3 status sync off: 3 checks fail (order not Shipped, not back to Processing, cancelled-part order not completed); restored, OFF count 0 | local | ✅ failed as intended |
| Regression after Phase 7 step 3 (`tests/e2e/run.sh`): Phase 5 10/10, privacy PASS, Phase 6 27/27, isolation 29/29, Phase 7 25/25 (screenshots off), smoke PASS; PHPUnit 252/1184, PHPCS clean | local | ✅ |
| Live after core 0.25.0 (owner "yes" 2026-12-12): ZIP sha256 603d50fc…, installed and active; no PHP errors, no 404/429/5xx in the 15 minutes after. Deploy note: the first two upload references were refused ("upload_ref unavailable") although the ZIP upload reported success; nothing was installed (live stayed 0.24.0, checked); a fresh request → upload → install in strict order worked | live, WordPress.com logs | ✅ |
| Phase 7 step 4a unit tests (`RefundRulesTest`, `RequestRulesTest`): refund plan per part in centavos (zero lines ignored, unmatched/too-many lines skipped); stored requests cleaned; open/waiting/pending; cancellable only for unsent items of parts being prepared, less refunds and open requests; form checks (quantity, none, reason, note, note needed, open); refund coverage since approval; quantity to send; held quantities | PHPUnit (264 tests, 1245 assertions) | ✅ |
| Phase 7 e2e step 4a (`tests/e2e/refunds.js`): refund of 1 item copied to that supplier part only, to the centavo, one customer email; supplier sees "(1 refunded)"; amount-only refund not copied; deleting the refund deletes the copy; customer form without supplier names, COD wording; 5 bad requests refused; other customer, supplier and guest refused (403); request saved, queued, logged, customer + admin emailed; second request refused while one waits; admin queue row, suppliers/customer cannot open or decide; refusing needs an answer; approval holds 1 on the part, customer + right supplier emailed; supplier view and slip show 1 to send; refund closes the request; item sent before approval → "too late", refusal emails the answer; whole part cancelled → "do not send", parcel refused, Fulfilment "waiting for refund", refund makes the part Refunded and leaves the customer order Processing | local, Node, mail capture | ✅ 16/16 |
| Found in testing (step 4a): the refund copy sent the customer a second "partially refunded" email for the supplier part (sub-order number shown); WooCommerce refund emails switched off for supplier parts | local | ✅ fixed |
| Negative runs, step 4a: refund copy + customer ownership guards off → 9 checks fail; "too late", nothing-to-send and part-email guards off → 3 fail; restored, OFF count 0 | local | ✅ failed as intended |
| Regression after Phase 7 step 4a (`tests/e2e/run.sh`): Phase 5 10/10, privacy PASS, Phase 6 27/27, isolation 29/29, Phase 7 25/25, refunds 16/16, smoke PASS; PHPUnit 264/1245, PHPCS clean; no new fatal errors in the local log (one memory-limit error at 04:47 UTC before the new code was active, request unknown) | local | ✅ |
| Live after core 0.26.0 (owner "yes" 2026-12-14): ZIP sha256 e219882e…, installed and active (first upload reference, strict order); no PHP errors, no 404/429/5xx in the 15 minutes after | live, WordPress.com logs | ✅ |
| Phase 7 step 4b unit tests (`RequestRulesTest`): stored returns cleaned (only our photo names, at most 3; change of mind not a return reason; a cancellation is never "received"); open/pending/ready-to-refund/awaiting item; 7-day window at the edge, refunds and open requests deducted; return form checks; photo names (7 bad forms incl. path, wrong case, trailing line break) | PHPUnit (268 tests, 1271 assertions) | ✅ |
| Phase 7 e2e step 4b (`tests/e2e/returns.js`): return form only for the delivered item, with deadline, no supplier names; 7 bad returns refused (change of mind, no description, undelivered item, too many, 4 photos, a PHP file named .jpg, a 3 MB photo) with nothing saved and no file kept; other customer, supplier, guest → 403; return with a JPEG carrying a fake GPS marker + a PNG: both stored as JPEG, marker and Exif gone, 2400 px shrunk to 1600, customer + admin emailed; photo address: admin and the item's supplier 200, other supplier, the customer, another customer, guest 404, path and unknown names 404, photo not reachable through another order; admin queue row with photos and "comes back" ticked, supplier cannot decide; approve → collection email (COD refund wording), right supplier emailed, supplier view with photos and "Mark return received", other supplier sees nothing; other supplier (own part or borrowed nonce) and customer cannot mark received, the supplier can (once), customer + admin emailed; refund closes it; missing item approved without collection (no supplier email) and refunded; delivered 8 days ago → no form, forged request refused; refunded before approval → "not possible any more", refusal; admin marks received; deleting the order deletes its 2 photos | local, Node, mail capture | ✅ 12/12 |
| Found in testing (step 4b): photo-name check accepted a trailing line break → `\z`; a lost edit made return approvals use the cancellation check ("too late"), caught by the e2e run | local | ✅ fixed |
| Negative run, step 4b: photo re-save, photo access check, supplier-part check on "received" and the 7-day window switched off → exactly those 4 checks fail; restored, OFF count 0 | local | ✅ failed as intended |
| Regression after Phase 7 step 4b (`tests/e2e/run.sh`): Phase 5 10/10, privacy PASS, Phase 6 27/27, isolation 29/29, Phase 7 25/25, refunds 16/16, returns 12/12, smoke PASS; PHPUnit 268/1271, PHPCS clean. Local log: one more memory-limit error at 06:54:53, the second Apache start of the local container (same as 04:47, both at container start-up, none during test runs; local only) | local | ✅ |
| Live after core 0.27.0 (owner "yes" 2026-12-14): ZIP sha256 a82e2a8e…, installed and active; no PHP errors, no 404/429/5xx in the 15 minutes after | live, WordPress.com logs | ✅ |
| Phase 7 step 5 unit tests (`SettlementRulesTest`): Manila Monday–Sunday weeks incl. the Sunday/Monday and year boundaries; week keys; centavos parsing (no 3 decimals, no exponents); hold reasons in order; payable quantity; deductions by quantity level (idempotent, refunds before the sale line ignored, deleted refunds never pay back); totals, withholding half-up and 15% cap, nothing withheld on negative weeks; approval → approved/closed; adjustment and payout checks (exact net, date window, method, reference); COD amounts only when parts add up | local PHPUnit | ✅ |
| Phase 7 e2e step 5 (`tests/e2e/settlements.js`, own past weeks per run): delivered items on the statement at cost × qty, request/cost holds listed, window items wait; build twice adds nothing; DB refuses a second line with the same key; admin page admins only (supplier POST 403, bad nonce refused); adjustments validated and logged; approve freezes; payout rejects wrong amount/future date/unknown method/empty reference, then locks; supplier email has amount and reference and no customer data; week and statement CSV match, formula neutralised, no emails; suppliers see and download only their own statements (other ID → not found / 404, guest 403); refund after payout → one deduction next week, paid statement unchanged; negative week closes and carries once; withholding 1% exact, invalid rate refused, reset; Build now, job scheduled, admin email; COD slip amount, "ask the store" on mismatch, none when prepaid — 13/13 | local | ✅ |
| Negative run, step 5: open-request hold, "lines only while open" (SQL), exact payout amount and supplier ownership (detail + CSV) switched off → those checks fail (6 of 13, incl. knock-on holds list and paid-statement checks); restored, git shows no source change | local | ✅ failed as intended |
| Regression after Phase 7 step 5 (`tests/e2e/run.sh`): Phase 5 10/10, privacy PASS, Phase 6 27/27, isolation 29/29, Phase 7 25/25, refunds 16/16, returns 12/12, settlements 13/13, smoke PASS; PHPUnit 278/1368, PHPCS clean; local log fatal count unchanged (21, all older). First run: 2 Phase 7 checks failed as expected from approved changes (COD amount on the slip, card renamed "Being prepared"); checks updated | local | ✅ |
| Live after core 0.28.0 (owner "yes" 2026-12-14, live backup confirmed by owner): ZIP sha256 515ba2d5…, installed and active; no PHP errors, no 404/429/5xx in the 15 minutes after. Migration 0017 runs on the next site request (not readable via the connector) | live, WordPress.com logs | ✅ |
| Re-run on WooCommerce 11.3.2 (local updated to match live): Phase 5 10/10, privacy PASS, Phase 6 17/17, smoke PASS, PHPUnit 152/839 | local | ✅ |
| Live after core 0.18.0 (owner "go" 2026-12-11): installed and active; no PHP errors, no 404/429/5xx (15-min window). Migration 0015 runs on the next site request (not readable via the connector). No supplier accounts on live, so supplier screens are not exercised there yet | live, logs | ✅ |
| Live after core 0.5.0 + theme 0.6.0: Poultry & Farm Supplies + 5 subcategories and brand B-MEG present (REST); no PHP errors, no 404/5xx | live REST + logs | ✅ (attribute terms not exposed to the connector; owner can see them in Products → Attributes) |
| No-price product (local): page 200, no buy button, "Price coming soon"; card shows "Read more"; priced variable product unaffected. Live after theme 0.6.1 + publishing 5 products: no PHP errors, no 404/5xx | local + live logs | ✅ |
| Suggest endpoint: "integra" → 5 products, "INTEGRA 2" → 2, "phone" → 2 products + Smartphones, "poultry" → category; 1 letter, script tags, nonsense → empty; 0.11–0.17 s local; Cache-Control public 60 s | local curl | ✅ |
| Rate limit: requests beyond the per-minute limit get 429 with a message | local curl | ✅ |
| Cache invalidation: rename → new name immediately; unpublish → gone; restore → back | local WP-CLI + curl | ✅ |
| Combobox at 1280 & 375: role/aria-expanded/controls, arrows set aria-activedescendant, live count announced, Escape closes, Enter opens chosen product, no-match message, plain Enter search still works, no JS errors | local, Playwright | ✅ |
| Regression after step 4: product page, filters, variations, poultry filters, page status codes; PHPCS, ESLint (no-undef/unused), PHPUnit 27/262 | local | ✅ |
| Live after core 0.6.0 + theme 0.6.2: no PHP errors, no 404/429/5xx. Endpoint itself not called from Claude's environment (Coming Soon + network) | live logs | ✅ / owner to try |
| Recently viewed: new visitor → hidden; after 3 product views → home shows them newest first; product page excludes itself; Clear → hidden + emptied; corrupted storage → hidden, no error; unpublished product drops out and is forgotten; 375 px no overflow, cards not clipped; no JS errors | local, Playwright | ✅ (fixed: single card stretched full width on mobile; card bottom clipped) |
| Store API product response checked: no supplier/vendor fields (Dokan Lite 5.3.8 does not extend it) | local | ✅ |
| Regression after step 5: suggestions, product page, filters, variations, poultry filters, status codes; PHPCS, ESLint, PHPUnit 27/262 | local | ✅ |
| Live after core 0.7.0 + theme 0.6.3: no PHP errors, no 404/429/5xx (15-min window after deploy). Row itself not viewed by Claude (Coming Soon) | live logs | ✅ / owner to try |
| Import checker unit tests: valid file; every category path; categories (typo hint, case, department-only, unescaped comma); brands; prices; drafts/batch; SKUs; variation structure; attributes; unsafe HTML; images; update mode incl. empty cells; file reading (BOM, encoding, quotes, extra cells); template; allowed-values doc in sync; batch filter input | PHPUnit (44 tests, 470 assertions) | ✅ |
| Import 650 rows (400 simple, 50 variable, 200 variations) through wp-admin Products → Import: all columns auto-mapped, 45 s, 0 failed; drafts; prices/sale/stock/weight/HTML description/brand/attributes correct; bag sizes are variations; no new categories (133) | local, Playwright + WP-CLI | ✅ (first run made 3 duplicate categories: local category names were stale from old demo data; live names verified to match code) |
| Bag sizes order 1 kg, 5 kg, 25 kg, 50 kg on product page (migration 0007; was 1, 25, 5, 50) | local, Playwright | ✅ |
| Update import by SKU: only given columns change, no duplicates; empty Sale price ends sale, empty Stock turns tracking off (checker now warns) | local | ✅ |
| "Import batch" filter: dropdown lists batches; filter shows only that batch; bulk Move to Trash also trashes its variations; tampered value ignored | local, Playwright | ✅ |
| Photo link: unreachable link → that product skipped with reason, others imported; Media Library link → existing photo reused (no copy) | local | ✅ (download from external websites not testable locally) |
| Imported variable product published: page 200, sizes in order, brand + categories, no supplier text, search suggestion finds it, no JS errors | local, Playwright | ✅ |
| Live after core 0.8.0: no PHP errors, no 404/429/5xx (15-min window). Migration 0007 result and batch filter not viewable by Claude (owner: WooCommerce → Supermall Status; Products list) | live logs | ✅ / owner to check |
| Phase 5 step 1 unit tests: method matching on hook callbacks, Dokan class targets, customer-only role, migration 0008 | PHPUnit (48 tests, 506 assertions) | ✅ |
| Two-supplier guest checkout (COD), before vs after fix: before = checkout "Shipping: Alpha/Beta Test Supplier Store", ₱100 ×2, thank-you "Sub Orders … vendor"; after = cart/checkout/thank-you clean, one ₱100 line, total ₱772; Dokan sub-orders still created (items only) | local, Playwright + WP-CLI | ✅ |
| Accounts: no "I am a vendor" on sign-up; tampered role=seller sign-up refused, no user created; normal sign-up = customer; My Account dashboard/orders (parent only)/view order/account-migration clean, no migration form | local, Playwright | ✅ |
| Customer-note email: before fix Reply-To had both supplier emails; after only the shop address; body has no supplier | local, captured via pre_wp_mail | ✅ |
| Cart page (theme 0.7.0), desktop 1280 + iPhone 13, empty and with 2–4 items: panels render, blurb hidden, no horizontal overflow, no JS errors; mobile sticky checkout bar ends above the bottom nav (before: overlapped it); desktop totals stay in view after scrolling; minified CSS gives the same result | local, Playwright | ✅ |
| Checkout after cart styles: one frame around the order summary, blurb hidden, guest COD order total ₱772 / shipping ₱100 / 1 shipping line, no supplier text; smoke test PASS | local, Playwright + WP-CLI | ✅ |
| Live after core 0.9.0 + theme 0.7.0 (owner approved 2026-12-11): both installed and active; no PHP errors, no 404/429/5xx (15-min window). Pages not viewable by Claude while the site is Coming Soon (owner to look at the cart on a phone) | live logs | ✅ / owner to check |
| Phase 5 step 4 unit tests: PH mobile valid/invalid forms and normalising, barangay rules, PH locale, address line, migration 0009 | PHPUnit (70 tests, 563 assertions) | ✅ |
| Checkout fields: order street → apartment → Barangay* → City / Municipality* → Province → ZIP code* → Mobile number*; desktop + iPhone 13, no overflow, no JS errors | local, Playwright | ✅ |
| Bad number (12345) → one error, no order; empty barangay → browser error; direct Store API requests (skipping the form) with no barangay, a landline number, or barangay "-" → 400, no order | local, Playwright | ✅ |
| Valid guest order "+63 917 123 4567": stored 09171234567; barangay once per address on thank-you page and in the processing email; formatted address includes barangay | local, Playwright + WP-CLI | ✅ |
| Two-supplier order: no supplier text; one ₱100 delivery; both Dokan sub-orders have phone + barangay (before fix: neither) | local, Playwright + WP-CLI | ✅ |
| Signed-in customer: first order saves address incl. barangay; second checkout pre-fills it, no "{barangay}" text on the saved-address card (bug found and fixed) | local, Playwright | ✅ |
| Live after core 0.10.0 (owner approved 2026-12-11): installed and active; no PHP errors, no 404/429/5xx (15-min window). Checkout not viewable by Claude while Coming Soon (owner to try a test checkout: barangay + mobile number required) | live logs | ✅ / owner to check |
| Phase 5 step 6 unit tests: account menu, migration 0010, edit-address field order | PHPUnit (73 tests, 569 assertions) | ✅ |
| My Account pages (login, lost password, dashboard, orders, view order, addresses, edit address, account details, wishlist), desktop 1280 + iPhone 13: no overflow, no JS errors, no Gravatar requests; keyboard: menu reachable by Tab with visible focus, Enter opens | local, Playwright | ✅ |
| Registration: no supplier fields in the page; sign-up works (bug found: removing Dokan's fields broke sign-up with "Cheating, eh?", fixed); tampered role=seller refused, no user created; password reset email confirmation shown | local, Playwright + WP-CLI | ✅ |
| Edit address: landline refused; empty barangay refused; "+63 998 765 4321" saved as 09987654321 with barangay | local, Playwright + WP-CLI | ✅ |
| Customer opens another customer's order → "Invalid order"; own order opens | local, Playwright | ✅ |
| Wishlist (experimental WooCommerce feature, switched on locally only): guest sees no button; signed-in add → "Saved to wishlist", listed in My Account → Wishlist with Add to cart and remove | local, Playwright | ✅ (feature off again locally) |
| Migration 0011 on local: wishlist option yes, rewrite flush ran, /my-account/wishlist/ resolves, add/remove works, menu shows Wishlist | local, Playwright + WP-CLI | ✅ |
| Regression after step 6: two-supplier COD order clean, cart desktop/mobile unchanged, smoke PASS | local | ✅ |
| Live after core 0.11.0 + theme 0.8.0 (owner "go" 2026-12-11): both installed and active; no PHP errors, no 404/429/5xx (15-min window). My Account / wishlist not viewable by Claude while Coming Soon (owner to check signed in) | live logs | ✅ / owner to check |
| Before step 7: two-supplier order, each supplier completes → customer got 2 "on its way" emails for sub-orders #2221/#2222 (partial totals), none for main order #2220 | local, mail capture | ❌ → fixed |
| Phase 5 step 7 unit tests: email rule (sub-order never, main order completed follows its setting), migration 0012 | PHPUnit (79 tests, 589 assertions) | ✅ |
| After fix, customer emails per scenario: suppliers complete separately; admin completes main order; both suppliers in one request; one-supplier order; partial refund; customer note on a sub-order → exactly one email per event, all for the main order, none for sub-orders, no supplier text; supplier/admin emails still sent | local, Playwright + WP-CLI + mail capture | ✅ |
| Email look (order received, on its way, new account, reset password), 700px + 375px: brand colours, no overflow, nothing loaded from other sites except product photos | local, Playwright on captured HTML | ✅ |
| Regression after step 7: two-supplier order clean, smoke PASS, no PHP errors | local | ✅ |
| Live after core 0.12.0 (owner "go" 2026-12-11): installed and active; no PHP errors, no 404/429/5xx (15-min window). Emails not sent on live yet (no orders); owner to check the next test email | live logs | ✅ / owner to check |
| Phase 5 step 3/5a unit tests: all 82 PH province codes in exactly one region; migration 0013 (free on ₱1,500 after discounts, paid off with no fee, existing zone name skipped, second run no change); only-free rule; COD allowed ≤ ₱5,000 | PHPUnit (83 tests, 629 assertions) | ✅ |
| Migration 0013 on local: 4 zones created (1/38/16/27 provinces), methods as planned | local, WP-CLI | ✅ |
| Cart note: ₱199 → "Add ₱1,301.00 more…"; qty 8 (₱1,592) → "Your order gets free delivery"; no address → "Shipping will be calculated at checkout"; desktop + iPhone 13, no overflow, no JS errors | local, Playwright | ✅ |
| Checkout, Standard delivery off (as live will be): ₱199 NCR → "No shipping options"; ₱1,592 NCR → Free delivery only | local, Playwright | ✅ |
| Checkout after setting fees locally (NCR ₱100, Visayas ₱200): ₱199 NCR → ₱100; ₱199 Cebu → ₱200; ₱199 Davao (Mindanao still off) → no options; ₱1,592 → Free only; ₱1,592 with 10% coupon (₱1,432.80) → ₱100 and cart note "Add ₱67.20 more" | local, Playwright | ✅ |
| COD: ₱4,730 → offered; ₱5,203 → not offered, note shown; direct Store API checkout with cod at ₱5,203 → 400 `payment_method_disabled` | local, Playwright | ✅ |
| Two-supplier order ₱1,742: one "Free delivery" line, 2 sub-orders, no supplier text; smoke PASS | local | ✅ |
| Live after core 0.13.0 (owner "go" 2026-12-11): installed and active; no PHP errors, no 404/429/5xx (15-min window). Zones not viewable by Claude (owner: WooCommerce → Settings → Shipping) | live logs | ✅ / owner to check |
| PayMongo 1.3.2 on block checkout before connector: Store API cart lists cod + paymongo_hcp, block checkout shows cod only | local, Playwright | ❌ → fixed (core 0.14.0) |
| After connector: PayMongo listed, "Continue to payment" button, explanation text; placing order with dummy keys → plugin calls PayMongo (unreachable here) → general error, order pending/unpaid, no secret in logs | local, Playwright + logs | ✅ (real redirect needs owner's test keys) |
| Signed test webhooks (made-up secret): wrong signature → 401, unchanged; underpaid → On hold; correct → Processing + one customer email + supplier emails; replay → no change; event naming a COD order → ignored | local, script + WP-CLI | ✅ |
| Phase 5 e2e suite `tests/e2e/run.sh` | local, Playwright | ✅ 10/10 |
| PHPUnit after step 5 connector | 84 tests, 631 assertions | ✅ |
| Live after core 0.14.0 (owner "go" 2026-12-11): installed and active; no PHP errors, no 404/429/5xx (15-min window). PayMongo not switched on, so nothing visible changes | live logs | ✅ |
| Phase 6 step 0, before fix (anonymous): `/wp-json/dokan/v1/stores`, `/stores/2`, `/stores/2/products`, `/wp/v2/users`, `/users/2` list supplier names/logins; `/?author=2` → `/author/test-supplier-alpha/`; `/store/test-supplier-alpha/`; user sitemap; oEmbed author; Store List page | local, probe | ❌ → fixed |
| Phase 6 step 0 unit tests: Dokan route rules (visitor, customer, supplier own/other store, admin), users routes, author/store queries → 404, migration 0014 (drafts once, no-op without Dokan pages) | PHPUnit (89 tests, 663 assertions) | ✅ |
| Supplier privacy probe `tests/e2e/supplier-privacy.py`: 127 REST routes, author/store/store-list pages (real and invented names both 404), sitemap, oEmbed, product page, feed, 5 Dokan AJAX actions (403). Negative check: with the fix switched off it reports 5 REST + 9 page/AJAX leaks | local | ✅ |
| Signed in: admin keeps stores/users REST, store pages, Dokan admin; supplier: dashboard/products/orders pages load, own store record 200, other store/store list/users 403, REST product list = own products only; customer: Dokan + other users 403, `/dashboard/` redirects | local, curl with test sessions | ✅ |
| Regression after step 0: smoke PASS, Phase 5 e2e 10/10, PHPCS clean, no new PHP errors | local | ✅ |
| Live after core 0.15.0 (owner "go" 2026-12-11): installed and active; migration 0014 ran (Store List page ID 13 → draft); no PHP errors, no 404/429/5xx (15-min window). Live REST/pages not probed: this container cannot reach the site and it is in Coming Soon mode | live, MCP | ✅ |
| Phase 6 step 1, before fix (signed in as test supplier): REST create blog post → 201; comments with reviewer emails (`context=edit`) → 200 | local, curl | ❌ → fixed |
| Phase 6 step 1 unit tests: supplier caps removed / dashboard caps kept, admins and customers untouched, supplier with extra role, email code always on, upload endpoints open to suppliers only | PHPUnit (95 tests, 702 assertions) | ✅ |
| First e2e run after trimming: product photo upload redirected to My Account (WooCommerce blocks wp-admin without `edit_posts`); same upload worked with the trimming switched off | local, Playwright | ❌ → fixed (upload endpoints re-opened for suppliers) |
| Phase 6 e2e `tests/e2e/phase6.js` (7 checks): emailed code required, wrong code refused, right code → dashboard; posts/categories/comment emails/wp-admin refused; product save + photo upload; own order status change, other supplier's refused; customer no code; admin-created supplier trimmed + email code, Vendors list | local, Playwright | ✅ 7/7 |
| Customer on upload endpoints → redirected to My Account | local, curl | ✅ |
| Phase 5 e2e: two-supplier order failed after PayMongo (dummy keys) became the default method locally; test now picks Cash on Delivery itself | local | ❌ → fixed (test) ✅ 10/10 |
| Regression after step 1: smoke PASS, privacy probe PASS, PHPCS clean | local | ✅ |
| Live after core 0.16.0 (owner "go" 2026-12-11): installed and active; no PHP errors, no 404/429/5xx (15-min window). No supplier accounts on live, so sign-in code not exercised there yet: first real supplier sign-in is the live check | live, MCP | ✅ |
| Phase 6 step 2, before: supplier menu had Withdraw, Settings (Store, Payment), Visit Store; Overview showed Balance ₱1,294 and commission/sales figures; `/dashboard/new/` failed to load (REST 403 on `/wp/v2/users/2`, caused by step 0) | local, Playwright | ❌ → fixed |
| Phase 6 step 2 unit tests: menu kept/renamed and no React route, blocked pages, REST rules (withdraw, settings, store changes; own store read), overview cards (no money, links), footer links, payout/settings caps, AJAX list; own-user REST rule | PHPUnit (102 tests, 752 assertions) | ✅ |
| Supplier, direct calls: 7 withdraw/settings REST GETs → 403; POST withdraw, PUT own store, POST settings → 403; 6 AJAX actions → 403; withdraw form POST → redirect; own store GET, vendor-dashboard, orders → 200; admin withdraw/store → 200; store name unchanged | local, curl | ✅ |
| Phase 6 e2e after step 2: 10/10 (menu links open their pages with no refused requests; overview without money; blocked pages/AJAX/REST; phone menu opens, no sideways scrolling on Overview/Products/Orders) | local, Playwright | ✅ |
| Regression after step 2: Phase 5 e2e 10/10, privacy probe PASS, smoke PASS, PHPCS clean, no new PHP errors | local | ✅ |
| Live after core 0.17.0 (owner "go" 2026-12-11): installed and active; no PHP errors, no 404/429/5xx (15-min window). No supplier accounts on live, so the dashboard is not exercised there yet | live, MCP | ✅ |
| Phase 6 step 3, before fix (local, test supplier): shared Dokan save on product with sizes 2292 → type simple, 2 sizes deleted, price ₱1; with guards off: `PUT /wc/v3/products/165` changed retail price to ₱1 and `meta_data` set the cost to ₱1 | local, WP-CLI + Playwright | ❌ → fixed |
| Phase 6 step 3 unit tests: price value comparison, supplier status rules (12 cases), "_price" only to a store-set price, protected meta, cost parsing (12 inputs), cost decisions (7 cases), margin, supplier product REST rules (12 routes), removed caps, migration 0015; feed author | PHPUnit (152 tests, 839 assertions) | ✅ |
| Phase 6 e2e after step 3: 17/17. New: form tamper (price, sale, type) kept + logged, cost waits and old cost applies; product with sizes keeps type, sizes and prices, cost per size waits, size of another product refused; REST (wc/v3, wp/v2/product, Dokan products) and popup AJAX → 403; another supplier's product untouched; proposal pending, no price, not visible, not buyable; admin sees margin, approves (applies only then), reject; phone layout | local, Playwright | ✅ |
| Negative run, step 3 guards switched off: "retail price changed" (and 5 other step 3 checks) fail | local, Playwright | ✅ (test proves the server rule) |
| Regression after step 3: Phase 5 e2e 10/10, privacy probe PASS (after the feed fix), smoke PASS, PHPCS clean | local | ✅ |
| Live: core 0.3.0 → 127 product categories (17 departments + 109 subs + Uncategorized), parents verified; theme 0.4.0 active; no PHP errors, no 404/5xx | live REST + logs | ✅ |
