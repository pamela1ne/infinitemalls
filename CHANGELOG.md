# CHANGELOG.md

All notable changes to the Supermall project. Format: date, phase, change.

## 2026-12-15: Phase 8 step 3 (marketing emails), core 0.32.0 (local only, not on live)
### Added
- `Marketing\MailPoetRules` for MailPoet free 5.48.0 (owner decisions E1 Sending Service free, E2 confirmation email
  on, E3 partial tracking; R1 (b) as recommended):
  - copying an account into MailPoet is never consent (new copies "unsubscribed"; ticking the box still works);
  - supplier, admin and staff addresses always unsubscribed: on copy, forms, API, confirmation, role change and a daily
    Action Scheduler check (`supermall_mailpoet_staff_check`);
  - an automation that emails straight after an order or cart event (MailPoet sends those to every buyer, opted in or
    not) cannot be saved: "add a Delay step";
  - review-request email stopped for supplier sub-orders and for orders that are cancelled, failed, refunded, have a
    refund or a return/cancel request that is not refused (the run is marked failed with the reason);
  - MailPoet cookies only with "Analytics" consent; back-in-stock always needs the confirmation click; supplier roles
    removed from every MailPoet permission; warning on the dashboard and MailPoet screens when settings drift.
- Email texts approved 2026-12-15: `docs/content/marketing-email-drafts.md` ([OWNER] gaps open).
- Local stack: Mailpit mail catcher; seeds `marketing-setup.php`, `marketing-automations.php`, `mailpoet-tick.php`.
### Added (tests)
- `tests/e2e/marketing.js` (13 checks, every request leaving localhost blocked); PHPUnit `MailPoetRulesTest` (7 tests).

## 2026-12-15: Phase 8 step 2 (cookie consent and analytics), core 0.31.0 (live 2026-12-15, with WP Consent API 2.1.0)
### Added
- `Privacy\Consent` with WP Consent API 2.1.0 (owner decisions M2, C1 supermall-core banner, C2 nothing before
  "Accept"):
  - banner with Reject / Accept / Settings (equal buttons), "Cookie settings" at the bottom of every page, keyboard and
    phone friendly; shown only when something needs consent; choices kept 180 days; opt-in for everyone;
  - tracker scripts (Google tag, Google Ads, Meta, Microsoft Clarity, TikTok, LinkedIn, Bing, WordPress.com Stats) are
    printed inert and started only after their category is allowed; without WP Consent API they never start;
  - Google consent defaults "denied" for every visitor (both Google plugins limit it to Europe by default);
  - Google Analytics for WooCommerce: advertising features always off;
  - WooCommerce order attribution (`sbjs_*` cookies) waits for "Analytics" instead of "marketing", and is off
    without WP Consent API;
  - withdrawing consent deletes the tracking cookies and reloads the page without the trackers.
- Local stack: WP Consent API 2.1.0 and Google Analytics for WooCommerce 2.5.1 (read-only mounts); seed
  `docker/seed/consent-setup.php` (fake ID `G-TEST000000`).
- Drafts for owner approval: `docs/content/cookie-banner-and-privacy-drafts.md` (banner text, Privacy Policy section).
### Added (tests)
- `tests/e2e/consent.js` (10 checks, every request leaving localhost blocked and recorded); PHPUnit `ConsentTest`.

## 2026-12-15: Phase 8 step 1b (AEO and GEO), core 0.30.0 and theme 0.9.0 (live 2026-12-15)
### Added
- `Seo\AiVisibility`: robots.txt gets one group naming the AI search, answer and training crawlers (OAI-SearchBot,
  ChatGPT-User, Claude-SearchBot, Claude-User, PerplexityBot, Perplexity-User, DuckAssistBot, MistralAI-User, GPTBot,
  ClaudeBot, Google-Extended, Applebot-Extended, CCBot, Meta-ExternalAgent, Amazonbot) with exactly the rules every
  crawler gets, so private pages stay blocked for them too (owner decision G1: allow all). Nothing is added while the
  site is not public.
- Yoast `llms.txt` (decision G2): migration **0018** turns it on; supermall-core keeps it in manual mode with the Shop
  and only public pages (never cart, checkout, account or supplier pages) and plain-text descriptions.
- `Seo\ProductData`: Product structured data gets the brand (Brands taxonomy) and the visible attributes as properties
  (max 20); the Organization gets the tagline as description and "Philippines" as area served. Return policy and
  shipping details are left out on purpose (fault-only returns cannot be expressed; delivery fees not set yet).
