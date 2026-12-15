# ARCHITECTURE.md: Supermall system architecture & technical decisions

Version 1.0 · 2026-12-09 · Status: **PROPOSED (Phase 1), awaiting owner approval**

Facts marked "verify" are confirmed against the installed plugin versions in Phase 2 before
any code depends on them. We don't invent plugin APIs.

---

## 1. System overview

```
                         ┌───────────────────────────────────────────────┐
 Customers (mobile/web) ─►  Storefront: custom block theme "supermall"   │
                         │  Woo blocks: product collection, filters,     │
                         │  cart, checkout · Jetpack Search              │
                         └───────────────┬───────────────────────────────┘
                                         │
 ┌───────────────────────────────────────▼───────────────────────────────┐
 │ WordPress 7.x on WordPress.com (Atomic) · PHP 8.4 · MySQL            │
 │                                                                       │
 │  WooCommerce (HPOS)      Dokan Lite                supermall-core     │
 │  catalogue, cart,        supplier accounts,        (our plugin)       │
 │  checkout, orders,       supplier dashboard,       pricing & costs,   │
 │  coupons, emails,        sub-orders per            supplier privacy,  │
 │  analytics, REST API     supplier, balances,       shipments, rates,  │
 │                          withdrawals               settlements, RMA,  │
 │                                                    notifications,     │
 │  PayMongo plugin ──────► PayMongo (hosted)         audit log, REST    │
 │                          GCash/Maya/cards/banks                       │
 │  Action Scheduler (background jobs) · object cache · edge cache/CDN   │
 └───────────────────────────────────────┬───────────────────────────────┘
                                         │
 Suppliers ─► Dokan dashboard (private, 2FA) ── orders, stock, tracking, earnings
 Admin/Staff ─► wp-admin + WooCommerce Analytics + Supermall reports
 External: couriers (manual tracking first, APIs once contracts exist),
           MailPoet, Google (GA4/GTM/Merchant Center), Meta, AI chatbot API
```

### Key decisions
| # | Decision | Reason |
|---|---|---|
| AD1 | WordPress.com hosting (Atomic), Business plan before payments go live | Managed security, backups, CDN; staging needed for safe releases |
| AD2 | WooCommerce = single source of truth for catalogue, orders, customers | One unified store |
| AD3 | Dokan Lite = supplier identity, ownership (product `post_author`), sub-orders, supplier balance ledger | Proven multi-vendor engine; no cost |
| AD4 | **Central pricing**: retail price set only by admin; supplier enters **cost price** | Owner controls pricing and margin |
| AD5 | **Supplier earning = supplier cost × qty** (not % commission). Platform margin = retail − cost − fees | Matches central-pricing model. Implemented through Dokan's commission/earning filters (verify hooks) |
| AD6 | Supplier storefront features disabled; customer never sees supplier | Unified retailer |
| AD7 | Platform collects all payments; scheduled settlements to suppliers | No PH split-payment option; central control |
| AD8 | Shipping rates set centrally (zone × weight), not by suppliers | Central control; Dokan Pro's supplier-set rates don't fit |
| AD9 | One product = one supplier at launch | Simple ownership; multi-supplier per product later if needed |
| AD10 | Custom code in one modular plugin + one custom block theme, both in Git | Maintainable, update-safe, portable |
| AD11 | Prefer native → free official plugin → custom; paid plugins only with approval | Requirement 17 |
| AD12 | Courier integrations start manual (supplier enters courier + tracking), API adapters later per contract | No API access is assumed |

---

### Verified platform facts (live, 2026-12-09)
PHP 8.4.28 · memory 512M · max execution 850 s · persistent object cache on · WP-Cron on ·
HPOS on · WooCommerce 11.3.1 · Dokan Lite 5.3.8 (declares HPOS + blocks compatibility).
Settings are applied as **versioned code migrations** in supermall-core (no SSH from the dev workspace).

## 2. Plugins & dependencies