- Block `supermall/key-facts` ("Product key facts"): brand, up to 4 attributes, price per kg (single bag size), stock,
  delivery (free-delivery line only when every zone has the same minimum), cash on delivery (only when COD is on, with
  its cap), returns (only when the returns page is published). Rendered in the HTML, no script.
- Theme 0.9.0: Key facts on the single-product template, styles in `product.css`.
- Drafts for owner approval (not published): `docs/content/faq-and-category-drafts.md`.
### Added (tests)
- `seo.js` 15 checks (AI robots group, llms.txt, product brand/properties, Key facts; llms.txt in the supplier-leak
  scan); PHPUnit `AiVisibilityTest`, `ProductDataTest`, `KeyFactsTest`.
### Fixed (tests)
- `settlements.js` opens the statements page that holds this run's statement (after many runs it is past the first
  12).

## 2026-12-15: Phase 8 step 1 (SEO foundation), core 0.29.0 (live 2026-12-15, with Yoast SEO 29.1)
### Added
- `Seo\Seo` (works with Yoast SEO free 29.1; private-page rules also work without it):
  - cart, checkout, my-account, the supplier dashboard and every Dokan page: noindex, and left out of Yoast's and
    WordPress's sitemaps;
  - filter, price, rating and sort URLs of the shop and categories: "noindex, follow" (canonical already points to
    the plain listing);
  - Yoast settings enforced in code: no author, date or attachment pages (removes the author sitemap that listed the
    admin login), "–" separator, site represents the company (never a person), category/brand/tag titles without
    "Archives";
  - description fallback: product short description, else description (plain text, ≤155 characters, cut at a word);
    category description; site tagline on the home page;
  - products shared as Open Graph "product" with price, currency and availability;
  - no person in structured data (Person pieces and author links removed), no author tag or "Written by" label on blog
    posts (Yoast printed the admin's display name there); one breadcrumb set per page (WooCommerce's copy dropped
    while Yoast prints its own); titles never end in a separator.
- Product CSV checker: warning for camera or chat-app photo names (`IMG_1234.jpg`, `WhatsApp Image …`).
- Local stack: Yoast SEO 29.1 (`docker/fetch-plugins.sh`, read-only mount like the other plugins).
### Added (tests)
- `tests/e2e/seo.js` (11 checks, including a supplier-leak scan of every page, sitemap and structured-data block),
  seed `docker/seed/seo-setup.php`; PHPUnit `SeoTest` and camera-name tests.

## 2026-12-14: Phase 7 step 6 (isolation and regression tests), core 0.28.1 (live 2026-12-15)
### Fixed
- Returns on single-supplier orders (Dokan does not split them, so the order itself is the supplier's part): the
  supplier now gets the "return coming back" email, sees the Returns panel and photos, and can mark the item received.
- Weekly settlement build: orders of the store's own products (seller is a store manager) are left out as "nothing to
  pay" instead of being held every week as "No cost recorded at checkout" (and could never be made out to the admin
  account); delivered orders are read in pages with held ones skipped, so they can no longer block newer orders once
  2,000 pile up; the build stops after 20 seconds ("built in part"; the weekly job continues by itself).
- Supplier Earnings: memory no longer grows with the number of orders (1,300 orders: 108 MB → 28 MB).
### Added (tests)
- `tests/e2e/isolation.js` ISO-4 to ISO-7 (22 new checks), new `tests/e2e/journey.js` (whole order life, amounts
  exact to the centavo, every email checked, phone layouts), single-supplier return check in `returns.js`, store's
  own products check in `settlements.js`; local load-data seed `docker/seed/load-orders.php`.

## 2026-12-14: Phase 7 step 5 (supplier settlements), core 0.28.0 (live 2026-12-14)
### Added
- Weekly supplier statements (`Settlements\*`): two new tables via migration 0017 (additive); items delivered and
  past the 7-day return window, with no open request and a recorded cost, at cost × (quantity − refunded); unique
  line keys so nothing is paid twice; refunds after an item is on a statement become deductions on the next one;
  negative weeks carry forward; withholding rate setting (0% until confirmed).
- WooCommerce → Settlements: Build now, items on hold, weeks, statements, adjustments, approve, record payout (locks
  the statement), reopen before payment, history, CSV per week and per statement. Weekly build every Monday 01:00
  (Action Scheduler).
- Emails: "Supplier statement paid" (supplier), "Supplier statements ready" (admin).
- Supplier Earnings: new cards (being prepared, waiting for the return window, ready for the next statement, paid
  this month), Statements list and detail, own CSV.
- COD packing slip: "Amount to collect" for that parcel (S1), or "Ask the store" when it cannot be worked out.
- 10 PHPUnit tests; new `tests/e2e/settlements.js` (13 checks), added to `tests/e2e/run.sh`.
### Changed
- Supplier Earnings cards replaced (see above); the "Delivered by month" table stays.

## 2026-12-14: Phase 7 step 4b (returns), core 0.27.0 (live 2026-12-14)
### Added
- Customer returns on My Account → order: items delivered in the last 7 days, fault reasons only (R1), description,
  up to 3 photos (`Orders\ReturnPhotos`: re-saved with GD without metadata, random names, viewable by admins and the
  item's supplier only, deleted with the order).
- Fulfilment tab renamed "Customer requests": return rows with photos; Approve (item comes back or not) / Not approve;
  "Mark item received". Supplier order view: "Returns" with photos and "Mark return received" (own part only).
- Emails: return received / approved / not approved / item back (customer); new return and "item received: refund it"
  (admin); "a return is coming back to you" (supplier). Email titles now "Cancellation and return updates", "New
  cancellation or return request", "Items cancelled or returned (supplier)".
- 4 PHPUnit tests; new `tests/e2e/returns.js` (12 checks), added to `tests/e2e/run.sh`.
### Fixed (before release)
- Photo names ending in a line break were accepted by the name check (`$` → `\z`).

## 2026-12-14: Phase 7 step 4a (refund copy, cancellation requests), core 0.26.0 (live 2026-12-14)
### Added
- `Orders\RefundMirror` + `Orders\RefundRules`: refunds of items on a customer order are copied to the matching
  supplier part (same lines, quantities, amounts; no money moved, no restock), so supplier amounts drop (step 0 F1).
  Amount-only/delivery refunds are not copied. Deleting a refund deletes its copy.
- Customer cancellation requests (`Orders\CancelRequests`, `Orders\RequestRules`): "Cancel items" on My Account →
  order for items not yet sent; admin tab WooCommerce → Fulfilment → Cancellation requests (`Admin\RequestQueue`) to
  approve or not approve; approval holds the items on the supplier part; refunding them closes the request.
- Emails (WooCommerce → Settings → Emails): "Cancellation request updates" (customer), "New cancellation request"
  (admin), "Items cancelled (supplier)".
- Supplier order view, packing slip and amounts show only what is left to send; "(n cancelled: do not send)"; no
  parcel can be added when nothing is left. Fulfilment's Items column counts items to send.
- 7 PHPUnit tests; new `tests/e2e/refunds.js` (16 checks), added to `tests/e2e/run.sh`.
### Fixed (before release)
- The refund copy triggered WooCommerce's "partially refunded" email for the supplier part (a second email with the
  sub-order number); refund emails are now off for supplier parts.

## 2026-12-12: Phase 7 step 3 (status sync, fulfilment), core 0.25.0 (live 2026-12-12)
### Added
- `Orders\StatusSync` + `Orders\FulfilmentRules`: the customer's order becomes Shipped when every active supplier
  part is sent and Completed when every active part is delivered (cancelled/refunded parts ignored); back to
  Processing if a part is sent back to being prepared. Logged (`status_synced`) with an order note.
- Admin page WooCommerce → Fulfilment (`Admin\Fulfilment`): Waiting to ship / On the way / Delivery problems, days
  waiting, "Late" flags (2 days to ship, 7 days to deliver), customer order # search.
- Delivery problems on a parcel (failed delivery attempt, returned to sender), set by the admin: customer email
  "A delivery update on your order" (`Orders\ParcelProblemEmail`, listed in WooCommerce → Settings → Emails),
  shown on the customer's order page and the supplier's order view; logged (`parcel_problem`).
- 5 PHPUnit tests; `phase7.js` 21 → 27 checks.
### Fixed (before release)
- The order page called a helper on an email class; on pages where WooCommerce had not loaded `WC_Email` that was a
  fatal error. The text now lives in `CustomerTracking::problem_text()`.