### Required
| Plugin | Purpose | Free enough? | Cost |
|---|---|---|---|
| WooCommerce | Core commerce, HPOS, blocks, REST API, analytics, coupons, CSV import/export | ✅ | ₱0 |
| Dokan Lite | Suppliers, dashboard, sub-orders, balances, withdrawals | ✅ for launch (see Pro below) | ₱0 |
| PayMongo Hosted Checkout for WooCommerce (official) | GCash, Maya, cards, online banking, QR Ph | ✅ (no Checkout-block support in 1.3.2: our `PayMongoBlocks` connector registers it; review in docs/reviews) | Per-transaction fees |
| Two Factor (WordPress.org) | 2FA for supplier & staff accounts (admins use WordPress.com 2FA) | ✅ | ₱0 |
| PDF Invoices & Packing Slips for WooCommerce (WP Overnight) | Packing slips; invoices once BIR format is confirmed | ✅ (verify Dokan sub-order support; else custom) | ₱0 |
| Yoast SEO | Canonicals, Organization/Breadcrumb schema graph, sitemaps, OG, robots controls | ✅ | ₱0. **Replaces Jetpack SEO** (turned off to avoid duplicates). This changes the earlier plan. Phase 8 step 1: 29.1, with supermall-core `Seo` rules (private pages noindex and out of sitemaps, filter URLs noindex, no author pages or person data, description fallback, product share tags). Organization data appears once a logo is set in Yoast. Step 1b (core 0.30.0): AI crawler group in robots.txt, Yoast llms.txt (manual mode, public pages only), product brand and attributes in Product data, "Key facts" block |
| Google for WooCommerce | Merchant Center feed (and Google Ads tags if ever used) | ✅ | ₱0. Phase 8 step 2 finding: it does **not** send GA4 shopping events; installed when the owner connects a Google account |
| Google Analytics for WooCommerce | GA4 e-commerce events (view item, add to cart, checkout, purchase) | ✅ | ₱0. Official WooCommerce plugin, 2.5.1; installed once the owner has a GA4 Measurement ID |
| WP Consent API | Shared consent switch read by WooCommerce (order attribution), Jetpack Stats and both Google plugins | ✅ | ₱0. 2.1.0. The banner itself is supermall-core `Privacy\Consent` (owner decision C1, 2026-12-15: Complianz dropped because it does nothing until a wp-admin wizard is completed) |
| MailPoet (free) | Marketing emails: checkout/registration opt-in, confirmation email, welcome, abandoned cart, review request; back-in-stock uses WooCommerce 11.3 | ✅ | ₱0 (free up to 1,000 subscribers; Sending Service free plan, owner key). Phase 8 step 3: 5.48.0 with supermall-core `Marketing\MailPoetRules` (copies of accounts never consent; suppliers/staff always unsubscribed incl. daily check; order/cart automations need a Delay; review email skipped for sub-orders, refunds, cancellations, return/cancel requests; cookies only with Analytics consent; suppliers out of MailPoet permissions; settings-drift warning) |
| Meta for WooCommerce (Phase 8) | Pixel + catalogue | ✅ | ₱0 |
| Nextend Social Login (Phase 5) | Google/Facebook login | ✅ | ₱0 (needs Google/Meta app credentials) |

### Built into WordPress.com (no plugin)
Page/edge cache · CDN & image optimisation (WebP) · object cache · WAF/firewall ·
brute-force protection · malware scan · backups (real-time on Business) · Jetpack Search
(Business) · Akismet · activity log · MailPoet Business licence (Business).

### Optional paid, decided at the phase that needs it
| Item | Phase | Use | Note |
|---|---|---|---|
| Dokan Pro | 6–7 | RMA, supplier verification, reports | Most needs are custom anyway because of central control. Buy only if cheaper than building |
| WooCommerce Product Bundles | 8 | Bundles | Native "grouped products" may suffice |
| Loyalty/points plugin | 8 | Rewards | Or custom |
| Claude API | 8 | AI chatbot | Usage-based |

### Not installing
Caching, security-suite, backup and image-optimisation plugins (WordPress.com provides these), page
builders, a second marketplace engine, AutomateWoo (MailPoet + Action Scheduler cover it),
WP All Import, YITH wishlist/compare (small custom modules are lighter and integrate with
notifications/recommendations).

### Development dependencies (repo only, never deployed)
Composer: `wp-coding-standards/wpcs`, `phpstan/phpstan`, `szepeviktor/phpstan-wordpress`,
`php-stubs/woocommerce-stubs`, `phpunit/phpunit`, `yoast/phpunit-polyfills`.
npm: `@wordpress/scripts`, `@playwright/test`.

---

## 3. Recurring costs (estimates; owner to verify current prices)
| Item | Cost | When |
|---|---|---|
| WordPress.com Business (yearly) | ₱11,196 first year, then ₱13,992/yr | Before payment go-live (staging + real-time backups) |
| Custom domain | Free first year with annual plan, then registrar renewal (.com/.ph prices differ) | Before launch |
| PayMongo | No monthly fee; per-transaction % (roughly 2–4% depending on method; check PayMongo's pricing) | On sales |
| Couriers | Per shipment, normally borne by shipping fees | On sales |
| Dokan Pro | Annual USD licence by tier (optional) | Only if approved |
| AI chatbot (Claude API) | Usage-based | Phase 8, if approved |
| Email (MailPoet) | Included with Business within its sending limits (verify) | Phase 8 |
| Professional services | Lawyer (privacy, T&C, ITA), accountant (BIR, VAT, withholding) | Before launch |
**Baseline: ₱13,992/yr hosting plus transaction fees.** Everything else is ₱0 unless approved.

---

## 4. Database & data ownership

### Storage
| Data | Where |
|---|---|
| Products, variations | `posts`/`postmeta` + `wc_product_meta_lookup`; owner = `post_author` (Dokan convention) |
| Supplier cost | product/variation meta `_supermall_cost` (built Phase 6 step 3; planned as `_sm_supplier_cost`; admin & owning supplier only), waiting value `_supermall_cost_pending` |
| Supplier cost at order time | order line item meta `_supermall_unit_cost` (copied at checkout, core 0.19.0); basis for supplier amounts and settlements |
| Supplier earnings view (core 0.20.0) | worked out from order lines (`_supermall_unit_cost` × net quantity), cached per supplier in a transient keyed by option `supermall_earnings_rev` (changed after any order change); Dokan's commission ledger is not used for suppliers |
| Paid ("released") stamp | order meta `_supermall_released_at`, set when an order first becomes processing/completed; suppliers only see cancelled/refunded orders that carry it |
| Retail price | WooCommerce `_regular_price` / `_sale_price` (**admin only**) |
| Orders | WooCommerce **HPOS** tables (`wc_orders`, `wc_order_addresses`, `wc_orders_meta`, `wc_order_operational_data`) |
| Supplier sub-orders | WooCommerce child orders created by Dokan + Dokan's order map table (verify names) |
| Supplier balances/withdrawals | Dokan ledger tables (verify names) |
| Customers | `users`/`usermeta`, `wc_customer_lookup` |

### Custom tables (`{prefix}sm_*`, versioned migrations, indexed)
| Table | Purpose | Key indexes |
|---|---|---|
| `sm_shipments` | One row per supplier shipment: sub-order, supplier, courier, tracking no., status, ETA | (order_id), (supplier_id, status), (tracking_no) |
| `sm_shipment_events` | Status timeline (manual or courier webhook) | (shipment_id, created_at) |
| `sm_settlements` / `sm_settlement_lines` | Settlement batches per supplier and the order lines they cover | (supplier_id, period), (order_item_id) unique |
| `sm_returns` / `sm_return_items` | RMA requests, approvals, refunds | (order_id), (supplier_id, status) |
| `sm_payment_events` | Raw webhook log + idempotency key; reconciliation | (gateway, event_id) **unique** |
| `sm_notifications` | On-site notifications | (user_id, read_at, created_at) |
| `sm_wishlist_items` | Wishlist | (user_id, product_id) unique |
| `sm_addresses` | Address book | (user_id) |
| `supermall_audit` (built Phase 6 step 3, migration 0015; planned as `sm_audit_log`) | Append-only business audit trail (who, when, object, action, old/new value, note); read in WooCommerce → Supplier review → Change log (core 0.21.0); also records supplier changes (`supplier_set`, user IDs). No IP address or customer data (data minimisation) | (object_type, object_id), (action, created_at) |
| `sm_price_history` | Retail and cost price changes | (product_id, changed_at) |

### Access matrix
| Data | Admin | Staff (support) | Supplier | Customer |
|---|---|---|---|---|
| Retail price | RW | R | R (own products) | R |
| Supplier cost | RW | – | RW own (changes may need approval, D) | – |
| Margin, platform financials | R | – | – | – |
| Product content | RW + approve | R | RW own → pending review | R published |
| Stock | RW | R | RW own | R (indicator) |
| Customer name/phone/shipping address | RW | R | R **own sub-orders only** | own |
| Customer email, history, payment | RW | R | – | own |
| Shipments | RW | RW | RW own | R own |
| Settlements | RW | – | R own | – |
| Returns | RW | RW | R/respond own | create/R own |
| Settings, roles, branding | RW | – | – | – |

---

## 5. Order workflows

### Customer order
```
Cart ─► Checkout (one page, one payment)
  1. Re-validate stock & prices server-side (Woo) + per-supplier package shipping (sm rate table)
  2. Payment: PayMongo hosted page ─► webhook (signature verified, idempotent via
     sm_payment_events) ─► order "processing"; COD ─► "processing" (cap rules)
  3. Parent order created (HPOS) ─► Dokan creates one sub-order per supplier
  4. supermall-core: create sm_shipments rows, compute supplier earnings at cost,
     audit-log, queue notifications (Action Scheduler)
  5. Customer gets ONE confirmation from Supermall (supplier sub-order emails to customers suppressed)
Failures: payment failed/expired ─► order stays pending ─► recovery email ─► auto-cancel
  after hold window, stock released. Stock conflict at payment ─► flag for admin, refund or backorder rule.
```

### Supplier fulfilment
```
Notified ─► Accept (or reject with reason ─► admin reassigns/cancels line)
 ─► Print packing slip ─► Pack ─► Enter courier + tracking ─► Shipped
 ─► Delivered (supplier/courier/customer confirm) ─► return window ─► eligible for settlement
Failed delivery ─► re-attempt or return-to-sender ─► restock or write-off ─► customer refund
```

### Customer tracking (built Phase 7 step 2, core 0.24.0)
The customer sees one "Delivery" section on their order page (`Orders\CustomerTracking`, rules in
`Orders\TrackingRules`): overall progress (Being prepared / Partly shipped / Shipped / Delivered) and every parcel of
every supplier part as one list, numbered in sending order ("Parcel 1 of 3" once nothing is still being prepared), with
courier, tracking number and On the way / Delivered. No supplier, sub-order number or which-supplier-sent-what.
Each new parcel fires `supermall_parcel_added` (sub-order ID, tracking) → customer email "A parcel from your order is on
its way" (`Orders\ParcelShippedEmail`, a WooCommerce email the owner can switch off or reword). WooCommerce's
completed email says "delivered" unless the owner saved their own subject/heading. Tracking links: only for courier
pages the owner confirms (`TrackingRules::TRACKING_URLS`, empty for now).

### Status sync (built Phase 7 step 3, core 0.25.0)
The customer's (main) order follows its supplier parts (`Orders\StatusSync`, rules in `Orders\FulfilmentRules`), on
every part status change, after Dokan's own check: every active part sent → "Shipped"; every active part delivered →
"Completed" (customer gets the "delivered" email); a part back to Processing → main back to Processing. Cancelled and
refunded parts do not count (Dokan Lite alone never completes an order with a cancelled part). Only main orders in
Processing or Shipped are changed; others are left to the admin. Each change: private order note + audit
`status_synced`. No "partly shipped" order status (decision 2026-12-12): the main order stays Processing and the
customer's Delivery section says "Partly shipped".

### Fulfilment follow-up (built Phase 7 step 3)
WooCommerce → Fulfilment (`Admin\Fulfilment`, admins only): one line per supplier part (sub-order, or unsplit order;
split main orders excluded with a `has_sub_order NOT EXISTS` meta query, paginated 30 per page, oldest first) in tabs
Waiting to ship / On the way / Delivery problems, with days waiting and "Late" (not sent 2 days after payment; not
delivered 7 days after the last parcel; defaults in `FulfilmentRules`), and a customer order # search. The admin sets a
parcel's delivery problem (failed delivery attempt / returned to sender; admin-post, nonce per part,
`manage_woocommerce`): stored on the parcel, part flagged with meta `_supermall_delivery_problem` for the tab, order
note, audit `parcel_problem`, action `supermall_parcel_problem` → customer email "A delivery update on your order"
(`Orders\ParcelProblemEmail`). Customer and supplier views show the problem. What happens after a return (send again
= admin moves the part back to Processing; or cancel/refund) is the admin's call; refunds come in step 4.