## 2026-12-12: Phase 7 step 2 (customer tracking), core 0.24.0 (live 2026-12-12)
### Added
- Customer order page (My Account → order, order received): "Delivery" section with progress and every parcel
  ("Parcel 1 of 3", courier, tracking number, On the way / Delivered); never a supplier or sub-order
  (`Orders\CustomerTracking`, `Orders\TrackingRules`, `assets/css/customer-tracking.css`).
- Customer email "Parcel on its way" (`Orders\ParcelShippedEmail`, templates `emails/customer-parcel-shipped.php`
  + plain), one per parcel, listed in WooCommerce → Settings → Emails. New action `supermall_parcel_added`.
- 5 PHPUnit tests; `phase7.js` 14 → 21 checks (19 without screenshots).
### Changed
- WooCommerce completed email: subject "Your {site_title} order #{order_number} has been delivered", heading "Your
  order has been delivered", body "Your order has been delivered. We hope you enjoy it." Owner-saved subject or
  heading wins.
- Test seed `phase7-order.php` uses province code `00` (Metro Manila) instead of the invalid `MNL`.

## 2026-12-12: Phase 7 step 1 (shipping), core 0.23.0 (live 2026-12-12)
### Added
- Order status "Shipped" (`Orders\ShippedStatus`): after Processing, counts as paid; kept out of Dokan's
  main-to-sub-order status copying.
- `Suppliers\SupplierShipping` + `Orders\ShippingRules`: suppliers send their part of an order in parcels (courier +
  tracking number), correct tracking until delivered, print a packing slip without prices; parcels logged and noted.
  Read-only "Parcels" box on the admin order screen.
- `tests/e2e/phase7.js` (14 checks, in `run.sh`), `docker/seed/phase7-order.php` (local only); 9 PHPUnit tests.
### Changed
- "Mark as delivered" only after the order is shipped. Supplier order tabs: To prepare, Shipped, Delivered,
  Cancelled or refunded. Earnings card "Being prepared" is now "Not yet delivered" (includes shipped orders).

## 2026-12-12: Phase 6 step 7 (isolation tests), core 0.22.0 (live 2026-12-12)
### Added
- `tests/e2e/isolation.js` (29 checks, run by `tests/e2e/run.sh`): two test suppliers try to reach each other's
  products, photos, sizes, orders, customers and earnings through pages, AJAX, REST and wp-admin with valid nonces;
  retail price tampering refused and logged; order view shows delivery contact only.
- `docker/seed/iso-session.php` (local only): one-hour session cookie plus nonces minted for that session.
- 2 PHPUnit tests.
### Changed
- Suppliers can no longer use WooCommerce's size requests (save, add, remove, bulk edit, link sizes; save
  attributes). A partial request could hide a size or clear its label on their own product. Size costs still go
  through the product form.
### Fixed
- Dokan's product search for linked products listed other suppliers' products (names) to a supplier, also when
  asked for another supplier's ID. Suppliers now get only their own products and sizes.

## 2026-12-12: Phase 6 step 6 (admin tools), core 0.21.0 (live 2026-12-12)
### Added
- WooCommerce → Supplier review (`Admin\SupplierReview`, `Admin\ReviewRules`): new products waiting for review;
  cost changes with Approve / Reject and margin; margins list (missing cost first, lowest margin, filters); change
  log viewer. Menu count of waiting items.
- `Admin\SupplierImport`: "Supplier" and "Supplier cost" columns for WooCommerce's product import and export;
  supplier changes logged whatever makes them.
- Import checker: the two columns; hidden price/cost/supplier `Meta:` columns refused. Template and guide updated.
- 3 Phase 6 e2e checks, `docker/seed/import-test.php` (local only); 25 PHPUnit tests.
### Fixed
- Negative page numbers opened a later page instead of the first (supplier Orders, Earnings).
- Negative margin percentage used a hyphen instead of the minus sign.

## 2026-12-12: Phase 6 step 5 (supplier earnings), core 0.20.0 (live 2026-12-12)
### Added
- `Suppliers\SupplierEarnings` + `Suppliers\EarningsRules`: supplier Earnings page (menu after Orders): being
  prepared, delivered this month, delivered all time, delivered by month, and each month's orders; amounts are the
  cost recorded at checkout × quantity, less refunded items. Read-only; no payouts.
- Migration 0016: sets Dokan's rewrite-rebuild flag once so `/dashboard/earnings/` opens.
- 3 new Phase 6 e2e checks; 15 PHPUnit tests.

## 2026-12-11: Phase 6 step 4 (supplier orders), core 0.19.0 (live 2026-12-11)
### Added
- `Suppliers\SupplierOrders` + `Suppliers\OrderRules`: supplier Orders page with tabs (To prepare, Delivered,
  Cancelled & refunded), own paid sub-orders only; order view with items, quantity, supplier cost, delivery
  name/mobile/address and note; "Mark as delivered (completed)" for paid orders only.
- `Orders\CostSnapshot`: the approved supplier cost is stored on each order line at checkout (`_supermall_unit_cost`).
- Trimmed supplier emails (`templates/emails/supplier-order.php` + plain): no customer email, retail prices, totals
  or payment method. New-order email sent when an on-hold order becomes paid; not for unpaid on-hold orders.
- 4 new Phase 6 e2e checks; 26 PHPUnit tests.
### Changed
- Suppliers can no longer export orders, change status in bulk or freely, add/read order notes, add tracking or
  search customers (Dokan AJAX and REST order/customer/report/dashboard routes refused).
- Build includes `templates/`; PHPCS checks `templates/`. Local WooCommerce pinned to 11.3.2 in `docker/fetch-plugins.sh`.

## 2026-12-11: Phase 6 step 3 (supplier products), core 0.18.0 (live 2026-12-11)
### Added
- `Suppliers\SupplierProducts` + `Suppliers\ProductRules`: suppliers cannot change retail price, sale price, sale
  dates or product type, or publish, by any route (Dokan form, Dokan REST/AJAX, WooCommerce REST, WordPress REST,
  product objects, post meta); attempts are restored and logged. "Your cost price" field (per size for products with
  sizes); changes wait for admin approval, the approved cost applies until then. Supplier product list includes
  products with sizes.
- `Admin\ProductCost`: supplier cost, waiting cost with Approve/Reject and margin on the product screen and per size;
  Cost column in the products list.
- `Audit\AuditLog` and migration 0015: table `{prefix}supermall_audit` (append-only).
- `assets/js/supplier-products.js`; product-form styles in `supplier-dashboard.css`.
- `docker/seed/phase6-test-setup.php` (local test product with sizes); 7 new Phase 6 e2e checks.
- Local stack: WooCommerce 11.3.1 → 11.3.2 (matches live); all tests re-run and passing.
### Changed
- Suppliers lose `publish_products`, `dokan_import_product`, `dokan_export_product`, `dokan_duplicate_product`.
### Fixed
- A supplier save could turn a product with sizes into a simple product and delete its sizes (Dokan Lite).
- Suppliers could change retail prices and hidden product fields through the WooCommerce REST API.
- Product RSS feed named the supplier as author (step 0 gap); now the store name.

## 2026-12-11: Phase 6 step 2 (dashboard shell), core 0.17.0 (live 2026-12-11)
### Added
- `Suppliers\SupplierDashboard`: supplier menu Overview / Products / Orders on Dokan's classic pages; Overview
  with counts only (no money); withdraw, settings and React dashboard pages, AJAX and REST refused for suppliers;
  `assets/css/supplier-dashboard.css` (store colours, phone fixes).
- Phase 6 e2e: menu links, overview, refused payouts/settings, phone layout.
### Fixed
- Supplier privacy (step 0): signed-in users could read `/wp/v2/users/me` but not their own record by ID, which
  broke Dokan's React dashboard for suppliers.

## 2026-12-11: Phase 6 step 1 (supplier accounts), core 0.16.0 (live 2026-12-11)
### Added
- `Suppliers\SupplierAccess`: suppliers lose blog post, category, comment-moderation, product-category and
  WooCommerce order-admin capabilities (checked at run time; admins untouched); the photo-upload endpoints stay
  open to suppliers; Two Factor email code always on for suppliers.
- `tests/e2e/phase6.js` (local, in `tests/e2e/run.sh`) and `docker/seed/test-session.php` (local test sign-in).
### Changed
- `tests/e2e/phase5.js`: the two-supplier order picks Cash on Delivery itself (PayMongo with dummy keys was listed first locally).

## 2026-12-11: Phase 6 step 0 (close public supplier leaks), core 0.15.0 (live 2026-12-11)
### Added
- `Storefront\SupplierPrivacy`: Dokan REST routes and `/wp/v2/users` closed to the public (suppliers: own store
  record only); author archives, `/store/<name>/` and the Store List page → 404 for non-admins; no user sitemap;
  oEmbed author = store name; Dokan public AJAX actions refused for non-admins.