### Settlement
Weekly/bi-weekly batch (D): lines delivered **and** past the return window → supplier cost ×
qty − approved deductions (returns, penalties) → batch reviewed by admin → paid (bank/GCash/Maya)
→ marked paid with reference → supplier sees statement. Withholding tax line if the
accountant confirms RR 16-2023 applies.

### Refunds & returns
**Refund copy (built Phase 7 step 4a, core 0.26.0).** Refunds are made on the customer's (main) order, where the
payment is. `Orders\RefundMirror` (on `woocommerce_order_refunded`) copies the refunded lines to the supplier part
they came from (Dokan's `_dokan_parent_order_item_id`), as a `wc_create_refund` record with `refund_payment` and
`restock_items` off; the plan is worked out by `Orders\RefundRules` in centavos. The main refund keeps the copy IDs
(`_supermall_refund_copies`, or `none`), each copy names its source (`_supermall_copy_of_refund`); deleting the main
refund deletes its copies. Amount-only and delivery-fee refunds are not copied (R4: platform absorbs). WooCommerce's
customer refund emails are off for supplier parts.

**Cancellation requests (step 4a).** Stored as a list in order meta `_supermall_requests` on the customer's order
(states requested → approved → refunded, or refused); `_supermall_open_request` = '1' flags the order for the admin
queue (Fulfilment → Cancellation requests). Approval re-checks the items are unsent and records the held quantities on
the supplier part (`_supermall_cancelled_items`, part line → quantity); supplier views, slip and amounts use
`RequestRules::to_send()` = ordered − refunded − held. When a refund covers the request (refunded quantity since
approval, kept in `before`) the request becomes refunded and the hold is released (the refund copy now carries the
quantity). Customer form: signed-in owner only, nonce per order; admin decision: `manage_woocommerce`, nonce per order.

**Returns (step 4b, core 0.27.0).** Same request list (`type` = `return`, states requested → approved → received →
refunded, or refused; `back` = the item comes back). A customer may ask for items of a part completed at most
`RequestRules::RETURN_DAYS` (7) days ago, less refunded and open quantities. Approval re-checks the part is still
completed and the items not refunded; with `back`, the supplier is emailed and their order view offers "Mark return
received" (nonce per part + `SupplierOrders::supplier_order()` ownership + the request must hold a line of that part);
admins can mark it too (admin-post, `manage_woocommerce`). Received (or approved without `back`) → the admin refunds;
`on_refund` closes the request. Photos (`Orders\ReturnPhotos`): `is_uploaded_file`, `getimagesize` type and size
checks, re-encoded by GD only (no metadata), stored as `<32 hex>.jpg` in `uploads/supermall-returns-<32 hex>/` (random
folder name in option `supermall_return_photos_dir`), served by `?supermall_return_photo=<name>&order=<id>` after a
permission check (admins; supplier of a part holding the request's items), 404 otherwise; deleted on
`woocommerce_before_delete_order`. Settlement deducts refunds made after a supplier was paid (step 5).

**Settlements (step 5, core 0.28.0).** Tables `{prefix}supermall_statements` (unique supplier + week; status open →
approved → paid, or open → closed when the net is ≤ 0; cached totals in centavos; payout date, method, reference,
amount, who) and `{prefix}supermall_statement_lines` (kind sale / deduction / adjustment / carry; unique `line_key`;
order, item, quantity, unit cost, signed amount, note). Created by migration 0017 (`StatementStore::install`, dbDelta).
`Settlements::build($now)` (option lock) targets the last week that has ended: completed orders without
`_supermall_settled` and completed at least 7 days before that Sunday, read oldest first in pages of 200 (since
0.28.1: orders still on hold are skipped by offset so they never block newer ones; the in-memory cache is cleared
between pages; reading stops after 20 s with `more` set, the weekly job then queues `supermall_settlements_build_more`
and "Build now" says to press it again; orders of the store's own products, whose seller is a store manager, are
flagged `store`: nothing to pay) → each item checked with
`SettlementRules::hold()` (window, supplier, open request on the customer-order line, cancelled-not-refunded, cost);
ready items become `sale:<part item>` lines; a part is flagged settled when nothing is left; split customer orders are
flagged `main`. Refunds on an order with sale lines set `_supermall_settle_recheck`; the build adds
`ded:<item>:<level>` lines from quantities (paid-for − deducted − still owed), never editing earlier statements.
Closed statements with a negative net get one `carry:<id>` line on the supplier's next statement. Lines are inserted
with `INSERT IGNORE … SELECT … WHERE status = 'open'`, so a concurrent approval cannot miss a line; approval moves the
status first and then freezes the totals. Withholding: option `supermall_settlement_withholding_bp` (basis points,
max 1500), half-up on positive totals, frozen at approval. Admin actions: `admin-post.php?action=supermall_settlement`
(`manage_woocommerce`, nonce per action and statement); CSV `supermall_settlement_csv` (nonce). Supplier: Earnings
page `?statement=<id>` and `?supermall_statement_csv=<id>` (nonce), own statements only. Audit actions
`statement_built|adjusted|approved|reopened|paid`, `withholding_rate`. Weekly Action Scheduler job
`supermall_settlements_build` (group `supermall`), scheduled from `admin_init`. COD slip amount:
`SupplierShipping::cod_amount()` + `SettlementRules::cod_amounts()`.

---

## 6. Project structure (Git repository)
```
supermall/
├── CLAUDE.md  REQUIREMENTS.md  ARCHITECTURE.md  PROGRESS.md
├── CHANGELOG.md  TESTING.md  DEPLOYMENT.md
├── docs/            decisions (ADRs), settings-log.md, runbooks
├── plugins/
│   └── supermall-core/
│       ├── supermall-core.php      bootstrap only
│       ├── composer.json           PSR-4 Supermall\ → src/
│       ├── src/
│       │   ├── Core/               container, migrations, capabilities, settings
│       │   ├── Catalog/            supplier cost, price lock, import/export columns
│       │   ├── Import/             CSV checker for WooCommerce's importer (used by scripts/check-import.php)
│       │   ├── Supplier/           privacy filters, Dokan UI hiding, onboarding
│       │   ├── Storefront/         unified-store layer, wishlist, compare, recently viewed, recommendations
│       │   ├── Orders/             statuses, workflow, validation
│       │   ├── Shipping/           rate table method, shipments, courier adapters (interface)
│       │   ├── Payments/           webhook log, idempotency, reconciliation
│       │   ├── Settlements/        batches, statements, withholding
│       │   ├── Returns/            RMA
│       │   ├── Notifications/      on-site + email triggers
│       │   ├── Audit/              audit logger
│       │   ├── Reports/            profit, fulfilment, supplier KPIs
│       │   ├── Rest/               REST controllers (permission_callback everywhere)
│       │   └── Cli/                WP-CLI commands (import, migrate, reconcile)
│       ├── migrations/  templates/  assets/  languages/
│       └── tests/  (unit/, integration/, isolation/)
├── themes/
│   └── supermall/                  custom block theme (no parent)
│       ├── theme.json  style.css  functions.php
│       ├── templates/  parts/  patterns/  assets/  inc/
├── docker/                         local stack (compose, WP-CLI, seed data)
├── tests/e2e/                      Playwright storefront & supplier flows
├── tools/                          phpcs.xml, phpstan.neon, seed generators
└── .github/workflows/              CI: lint, phpstan, phpunit, e2e; deploy
```
Deployment maps `plugins/supermall-core` and `themes/supermall` to `wp-content` through
WordPress.com GitHub Deployments (exact mapping verified in Phase 2).

---

## 7. Theme & UI approach
Custom lightweight **block theme** (no page builder, no parent): theme.json design tokens
(colour, type scale, spacing), WooCommerce blocks for product grids, filters, cart and checkout.
Small vanilla-JS modules for sticky header, mega menu, mobile bottom nav, countdown,
skeleton states and autocomplete. No jQuery on the storefront where avoidable. Target: LCP < 2.5 s
and INP < 200 ms on mid-range Android over 4G; JS budget about 100 KB gz on product pages.

## 8. Security architecture
WordPress.com WAF + brute-force protection · WordPress.com 2FA for admins (enforced) · Two
Factor for suppliers/staff · least-privilege custom capabilities (`sm_manage_settlements`,
`sm_view_margins`, …) · every REST route has a `permission_callback` that checks ownership ·
nonces on all forms/AJAX · `$wpdb->prepare` · escaping · rate limiting on login, checkout,
search and REST (object-cache counters) · webhook HMAC verification + idempotency · secrets
only in wp-config constants/WordPress.com secrets, never in Git or the database · append-only
audit log · daily (Premium) / real-time (Business) backups · supplier-isolation test suite.

## 9. Performance & scale
HPOS · Woo product lookup tables · Jetpack Search offloads search & facets · edge cache for
anonymous pages, cart/checkout/account bypass · object cache for computed data (recommendations,
rates) · Action Scheduler for emails, settlements, imports, webhooks · indexed custom tables ·
paginated queries only · images via the WordPress.com CDN (WebP) · load testing only with
WordPress.com's agreement (or against staging at low rates).

## 10. International expansion readiness
Prices stored in PHP; multi-currency/multi-language added later (plugin choice deferred).
Shipping adapters are provider-agnostic. Suppliers carry a country and currency for settlements.