- Migration 0014: Dokan "Store List" page set to draft (old status recorded in `supermall_migrations`).
- `tests/e2e/supplier-privacy.py`: local leak probe, run by `tests/e2e/run.sh`.

## 2026-12-11: Phase 5 step 5 (PayMongo on the block checkout), core 0.14.0 (live 2026-12-11)
### Added
- `Payments\PayMongoBlocks`: registers PayMongo Hosted Checkout 1.3.2 with the WooCommerce Checkout block (the
  plugin has no block support); payment still runs the plugin's own code.
- `docs/reviews/paymongo-hosted-checkout-1.3.2.md`: code review of the PayMongo plugin.
- `tests/e2e/` Phase 5 end-to-end suite (local only) and `docker/seed/phase5-test-setup.php`.

## 2026-12-11: Phase 5 step 3 (delivery regions) + 5a (COD limit), core 0.13.0 (live 2026-12-11)
### Added
- Migration 0013: shipping zones NCR / Luzon / Visayas / Mindanao; Free delivery from ₱1,500 (on); Standard
  delivery flat rate (off, no fee: owner enters fees).
- `Shipping\DeliveryRates`: only free delivery offered when it applies; cart "Add ₱X more for free delivery" note.
- `Payments\CodLimit`: Cash on Delivery only up to ₱5,000 (server-side), checkout note above the limit.

## 2026-12-11: Phase 5 step 7 (customer emails), core 0.12.0 (live 2026-12-11)
### Added
- `Email\CustomerEmails`: customers get no emails about Dokan sub-orders; the main order's completed email is
  always sent once (Dokan skipped it, and its duplicate guard unhooked WooCommerce's sender).
- Migration 0012: WooCommerce email colours from the theme palette; theme colour sync off.
- `docker/seed/mail-capture.php`: local-only mu-plugin that saves emails to files instead of sending.

## 2026-12-11: Phase 5 step 6 (customer accounts), core 0.11.0 + theme 0.8.0 (live 2026-12-11)
### Added
- `Account\AccountMenu` (no "Downloads"); migration 0010 (avatars off: no Gravatar requests); migration 0011
  (WooCommerce wishlist on, experimental feature, signed-in customers).
- Theme: My Account styles in `commerce.css` (loaded on account pages too).
### Changed
- `Checkout\PhAddress`: My Account address form puts Barangay after the street lines and checks/normalises the
  mobile number.
- `Storefront\UnifiedStore`: removes Dokan's supplier fields from the customer registration form and prints the
  hidden `role=customer` field Dokan's sign-up check needs.

## 2026-12-11: Phase 5 step 4 (checkout, PH address), core 0.10.0 (live 2026-12-11)
### Added
- `Checkout\PhAddress`: required Barangay field; PH address labels and field order; delivery phone must be a
  Philippine mobile number (server-side) and is stored as 09XXXXXXXXX; barangay shown in formatted addresses
  (emails, order pages, admin); delivery phone and barangay copied to Dokan supplier sub-orders.
- Migration 0009: checkout phone field required (`woocommerce_checkout_phone_field`).

## 2026-12-11: Phase 5 step 2 (cart page), theme 0.7.0 (live 2026-12-11)
### Added
- `themes/supermall/assets/css/commerce.css` (+ minified build), loaded only on cart and checkout: white rounded
  panels, brand-gradient checkout buttons, product blurb hidden in cart rows and the checkout summary, totals stay
  in view on desktop.
### Fixed
- Mobile: WooCommerce's sticky "Proceed to Checkout" bar overlapped the theme's bottom navigation.

## 2026-12-11: Phase 5 step 1 (supplier leaks in orders), core 0.9.0 (live 2026-12-11)
### Changed
- `Storefront\UnifiedStore` also removes Dokan's customer "Sub Orders" table, per-supplier shipping packages and
  their "Shipping: <shop>" labels, supplier Reply-To on customer-note emails, and the My Account "Become a Vendor"
  section, page and form handler; registration accepts only the customer role (`dokan_register_user_role`).
### Added
- Migration 0008: Dokan `dokan_appearance.show_register_as_vendor` = off.
- Local helper `docker/seed/checkout-test-setup.php` (two test suppliers, test shipping rate, COD; local only).

## 2026-12-09: Phase 4 step 6 (bulk product import), core 0.8.0 (live 2026-12-11)
### Added
- `docs/import/`: `README.md` (step-by-step guide), `products-template.csv`, `allowed-values.md` (generated by
  `scripts/import-reference.php`).
- `scripts/check-import.php` with `Supermall\Import\{CsvFile, ProductCsvChecker, ImportReference, Issue}`:
  checks a CSV before WooCommerce's importer runs (new and update modes).
- `Admin\ImportBatchFilter`: "Import batch" dropdown on wp-admin → Products (meta `_sm_import_batch`).
- Migration 0007: Bag Size values sorted by number (`name_num`) when still on the default order.
- Local helpers: `docker/seed/make-import-test-csv.php`, `verify-import.php`, `delete-import-batch.php`.

## 2026-12-09: Phase 4 step 5 (recently viewed), core 0.7.0 + theme 0.6.3 (live)
### Added
- Block `supermall/recently-viewed` (`Storefront\RecentlyViewed`), with `assets/js/recently-viewed.js` and
  `assets/css/recently-viewed.css` loaded only where the block renders.
- Theme: the block on the home page (after New Arrivals) and on product pages (before "You may also like").

## 2026-12-09: Phase 4 step 4 (search suggestions), core 0.6.0 + theme 0.6.2 (live)
### Added
- `Search\Suggestions`: REST route `supermall/v1/suggest` (GET, public catalogue data), cached per term with a version
  number bumped on product/category/stock changes; `SuggestQuery` (input cleanup, cache keys); `RateLimiter` +
  `TransientCounterStore` (120 requests/min per salted IP hash; raw IPs never stored).
- `assets/js/search-suggest.js`: ARIA 1.2 combobox on the header search (keyboard, live count, no-match message,
  aborts stale requests, textContent-only rendering). Falls back to normal search on any error.
- Theme: suggestion dropdown styles.
- Unit tests: input normalisation, cache keys, rate limiter (27 tests).

## 2026-12-09: Theme 0.6.1
### Changed
- Product page shows "Price coming soon" when a product has no price yet (was an empty panel).

## 2026-12-09: Phase 4 step 3 (poultry data model), core 0.5.0 + theme 0.6.0
### Added
- Department "Poultry & Farm Supplies": Gamefowl Feeds, Broiler & Layer Feeds, Vitamins & Supplements,
  Feeders & Drinkers, Poultry Equipment (bird icon). Migration 0005 adds only this department.
- `Migrations\CategoryTreeMigration` base (0003 and 0005 share it; a later migration can add one department
  without re-creating categories the owner deleted).
- Migration 0006: attributes Bird Stage (Chick, Grower, Stag, Conditioning, Adult / Breeder), Feed Form
  (Mash, Crumble, Pellet), Bag Size (values come with products); brand B-MEG. `AttributeStore`/`WpAttributeStore`.
- Listing filters: Brand, Bird stage, Feed form. `Storefront\FilterAttributes` maps "sm-attr--{slug}" to the
  site's attribute ID (WooCommerce stores numeric IDs that differ per site).
- Product page: brand above the title; bag-size (variation) pills.
- Unit tests: 0005 only adds poultry and keeps owner deletions; 0006 creates/keeps/idempotent; filter slug parsing (24 tests).
- Local seed: 5 B-MEG Integra samples (1000–4000) with 1 kg / 25 kg variations; stages and prices are placeholders.

## 2026-12-09: Phase 4 step 2, core 0.4.0 + theme 0.5.0
### Added
- Product page template (`single-product.html`): gallery, category chips, title, rating, price panel with sale badge,
  short description, stock, quantity stepper, add to cart, SKU, Description/Additional information/Reviews tabs,
  "You may also like" (related by category and tag).
- `assets/css/product.css`, loaded only on product pages; build script minifies `theme.css` and `product.css`.
- Migration 0004: `dokan_general.enabled_more_products_tab` = off, `dokan_general.show_vendor_info` = off.
- `Storefront\UnifiedStore`: removes Dokan's `seller` and `more_seller_product` tabs regardless of settings, and
  unhooks `dokan_product_seller_info` (cart "Vendor" line) and `dokan_attach_vendor_name` (order item "Vendor:" link).
- Unit tests for the tab guard and migration 0004 (15 tests total).
- Local demo seed: SKUs, short and long descriptions.

## 2026-12-09: Phase 4, core 0.3.0 + theme 0.4.0
### Added
- Migration 0003: general-merchandise category tree (17 departments, 109 subcategories), additive only, display order set.
- `Catalogue\CategoryTree` (single source of truth), `TermStore`/`WpTermStore`, department icons (Lucide, ISC).
- Unit tests: tree validity, icons, full creation, idempotency, never changes existing terms, failure + retry (12 tests).
- `scripts/build-theme.sh` (minifies CSS with lightningcss, zips) and `scripts/build-plugin.sh`.
### Changed
- Theme redesigned to a warm, colourful look: brand gradient header, sunset hero, colour promo cards, multicolour
  category bubbles, fiery Flash Deals band, gradient title accents, amber sale tags, outline add-to-cart buttons.
- Theme loads `theme.min.css` (falls back to `theme.css`).
- Local demo seed now uses the launch categories and has a `reset` mode (local only).

## 2026-12-09: Phase 4 step 1, theme 0.3.0
### Added
- Listing templates (`archive-product`, `product-search-results`): breadcrumbs, highlighted title, sticky filter
  sidebar using WooCommerce Product Filters (category, price, rating, availability, active chips, clear), result count,
  sorting, 4-column cards, pagination, no-results state, mobile filter overlay.

## 2026-12-09: Theme 0.2.0 (redesign, owner request)
### Changed
- New visual language from the owner's reference: violet palette, Urbanist font (self-hosted, OFL),
  white header, large rounded cards, pill chips, highlighted section titles, filled form fields,
  restyled mega menu, countdown chip, promo cards with arrow buttons, rounded footer and bottom nav.
- Focus ring: violet with white gap (white ring inside violet areas).

## 2026-12-09: Phase 3 (design system & storefront)
### Added
- `themes/supermall` 0.1.1: custom block theme (theme.json tokens, header, footer, front page,
  page/single/index/404 templates, mobile-first CSS, product-only search).
- `supermall-core` 0.2.0: storefront blocks (category menu, category bar, category grid, sale
  countdown, mobile bottom nav), cached category tree and sale-end lookup, 3.3 KB vanilla JS.
- `docker/seed/demo-catalogue.php` (local-only demo data; refuses to run elsewhere).
### Fixed
- Theme 0.1.1: keyboard focus ring meets WCAG 1.4.11 contrast on light and dark backgrounds.
### Site changes
- Updated Supermall Core to 0.2.0; installed and activated theme Supermall (0.1.0 → 0.1.1), replacing Assembler.

## 2026-12-09: Phase 2 (foundation)
### Added
- `plugins/supermall-core` 0.1.1: bootstrap, dependency check, HPOS/blocks compatibility,
  settings-as-code migration runner (locked, idempotent, old/new values recorded),
  migrations 0001 (WooCommerce PH baseline) and 0002 (Dokan baseline), status collector,
  admin page WooCommerce → Supermall Status, one status log line per deployed version.
- Unit tests (PHPUnit), PHPCS config, Composer dev tooling.
- `docker/` local stack (WordPress 7.2, MariaDB 11.4, WP-CLI), `fetch-plugins.sh`, `smoke.sh`.
- `docs/settings-log.md` entries for deploy.
### Site changes
- Installed + activated Supermall Core; migrations applied (see docs/settings-log.md).

## 2026-12-09: Site setup (pre-approved by owner)
- Site moved to managed hosting (owner).
- Installed & activated WooCommerce 11.3.1, Dokan Lite 5.3.8, Two Factor 0.17.0,
  PayMongo Hosted Checkout 1.3.2. No configuration yet. See docs/settings-log.md.

## 2026-12-09: Phase 1 (environment, requirements, architecture)
### Added
- CLAUDE.md (permanent instructions), PROGRESS.md (tracker).
- REQUIREMENTS.md: full business & functional requirements with native/plugin/custom mapping.
- ARCHITECTURE.md: architecture, plugin list, costs, data model, access matrix,
  workflows, repo structure, security & performance plans.
- TESTING.md, DEPLOYMENT.md.
### Changed
- Plugin plan extended for the new brief: + PDF Invoices & Packing Slips, Yoast SEO
  (replaces Jetpack SEO), Google for WooCommerce, Meta for WooCommerce, Nextend Social Login.
- Supplier pay model proposed as cost-based (was % commission).
### Removed
- docs/architecture-recommendation.md (superseded by ARCHITECTURE.md).
### Site changes
- None. No plugins installed, no settings changed.
