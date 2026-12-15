# PROGRESS.md: Supermall development tracker

Status legend: `NOT STARTED` · `PROPOSED` · `APPROVED` · `IN PROGRESS` · `BLOCKED` · `DONE`
Rule: one phase at a time, and the next starts only after the owner approves it in chat.

---

## Current status (2026-12-15)
- **Phase 1** Environment, requirements, architecture: `DONE`, approved by owner 2026-12-09
- **Phase 2** Foundation: `DONE`, approved 2026-12-09 (exceptions listed below)
- **Phase 3** Design system & storefront: `DONE`, approved 2026-12-09 ("change it then proceed to building", with redesign)
- **Phase 4** Catalogue & search: `DONE`, owner moved on 2026-12-11 ("go to phase 5"). Carried over (owner): real product
  data, Integra bag sizes/prices/stage/form/photos (conversion file for IDs 29–33)
- **Phase 5** Cart, checkout, payments, accounts: `OPEN, waiting on owner` (delivery fees, PayMongo account, customer-service email, legal pages); everything else done and live
- **Phase 6** Supplier dashboards: `DONE`, approved by owner 2026-12-12 ("yes"); steps 0–7 live (core 0.15.0–0.22.0)
- **Phase 7** Orders, fulfilment, logistics, settlements: `DONE`, approved by owner 2026-12-15 ("yes"); steps 0–6 live (core 0.23.0–0.28.1). Carried over (owner): courier business account before COD, withholding rate, real supplier list
- **Phase 8** Marketing, AI support, SEO, analytics: `IN PROGRESS`, plan approved 2026-12-15 ("yes", M1–M6 as recommended); step 0 done 2026-12-15; step 1 (SEO foundation) live 2026-12-15 (Yoast SEO 29.1 + core 0.29.0); live page output check pending: preview links not on Premium, so the owner checks it signed in; step 1b (AEO/GEO) live 2026-12-15 (core 0.30.0 + theme 0.9.0); owner to check Key facts, /llms.txt and WordPress.com's data-sharing setting signed in; step 2 (consent and analytics) live 2026-12-15 (WP Consent API 2.1.0 + core 0.31.0); owner to check the banner in a private window, approve its text, and create a GA4 property; step 3 (marketing emails) approved 2026-12-15 (E1–E3, texts "yes"), built and tested locally (core 0.32.0 + MailPoet 5.48.0), **waiting for the owner's deploy OK**
- **Pages built:** none (homepage/header/footer are theme templates; no WP pages created)
- **Theme:** Supermall 0.8.0 (custom block theme) · **Plugin:** supermall-core 0.29.0 live 2026-12-15 (migrations 0001–0017)
- **Site:** `infinitemalls.wpcomstaging.com` (ID 258637148), WordPress.com **Premium (monthly)**,
  **Atomic (managed hosting) since 2026-12-09**, Coming Soon, WP 7.2, PHP 8.4.28
- **Plugins active:** WP Consent API 2.1.0 (since 2026-12-15) · Yoast SEO 29.1 (since 2026-12-15) · WooCommerce 11.3.2 (auto-updated by WordPress.com from 11.3.1, seen 2026-12-11; local stack updated to 11.3.2 on 2026-12-11) · Dokan Lite 5.3.8 · PayMongo Hosted Checkout 1.3.2
  (not configured, no keys) · Two Factor 0.17.0 (not enforced yet).

### Blockers for Phase 2
| # | Blocker | Owner action |
|---|---|---|
| ~~BL1~~ | ~~Atomic transfer~~ | **Done 2026-12-09** |
| ~~BL2~~ | ~~No Git remote~~ | **Done 2026-12-09:** private repo `pamela1ne/infinitemalls`, `main` pushed (full history) |
| ~~BL3~~ | ~~WordPress.org downloads~~ | **Done:** allowlisted downloads.wordpress.org, api.wordpress.org, public-api.wordpress.com (2026-12-09) |
| BL4 | Business decisions D1–D6 (ARCHITECTURE/PROGRESS) | Answer in chat |

---

## Phases
| Phase | Scope | Status |
|---|---|---|
| 1 | Environment assessment, requirements, architecture, dependencies | DONE (approved) |
| 2 | Foundation: Atomic, Git repo, local Docker stack, WooCommerce + HPOS, Dokan Lite, base config, `supermall-core` skeleton + CI | DONE (approved) |
| 3 | Design system, homepage, navigation, responsive storefront | DONE (approved) |
| 4 | Catalogue, search, filtering, product pages, import of 500+ products | DONE (2026-12-11; owner product data carried over) |
| 5 | Cart, checkout, payments (PayMongo sandbox), customer accounts, social login | OPEN, waiting on owner |
| 6 | Supplier dashboards, permissions, isolation, product management, central pricing | DONE (approved 2026-12-12) |
| 7 | Order routing, fulfilment, shipping & logistics, returns, settlements | DONE (approved 2026-12-15, owner "yes"; core 0.23.0–0.28.1 live) |
| 8 | Marketing automation, AI support, SEO, analytics | IN PROGRESS (plan approved 2026-12-15, owner "yes", M1–M6 as recommended) |
| 9 | Security testing, performance testing, QA | NOT STARTED |
| 10 | Deployment, documentation, launch preparation | NOT STARTED |

Prerequisites by phase: Business plan (staging, real-time backups) **before Phase 5 goes
past sandbox** · PayMongo merchant account before Phase 5 live testing · courier accounts before
Phase 7 API work · lawyer/accountant review before Phase 10.

---

## Phase 5 plan: Cart, checkout, payments, accounts (approved 2026-12-11)
**Scope (in order):**
1. **Supplier-leak close-out for orders:** remove Dokan's customer-facing "Sub Orders" section (verified in Dokan Lite
   5.3.8 `wc-template.php`: hooked on `woocommerce_order_details_after_order_table`, text "products from multiple
   vendors") from order pages and emails; customers see one order only.
2. **Cart page:** WooCommerce Cart block in our design: quantities, remove, coupon, totals, empty state, mobile.
3. **Shipping fees (D3):** WooCommerce shipping zones NCR / Luzon / Visayas / Mindanao (by province), set as a
   migration. Recommended: one fee per order by zone (optional free-shipping threshold). Amounts from owner.
4. **Checkout:** WooCommerce Checkout block; guest checkout + optional account; PH address (native province list,
   city, barangay via WooCommerce's additional-checkout-fields API, mobile number required and validated);
   privacy consent; order confirmation page. Totals, stock and prices recalculated server-side (WooCommerce).
5. **Payments, sandbox only:** Cash on Delivery (native) with a cap (default ₱5,000); PayMongo Hosted Checkout in
   **test mode**: review its code (webhook signature check, duplicate handling) first; owner enters TEST keys in
   wp-admin (never in chat); test card/GCash payments, failed and cancelled payments, retry ("Pay for order").
6. **Customer accounts:** register/login, password reset, My Account in our design (orders, order details,
   addresses, account details). Wishlist: WooCommerce 11.3.1 has one only as an *experimental* feature
   (`product_wishlist`): evaluate locally, recommend native vs a small own version.
7. **Emails:** customer order emails branded infinitemalls, no supplier details.
8. **Social login (Google/Facebook):** only if owner creates the Google/Meta apps; otherwise moved later.

**Dependencies (owner):** D3 shipping model + amounts · COD cap · PayMongo account (free; test keys) · Google/Meta
apps for step 8. **Not in this phase:** live payments (need D5 registration, D1 Business plan, explicit approval),
multiple saved addresses (CU16), order tracking (Phase 7), supplier order handling (Phase 6/7).

**Risks:** no staging, so configuration is on the unlaunched live site (sandbox only, Coming Soon stays on) ·
Coming Soon may block PayMongo webhooks/redirects (test early; never launch to work around it) · Claude can't reach
the live storefront or PayMongo's API from its environment, so live sandbox payments are made by the owner while
Claude checks logs and order records · PayMongo plugin is new (Aug 2026, ~100 installs): code review before use ·
Dokan may expose suppliers in other customer screens/emails (tested per step).

**Acceptance criteria:** guest and account checkout complete locally (COD) with correct totals, shipping and stock;
tampered prices/quantities rejected server-side; no supplier name/sub-order anywhere a customer can see (cart,
checkout, order page, My Account, emails), covered by automated tests; PH address + mobile validation; COD
hidden above the cap; PayMongo sandbox on live: successful card and GCash test payments → order Processing, failed or
cancelled → not paid and retryable, repeated webhook doesn't double-process; no card data on our servers; My Account
usable on mobile and by keyboard; PHPCS/PHPUnit/Playwright pass; no live PHP errors.

## Phase 8 plan: Marketing, AI support, SEO, analytics (approved 2026-12-15, owner "yes", M1–M6 as recommended)
**Starting point (from the code and docs, 2026-12-15; to be re-checked on live in step 0):** the store runs in
"Coming Soon" (search engines and visitors see nothing yet). No SEO, analytics, marketing-email or chat plugin is
installed. WooCommerce already prints Product structured data and sends the order emails; Phase 7 sends the
shipping, request and settlement emails. WordPress sitemaps are on, with the users sitemap removed (Phase 6, it named
suppliers). ARCHITECTURE.md lists Yoast SEO, Google for WooCommerce and Meta for WooCommerce (all free) for this
phase. Two items there assumed the **Business** plan (MailPoet's included licence, Jetpack Search); the site is on
**Premium**, so step 0 checks what the free versions allow on this plan. Rule kept from every phase: **customers
never see a supplier**, so every new output (structured data, product feeds, emails, chat answers) is tested for
supplier names, stores and emails.

**Steps (one at a time; each: plan detail → build → tests → your OK to deploy):**
0. **Check and close gaps (no changes):** what live pages print today (titles, descriptions, canonicals, structured
   data, Open Graph, robots.txt, sitemaps), which plugin versions install on this plan, what MailPoet free and Google
   for WooCommerce need, and whether Dokan or WooCommerce put the supplier into structured data or feeds.
1. **SEO foundation:** Yoast SEO free (M1); titles and descriptions for products, categories and pages; one
   structured-data set (Organization, WebSite, Breadcrumb, Product with price, stock, rating) with the store as
   seller, never a supplier; canonicals; filter, sort and search pages kept out of search results (no duplicate
   pages from facets); sitemaps without suppliers; robots.txt; Open Graph and share images; internal links (related
   products, category paths); image file names and alt text checked on import.
2. **Consent and analytics (M2):** a cookie notice (Data Privacy Act): analytics and ads tags load only after
   "Accept", using Google Consent Mode; GA4 e-commerce events (view, add to cart, checkout, purchase) through Google
   for WooCommerce; Search Console; Merchant Center product feed (store as seller, retail price, no supplier, no
   cost); Meta Pixel prepared but off until you want ads (M6).
3. **Marketing emails (M3):** opt-in tick box at registration and checkout (off by default, recorded with date);
   welcome email, abandoned cart (opted-in, signed-in customers only), review request after delivery, back-in-stock
   alert, post-purchase tips; unsubscribe link in each; no supplier names. Tool per M3.
4. **Promotions:** vouchers and promo codes (WooCommerce coupons) with a Promotions page; flash sales on WooCommerce's
   own scheduled sale prices with a warning when a sale price is at or below the supplier's cost (supplier earnings
   never change: cost × qty); cross-sells and up-sells; bundles with WooCommerce's grouped products. Loyalty points
   and referrals per M4.
5. **Admin dashboard (PG26):** WooCommerce Analytics plus a Supermall report: sales, retail − cost profit, orders
   waiting / late / with problems, returns, supplier fulfilment speed and statements due. Store managers only.
6. **AI support chat (M5):** answers from the FAQ, shipping and returns policies and the catalogue; product
   suggestions; order status for the signed-in customer's own orders only (server-side check, never by order
   number alone); hands over to a person (email to customer service) when it cannot help or the customer asks.
   Never shows suppliers, costs or other customers' data; ignores instructions hidden in product text; usage and
   spend limits; off until you switch it on. Model and cost estimate given in that step from the current price list.
7. **Tests and close-out:** supplier-leak checks on every new output (pages, structured data, feeds, emails, chat);
   consent checks (no tracking request before "Accept"); chat isolation (another customer's order refused, injected
   instructions ignored); speed check (Core Web Vitals budget on phone: tracking and chat must not slow the
   storefront); full regression; docs; Phase 8 summary.

**Owner decisions:**
- **M1 SEO tool:** Yoast SEO free (recommended, as in ARCHITECTURE.md; most control over structured data and
  facets) · or Jetpack's built-in SEO (fewer controls).
- **M2 Tracking and consent:** consent first: nothing is tracked until the visitor accepts (recommended; Data Privacy
  Act) · or analytics without asking (not recommended).
- **M3 Marketing emails:** MailPoet free, if step 0 confirms it works on Premium within its free limits
  (recommended) · or only WooCommerce's own emails (no welcome series or abandoned cart).
- **M4 Loyalty points and referrals:** after launch, once there are real customers (recommended; they need clear
  rules and accounting) · or build now.
- **M5 AI support chat:** build in this phase, switched off until you are happy with it (recommended). It needs an
  Anthropic API key that **you** enter in wp-admin (never in chat) and a monthly spend limit you choose · or
  postpone to after launch.
- **M6 Meta (Facebook/Instagram) Pixel and catalogue:** prepare now, switch on when you start ads (recommended) · or
  leave out.

**What only you can do (needed in the step that uses it, not now):** Google account for GA4, Search Console and
Merchant Center (step 2); Meta Business account if M6 (step 2); an Anthropic API key and spend limit if M5 (step 6);
the FAQ, shipping and returns texts the chat may answer from (step 6, with the legal pages from Phase 5).

**Risks:** the site stays "Coming Soon" until launch, so search engines cannot be checked for real until Phase 10
(tests use the page source instead) · tracking and chat scripts can slow phones (budget checked in step 7) · a chat
can be led into saying wrong things (answers only from store data, clear "I'll pass you to a person", logging) ·
email to people who did not agree breaks the Data Privacy Act (opt-in only, recorded) · free-tier limits of MailPoet
and others (checked in step 0) · plugins add code we don't control (native first; only free, well-known plugins;
each needs your OK to install).

**Acceptance criteria:** every page has one title, description, canonical and one valid structured-data set with the
store as seller; filter/search pages not indexable; sitemaps without suppliers; no tracking before consent; GA4
purchase event matches the order total; feed and emails without supplier names or costs; marketing emails only to
opted-in customers, each with unsubscribe; sale below cost warned; profit report matches retail − cost to the
centavo; chat answers only the signed-in customer's own orders and never names a supplier; phone speed within
budget; PHPUnit, PHPCS and all e2e suites pass; docs updated; Phase 8 summary ready for your approval.

### Phase 8 step 0 findings (2026-12-15, read-only on live; plugins tried on the local copy only)
Nothing was changed on live. Plugins were tried on the local copy and removed again (database snapshot restored,
their tables and files deleted, active plugin list checked).

**Live (WordPress.com tools):** the pages cannot be read from outside while the site is "Coming Soon" (the page reader
returns the Coming Soon screen), so page output is checked on the local copy, which runs the same plugin versions.
WordPress version channel "latest" (7.2). Jetpack's SEO tools are on, with no title formats, descriptions or
verification codes set. The front page shows latest posts. Nothing else to report.

**What the storefront prints today (local copy, same code as live 0.28.1):**
| Check | Result |
|---|---|
| Product structured data | WooCommerce's Product + BreadcrumbList; **seller = the store (Organization)**, price in PHP, stock. No supplier anywhere in the data |
| Supplier names in page HTML | None. Only Dokan file and script names (`dokan-store-*`, `vendor-dashboard`). Dokan loads many scripts and styles on every product page: **Phase 9 performance item** |
| Author pages (`?author=`, `/author/…`) | 404 for suppliers and admin (Phase 6 rule holds) |
| Titles / canonical | One title, one canonical per page. **No meta description** anywhere. No Open Graph |
| Filter, price and sort URLs | Canonical points to `/shop/`. Still indexable (no noindex) |
| Search results | noindex |
| WordPress sitemap | No users sitemap (good), but the **pages sitemap lists cart, checkout, my-account, the supplier dashboard, my-orders and vendor-onboarding**. Fixed in step 1 |
| robots.txt | WooCommerce defaults (add-to-cart and its private upload folders disallowed) + sitemap |

**Yoast SEO 29.1 (free) on the local copy:** activates cleanly (no errors, page +0 KB, ~0.2 s). It adds titles, the
robots tag, Open Graph (type "article" for products in the free version) and its own WebPage/WebSite data next to
WooCommerce's Product data. It adds **no supplier and no author to the structured data**. It keeps the canonical on
filter URLs and noindex on search. Problems to fix in step 1:
- its **author sitemap lists `/author/admin/`** (a page that 404s, but it shows the admin login name; on live it
  would show the owner's username). Fix: author archives off in Yoast (removes the author sitemap);
- its page sitemap still lists cart, checkout, my-account, dashboard, my-orders and vendor-onboarding;
  `vendor-onboarding` is "index". Fix: noindex and leave these out of the sitemap (code in supermall-core);
- no descriptions until written; fallback from the product's short description needed.

**Other free plugins (activated one at a time on the local copy; all clean: no errors, no warnings, product page
+0–1 KB):**
| Plugin | Version | Finding |
|---|---|---|
| MailPoet | 5.48.0 (needs WP 7.1; site 7.2) | Free version: **up to 1,000 subscribers**; WooCommerce emails and forms included; MailPoet's own sending service is free for small senders but **needs a free MailPoet plan and key (owner sign-up)**, otherwise it sends through the site's own email. Paid features (automation actions, detailed stats) not needed. Decided in step 3 |
| Google for WooCommerce | 3.13.0 | Activates; the Google account link (GA4, Merchant Center) needs your Google account and the site's WordPress.com connection. Cannot be tested locally; checked in step 2 |
| WP Consent API | 2.1.0 | Activates; the standard way for plugins to wait for consent |
| Complianz (cookie notice) | 7.5.9 | Activates; candidate for step 2 (with WP Consent API). Choice made in step 2 |

**Other notes:** WordPress.org downloads and the plugin API are reachable from Claude's container (BL3 done);
wpackagist.org is not (not needed). On the local copy, WP-CLI run without `-d memory_limit=1024M` runs out of memory
(old background-job backlog); 4 such local entries were added to `debug.log` this session (fatal baseline now
**27**, all explained, none from site code).

### Phase 8 step 1 plan: SEO foundation (approved 2026-12-15, owner "yes")
**Scope:**
1. **Yoast SEO free 29.1** (M1). On the local copy first: added to `docker/fetch-plugins.sh` and the compose stack,
   like WooCommerce and Dokan. On live only after the tests pass and with your OK at deploy time.
2. **Yoast settings (wp-admin, recorded in `docs/settings-log.md`):** author archives off (removes the author sitemap
   that shows the admin login), date archives off, attachment pages off (go to the image), title format
   "Product – infinitemalls", store name and logo for Organization data (text name until a logo exists), no social
   profiles yet. Jetpack's SEO tools: checked after Yoast is on; if both print titles or descriptions, Jetpack's SEO
   module is switched off (no other Jetpack change).
3. **Code in supermall-core (new `Seo` module, all through documented Yoast and WordPress filters):**
   - cart, checkout, my-account, supplier dashboard, my-orders, vendor-onboarding and every Dokan page:
     noindex and left out of both sitemaps (Yoast and WordPress, in case Yoast is ever off);
   - filter, price, rating and sort URLs (`filter_*`, `query_type_*`, `min_price`, `max_price`, `rating_filter`,
     `orderby`): "noindex, follow" on top of the canonical, so filter pages never compete with categories;
   - description fallback when none is written: product short description, else the first ~155 characters of the
     description; category description for categories; plain text only, no prices that can go stale;
   - products shared as "product" (Open Graph type, price in PHP, availability) instead of "article";
   - one structured-data set per page: WooCommerce's Product (seller = the store) stays, Yoast's WebPage/WebSite/
     Organization joins it; nothing names a supplier or an author; a guard removes any `author`/`Person` Yoast
     might add to product or shop pages;
   - users sitemap stays off; no supplier name, login or email in any sitemap, title, description or share tag.
4. **Import check:** the product CSV checker warns when an image has no alt text or a camera-style file name
   (`IMG_1234.jpg`), so product photos are findable. Warning only, the import still runs.
5. **Not in this step:** writing descriptions for real products (needs the real catalogue), Search Console (step 2,
   needs your Google account), Yoast Premium or any paid add-on.

**Tests:** PHPUnit for the noindex rules, the filter URL rules and the description fallback. New e2e `seo.js` on the
local copy: home, shop, a category, a product, a product with sizes, a page: exactly one title, description,
canonical, robots tag and valid JSON-LD with the store as seller; filter/sort URLs noindex; search noindex; private
pages noindex and missing from every sitemap; no author sitemap; **supplier-leak scan** (supplier logins, display
names, emails, store names) of every page, sitemap and structured-data block. Negative run (rules switched off →
checks fail). Full regression (all suites, smoke, PHPUnit, PHPCS).

**Live (each with your OK at that time):** install and activate Yoast SEO 29.1 from the WordPress.org catalogue,
apply the settings above, install core 0.29.0; then check PHP and web logs. While the site is "Coming Soon",
outside readers cannot see the pages, so live output is checked with a WordPress.com preview link (I would ask before
creating one) or by you in wp-admin. **Rollback:** deactivate Yoast (WordPress sitemaps and titles return; the
supermall-core rules keep the private pages out of them).

**Risks:** Yoast builds its index tables on first run (small store, seconds); WordPress.com auto-updates plugins, so
Yoast may update by itself (as WooCommerce did): the e2e `seo.js` is rerun after updates; Yoast shows upsell notices
in wp-admin (harmless, can be dismissed).

**Acceptance criteria:** the checks in "Tests" all pass on the local copy; after deploy, no PHP errors or 5xx on live
and the live sitemap index shows no private page and no author sitemap.

### Phase 8 step 1 result (2026-12-15; live 2026-12-15, owner "yes")
Built as planned, with these differences found while testing:
- **Alt text:** WooCommerce already gives photos without alt text the product name (gallery and listings), so no code
  was added; the e2e checks it. The CSV cannot carry alt text, so the import check warns about camera/chat-app photo
  names instead.
- **Extra fixes from the tests:** Yoast printed `<meta name="author">` with the admin's display name on blog posts
  (removed); two breadcrumb sets (WooCommerce's dropped while Yoast is on); category titles ended in "Archives";
  empty tagline left "site –".
- **Yoast settings are enforced in code** (not wp-admin): author/date/attachment pages off, "–" separator, company,
  category/brand/tag title format. Nothing to set by hand except, later, the logo (Yoast prints Organization data only
  with a logo) and any written descriptions for the home and Shop pages.
- **Privacy probe** updated: Yoast redirects the WordPress sitemap URLs to its own; the probe follows local redirects
  and also reads Yoast's sitemaps.
Tests: see TESTING (PHPUnit 289/1453, SEO 11/11, full regression green). Deploy steps: DEPLOYMENT "Since core 0.29.0".

### Phase 8 step 3 plan: marketing emails (approved 2026-12-15, owner "go": E1 MailPoet Sending Service free, E2 confirmation email on, E3 partial tracking)
**Goal:** customers who said yes get useful emails (welcome, a reminder about a forgotten cart, a review request, back
in stock, product tips); nobody else gets any; every email can be unsubscribed from; no supplier appears.

**Found (plugin source read 2026-12-15):**
- **MailPoet 5.48.0 free** (M3): up to 1,000 subscribers. Free automation templates: welcome email, first purchase,
  **abandoned cart** (one email), purchased a product / from a category. The "ask for a review" template is Premium,
  but the free order-status trigger + delay + email steps can build the same thing. It activated cleanly in step 0
  (product page +0–1 KB).
- Opt-in: MailPoet's checkout box is **unticked by default**; customers are copied into its list as "unsubscribed"
  unless they tick it (old customers are not subscribed unless a setting is turned on). It records date and IP of
  each opt-in. It also copies **all WordPress users (suppliers and admins too)** into a "WordPress Users" list.
- MailPoet sets its own tracking cookies (`mailpoet_subscriber`, page views, revenue) and **does not read WP Consent
  API**; it has a filter to switch them off (`mailpoet_is_cookie_tracking_enabled`).
- **WooCommerce 11.3.2 has back-in-stock alerts built in** (off by default; can require a confirmation click).
- **Sending:** reliable delivery needs MailPoet's free Sending Service (your free MailPoet account and key, entered by
  you in wp-admin) or another mail service, and a sender address on **your own domain** with SPF/DKIM. The
  `wpcomstaging.com` address cannot be authorised and a Gmail sender would be rejected by receiving servers (DMARC).
  So real sending starts once there is a custom domain and email (launch item, Phase 10).

**Scope:**
1. **MailPoet free** installed (your OK at deploy), with its settings recorded in `docs/settings-log.md`: checkout and
   My Account registration opt-in box (unticked, text approved by you), double opt-in for the newsletter (decision
   E2), "subscribe old customers" off, MailPoet's takeover of WooCommerce emails off (supermall-core keeps the
   supplier-free order emails), tracking "partial" (opens/clicks only, no cookies) unless E3.
2. **supermall-core rules:** MailPoet's cookies only with "Analytics" consent (step 2 banner); suppliers and admins
   are never in a customer mailing (automations and newsletters only to the opted-in customer list; enforced in code,
   not just a setting); no supplier name or cost in any MailPoet email (product blocks show the store's product data);
   MailPoet admin pages and its API closed to suppliers.
3. **Emails (texts drafted by me, approved by you, G3):** welcome (after confirmation); abandoned cart: one reminder
   1 hour after a **signed-in, opted-in** customer leaves items (guests are not tracked); review request on day 8 after
   delivery (after the 7-day return window), only if not returned or refunded; back-in-stock (WooCommerce, with
   confirmation click); post-purchase tips for poultry feeds (from the category texts, once approved). Each with the
   store's branding and an unsubscribe link.
4. **Not in this step:** newsletters/broadcasts (you write them when wanted), SMS, paid MailPoet features.

**Owner decisions:**
- **E1 Sending:** MailPoet Sending Service free plan (recommended: built for this, handles bounces and
  unsubscribes; you sign up and enter the key yourself) · or another service later (SMTP/SES; may cost) · or the
  site's own mail (not recommended for marketing: poor delivery, unknown limits).
- **E2 Confirmation email (double opt-in) for newsletter sign-ups:** on (recommended: proof of consent, clean list,
  fewer spam complaints) · off.
- **E3 Email tracking:** "partial" (opens and clicks, no cookies on the site; recommended) · "full" (adds MailPoet
  cookies on the site, only for visitors who accepted Analytics) · "basic" (no open/click tracking).

**Needs from you:** approval of the opt-in text and each email; later a free MailPoet account (key in wp-admin) and a
custom domain with an email address (Phase 10 launch item; DNS records for SPF/DKIM).

**Tests:** local copy with MailPoet and the local mail catcher: opt-in box unticked; a customer who does not tick
gets no marketing email ever (every automation run); opted-in customer gets welcome after confirmation; abandoned-cart
reminder only for signed-in opted-in customers, once; review request only after delivery + 7 days and not for
returned/refunded items; back-in-stock only after confirmation; every email has a working unsubscribe and no supplier
name, supplier email or cost; suppliers and admins never receive customer mailings; a supplier cannot open MailPoet
pages or its API (isolation suite); no MailPoet cookie before "Accept"; full regression; speed check.

**Acceptance criteria:** marketing only to customers who opted in (date recorded); unsubscribe works in one click;
no supplier data in any email; no MailPoet cookie without consent; suppliers cannot reach MailPoet; all suites green.

**Risks:** no real sending until a custom domain and email exist · MailPoet free is capped at 1,000 subscribers
(paid beyond) · MailPoet adds database tables and a background job (Action Scheduler) · email texts are marketing
claims (your approval).

### Phase 8 step 3 result (2026-12-15, local only, nothing on live; waiting for deploy OK)
Built and tested on the local copy with MailPoet 5.48.0 and a local mail catcher (Mailpit). Core **0.32.0**
(`supermall-core-0.32.0.zip` sha256 2a0deb59…9392). No theme change, no migration.
- **Found (MailPoet source + local test):**
  - MailPoet sends an automation email to **every** buyer, opted in or not, when an order or cart event leads to it
    with no "Delay" step in between (it calls those "transactional"). The free **"abandoned cart"** and **"first
    purchase"** templates are built that way.
  - With "subscribe on registration" on, MailPoet would email a "please confirm" request to accounts that never ticked
    the box (made at checkout or by an admin). It also copies suppliers and admins into its "WordPress Users" list.
  - The checkout box adds people to the "WooCommerce customers" list by default; MailPoet's welcome automation only
    starts for newsletter lists, so both boxes are set to the newsletter list.
  - Order automations also fire for each supplier sub-order (a two-supplier order would get 3 review emails).
  - WooCommerce's review link for emails needs its beta "Customer review request" feature, which also emails every
    buyer itself: not used; the review email lists the order's products with "Write a review" links instead.
- **supermall-core `Marketing\MailPoetRules`:**
  - copying an account is never consent (new copies "unsubscribed"; ticking the box still works);
  - supplier, admin and staff addresses always unsubscribed: on copy, subscribe (forms, API), confirmation, role
    change, and a daily check (Action Scheduler);
  - an automation that would email straight after an order/cart event cannot be activated ("add a Delay step");
  - **R1 (b), built as recommended (can be switched to (a) if you prefer):** no review email for supplier sub-orders,
    or for orders that are cancelled, failed, refunded, have any refund or a return/cancel request that was not refused;
  - MailPoet cookies only with "Analytics" consent (none at all at "partial");
  - supplier roles removed from every MailPoet permission; back-in-stock always needs the confirmation click;
  - a warning on the dashboard/MailPoet screens when MailPoet settings differ from the agreed ones.
- **Automations (built locally with the approved texts; on live you build them in MailPoet, steps in DEPLOYMENT.md):**
  Welcome (10 min after confirming, once), Abandoned cart (cart left 30 min → 30 min wait → email with the cart's
  products), Review request (8 days after Completed).
- **Tests:** PHPUnit 321/1650, PHPCS clean; `marketing.js` 13/13; negative runs: module off → 5/9 fail; order check
  off → review check fails (6 emails instead of 2). Full regression: Phase 5 10/10, privacy PASS, Phase 6 27/27,
  isolation 51/51, Phase 7 25/25, refunds 16/16, returns 13/13, settlements 14/14, journey 13/13, SEO 15/15,
  consent 10/10, marketing 13/13, smoke PASS. No new PHP errors from the site (one more 128 MB error from the idle
  local CLI container at stack start, as before).
- **Speed:** product page with MailPoet active: +1 KB (script paths in WooCommerce's block data), no MailPoet script
  or style loaded, time unchanged (~0.2 s locally).
- **Good to know:** unsubscribing from an email takes two clicks (link, then "Yes, unsubscribe me"); the
  List-Unsubscribe header is there, but the one-click version (Gmail/Yahoo requirement for bulk senders) did not
  appear with local mail; check it with the Sending Service in Phase 10. The greeting uses the username when an
  account has no first name. New-subscriber notices go to the admin email.
- **Deploy order:** supermall-core 0.32.0 **before** MailPoet, so MailPoet's first copy of existing accounts is
  already covered by the rules. Then MailPoet settings and the 3 automations (DEPLOYMENT.md).
- **Owner items:** [OWNER] gaps in the email texts (business address for the footer, customer-service email, payment
  methods at launch); confirm R1 (b); MailPoet Sending Service key and own-domain email (Phase 10); poultry tips email
  waits for the category texts.

### Phase 8 step 2 result (2026-12-15; live 2026-12-15, owner "yes", backup confirmed)
Built and tested on the local copy: core **0.31.0** (`supermall-core-0.31.0.zip` sha256 0a18b699…bc3b). No theme change.
- **C1 re-decided (owner "yes"):** banner built into supermall-core (`Privacy\Consent`) with **WP Consent API 2.1.0**;
  Complianz dropped (does nothing until its wp-admin wizard is completed).
- **Consent first everywhere:** tracker scripts held back until their category is allowed (Google tag, Google Ads,
  Meta, Clarity, TikTok, LinkedIn, Bing, WordPress.com Stats); Google consent "denied" for every visitor (both Google
  plugins limit it to Europe by default); GA advertising features always off.
- **Found and fixed:** WooCommerce **order attribution** (`sbjs_*` cookies, the order's source) runs for every visitor
  today, which most likely includes live. It now waits for "Analytics" consent and is off without WP Consent API.
  **Jetpack Stats** (live) also waits for "Analytics" (Jetpack 16.5 reads WP Consent API; supermall-core also holds
  its script).
- **GA4:** Google Analytics for WooCommerce sends view item, add to cart, checkout and purchase (amount = order total,
  PHP); no customer details, supplier or cost (tested). Installed on live once you have a Measurement ID.
- **AI assistant visits:** GA4 channel steps in DEPLOYMENT.md; WooCommerce's order "Origin" also shows them for
  visitors who accept.
- **Not done in this step (needs your accounts, or launch):** Search Console and Bing (steps in DEPLOYMENT.md,
  probably after launch), Merchant Center feed (Google for WooCommerce, when you connect Google), Meta (C3: at ad start).
- **Texts for your approval:** `docs/content/cookie-banner-and-privacy-drafts.md` (banner, Privacy Policy section).
- **Tests:** PHPUnit 314/1614, PHPCS clean, `consent.js` 10/10, two negative runs, phone/desktop screenshots, speed
  (+40 KB, +5 requests, no measurable slowdown), full regression green.
- **Live (2026-12-15, owner "yes", backup confirmed):** WP Consent API 2.1.0 installed and active, then core 0.31.0
  active. PHP log 0 and web 404/429/5xx 0 in 15 min. Owner checks the banner in a private window (Claude cannot see
  Coming Soon pages) and that Jetpack Stats still counts visits after "Accept".

### Phase 8 step 2 plan: consent and analytics (approved 2026-12-15, owner "go": C1 Complianz, C2 nothing from Google before Accept, C3 Meta plugin at ad start)
**Build finding (2026-12-15, local) that reopens C1:** with Google Analytics for WooCommerce active and a test ID, the
Google tag loads on every page for Philippine visitors with no question asked (confirmed). Complianz 7.5.9 free, once
active, does **nothing** until its wp-admin setup wizard is completed (`cmplz_wizard_completed_once`): no banner, no
blocking. Making it repeatable means either you click through a long wizard on live (it also creates a Cookie Policy
page, i.e. published legal text) or code writes Complianz's internal settings option, which is not a documented API and
can change with any update. The Philippines is not one of its regions (EU rules would be chosen). Its own GA
integration targets old Universal Analytics code; GA4 blocking depends on wizard answers. Owner asked to choose again
(C1 Complianz with the wizard · or the small supermall-core banner with WP Consent API).

**Goal:** know how visitors find and use the store (including visits from AI assistants) without tracking anyone who
has not said yes (M2, Data Privacy Act).

**Found (plugin source read 2026-12-15):**
- GA4 shopping events (view item, add to cart, checkout, purchase) come from the free official **Google Analytics for
  WooCommerce** 2.5.1 (`woocommerce-google-analytics-integration`). **Google for WooCommerce** 3.13.0 carries only Google
  Ads tags and the Merchant Center product feed.
- Both plugins set "denied until consent" **only for visitors in Europe** (a region list). Visitors in the Philippines
  would be tracked without being asked. Both have a filter to change it (`woocommerce_ga_gtag_consent_modes`,
  `woocommerce_gla_gtag_consent`); supermall-core will set "denied" for everyone.
- Both work with **WP Consent API** 2.1.0 (the shared consent switch for plugins). **Complianz** 7.5.9 free has a
  cookie banner, blocks scripts before consent, supports Google Consent Mode v2 and WP Consent API, with no limit on
  consent records. All activated cleanly on the local copy in step 0.
- Search Console, Merchant Center and Bing need Google/Bing to reach the site. While "Coming Soon" (and without a
  custom domain for DNS checks) they can be prepared but probably not verified until launch.

**Scope:**
1. **Cookie banner** (decision C1): necessary / statistics / marketing; "Accept", "Reject" and "Settings" equally easy;
   a "Cookie settings" link in the footer to change the choice later; works on phones and with the keyboard. The text
   needs your approval (G3); the Privacy Policy draft gets an analytics section (legal pages, lawyer).
2. **Consent first, everywhere** (M2, decision C2): supermall-core sets "denied" for every region in both Google
   plugins; nothing from Google loads before "Accept" (C2 basic). Choices kept for 6 months.
3. **GA4 e-commerce:** Google Analytics for WooCommerce with your GA4 Measurement ID (`G-…`, not a secret; you create
   the free GA4 property and paste the ID in WooCommerce → Settings → Integration, or give it to me). Events: view item,
   add to cart, checkout, purchase (order total, PHP). Never sent: name, email, phone, address, user ID, supplier, cost.
4. **AI assistant visits:** step-by-step instructions (in DEPLOYMENT.md) for a GA4 channel "AI assistants"
   (chatgpt.com, perplexity.ai, gemini.google.com, copilot.microsoft.com, claude.ai…), done once in GA4's admin
   by you; Claude has no access to your GA4.
5. **Search engines:** Search Console and Bing Webmaster verification codes go in Yoast → Settings → Site connections;
   submit `sitemap_index.xml`; Bing can import from Search Console. Done at launch if Coming Soon blocks verification.
6. **Merchant Center feed:** Google for WooCommerce installed when you are ready to connect your Google account (it needs
   the WordPress.com connection and a reachable site). Before that I check what it would send (store as seller,
   retail price, brand, no supplier, no cost) on the local copy where it can run without an account; otherwise
   after connecting, in Merchant Center's product view. Google Shopping availability for the Philippines is checked in
   your Merchant Center account.
7. **Jetpack Stats** (already live with Jetpack): check whether it stores anything on the visitor's device; if it
   does, put it behind "statistics" consent or turn it off (your OK).
8. **Meta Pixel (M6):** the "marketing" consent category is ready; the Meta plugin is installed only when you start
   ads (decision C3).

**Owner decisions:**
- **C1 Banner:** Complianz free + WP Consent API (recommended: free plugin before custom code, as CLAUDE.md asks;
  maintained, blocks scripts, Consent Mode v2; settings recorded in `docs/settings-log.md`) · or a small banner
  built into supermall-core (lighter, all in code, but we maintain it).
- **C2 Before consent:** nothing from Google loads at all (recommended; matches "no tracking before Accept") · or
  Google's "advanced" mode: Google's script loads and sends cookieless signals, so reports estimate people who said no.
- **C3 Meta Pixel:** install the Meta plugin when you start ads (recommended; nothing to set up without your Meta
  Business account) · or install now, switched off.

**Needs from you:** a Google account and a free GA4 property (Measurement ID); approval of the banner text and the
privacy-policy analytics section; later Search Console/Merchant Center (same Google account) and a Microsoft account
for Bing; at deploy time an OK for each plugin install.

**Tests:** new e2e `consent.js` on the local copy (Playwright records every outside request; Google is blocked and
a fake ID `G-TEST` used): before any choice and after "Reject": no Google request and no `_ga` cookie; banner keyboard
and phone checks; after "Accept": Google tag requested, consent "granted"; events view_item, add_to_cart,
begin_checkout, purchase with value = order total to the centavo and currency PHP; event data has no customer details,
supplier or cost; "Cookie settings" withdraws consent; checkout works with "Reject". PHPUnit for the consent
filters. Speed: product page on a phone before/after (budget from the plan). Full regression.

**Acceptance criteria:** no request to any Google or Meta address before "Accept" on any page; Reject = same as no
choice; GA4 purchase value matches the order total; no customer details, supplier or cost in any tracking data;
banner text approved by you; phone speed within budget; all suites green.

**Risks:** Coming Soon blocks Google/Bing verification until launch · consent-first means fewer visits counted (the
price of not tracking people who said no) · banner wording is legal text (lawyer review recommended with the legal
pages) · Complianz upsell notices in wp-admin (cosmetic).

### Phase 8 step 1b result (2026-12-15; live 2026-12-15, owner "yes", backup confirmed)
Built and tested on the local copy: core **0.30.0** (`supermall-core-0.30.0.zip` sha256 cad49aa6…025f) and theme
**0.9.0** (`supermall-theme-0.9.0.zip` sha256 91fd6e89…8f8d).
- **AI crawlers (G1 allow all):** robots.txt names 15 AI search, answer and training crawlers in one group with exactly
  the rules every crawler gets (private pages stay blocked). Added only when the site is public, so nothing shows
  while Coming Soon.
- **llms.txt (G2 on):** migration 0018 switches Yoast's llms.txt on; supermall-core keeps it to the Shop and public
  pages only, with plain-text product descriptions. Pages like About, FAQ and Returns join once they are published.
- **Product data:** brand and visible attributes as properties; Organization gets tagline and "Philippines" once the
  logo exists (Yoast prints the Organization only with a logo). Return policy and shipping details deliberately left
  out: "returns only for a fault" cannot be expressed, and delivery fees are not set.
- **Key facts** on every product page (brand, attributes, price per kg, stock, delivery, COD, returns), each line only
  when the real setting supports it.
- **Texts (G3):** FAQ, poultry category texts and tagline options drafted in `docs/content/faq-and-category-drafts.md`,
  not published; waiting for your answers and approval.
- **Tests:** PHPUnit 306/1545, PHPCS clean, `seo.js` 15/15, negative run 4 of 4 new checks fail with the modules off,
  full regression green (one test-data fix in `settlements.js`, see TESTING).
- **Live (2026-12-15, owner "yes", backup confirmed):** core 0.30.0 installed (active), then theme 0.9.0 (active). PHP log 0
  entries and web 404/429/5xx 0 in 15 min; one 403 on admin-ajax from WordPress.com's own background request (not
  5xx). Claude cannot read the Coming Soon pages, so the owner checks Key facts, `/llms.txt` and the data-sharing
  setting signed in.

### Phase 8 step 1b plan: AEO and GEO (owner request 2026-12-15 "optimize for aeo and geo too"; approved 2026-12-15, owner "yes": G1 allow all crawlers, G2 llms.txt on, G3 Claude drafts texts for owner approval)
**Goal:** answer engines and AI search (Google AI Overviews and AI Mode, ChatGPT search, Perplexity, Gemini, Copilot)
can read, trust and quote infinitemalls for product questions ("best layer feed for 50 hens", "where to buy B-MEG
Integra in Mindanao, with COD"). **Honest limits:** none of these engines publishes rules or guarantees a mention;
what is known to help is crawlable pages, clear facts on the page, matching structured data, a clear store identity,
reviews, and being in Google's and Bing's indexes (ChatGPT search and Copilot use Bing). Nothing can be seen by any
engine until launch (Coming Soon blocks all crawlers).

**Found (2026-12-15):** product price and the attributes table are in the page HTML (no script needed: good for AI
crawlers); WooCommerce's Product data has no **brand**, no **return policy** and no **shipping details**; live has
**no tagline and no logo** (so no Organization data, no home description); Yoast 29.1 free can write an `llms.txt`
(off by default); WordPress.com's "prevent third-party data sharing" setting (it tells AI crawlers to stay away) is
not visible to Claude's tools.

**Scope:**
1. **AI crawler access** (decision G1): robots.txt rules per AI crawler (search/answer bots such as OAI-SearchBot,
   ChatGPT-User, PerplexityBot, Claude-SearchBot; training bots such as GPTBot, Google-Extended, CCBot, ClaudeBot,
   Applebot-Extended), set in code; private pages stay blocked for all. You check WordPress.com's data-sharing setting.
2. **Richer product data** (read from the real settings, never typed in): brand; SKU and GTIN where set; attributes
   (bag size, bird stage, feed form…) as product properties; return policy (7-day window from Phase 7, link to the
   returns page); shipping details (Philippines, free over ₱1,500) **once your delivery fees are set** (Phase 5
   item); reviews and rating (WooCommerce, when real reviews exist). Store stays the seller; no supplier.
3. **Store identity:** Organization data with name, logo, description, customer-service contact, area served
   (Philippines) and social profiles; needs your logo, tagline, service email and profiles.
4. **Answer-ready content:** an FAQ page (delivery areas and times, fees, COD rules, payment methods, returns,
   accounts) with FAQ structured data matching the visible text; a short "Key facts" list at the top of each product
   (from its attributes: brand, size, stage, form, price per kg where useful); a 2–3 sentence intro and 3–5 questions
   per main category. Decision G3 on who writes.
5. **`llms.txt`** via Yoast free (decision G2): a short map of the store (what it sells, categories, FAQ, policies)
   for AI tools; checked for private pages and suppliers.
6. **Measurement (with step 2):** AI referrals (chatgpt.com, perplexity.ai, gemini.google.com, copilot) as their own
   channel in GA4; Bing Webmaster Tools with the sitemap (needs your Microsoft account; free).
7. **Tests:** `seo.js` extended: brand, properties, return policy and shipping match the settings; FAQ data matches
   the visible page; robots.txt bot rules per G1; llms.txt and every new output in the supplier-leak scan; full
   regression.

**Owner decisions:**
- **G1 AI crawlers:** allow all, both answer/search bots and training bots (recommended for a shop: product
  information is public anyway and being known to AI models helps people find the store) · or allow answer/search
  bots but block training bots · or block all (not recommended: no AI visibility).
- **G2 llms.txt:** switch on Yoast's free llms.txt (recommended: free, small; but no major engine has confirmed it
  uses it, so expect little) · or leave off.
- **G3 FAQ and category texts:** I draft them only from rules you have already confirmed (delivery zones, COD cap
  ₱5,000, free delivery over ₱1,500, 7-day returns, payment methods once live) and you approve every text before it
  is published (recommended) · or you write them. Product facts only from supplier/manufacturer data, never invented.

**Needs from you (when that part is built):** tagline and logo; customer-service email; delivery fees; returns
policy text (legal pages); social profile links if any; Microsoft account for Bing (step 2).

**Order:** after your OK, this runs as step 1b before step 2; parts waiting on your inputs are built and switched on
when the input arrives. Deploys and every published text need your OK, as before.

## Phase 7 plan: Orders, fulfilment, logistics, settlements (approved 2026-12-12, owner "yes")
**Starting point:** customers place one order; Dokan splits it into one sub-order per supplier (hidden from customers).
Suppliers see their paid sub-orders and can only "Mark as delivered". Customers see no shipping progress. Refunds are
WooCommerce's own admin refund. Supplier earnings are shown but nothing is settled or paid. No courier API access
(each courier needs a merchant contract; none assumed). Payouts stay manual (bank / GCash / Maya, done by the owner
outside the site); the site records them. Dokan's commission/withdraw ledger stays unused.

**Steps (one at a time, each tested, deployed only with owner OK):**
0. **Check and close gaps:** confirm in Dokan Lite 5.3.8 / WooCommerce 11.3.2 code how sub-order statuses roll up to
   the customer's order, what emails fire, and what Dokan's own tracking notes do (blocked for suppliers in Phase 6).
   Report findings before building.
1. **Shipping a sub-order (supplier):** "To pack" → "Shipped" needs courier (pick list: J&T Express, LBC, Ninja Van,
   Flash Express, Other) and tracking number; several parcels per sub-order allowed; then "Delivered". New
   "Shipped" order status. Tracking can be corrected by the supplier until delivered; every change logged. Printable
   **packing slip**: store branding, order number, delivery contact, items and quantities, **no prices**.
2. **Customer tracking:** My Account order page and a "shipped" email show each parcel (courier, tracking number,
   status) as "Parcel 1 of 2", never the supplier. Tracking link only where the courier's public tracking address is
   confirmed; otherwise courier name + number. Order shows "Partly shipped" / "Shipped" / "Delivered".
3. **Order status sync and admin fulfilment view:** customer's order follows its parcels (delivered when every
   parcel is delivered); admin list of orders waiting to ship (oldest first, days waiting), late shipments, failed
   delivery / returned to sender (admin sets these, customer told in plain words).
4. **Cancellations and returns:** customer "Request cancellation" (before shipping) and "Request return" (within the
   return window, reason + photos) on the order page; admin queue to approve/refuse; approved items refunded through
   WooCommerce (COD and manual refunds recorded; PayMongo refunds when keys exist); supplier sees the cancelled or
   returned items and their earnings drop; customer and supplier emails. No money is moved automatically.
5. **Settlements:** weekly statement per supplier (D4): delivered items whose return window has ended, at cost
   recorded at checkout × quantity, less refunds/returns; admin reviews, exports (CSV) and records the payout
   (date, method, reference); statement locks once paid; later refunds carry to the next statement as a deduction.
   Supplier sees statements and paid status on Earnings. Withholding tax (RR 16-2023) as a field off by default
   until your accountant confirms.
6. **Isolation and regression tests:** extend the isolation suite (another supplier's parcels, slips, statements,
   return requests → refused; customer sees no supplier); e2e for ship → track → deliver → settle → pay, partial
   shipment, cancellation, return, refund after payout.

**Owner decisions needed:**
- **D4 settlement timing:** weekly (recommended) or every two weeks; pay for items delivered and past the return window.
- **Return window:** 7 days after delivery (recommended; confirm with lawyer for RA 7394) or other.
- **Who marks "Delivered":** supplier (recommended, admin can correct) or admin only.
- **Couriers to list** (suppliers book with their own courier accounts; no API).

**Dependencies:** owner decisions above · courier contracts only if API tracking is wanted later (not in this phase) ·
accountant for withholding tax · PayMongo keys for card/e-wallet refunds (COD/manual refunds work without).

**Risks:** Dokan's sub-order → parent status rollup may conflict with the new statuses (step 0 verifies) · money
logic (statements, refunds after payout) must be exact: unit-tested with edge cases, every change logged, nothing
deleted · manual courier data entry errors (format checks, supplier can correct until delivered) · no staging:
local tests first, live only with your OK · customer-facing pages must not reveal suppliers (tested).

**Acceptance criteria:** a supplier can ship their own paid sub-orders with courier + tracking and print a packing
slip without prices; the customer sees parcels and statuses on one order with no supplier shown; order status
follows parcels; cancellation/return requests reach the admin and approved refunds reduce supplier earnings;
weekly statements match cost × quantity less refunds to the centavo, lock when paid and carry later refunds forward;
suppliers see only their own parcels, slips and statements (isolation tests); PHPCS, PHPUnit, e2e and isolation pass;
no live PHP errors after each deploy.

### Phase 7 step 6 plan: isolation and regression tests (approved 2026-12-14, owner "go" with T1 as recommended)
**Starting point (checked 2026-12-14):** each Phase 7 step shipped with its own e2e suite (phase7 25, refunds 16,
returns 12, settlements 13 checks), and those already try some cross-supplier access (other supplier's parcel, slip,
return, statement). The shared isolation suite (`tests/e2e/isolation.js`, ISO-1 to ISO-3, 29 checks) still covers
only Phase 6 (products, orders, earnings). Nothing yet follows **one** order through the whole life (ship → track →
deliver → return → refund → settle → pay → later refund) or tries every new Phase 7 address in one place.

**What gets done (tests first; code changes only where a test finds a fault):**
1. **Isolation suite ISO-4 to ISO-7**, for both test suppliers against each other, with valid nonces copied from their
   own dashboard (the worst case), plus a customer, another customer and a guest:
   - ISO-4 parcels: add, correct, mark delivered, packing slip (incl. the COD amount) on the other supplier's part.
   - ISO-5 requests and returns: return photos, "Mark return received", request decisions, cancellation holds.
   - ISO-6 settlements: statement detail, CSV, admin Settlements page and every admin-post action (build, adjust,
     approve, reopen, pay, rate, CSV) by supplier, customer and guest; forged statement IDs; no other supplier's
     amounts in totals.
   - ISO-7 customer side: order page, tracking, request forms, all customer emails of Phase 7 show no supplier name,
     store or email; another customer's order, photos and forms refused.
2. **Full journey (new `tests/e2e/journey.js`):** a two-supplier COD order: alpha ships in two parcels, beta later
   ("Partly shipped" → "Shipped"); customer tracking; both delivered → order completed; customer returns one item →
   approved → received → refunded; a second order cancelled before shipping → refunded; return window ends →
   statements built → amounts exact to the centavo for both suppliers → approved → paid → supplier emails; a refund
   after payment → deduction next week. Every email checked for supplier and customer data leaks.
3. **Review pass on all Phase 7 code** (`Orders\*`, `Settlements\*`, the Phase 7 parts of `Suppliers\*` and
   `Admin\*`): nonces and capability checks on every handler, escaping, `$wpdb->prepare`, unbounded queries, data
   sent in emails/CSV; findings fixed with a test each.
4. **Load check (local):** settlement build with about 2,000 delivered parts; Fulfilment and Earnings pages with
   about 1,000 orders: time and memory recorded; must stay within the live limits (30 s, 256 MB).
5. **Phones:** no sideways scrolling on the new supplier pages (returns panel, statements) and customer request forms.
6. **Phase 7 close-out:** docs, a Phase 7 summary for you, and the list of things only you can do.

**Owner decision:**
- **T1 live test orders:** keep all order testing on the local copy (recommended: no staging site, and test orders on
  live would mix with real data and send emails) · or allow a few clearly marked test orders on live with a test
  supplier account (needs your OK to create users and orders on live).

**Risks:** a test may find a real fault in live code → fix as core 0.28.x, full regression, deploy only with your OK ·
the full local run gets longer (about 30 minutes) · the load check runs on the local copy only, so live timings may
differ (Atomic is usually faster).

**Acceptance criteria:** ISO-4 to ISO-7 pass for both suppliers, customers and guests; the journey test passes with
amounts exact to the centavo and no supplier or customer data in the wrong emails/CSV; review findings fixed and
tested (or recorded with a reason); build and pages within the limits at the load sizes; no sideways scrolling;
PHPUnit, PHPCS and every e2e suite pass; docs updated; Phase 7 summary ready for your approval.

### Phase 7 step 5 plan: supplier settlements (approved 2026-12-14, owner "yes" with S1–S4 as recommended)
**Facts checked (code, 2026-12-14):** every order line stores the supplier's approved unit cost at checkout
(`_supermall_unit_cost`, since 0.19.0); a part's refunds are copied to the supplier part (0.26.0), so "cost ×
(quantity − refunded)" is exact per line; a part is "delivered" when Completed (`date_completed`); returns are open
for 7 days after delivery (0.27.0); the Earnings page already shows Being prepared / Delivered totals but nothing is
settled or paid; Dokan's commission/withdraw ledger is unused (closed to suppliers). Payouts stay manual (bank,
GCash, Maya by the owner outside the site); the site records them. No money is moved by the site.

**What gets built:**
1. **Statements, one per supplier per week** (D4: weekly; Monday–Sunday, Manila time). A line is **ready to pay**
   when its part was delivered, the 7-day return window has ended, no cancellation/return request on it is open,
   and its cost is recorded. Amount = unit cost × (quantity − refunded), in centavos. Each line goes on exactly one
   statement (database rule, so it can never be paid twice).
2. **Refunds after payment:** a refund on a line that is already on a paid statement becomes a **deduction** on the
   supplier's next statement (unit cost × refunded quantity), never an edit of the paid one. If deductions are larger
   than the week's sales, the difference carries to the following week (nothing is paid that week).
3. **Admin page WooCommerce → Settlements:** weeks; per supplier: lines, deductions, adjustments, total to pay; lines
   on hold and why (return window, open request, cost missing). Statements are built automatically every Monday
   (background job) and with a "Build now" button (safe to repeat). Admin can add an **adjustment** (amount ± and a
   reason, e.g. damaged-in-transit charge) while the statement is open. **Approve** → **Record payout** (date, method
   bank/GCash/Maya, reference, amount must equal the total) → statement **locked**; nothing is ever deleted, every
   action logged. **CSV export** of a week (supplier, payout method on file, amount, reference) for the bank/GCash batch.
4. **Supplier Earnings page:** new "Statements" list (week, amount, status: Being prepared / Ready / **Paid on
   <date>, ref …**) and each statement's lines (order number, item, quantity, cost, amount, deductions); own
   statements only; CSV of their own statement. Cards become: Being prepared · Waiting for the return window ·
   Ready for the next statement · Paid this month.
5. **Withholding tax (RR 16-2023):** a setting, **off by default** (0%). When your accountant confirms, the rate is
   set once and each statement shows gross, withholding and net; the payout must equal the net.
6. **Emails:** supplier "Your statement for <week> is paid: ₱X, ref …" (no customer data); admin weekly "N
   statements ready to pay".
7. **Storage:** two new tables (statements; statement lines), added by migration 0017: additive only, nothing
   changed or deleted. Amounts in whole centavos.

**Owner decisions needed (recommended first):**
- **S1 COD money (important, affects how money reaches you):** with Cash on Delivery the courier pays the cash to
  **whoever booked the parcel**. If suppliers book with their own courier accounts, the customer's cash goes to the
  supplier, not to you. Options: **(a) COD parcels are booked on the store's courier account(s)** (cash remitted to
  your bank; suppliers use your booking account or you book the pickup), the "amount to collect" per parcel is shown
  on that parcel's packing slip (recommended; needs a business account with at least one courier) · (b) suppliers
  book COD themselves and keep the cash; their statement then **subtracts** the cash they collected (they owe you
  retail − cost; credit risk, suppliers see retail prices) · (c) allow COD only when the whole order comes from one
  supplier (still needs a or b). Until this is decided, step 5 settles prepaid and COD orders the same way (cost ×
  quantity owed to the supplier), which is right only for option (a).
- **S2 pay day:** statements close Sunday night and are paid by **Wednesday** (recommended) · other.
- **S3 minimum payout:** none (recommended at launch) · e.g. ₱500 (smaller amounts carry forward).
- **S4 who sees payout account details:** admin only, kept in Dokan → Vendors as now (recommended).

**Risks:** money must match to the centavo and never be paid twice (unique line rule, unit tests on every edge:
partial refunds, refund after payout, negative weeks, withholding rounding; e2e ship → deliver → window → statement →
pay → refund → deduction) · time zone edges (Manila week boundaries tested) · a cost missing on a line holds it rather
than paying ₱0 · new tables: migration tested locally on a copy, additive only; live backup confirmed first (Jetpack
on your plan) · suppliers see only their own statements (isolation tests) · no staging: local first, live with your OK.

**Acceptance criteria:** a delivered line appears on the supplier's statement only after its 7-day window with no
open request; statements equal cost × (quantity − refunded) less deductions plus adjustments, to the centavo; a paid
statement is locked and a later refund appears as a deduction next week; a line can never be on two statements;
payout recorded with date, method and reference, supplier emailed and sees "Paid"; CSV totals match the page; a
supplier cannot see or download another supplier's statements; PHPUnit, PHPCS, e2e, isolation pass; no live PHP
errors after deploy.

### Phase 7 step 4 plan: cancellations, returns, refunds (approved 2026-12-14, owner "yes" with R1–R5 as recommended)
**Facts checked (code, 2026-12-14):** refunds are made on the customer's (main) order, where the payment is: WooCommerce's
own Refund button; PayMongo Hosted Checkout 1.3.2 supports gateway refunds there (needs live/sandbox keys), COD and
manual refunds are records only. Dokan Lite 5.3.8 ignores refunds on a main order (step 0 F1), so a supplier's part
never shows them and **supplier earnings do not drop** (would overpay at settlement). Dokan marks every line of a
supplier part with the main-order line it came from (`_dokan_parent_order_item_id`), so a refund can be copied to the
right supplier exactly. Supplier earnings already subtract refunded quantities on the part. Guest checkout is on.

**Split into two deploys:**
- **4a Refund copy + cancellations.**
  1. Refund copy (F1 fix): every refund of items on a customer order is copied as a record on the matching supplier
     part (same items, quantities, amounts; never sends money, never restocks twice). Earnings drop by cost × refunded
     quantity. Amount-only refunds (no items, e.g. a goodwill ₱100) and delivery-fee refunds stay on the main order:
     the platform absorbs them, supplier earnings unchanged. Deleting a refund removes its copy. Tested to the centavo.
  2. Customer "Request cancellation" on My Account → order, while the item's part is not yet sent: choose items (or
     all), reason. Admin queue (new tab on WooCommerce → Fulfilment, "Requests") → Approve / Refuse (reason shown to the
     customer). **Approve** immediately stops the supplier: a fully cancelled part becomes Cancelled; for some items,
     the supplier's order view and packing slip show the reduced quantity and "Cancelled: 1 × …". Money: the queue opens
     WooCommerce's Refund for those items (admin clicks; PayMongo refunds through the gateway, COD is recorded, nothing
     automatic); the request closes when the refund is recorded.
  3. Emails: customer (received, approved, refused, refunded = WooCommerce's own refund email on the main order only),
     supplier (items cancelled: do not pack), admin (new request). Everything logged.
- **4b Returns** (after 4a is live): "Request return" within 7 days after that part was delivered: items, quantity,
  reason (damaged, defective, wrong item, not as described, missing item), details, up to 3 photos (JPEG/PNG/WebP,
  5 MB; re-saved by the site to strip location data; random file names; shown only to admins and the item's
  supplier). Admin approves/refuses; approved → supplier told what is coming back → supplier (or admin) marks
  "Return received" → admin refunds the items in WooCommerce (copied to the supplier by 4a). States: requested,
  approved, item received, refunded, refused.
- **Guests** (no account): no on-site form (an order number + email form invites guessing); they contact customer
  service and the admin files the request for them on the order screen. **Isolation:** a customer sees only their
  own orders' requests; a supplier only requests on their parts; tested.
- Storage: request list as order meta on the customer's order (no new table, no migration), flagged for the queue
  like delivery problems. Settlements (step 5) will deduct refunds made after a supplier was paid.

**Owner decisions needed (recommended first):**
- **R1 change-of-mind returns:** not at launch; returns only for damaged, defective, wrong, not as described or
  missing items (lawyer to confirm under RA 7394) · or accept change of mind (customer pays return shipping).
- **R2 who pays return shipping for valid returns:** the store (recommended; admin arranges pickup/drop-off with the
  customer, no courier API) · or the supplier (deducted at settlement in step 5).
- **R3 when a return is refunded:** after the item is received back (recommended) · or as soon as it is approved.
- **R4 goodwill and delivery-fee refunds:** platform absorbs, supplier earnings unchanged (recommended) · or charge
  the supplier (needs a manual deduction in step 5).
- **R5 COD refunds:** the owner pays them by GCash/Maya/bank outside the site and records the reference on the refund;
  the customer's account details are taken by message/email, not stored on the site (recommended, data minimisation).

**Risks:** money: the refund copy must match to the centavo and never double-refund or double-restock (unit tests +
e2e with partial, full, repeat and deleted refunds; negative run) · a cancellation approved after the supplier
already shipped (approval re-checks the part's status; shipped parts must be a return instead) · photos are personal
data (RA 10173): minimal, stripped, not public in listings, kept with the order · WooCommerce's refund emails on
supplier parts must stay suppressed (CustomerEmails, tested) · no staging: local first, live with your OK.

**Acceptance criteria (4a):** an item refund on a customer order appears on the right supplier part with the same
quantity and amount, and their earnings drop by cost × quantity, exactly; amount-only/delivery refunds do not touch
suppliers; a customer can request cancellation only of their own unsent items; approval stops the supplier (cancelled
part or reduced quantity on view and slip); refused requests explain why; the customer never sees a supplier; one
email per event, none from supplier parts; other suppliers and customers cannot see or act on requests; PHPCS,
PHPUnit, e2e, isolation pass; no live PHP errors after deploy.

## Phase 6 plan: Supplier dashboards (approved 2026-12-11, owner "yes")
**Why now:** owner asked (2026-12-11) to plan Phase 6 while Phase 5's remaining items wait on owner input
(delivery fees, PayMongo account, customer-service email, legal pages). Phase 5 stays open for those.

**Facts checked (Dokan Lite 5.3.8, local):** supplier product form edits the **retail price** (conflicts with
central pricing); supplier order page shows the **customer's email**; no tracking numbers or packing slips (Dokan
Pro modules); public **supplier leaks**: `/wp-json/dokan/v1/stores` (store names + products per supplier),
`/wp-json/wp/v2/users` (user logins, also the admin's), `/author/<login>/` and `/store/<login>/` pages. Live has no
supplier accounts yet, so nothing has leaked there.

**Steps (one at a time, each tested, deployed only with owner OK):**
0. **Close public supplier leaks** before any real supplier exists: Dokan public store endpoints, user listing,
   author archives, store pages and the "More Products" tab → 404 / removed for the public; "Store List" page
   unpublished (deletion needs approval).
1. **Supplier accounts:** created by admin only (public sign-up stays off); supplier role trimmed to what the
   dashboard needs; Two Factor required for suppliers; admin "Suppliers" list (contact, status).
2. **Dashboard shell:** Dokan dashboard in our design; menu = Overview, Products, Orders, Earnings; Dokan store
   settings, store page, branding, reviews, followers and withdraw screens removed or hidden.
3. **Products:** suppliers see and edit only their own products; allowed: description, photos, stock, SKU,
   weight/size; **retail price read-only** (admin sets it); **cost price** field (D2), changes go to admin review
   (D6); new products from suppliers stay "pending review"; admin assigns a supplier (also via import column).
   Every rule enforced on the server (forms, AJAX, REST), price/cost changes audit-logged.
4. **Orders (view, accept):** supplier sees only their sub-orders; shows customer name, mobile number, delivery
   address, items, quantities and their cost amounts; **no customer email, retail prices or payment details**; only
   paid ("Processing") orders are actionable; supplier emails trimmed the same way (step 7 finding). Shipping,
   tracking and packing slips are Phase 7.
5. **Earnings (read-only):** cost × quantity per sub-order and running totals (D2). Payouts/settlements = Phase 7.
6. **Admin tools:** product approval queue, cost vs retail margin per product, cost-change approvals, audit log.
7. **Isolation test suite** (automated, two test suppliers): ISO-1 other supplier's product/order/earnings by ID via
   pages, AJAX and REST → 403/404; ISO-2 retail price change by form tampering or REST → refused and logged;
   ISO-3 order view shows only name, mobile, address.

**Owner decisions (2026-12-11):** D2 supplier pay = cost × qty ✅ · D6 cost changes need admin approval ✅ ·
new products: suppliers propose, admin sets the retail price and publishes ✅. **Still open:** real supplier list (names, contacts) when ready to onboard · Dokan Lite +
custom (recommended, free) vs Dokan Pro (paid; tracking, staff accounts, verification).

**Risks:** Dokan Lite has many supplier endpoints (pages, AJAX, REST): each must be locked and tested · Dokan
updates can change templates we restyle (pin versions; re-run isolation tests on every update) · cost-price
earnings differ from Dokan's commission model: needs a careful, tested mapping (step 3/5) · no staging site yet:
supplier testing is local; live gets code only after tests pass.

**Acceptance criteria:** no public route reveals a supplier; a supplier can only see and change their own products,
orders and earnings (ISO-1–3 automated, passing); retail prices can only be changed by admins; customer email and
payment details never reach suppliers; supplier dashboard usable on phone and desktop; Two Factor enforced for
suppliers; PHPCS, PHPUnit, e2e and isolation tests pass; no live PHP errors after each deploy.

### Phase 7 progress
| Step | Status | Notes |
|---|---|---|
| 0. Check and close gaps | ✅ Done 2026-12-12 (code reading + local experiment; nothing changed, nothing deployed) | Dokan Lite 5.3.8 / WooCommerce 11.3.2, two-supplier COD test order 2498 (local). **F1 refunds (money, important):** a refund made on the customer's order (where an admin refunds) is **not** passed to the supplier sub-orders (Dokan skips "parent order" refunds; Pro would handle them). Order 2498: ₱199 refunded on the main order, alpha's sub-order still shows 0 refunded, so **supplier earnings would not drop** and a later settlement would overpay. No live orders yet, so nothing affected. Fix in step 4: an admin refund on the main order is copied to the right supplier sub-order (items and quantities), tested to the centavo. **F2 statuses:** Dokan copies a main-order status to every sub-order when it does not know the status (`is_status_change_allowed` lets unknown statuses through). A new "Shipped" status on the main order would mark every supplier's part shipped, and moving the main order back to "Processing" would undo a supplier's "Shipped". Fix in step 1: register the new status in Dokan's whitelist filter (`dokan_sub_order_status_update_whitelist`) so main-order changes never overwrite parcel progress. **F3 rollup:** the main order becomes Completed only when every sub-order is Completed (checked); an admin completing the main order completes every sub-order (counts as delivered for earnings; admin-only, logged by WooCommerce). **F4 emails:** customer gets one "received" email, a "partially refunded" email and, when everything is completed, WooCommerce's completed email, whose subject reads "…is on its way!", wrong once Completed means delivered → reword in step 2 ("delivered"); no email on any in-between status today. Suppliers get "new order" and "now complete" emails for their own sub-order only. **F5 tracking:** Dokan Lite's own tracking box only adds an order note (blocked for suppliers in Phase 6); no shipment data model in Lite → our own, stored on the sub-order. **F6 courier links:** couriers' public tracking addresses can't be checked from this environment; step 2 shows courier + number, links only for addresses the owner confirms. **F7 paid statuses:** the new status must count as paid for WooCommerce (paid statuses, reports) and for our order list, earnings and cost snapshot rules (they only know Processing/Completed); covered in step 1 with tests |
| 1. Shipping a supplier's part | ✅ Built, tested locally, live 2026-12-12 (core 0.23.0, owner "yes"; no PHP errors, no 404/5xx; no migrations) | New `Orders\ShippingRules` (pure), `Orders\ShippedStatus`, `Suppliers\SupplierShipping`. **Status "Shipped"** (`wc-shipped`) after Processing; counted as paid (WooCommerce paid statuses, legacy reports); added to Dokan's sub-order status list so a main-order change never ships or un-ships a supplier's part (step 0 F2; negative run proves it). **Supplier order view:** Shipping panel: courier (J&T Express, LBC, Ninja Van, Flash Express, Other + name) and tracking number (6–30 letters/digits/hyphens with a digit; spaces removed, upper case; checked as typed, so `<script>1234567` is refused, not saved as `1234567`); "Everything in this order is now sent" (ticked by default; untick for more parcels → order stays To prepare); up to 10 parcels; duplicates refused; corrections until delivered; plain error messages. Each parcel added/corrected: change log (`parcel_added`, `parcel_changed`, shown in Supplier review → Log) and a private order note. **"Mark as delivered"** only for Shipped orders (was To prepare); tracking locked after. **Order list tabs:** To prepare, Shipped, Delivered (was "Completed"), Cancelled or refunded. **Packing slip** (print page): store name, the customer's order number (+ supplier ref.), delivery name/mobile/address, items, SKU, quantities, delivery note; no prices, costs, email, payment or supplier. **Earnings:** first card renamed "Not yet delivered" (paid orders being prepared or shipped). **Admin:** read-only "Parcels" box on the order screen (main order: every supplier part with store name, status, parcels). **Not in this step:** customer tracking view/emails (step 2), main-order status following parcels (step 3). **Tests:** 9 new PHPUnit tests (242/1105; one Phase 6 test updated to the new rule: delivered only after shipped); new `tests/e2e/phase7.js` 14/14 (incl. phone screenshot); Phase 6 e2e updated (ship before deliver); negative run with the Dokan status fix off fails the F2 check |
| 2. Customer tracking | ✅ Built, tested locally, live 2026-12-12 (core 0.24.0, owner "go"; no PHP errors, no 404/5xx; no migrations) | New `Orders\TrackingRules` (pure), `Orders\CustomerTracking`, `Orders\ParcelShippedEmail` (+ HTML/plain templates, `assets/css/customer-tracking.css`). Customer order page "Delivery" section: progress (Being prepared / Partly shipped / Shipped / Delivered) and one list of all parcels across supplier parts, numbered in sending order ("Parcel 1 of 3" once nothing is still being prepared), courier, tracking number, On the way / Delivered; no supplier, sub-order number or who-sent-what. Email "Parcel on its way" per parcel via new action `supermall_parcel_added` (WooCommerce → Settings → Emails, owner can switch off/reword). Completed email says "delivered" (subject, heading, body) unless the owner saved their own subject/heading. Tracking links: none until the owner confirms courier pages. Found in testing: WooCommerce `get_option()` with a fallback writes the default into settings, so "owner customised?" now reads the saved option. Seed province code `MNL` → `00`. |
| 3. Status sync and admin fulfilment view | ✅ Built, tested locally, live 2026-12-12 (core 0.25.0, owner "yes"; no PHP errors, no 404/5xx; no migrations) | New `Orders\FulfilmentRules` (pure), `Orders\StatusSync`, `Admin\Fulfilment`, `Orders\ParcelProblemEmail` (+ templates). **Sync:** customer order → Shipped when every active part is sent, → Completed ("delivered" email) when every active part is delivered, → back to Processing if a part is sent back; cancelled/refunded parts ignored (Dokan alone never completes an order with a cancelled part: tested); only main orders in Processing/Shipped change; order note + log. No "partly shipped" order status (the customer page already says it). **WooCommerce → Fulfilment** (admins only): Waiting to ship / On the way / Delivery problems, oldest first, 30 per page, days waiting, **Late** after 2 days unsent or 7 days undelivered (defaults, owner can change), customer order # search. **Delivery problems** (admin sets per parcel: failed delivery attempt / returned to sender / cleared): customer emailed in plain words with what happens next, shown on the customer page and supplier order view; logged; clearing sends nothing. **Found in testing:** a fatal error on the customer order page (email class helper called where WooCommerce had not loaded `WC_Email`); fixed before release. |
| 4a. Refund copy + cancellations | ✅ Built, tested locally, live 2026-12-14 (core 0.26.0, owner "yes"; no PHP errors, no 404/5xx; no migrations) | New `Orders\RefundRules` (pure), `Orders\RefundMirror`, `Orders\RequestRules` (pure), `Orders\CancelRequests`, `Admin\RequestQueue`, emails `Orders\RequestCustomerEmail` / `RequestAdminEmail` / `RequestSupplierEmail` (base `RequestEmail`). **Refund copy (F1 fix):** a refund of items on the customer's order is copied as a record on the matching supplier part (same lines, quantities and amounts, to the centavo; never sends money, never restocks); amount-only and delivery-fee refunds stay with the platform (R4, a note on the order says so); deleting the refund deletes its copy; logged (`refund_copied`, `refund_copy_deleted`). **Found in testing:** the copy made WooCommerce send the customer a second "partially refunded" email for the supplier part (with the sub-order number); WooCommerce's refund emails (both IDs) are now off for supplier parts; tested. **Cancellation requests:** signed-in customer, own order, My Account → order → "Cancel items" for items whose part is still being prepared with no parcel; quantities, reason (other needs a note), one waiting request at a time. **Admin:** WooCommerce → Fulfilment → **Cancellation requests** (orders with an open request, oldest first): items with supplier and current state, reason, note, age; Approve / Not approve (answer required). Approval re-checks that the items are still unsent ("too late" otherwise), holds the quantities on the supplier part, and the supplier's order view, packing slip and amounts show only what is left to send ("(1 cancelled: do not send)"); a part with nothing left says "do not send it" and refuses new parcels; Fulfilment shows "Cancelled — waiting for refund". Then the admin refunds the items with WooCommerce's Refund (PayMongo through the gateway; COD recorded); the refund closes the request ("Cancelled and refunded"). **Deviation from the plan (default, owner can change):** a fully cancelled part is not switched to Cancelled at approval; it is held as above and becomes Refunded when the refund is recorded (one money path, no Dokan status copying). **Emails:** customer (received / approved, COD: "you will not pay for these items" / not approved with the answer) and WooCommerce's own refund email once; admin (new request); supplier (items cancelled, do not send); all listed in WooCommerce → Settings → Emails. Guests: no form (customer service files it). Logged: `request_made`, `request_approved`, `request_refused`, `request_refunded`, `items_cancelled`. No migrations; data in order meta. **Tests:** 7 new PHPUnit tests (264/1245); new `tests/e2e/refunds.js` 16/16; negative runs (refund copy off, customer ownership off → 9 fail; "too late", nothing-to-send and part-email guards off → 3 fail); full regression below |
| 4b. Returns | ✅ Built, tested locally, live 2026-12-14 (core 0.27.0, owner "yes"; no PHP errors, no 404/5xx; no migrations) | New `Orders\ReturnPhotos`; `RequestRules`, `CancelRequests`, `Admin\RequestQueue` and the three request emails extended. **Customer** (signed in, own order): "Return items with a problem" on My Account → order for items of a supplier part delivered in the last 7 days (until the date shown): quantity, reason (arrived damaged, does not work, wrong item, not as described, missing; no change of mind, R1), description (required), up to 3 photos (JPEG/PNG/WebP, 5 MB each). Cancelling unsent items and returning delivered ones share one section ("Cancel or return items"), one waiting request per order. **Photos:** opened with GD (which keeps no metadata), turned upright, shrunk to 1600 px, saved as new JPEGs with random 32-character names in a folder with a random name; never in the media library; shown only through a permission check to admins and the supplier of the returned item (everyone else, including the customer, gets 404; the customer sees "2 photos sent"); deleted with the order. **Admin** (Fulfilment → **Customer requests**): return rows show reason, description and photos; Approve with "the item comes back" ticked (store arranges and pays the collection, R2) or unticked (missing item / not worth collecting: refund straight away), or Not approve with an answer. Approval re-checks the items are still delivered and not refunded meanwhile. **Supplier:** email "a return is coming back to you" (items, reason; no customer email or photos in the email); order view "Returns" with photos, description and **Mark return received** (only their own part; admins can also mark it). **Received** → customer and admin emailed → admin refunds the items (PayMongo through the gateway; COD paid by GCash/Maya/bank and recorded, R5) → request closes (R3: refund after the item is back); the refund copy lowers the supplier's amount. **Emails:** customer received / approved (collection, or nothing to send back) / not approved / item back; admin new request (with photo count) / item back: refund it; supplier return coming back. Logged: `request_*`, `return_received`. No migrations. **Defaults chosen (owner can change):** admin decides per return whether the item comes back; suppliers see the customer's description and photos (needed to judge the item); photos are kept with the order until it is deleted (retention period for lawyer, RA 10173). **Found in testing:** the photo-name check accepted a trailing line break (`$` in the pattern), fixed with `\z`; a build edit had been lost (return approvals went through the cancellation check, "too late"), caught by the e2e run and fixed. **Tests:** 4 new PHPUnit tests (268/1271); new `tests/e2e/returns.js` 12/12; negative run with 4 guards off (photo re-save, photo access, supplier part check on "received", 7-day window) → exactly those 4 checks fail; full regression below. **Risk noted:** WordPress.com cannot lock a folder inside uploads, so the photo files rely on unguessable names (128-bit) and the address is never shown; the live server's upload size limit may be lower than 5 MB (larger photos then get the "5 MB or smaller" message) |
| 5. Settlements | ✅ Built, tested locally, live 2026-12-14 (core 0.28.0, owner "yes" incl. live backup confirmed; no PHP errors, no 404/5xx; migration 0017 runs on the next site request, check WooCommerce → Settlements) | New `Settlements\SettlementRules` (pure), `StatementStore` (tables `supermall_statements`, `supermall_statement_lines`, migration **0017**, additive), `Settlements` (build + actions), `SettlementAdmin` (WooCommerce → **Settlements**), emails "Supplier statement paid" and "Supplier statements ready". **Statements:** one per supplier per week (Mon–Sun, Manila). An item goes on the statement of the last week that has ended once its part was delivered, its 7-day return window ended by that Sunday, no cancellation/return request on it is open, nothing on it waits for a cancellation refund and its cost was recorded; amount = cost × (quantity − refunded) in centavos. Every line has a unique key (`sale:<item>`, `ded:<item>:<level>`, `carry:<statement>`, `adj:…`), so nothing can be on two statements; lines are added only while the statement is open (checked in the same SQL statement). Built every Monday 01:00 Manila (Action Scheduler, admin emailed) and with **Build now** (safe to repeat). Held items listed with the reason. **Admin:** weeks → statements per supplier → statement: lines, adjustments (± with reason, shown to the supplier; undo = opposite amount), **Approve** (amounts frozen; nothing to pay → closed, a negative amount carries to the next statement), **Record payout** (date not before the week and not in the future, bank/GCash/Maya, reference, amount must equal the net) → **locked**, supplier emailed; Reopen only before payment; history from the audit log; CSV per week (supplier, amounts, payout method *names* on file in Dokan, payout record; no account numbers) and per statement; spreadsheet formulas neutralised. **Refund after an item was put on a statement** → deduction on the next open statement (paid ones never change). **Withholding (RR 16-2023):** rate setting, 0% (off) until your accountant confirms; applies to open statements. **Supplier Earnings:** cards Being prepared · Waiting for the return window · Ready for the next statement · Paid in <month>; Statements list and detail (own only; another supplier's ID reads "Statement not found."), own CSV. **S1a:** COD packing slip shows "Amount to collect" for that part (its total less refunds) only when the parts add up to what the customer owes; otherwise, or with cancelled items not yet refunded, "Ask the store". **Defaults chosen (owner can change):** build time Monday 01:00; payout date may be any day from the week's Monday to today; adjustments capped at ₱1,000,000; withholding rounded half up on positive totals only. **Found in testing:** the beta test product has no cost, so its items were held ("No cost recorded"), as designed; test fixed to record a cost. **Tests:** 10 new PHPUnit tests (278/1368); new `tests/e2e/settlements.js` 13/13; phase6 and phase7 checks updated for the new cards and the COD slip box; negative run (4 guards off → caught); full regression all pass (Phase 5 10, privacy, Phase 6 27, isolation 29, Phase 7 25, refunds 16, returns 12, settlements 13, smoke) |
| 6. Isolation and regression tests | ✅ Done, tested locally, live 2026-12-15 (core **0.28.1**, owner "yes" incl. live backup confirmed; no PHP errors, no 404/5xx; no migrations) | **Tests added:** isolation ISO-4 to ISO-7 (51 checks in all: every Phase 7 page and action tried by the other supplier, a customer and a guest, with nonces copied from their own session, on split and single-supplier orders); new `tests/e2e/journey.js` (one order's whole life, amounts exact to the centavo, every email checked, phone layouts); checks in `returns.js` and `settlements.js`. **Found and fixed (0.28.1):** (1) single-supplier orders (Dokan does not split them): their supplier got no return email, no Returns panel or photos and could not mark the item received; (2) orders of the store's own products were held every week as "No cost recorded at checkout" and, once ~2,000 piled up, would have stopped newer supplier orders from reaching statements; now left out as "nothing to pay"; the build pages past held orders and stops after 20 s ("built in part", the weekly job continues); (3) supplier Earnings memory grew with orders (108 MB at 1,300) → flat 28 MB. **Load (local):** 1,000 two-supplier orders built in 21 s + 10 s at 34 MB, exact amounts; all Phase 7 pages ≤ 2.9 s / ≤ 64 MB. **Phones:** no sideways scrolling (cancel/return forms, supplier Returns panel, statements). **Review:** every handler has a nonce and a capability or ownership check, output escaped, SQL prepared, lists paged. **Regression:** all suites pass (see TESTING). **Not changed, for your decision:** supplier "order complete" email repeats the delivery contact (data minimisation); no way to record a missing cost on a held item (paid by adjustment today) |

### Phase 6 progress
| Step | Status | Notes |
|---|---|---|
| 0. Close public supplier leaks | ✅ Built, tested locally, live 2026-12-11 (core 0.15.0, owner "go"; Store List page ID 13 now draft; logs clean) | New `Storefront\SupplierPrivacy`. **REST:** Dokan routes closed to visitors and customers (401/403); a supplier may read only their own store record (`/dokan/v1/stores/<own id>`), not the store directory, other stores or Dokan's public product lists; `/wp/v2/users` only for admins (signed-in users keep `/users/me`). **Pages:** `/?author=N`, `/author/<login>/`, `/store/<login>/` → 404 for everyone but admins (real and invented names look the same); "Store List" page → 404, and migration 0014 sets it to **draft** (not deleted). **Other:** user sitemap removed; oEmbed shows the store name instead of the product author; Dokan's public AJAX actions (store search, contact supplier, shop URL check, page views) refused for non-admins. Admin keeps full access. **Tests:** 5 new PHPUnit tests (89/663 pass); new `tests/e2e/supplier-privacy.py` (local only, in `tests/e2e/run.sh`): 127 REST routes + pages + AJAX, PASS; with the fix switched off it reports the 5 REST leaks and 9 page/AJAX leaks (checked, so the test really detects them). Signed-in checks: supplier dashboard, products and orders pages load; supplier REST product list holds only their own products; customer gets 403 on Dokan and other users. Smoke and Phase 5 e2e (10/10) pass. PHPCS clean |
| 1. Supplier accounts | ✅ Built, tested locally, live 2026-12-11 (core 0.16.0, owner "go"; logs clean; no supplier accounts on live yet) | **Creating suppliers:** admin only, with Dokan's own **Dokan → Vendors → Add New** (native, no custom screen); the same list shows each supplier's contact details and lets the admin switch selling on/off. Public sign-up stays off (migration 0008 + code since 0.9.0; Dokan's create-store REST route admin-only since 0.15.0). **Role trimmed** (new `Suppliers\SupplierAccess`, applied at check time because Dokan re-adds role capabilities on upgrade; admins untouched): found locally that a supplier could **create blog posts** (REST 201) and **read every comment/review with the reviewer's email**; now refused. Removed: blog post, category, comment-moderation, product-category editing and WooCommerce order-admin capabilities. Kept: everything the Dokan dashboard uses. wp-admin stays closed to suppliers (Dokan already did this; re-checked). **Regression found and fixed in testing:** without `edit_posts`, WooCommerce also blocked the photo-upload endpoint the product form uses; the two upload endpoints Dokan allows are re-opened for suppliers only. **Two-step sign-in:** suppliers can't reach the Two Factor set-up screen (wp-admin), so the plugin's **email code** is always on for suppliers: every sign-in needs a code sent to their email (expires in 15 min; wrong codes refused and slowed down). Customers and admins unchanged. **Tests:** 6 new PHPUnit tests (95/702); new `tests/e2e/phase6.js` (7 checks, local): code prompt, wrong code refused, right code → dashboard, posts/categories/comment emails/wp-admin refused, product save + photo upload work, own order status change works and another supplier's is refused, customer signs in without a code, admin-created supplier gets the trimmed role and email code. Phase 5 e2e (10/10), privacy probe, smoke, PHPCS pass. **Seen for later steps:** product form still edits the retail price and says "You Earn ₱199" (= retail; step 3); Withdraw menu and Settings visible (step 2) |
| 2. Dashboard shell | ✅ Built, tested locally, live 2026-12-11 (core 0.17.0, owner "go"; logs clean; also brings the step 0 own-user fix to live) | New `Suppliers\SupplierDashboard`. **Menu:** Overview, Products, Orders (Earnings comes with step 5); Withdraw, Settings (store, payment) and the "Visit Store" link removed. **Overview:** Dokan's figures (Balance, total/net sales, marketplace commission, discounts: Dokan's commission model on retail prices, conflicts with D2) replaced by counts with links: orders to prepare, products on sale, waiting for review, out of stock; no money. **Server side, suppliers only:** withdraw, settings, reverse-withdrawal, account-migration and `/dashboard/new/` pages → back to Overview; Dokan settings/withdraw/banner AJAX → 403; REST withdraw*, settings*, vendor-settings, reverse-withdrawal, withdraw reports and any change to store records → 403 (own store record still readable); matching Dokan capabilities removed. Decision (2026-12-11, default): supplier and payout details (store name, address, bank/GCash) are kept by the admin (Dokan → Vendors), not by suppliers; the owner can revisit in Phase 7. **Classic pages only:** Dokan pointed the Orders link at its React dashboard (`/dashboard/new/#orders`); suppliers now use Dokan's classic pages (one interface to secure; step 4 adapts their templates). **Step 0 regression found and fixed:** the React dashboard failed ("We could not load your dashboard") because step 0 allowed `/wp/v2/users/me` but not `/wp/v2/users/<own id>`; own record by ID now allowed. This was in live 0.15.0/0.16.0 (no suppliers on live, nobody affected). The step 0 test opened pages by URL; the new test clicks each menu link and fails on any refused request. **Design:** dashboard in store colours (ink sidebar, flame active item and buttons) via Dokan's own colour variables; phone: menu button works, no sideways scrolling (fixed a hidden 380px select on Orders). **Tests:** 7 new PHPUnit tests (102/752); Phase 6 e2e now 10 checks; Phase 5 e2e 10/10, privacy probe, smoke, PHPCS pass. **Seen for step 4:** Orders page offers customer search, "Export All/Filtered" (CSV with customer data) and lists unpaid orders |
| 3. Supplier products | ✅ Built, tested locally (also on WooCommerce 11.3.2), live 2026-12-11 (core 0.18.0, owner "go"; no PHP errors, no 404/5xx; migration 0015 runs on the next site request, confirm on WooCommerce → Supermall Status) | **Found first (local, as a test supplier, before the fix):** a save through Dokan's shared product save turned a product with sizes into a simple product, **deleted its sizes** and set its price to ₱1 (Dokan Lite builds the product from a posted type that defaults to "simple"; WooCommerce then deletes the sizes); the WooCommerce REST API (`wc/v3`) let a supplier change their product's retail price and set any hidden product field (the negative run set test product 165 to ₱1 and its cost to ₱1); Dokan's form writes the price straight to the database. **Built:** new `Suppliers\SupplierProducts`, `Suppliers\ProductRules`, `Admin\ProductCost`, `Audit\AuditLog`, migration 0015 (adds table `{prefix}supermall_audit` only; no IP or customer data). **Retail price, sale and sale dates:** read-only for suppliers on the form (Dokan's "You Earn" and sale schedule hidden) and enforced on the server in four layers: routes (WooCommerce REST, WordPress REST product writes, Dokan REST product writes and Dokan's new-product popup → 403 for suppliers); form (posted prices replaced by stored ones before Dokan saves; attempts logged); product objects (WooCommerce saves keep stored prices); storage (price/cost meta writes refused, product type restored, sizes never deleted on a supplier save). **Status:** a supplier can't publish; anything not already on sale goes to "pending" (review); on-sale products may stay on sale, be hidden (draft) or trashed. **Cost (D2/D6):** "Your cost price" field (one per size for products with sizes); a new value waits for approval and the old cost applies until then; first cost on a proposal also waits; putting back the approved value withdraws the waiting one. Suppliers can only send costs for their own products and their sizes (others refused and logged). **Admin:** product screen shows supplier cost (admin can set it), the waiting cost with date and margin, and Approve / Reject; each size has the same; products list has a Cost column (cost + margin, "Cost missing", "Waiting for approval"). Supplier is assigned with Dokan's own "Vendor" box on the product screen (native). **Audit log:** who, when, old, new, what for: price/type/status attempts, cost proposed/withdrawn/approved/rejected/set. **New products:** suppliers propose (title, details, cost); saved as "pending", no price, not visible, not purchasable (checked: page 404 for visitors, add-to-cart refused) until the admin prices and publishes. **Products with sizes:** Dokan Lite only listed simple products to suppliers and its form would rewrite a sized product's attributes, so suppliers now see their products with sizes, and the form for them saves only the per-size costs (it says so). **Removed caps:** publish_products, product import, export, duplicate. **Also fixed (step 0 gap):** the product RSS feed named the supplier as author (`dc:creator`); feeds now show the store name for products. It was hidden before only because supplier products were not among the 10 newest. **Not done in step 3 (by design / later):** supplier column in the import file (step 6 admin tools or import update); per-size stock for suppliers (step 4/7 with orders); editing title/photos of products with sizes by suppliers (admin does it). **Tests:** 50 new PHPUnit test cases (152/839); Phase 6 e2e 17/17 (7 new, incl. tampering by form, REST and AJAX, sizes kept, another supplier's product, proposal not buyable, admin approval, phone); negative run with the guards off fails on "retail price changed"; Phase 5 10/10, privacy PASS, smoke PASS, PHPCS clean |
| 4. Supplier orders | ✅ Built, tested locally, live 2026-12-11 (core 0.19.0, owner "proceed"; no PHP errors, no 404/5xx; no supplier accounts or orders on live yet) | **Found first (Dokan Lite 5.3.8, classic Orders page):** suppliers saw retail order totals and "Earning" (Dokan commission on retail), customer email, payment method, unpaid (pending/on-hold) orders, customer search, "Export All/Filtered" CSV with customer data, bulk status change, a status dropdown that allowed any status (incl. refunded/cancelled), order notes and tracking; the same through Dokan AJAX and REST (`/dokan/v1–v3/orders`, `customers`, `reports`, `vendor-dashboard`); the supplier new-order email showed retail prices, totals, payment method and customer email. **Built:** new `Suppliers\SupplierOrders`, `Suppliers\OrderRules`, `Orders\CostSnapshot`, email templates `templates/emails/supplier-order.php` (+ plain). **Orders page (replaces Dokan's content, same URL):** tabs To prepare (paid, "Processing") / Delivered (completed) / Cancelled & refunded; 20 per page; columns Order, Date, Ship to (name, city), Items, Your amount, Status. **Order view:** items, quantities and *your* cost per line and total; Deliver to: name, mobile (tap to call), address; customer's delivery note; one action: **Mark as delivered (completed)**, only on paid orders, nonce per order, ownership checked on the server. No customer email, retail prices, totals, payment method or notes. **Cost recorded at checkout:** each order line stores the approved supplier cost (per size where set) at the moment of the order, so later cost changes don't alter past orders; orders placed before 0.19.0 show "Not recorded". **Unpaid orders:** never listed or viewable; cancelled/refunded orders only if they were paid first (a "released" stamp set when an order becomes paid). **Refused for suppliers (403):** Dokan export, bulk status, status change, mark complete/processing, notes, tracking, customer search, coupon/tax removal AJAX, and the Dokan order/customer/report/dashboard REST routes. **Emails:** supplier new-order and completed emails use the trimmed template (items, cost, Deliver to, note, dashboard link); the new-order email now goes when payment clears (on-hold → paid added) and no longer for unpaid on-hold orders. **Defaults chosen (owner can change):** refunds and cancellations admin-only; order notes hidden from suppliers (a supplier→admin message channel can come with Phase 7); tracking and packing slips Phase 7; no "All" tab. **Tests:** 26 new PHPUnit tests (178/896); Phase 6 e2e 21/21 (4 new + 1 rewritten); negative run with the order guard off fails 4 order checks (AJAX, REST, order view, email); Phase 5 10/10, privacy PASS, smoke PASS, PHPCS clean (now also checks templates) |
| 5. Supplier earnings | ✅ Built, tested locally, live 2026-12-12 (core 0.20.0, owner "yes"; no PHP errors, no 404/5xx; migration 0016 runs on the next site request, confirm on WooCommerce → Supermall Status; no supplier accounts on live yet) | New `Suppliers\SupplierEarnings`, `Suppliers\EarningsRules`, migration 0016 (sets Dokan's own `dokan_rewrite_rules_needs_flashing` flag so Dokan rebuilds its dashboard addresses once; no data changed). **Menu:** Overview, Products, Orders, **Earnings** (suppliers only). **Page (read-only):** your amount = unit cost recorded at checkout × quantity, minus refunded items (D2; same figures as the Orders page). Cards: **Being prepared** (paid, not yet delivered), **Delivered in <this month>**, **Delivered, all time**; table **Delivered by month** (this month plus every month with deliveries, Manila time, by delivery date); each month opens its delivered orders (20 per page, linked to the order view). Cancelled, refunded and unpaid orders earn nothing; orders before 0.19.0 show "Not recorded *". A line says payouts and payment dates will show once payouts start. **Not built (Phase 7):** payouts, settlement periods, the 7-day return window (D4 still open), payout history. **Dokan's own ledger is untouched:** Dokan still records its commission-based "vendor earning" on retail prices in its tables and admin reports; suppliers can't see it (withdraw, reports and dashboard REST closed in steps 2 and 4). Phase 7 settlements will use the recorded costs, not Dokan's figure. **Performance:** totals are worked out from the supplier's paid and delivered orders in batches of 100, cached per supplier for up to an hour and refreshed after any order change (one option write per request that changes orders). Fine for launch volumes; Phase 7's settlement tables will hold per-line amounts if volumes grow. **Tests:** 15 new PHPUnit tests (207/948); Phase 6 e2e 24/24 (3 new: amounts move from Being prepared to Delivered at ₱700 × 3, another supplier's order not counted or listed, partial refund deducts one unit, refunded order earns nothing, no retail amounts; odd month/page values ignored, nothing from the address shown; phone layout); negative run with the cache refresh off fails the amounts check; Phase 5 10/10, privacy PASS, smoke PASS, PHPCS clean |
| 6. Admin tools | ✅ Built, tested locally, live 2026-12-12 (core 0.21.0, owner "go"; no PHP errors, no 404/5xx; no migrations; page not yet opened on live) | New `Admin\SupplierReview` (**WooCommerce → Supplier review**, store managers only; menu shows how many items wait), `Admin\ReviewRules`, `Admin\SupplierImport`. **Waiting for approval:** new products from suppliers (pending review; open → set retail price and publish on WooCommerce's own product screen) and cost changes with approved cost, new cost, retail price, margin at the new cost (red when below cost) and **Approve / Reject** buttons (POST, nonce per item, re-checks the cost is still waiting). **Margins:** every sellable product and size (products with sizes listed by size) with retail price (sale price when it applies), approved cost and margin; missing costs first, then lowest margin; filters "Cost missing", "Selling below cost" and by supplier; 50 per page. **Change log:** the audit log, newest first, filter by change type or product/size ID; who, when, before, after, note; read-only. **Import/export (WooCommerce's own importer):** new **Supplier** (username) and **Supplier cost** columns, mapped automatically; supplier set with Dokan's own `dokan_override_product_author` (sizes follow their product); costs through the same code as the product screen (logged as "Cost set by admin", note "import"); an unknown supplier or a bad cost stops only that row with a plain message; both columns in Products → Export. **Supplier changes are logged** whatever makes them (import, Dokan's Vendor box). **Import checker:** knows both columns; refuses hidden `Meta:` columns for prices, costs or suppliers (they would skip the checks and the log); template and guide updated. **Also fixed:** a negative page number (e.g. `pagenum=-3`) opened page 3 instead of page 1 (supplier Orders, Earnings and the new page); negative margin percentages now use the same minus sign as the amount; products owned by the admin account show as "Store (no supplier)". **Decision by default:** pricing and publishing new products stays on WooCommerce's product screen (native) rather than a custom form. **Tests:** 25 new PHPUnit tests (232/1015); Phase 6 e2e 27/27 (3 new: approve/reject from the list, forged request (no nonce) and supplier request refused, change log; margins order and filters, unknown filter values not echoed; import with WooCommerce's importer: suppliers, sizes follow, costs, log entries, bad rows refused, export columns); negative run with the nonce check removed fails the approval check; Phase 5 10/10, privacy PASS, smoke PASS, PHPCS clean |
| 7. Isolation test suite | ✅ Built, tested locally, live 2026-12-12 (core 0.22.0, owner "yes"; no PHP errors, no 404/5xx; no migrations) | New `tests/e2e/isolation.js` (in `tests/e2e/run.sh`) and `docker/seed/iso-session.php` (local only: signs a test user in and mints nonces for that session, so each attack uses a valid nonce, the worst case). Alpha and beta attack each other; every check first proves the probe works on the supplier's **own** product/order, then that it fails on the other's. **ISO-1 products:** dashboard edit page, Dokan form save, Dokan delete, wp-admin editor and quick edit, REST (`wc/v3`, `dokan/v1`, `dokan/v2`, `wp/v2/product` read/write/delete, Dokan product list), Dokan product search AJAX, photos (media list, AJAX rename, REST edit/delete), sizes AJAX (load/save/add/remove) → all refused, nothing changed. **ISO-1 orders/customers:** order page, mark delivered with a valid nonce (403), Dokan/WooCommerce order AJAX (status, notes, downloads), REST orders/customers/users, wp-admin order and user screens, customer search → refused, no address/phone/email shown. **ISO-1 earnings:** own amounts only whatever IDs are added to the address (`seller_id`, `vendor_id`, `user_id`, `supplier`; `author` makes WordPress drop the page). **ISO-2:** retail price via the form kept and logged (`price_blocked`); via size AJAX and REST 403. **ISO-3:** order view has name, mobile, address; no email, payment method or retail total. **Leak found and fixed:** Dokan's product search (linked products, `dokan_json_search_products_and_variations`) listed every supplier's products to any supplier and accepted another supplier's ID (`user_ids[]`); names only, no prices or costs. Now a supplier gets only their own products and sizes (`SupplierProducts::own_search_results`, filter `dokan_json_search_found_products`). **Gap found and closed:** WooCommerce's size requests (save/add/remove/bulk-edit/link sizes, save attributes) still worked for a supplier on their **own** product; prices were protected, but a partial save hid a size and cleared its label (seen on the local test product during the run, repaired). Suppliers now get 403 for these (`SupplierProducts::SIZE_WRITE_AJAX`); they send size costs only through the product form, as decided in step 3. Other suppliers' sizes were never reachable. Checked in Dokan's code and found safe: delete (author check), grant/revoke downloads (order owner check), downloadable search (own author), vendor/customer search and settings (admins only), image crop (nonce only issued for own photos). **Tests:** 2 new PHPUnit tests (234/1029); isolation 29/29; negative runs: search filter off → exactly the 2 search checks fail; size block off → the size check fails |


### Phase 5 progress
| Step | Status | Notes |
|---|---|---|
| 1. Supplier-leak close-out for orders | ✅ Built, tested locally, live 2026-12-11 (core 0.9.0) | Removed (Dokan Lite 5.3.8): customer "Sub Orders" section; per-supplier shipping split ("Shipping: <shop name>", one fee per supplier) so the cart has one shipping package; supplier emails as Reply-To on customer-note emails; "Become a Vendor" section/page/handler in My Account. Registration: Dokan setting `show_register_as_vendor` off (migration 0008) + code allows only "customer" until Phase 6. Dokan still splits orders into per-supplier sub-orders (items only; shipping stays with the parent order, fits D3 recommendation). Local test with 2 suppliers: before fix checkout showed both shop names and charged ₱100 twice; after: one ₱100 line, no supplier anywhere (cart, checkout, thank-you, My Account, orders list shows parent only, view order, note email). Tampered "seller" sign-up refused |
| 2. Cart page | ✅ Built, tested locally, live 2026-12-11 (theme 0.7.0) | New `assets/css/commerce.css`, loaded only on cart and checkout (global CSS unchanged). Items and totals in white rounded panels like the product page; totals stay in view while scrolling on desktop; "Proceed to Checkout" and "Place Order" use the brand-gradient button; product blurb removed from cart rows and checkout summary; on mobile WooCommerce's sticky checkout bar now sits above the theme's bottom nav (before: overlapped it) and the page has room below it. Checked desktop 1280 and iPhone 13: no horizontal overflow, no JS errors; guest COD order still totals ₱772 with one ₱100 shipping line and no supplier text |
| 3. Shipping fees | ✅ Built, tested locally, live 2026-12-11 (core 0.13.0; logs clean). **Fees: owner enters later**; owner to check WooCommerce → Settings → Shipping for older zones | Migration 0013: WooCommerce zones NCR (Metro Manila) / Luzon (38 provinces) / Visayas (16) / Mindanao (27), all 82 WooCommerce province codes exactly once. Each zone: **Free delivery** on, from ₱1,500 after discount codes; **Standard delivery** (flat rate) created **switched off, no amount** (owner: "i will set up later"; nothing charged at ₱0 by mistake). Existing zones untouched; a zone with the same name is skipped. `Shipping\DeliveryRates`: when free delivery applies only it is offered; cart note "Add ₱X more to your cart for free delivery" / "Your order gets free delivery" (follows quantity and coupon changes). Two-supplier order: one delivery line. **Until the owner switches on Standard delivery with a fee in each zone, orders under ₱1,500 cannot be placed ("No shipping options")**. How: WooCommerce → Settings → Shipping → zone → Standard delivery → Edit: cost; then switch it on. Open: weight surcharge for heavy items (not requested) |
| 4. Checkout | ✅ Built, tested locally, live 2026-12-11 (core 0.10.0) | `Checkout\PhAddress`: required **Barangay** field (WooCommerce additional checkout fields API) placed after the street address; PH labels (City / Municipality, Province, ZIP code, Mobile number); **mobile number required** (migration 0009, `woocommerce_checkout_phone_field` = required) and must be a PH mobile (09…, +639…, 639…; spaces/dashes allowed), checked on the server for the delivery address and stored as 09XXXXXXXXX; barangay printed in the address on order pages, emails and admin; Dokan sub-orders now also get the delivery phone and barangay (Dokan copies only core fields). Guest checkout with optional account was already on. **Open:** checkout shows WooCommerce's "By proceeding… Terms and Conditions and Privacy Policy" notice, but the live site has no Terms or Privacy Policy page yet (legal text = owner/lawyer). Known limitation (2026-12-11): WooCommerce 11.3.1's saved-address card at checkout only prints built-in fields and has no hook, so it can't list the barangay; the barangay is in the edit form, the order, emails and admin. Not patched (would mean altering WooCommerce's own screen code) |
| 4a. Legal pages (owner "yes" 2026-12-11) | Drafts on live, **not published** | Privacy Policy (page 44) and Terms and Conditions (page 45) saved as drafts, marked "DRAFT FOR LEGAL REVIEW", with [brackets] for business name, registration, address, DPO, payment provider, couriers, VAT, COD cap, retention periods. Covers RA 10173 (rights, NPC, supplier data sharing, breach notice), RA 7394 warranties, DTI complaints. **Legal question flagged:** whether RA 11967 (Internet Transactions Act) requires showing the supplier on product pages; this affects the hidden-supplier model. After lawyer review and publishing: set WooCommerce → Settings → Advanced → Terms page, and Settings → Privacy page, so the checkout notice links to them |
| 5. Payments | 5a COD limit ✅ built, tested locally, live 2026-12-11 (core 0.13.0). PayMongo: waiting for owner's account | `Payments\CodLimit`: Cash on Delivery offered only when the total (incl. delivery) is ₱5,000 or less (also on "Pay for order"); enforced on the server (Store API refuses `cod` above the limit with 400); checkout note above the limit. Until PayMongo is set up, orders over ₱5,000 have no payment method · **PayMongo review done 2026-12-11** (`docs/reviews/paymongo-hosted-checkout-1.3.2.md`): money handling sound (signed webhooks, amount/currency check → on-hold, replay-safe, no card data, keys not logged). **Blocking gap found: the plugin has no Checkout-block support, so PayMongo could not appear on our checkout** → fixed by `Payments\PayMongoBlocks` (core 0.14.0, live 2026-12-11, logs clean; inactive until PayMongo is switched on): PayMongo shows as a payment option, "Continue to payment" button, order goes through the plugin's own payment code. Locally tested with signed test webhooks: paid → Processing, underpaid → On hold, wrong signature → refused, replay → ignored, COD order → ignored. Still needs the owner's PayMongo test keys for the real redirect and payment |
| 6. Customer accounts + wishlist | ✅ Built, tested locally, live 2026-12-11 (core 0.11.0, theme 0.8.0; logs clean). Owner to check My Account + wishlist while signed in | My Account styled (menu = pill row on phones, side list on desktop; address cards; orders table; login/register boxes; Province picker fixed). "Downloads" removed from the menu. Edit-address form: Barangay after the street lines; mobile number checked as at checkout and stored 09XXXXXXXXX. Dokan's hidden supplier sign-up fields removed from the customer registration form (a hidden role=customer field keeps Dokan's check working; tampered role=seller still refused). Migration 0010: WordPress "Show avatars" off, so signed-in customers' email hashes are not sent to Gravatar and the header shows the account icon. **Wishlist:** WooCommerce 11.3.1's own wishlist (experimental `product_wishlist`) works with our product page (signed-in customers only: heart button on product page, My Account → Wishlist, add to cart, remove); owner approved switching it on ("go", 2026-12-11) → migration 0011 |
| E2E. Automated checks | ✅ `tests/e2e/run.sh` (local Docker only): 10 checks for cart note, regions/fees, PH phone check, COD limit (page + server), two-supplier order (no supplier text, one delivery line, sub-orders, one customer email). PASS 2026-12-11 | Run before every Phase 5 deploy |
| 7. Customer emails | ✅ Built, tested locally, live 2026-12-11 (core 0.12.0; logs clean). Owner to check the colours on the next real/test email | **Leak found and fixed:** when a supplier marked their part complete, the customer got an email about the hidden sub-order (an order number they never saw, one supplier's items, a partial total without shipping), one per supplier; and Dokan then skipped the main order's "completed" email. New `Email\CustomerEmails`: no customer email is sent for a Dokan sub-order (any type: processing, completed, refunded, notes, invoices); the main order's completed email is sent once (also when Dokan's duplicate guard has unhooked WooCommerce's sender). Supplier and admin emails unchanged. Migration 0012: email colours from the theme palette (flame #CF3417 title/links, warm white around, white body, ink text), WooCommerce "sync with theme" off. Tested: separate supplier completions, admin completes main order, both suppliers in one request, one-supplier order, refund → customer gets exactly one email per event, all about the main order, no supplier text. **Open (owner):** the emails say "contact us at <store email>": this is the WooCommerce "From" address, which on live is the site admin email; choose a customer-service address (needs a domain mailbox for good delivery). Store logo in the email header once a logo exists. **Phase 6 finding (not changed now):** the supplier's new-order email shows the customer's email address and retail prices; ISO-3 says suppliers see name, phone and address only, and D2 says suppliers see cost, not retail |

## Phase 2 plan: Foundation (approved 2026-12-09)
**Scope**
1. `supermall-core` plugin skeleton: bootstrap, dependency checks (WooCommerce, Dokan),
   HPOS + cart/checkout-blocks compatibility declarations, PSR-4 autoload.
2. **Settings-as-code migration runner**: versioned, idempotent, locked, records old/new
   values for every change (no SSH/WP-CLI from Claude's workspace, so this is how settings are applied).
3. Migration 0001 WooCommerce PH baseline: PHP currency (₱, left, `,` `.`, 2 decimals),
   country PH, sell/ship to PH only, kg/cm, stock management on, 60-min unpaid hold,
   low-stock threshold 5, guest checkout on, account creation at checkout/my-account on,
   reviews only from verified buyers + label, taxes **off** (pending accountant).
   Store address **not set** (needs owner's address).
4. Migration 0002 Dokan baseline: new suppliers need **manual** selling approval; hide supplier
   email/phone/address. (Products already default to "pending review" in Dokan Lite 5.3.8.)
5. Status report: admin page "Supermall → Status" + one log line with versions, HPOS state,
   PHP memory/time limits, object cache, cron, Action Scheduler backlog. This closes the
   "unconfirmed WordPress.com limits" item.
6. Tooling: Composer (PHPCS/WPCS, PHPStan, PHPUnit), unit tests, local Docker stack with
   WordPress + WooCommerce 11.3.1 + Dokan Lite 5.3.8 for integration tests.
7. Deploy via plugin ZIP upload (connector), activate, verify via PHP log + status.
8. Theme skeleton: **moved to Phase 3** (it belongs with the design system).

**Dependencies:** Atomic ✅ · network allowlist for WordPress.org ✅ (2026-12-09) · GitHub repo ⛔ (owner).
**Risks:** setting changes on the live (unlaunched) site with no staging, mitigated by
idempotent migrations that log old values, local integration tests first, and nothing
irreversible. Upload path must accept the ZIP.
**Acceptance criteria:** plugin activates with no PHP errors · migrations applied once, re-runs
are no-ops · options on site equal the baseline · HPOS reported enabled · status line in
PHP log · unit + integration tests pass · PHPCS/PHPStan clean · docs updated · Git checkpoint.

## Phase 3 plan: Design system & storefront (approved 2026-12-09)
**Scope**
1. Custom block theme `supermall` (no parent, no page builder): theme.json design tokens
   (original palette: emerald `#0B6E4F` primary, marigold `#F2B705` accent, deal red `#C8102E`,
   ink `#16191D`, surface `#F3F4F6`), system font stack (zero font downloads), compact type scale,
   spacing, radius, shadows.
2. Header (sticky): logo/site title, **Categories** mega menu, prominent product search, account,
   mini-cart; category bar on desktop.
3. Mobile bottom navigation (Home, Categories, Search, Cart, Account).
4. Homepage: promo banners (text/CSS, no stock images), category tiles, **Flash Deals** with live
   countdown to the real nearest sale end, Featured, Best Sellers, New Arrivals (native WooCommerce
   Product Collection queries). Sections with no products hide themselves.
5. Product card design (image, title, price, discount badge, rating, stock), footer with only working links.
6. Storefront blocks in `supermall-core` (0.2.0): category menu, category bar, category grid,
   sale countdown, bottom nav. Server-rendered, cached, vanilla JS, keyboard accessible.
7. Skeleton loading utility (used by async parts from Phase 4).
**Defaults (owner can change):** name = site title (currently "infinitemalls"); no logo (text
wordmark); categories come from WooCommerce automatically.
**Out of scope (later phases):** recommendations & recently viewed (Phase 4/8), search autocomplete
(Phase 4), wishlist (Phase 5), real product data (Phase 4).
**Risks:** theme switch changes the live site's look (Coming Soon, reversible to Assembler);
empty catalogue on live means sections stay hidden until Phase 4.
**Acceptance criteria:** WCAG 2.2 AA contrast · keyboard-operable menu (Esc closes, focus returns) ·
no layout shift from fonts · storefront JS < 10 KB, CSS < 30 KB · smoke test passes · screenshots at
375 px and 1280 px reviewed · no PHP errors on live after deploy.

## Phase 4 plan: Catalogue & search (started 2026-12-09)
**Scope**
1. Listing pages (shop, category, search results) in the new design: breadcrumbs, title, result count,
   sorting, product cards, pagination, **native WooCommerce Product Filters** (price, rating, category,
   availability, active-filter chips; attribute filters once attributes exist), mobile filter overlay.
2. Product page design: gallery, price/discount, stock, quantity + add to cart, delivery info, tabs/description,
   reviews, related products. Supplier identity stays hidden (Dokan "More Products" tab removal pulled forward).
3. Product data model: categories (two levels), global attributes (Brand, Colour, Size…), SKU rules,
   image sizes/WebP, required fields checklist.
4. Search: product-only search, search-as-you-type suggestions (cached REST endpoint, debounced, keyboard
   accessible), "no results" page with suggestions.
5. Recently viewed products (client-side, no personal data on server).
6. Catalogue import path for 500+ products (WooCommerce CSV importer, column template, validation checklist).
**Dependencies:** owner's real category list, brands/attributes, and product data (D-items); until then demo data locally only.
**Risks:** filter blocks are new in WooCommerce. Pin behaviour with tests. Search performance at 500+ products
(WP search is LIKE-based. Acceptable at this size; measure). Import data quality.
**Acceptance criteria:** filters change results without full-page errors and are keyboard operable · listing LCP
image eager, rest lazy · pagination works with filters · search suggestions < 300 ms locally, escaped output,
rate-limited · no supplier name anywhere on product/listing pages · smoke + PHPCS + unit tests pass · no live errors.

### Phase 4 progress
| Step | Status | Notes |
|---|---|---|
| 1. Listing pages (shop, category, search) + native filters | ✅ Live in theme 0.3.0 | Category, price, rating, availability filters, active chips, clear, mobile overlay, pagination, sorting. Tested locally: keyboard toggle filters 40 → 8 results, URL updates, no JS errors, no overflow (375/1280). Live: no errors (no products yet, so it shows the empty state) |
| 1b. Category tree (17 departments, 109 subcategories) + department icons | ✅ Live in core 0.3.0 | Migration 0003 created 126 categories on live (verified via REST: 127 incl. Uncategorized; Home Appliances has its 7 subcategories). Hidden in menus until products exist |
| 1c. Colourful redesign | ✅ Live in theme 0.4.0 | Owner request; minified CSS 28 KB (5.7 KB gzipped) via `scripts/build-theme.sh` |
| 2. Product page design + supplier-leak guard | ✅ Live in core 0.4.0 + theme 0.5.0 | Gallery, category chips, rating, peach price panel with sale badge, stock, quantity stepper, gradient add-to-cart, SKU, Description/Reviews tabs, "You may also like". Migration 0004 turns off Dokan "More Products" and "Vendor Info" tabs; `Storefront\UnifiedStore` also removes those tabs and Dokan's cart "Vendor" line and order-item "Vendor:" link in code. Product CSS loads only on product pages (7.4 KB; global CSS stays 28 KB). Not visible on live until products exist |
| 3. Product data model: poultry (owner 2026-12-09) | ✅ Live in core 0.5.0 + theme 0.6.0 (owner OK 2026-12-09) | Department "Poultry & Farm Supplies" (5 subcategories, migration 0005: adds only this department); attributes Bird Stage, Feed Form, Bag Size + brand B-MEG in WooCommerce's built-in Brands (migration 0006); Brand / Bird stage / Feed form filters on listing pages (hidden when empty); bag sizes as variations with own price, stock and weight; brand shown on product page. Live verified: department 1498 + 5 subcategories (1499–1503), brand B-MEG (1512); attribute terms not readable via the connector (IDs 1504–1511 used in between match the 8 terms). 5 Integra samples locally only. **Open:** age range per Integra product, bag sizes and prices (owner) |
| 4. Search suggestions | ✅ Live in core 0.6.0 + theme 0.6.2 (owner "go" 2026-12-09). Live endpoint not exercised by Claude (site is Coming Soon and not reachable from Claude's environment); owner to try the search box while logged in | REST `GET /wp-json/supermall/v1/suggest?q=` (public data only), up to 6 products + 3 categories, 10-min cache invalidated on product/category changes, 120 requests/min per hashed IP (429 after), ARIA combobox (arrows, Enter, Escape, screen-reader count), debounced 180 ms, safe DOM rendering. Local: 0.11–0.17 s. **Risk:** if WordPress.com passes a proxy address instead of the visitor IP, the limit would be shared; verify on live after launch traffic. Theme CSS now 29.3 KB of 30 KB budget |
| 5. Recently viewed | ✅ Live in core 0.7.0 + theme 0.6.3 (owner "yeah ok" 2026-12-09). Live: no PHP errors, no 404/429/5xx; the row appears only after a visitor has viewed products (site still Coming Soon) | Block `supermall/recently-viewed` on home and product pages. History = product IDs in the shopper's browser only (max 12; nothing on the server); details fetched fresh from WooCommerce Store API so prices are current; hidden/deleted products drop out; "Clear history" button; own CSS/JS loaded only where shown |
| 6. Import path for 500+ products | ✅ Live in core 0.8.0 (owner "deploy" 2026-12-11; theme unchanged). Live: no PHP errors, no 404/429/5xx. Migration 0007 runs on the next site request; its result is not readable via the connector (check WooCommerce → Supermall Status) | WooCommerce's own importer (Products → Import), no new plugin. Added: template + plain-English guide + generated allowed-values list (`docs/import/`); checker `scripts/check-import.php` (new/update modes: unknown/misspelt categories, brand spelling, bird stage/feed form values, prices, SKUs, size rows, unsafe HTML, image links, drafts only, one batch tag, empty cells in updates); wp-admin "Import batch" filter on Products (review or bulk-trash one import); migration 0007 sorts bag sizes by number. Local: 650 rows (450 products, 200 sizes) in 45 s via the real import screen, all columns auto-mapped, no duplicates, drafts, update by SKU changes only given columns. **Findings:** empty cells in an update erase values (checker warns); a photo that can't be downloaded skips that product (guide: upload to Media first); category names on the site must match the code (live verified 2026-12-09). Not tested: downloading photos from other websites (no internet in the local stack). **Open:** owner's real product data; supplier column (Phase 6); cost price (D2) |


## Phase 3 results (2026-12-09)
**Deployed & verified on live:** `supermall-core` 0.2.0 (5 storefront blocks; no settings changed) and
theme `supermall` 0.1.1, activated (replaces Assembler). After deploy: no PHP errors, no 5xx; the owner's
homepage loads returned 200 and the mini-cart store API returned 200.

**Built & tested locally** (Docker, 40 seeded demo products, local only): all homepage sections render;
countdown ticks to the real nearest sale end; mega menu keyboard test (opens, focus moves in, Esc closes,
focus returns, aria-expanded resets) on 375 px and 1280 px; no horizontal overflow; sticky header;
add-to-cart updates the cart badge; shop, category, product, search (products only), cart and 404 render with
header/footer and no JS errors; smoke test PASS; PHPCS clean; unit tests pass.

**Acceptance criteria:** contrast AA ✅ (lowest text pair 5.07:1; the focus ring was fixed in 0.1.1, see below) ·
keyboard menu ✅ · no font downloads (system stack) ✅ · JS 3.3 KB (+0.8 KB editor only) ✅ · CSS 16.6 KB ✅ ·
smoke ✅ · screenshots reviewed ✅ · no live PHP errors ✅.

**Fixed during the phase:** focus ring was marigold only (≈1.9:1 on white, fails WCAG 1.4.11) → dark
inner ring added (theme 0.1.1). Also fixed: hero ring overlapping text on mobile, promo card spacing, card buttons
not full width, desktop menu focusing a hidden button.

**Redesign (owner request, 2026-12-09):** owner supplied a reference UI kit (violet marketplace style) and
asked for "a theme like this". Theme 0.2.0 implements it in our own code: palette main violet `#6D44FF`,
light violet `#F0ECFF`, ink `#160647`, yellow `#FFEFBC`, red `#D6004E` (the kit's `#FD005C` darkened to pass AA),
grey canvas `#F5F4F7`; Urbanist font (OFL, self-hosted, 27 KB, preloaded, `font-display: swap`) replacing the
system stack (decision change: one font download accepted to match the requested look); 20–28 px radii, white
header, pill chips, highlighted section titles, filled form fields. All text pairs ≥ 4.5:1; focus ring violet +
white gap (white on violet areas). CSS 23.9 KB (budget 30 KB). Menu keyboard test, smoke, PHPCS re-run ✅.
Live: no PHP errors, no 404/5xx after deploy.

**Exceptions / known items:**
| Item | Why | Next step |
|---|---|---|
| Shop/category listing uses WooCommerce's default product grid | Listing pages, filters and sorting are Phase 4 scope | Phase 4 |
| Live homepage sections hidden | No products on live yet (they hide when empty) | Phase 4 catalogue |
| Cart icon hidden for signed-out visitors | WooCommerce's own "coming soon" option (`woocommerce_coming_soon`) | Turn off at launch (Phase 10) |
| ~~Dokan "More Products" tab on product pages leaks supplier~~ | Dokan Lite feature | Done: removed in core 0.9.0 (`UnifiedStore::SUPPLIER_TABS`); re-checked 2026-12-11 |
| Recommendations, recently viewed, autocomplete, wishlist | Planned out of scope | Phases 4/5/8 |
| Brand name, logo | Owner hasn't decided; using site title "infinitemalls" as text wordmark | Owner supplies |
| Live visual check by Claude | Coming Soon + site host blocked from Claude's workspace | Owner previews while signed in |
| Version status log line missing for 0.1.1/0.2.0 | Host appears to drop `E_USER_NOTICE` on normal requests (0.1.0 line logged during activation) | Status page has the data; revisit logging in Phase 9 |

## Phase 2 results (2026-12-09)
**Done & verified on the live site** (PHP log status line, 03:36 UTC):
- `supermall-core` 0.1.1 deployed (ZIP upload via connector) and active.
- Migrations `0001_woocommerce_baseline` + `0002_dokan_baseline` applied, no failures.
- HPOS **enabled**; WooCommerce 11.3.1, Dokan 5.3.8, WP 7.2, PHP 8.4.28.
- **WordPress.com limits confirmed:** PHP memory 512M, max execution 850 s, persistent object
  cache **on**, WP-Cron enabled, Action Scheduler backlog 0. (Closes the Phase 1 open item.)
- Status page: wp-admin → WooCommerce → **Supermall Status** (old → new value of every change).

**Built & tested locally:** Docker stack (WP 7.2, MariaDB 11.4, same plugin versions), 6 unit
tests, PHPCS (WordPress standard) clean, integration checks, smoke test. See TESTING.md.

**Exceptions / not done:**
| Item | Why | Next step |
|---|---|---|
| GitHub repo + CI | Owner hasn't created a repo (BL2) | Owner creates repo → push, add CI |
| PHPStan | Its package only downloads from GitHub zipballs, which are blocked here | Run in CI once GitHub exists |
| Store address | Needs the owner's business address | Owner supplies → migration 0003 |
| Theme skeleton | Moved to Phase 3 (belongs with the design system) | Phase 3 |
| Two Factor enforcement for suppliers | Phase 6 (supplier accounts) | Phase 6 |

**Incident (local only):** 0.1.1 first build had a fatal error (an earlier PHPCBF reformat stopped
an edit from applying). Caught by local testing before deploy. Added `docker/smoke.sh` so it's caught automatically.

**Notes for later phases:** WP-CLI needs >128M with WooCommerce (local tooling only). A cron
"invalid_schedule every_minute" notice from Action Scheduler appeared once before our plugin
was installed; watch it in Phase 9.

## Phase 1 log: what was done
- Inspected WordPress.com site, plan, versions; confirmed the transfer is still pending.
- Inspected container: PHP 8.3, Composer, Node 22, Git, Docker (daemon **can be started**;
  WordPress image pulled successfully). GitHub reachable through git; Packagist & npm reachable.
  Blocked: WordPress.org downloads, `api.paymongo.com`, `api.xendit.co`.
- Wrote REQUIREMENTS.md, ARCHITECTURE.md, TESTING.md, DEPLOYMENT.md, CHANGELOG.md;
  updated CLAUDE.md. Superseded `docs/architecture-recommendation.md` → ARCHITECTURE.md.
- Local Git checkpoint created (no remote yet).
- **Not done / not tested:** nothing installed on the site; no code written.

## Phase 1 test results
Documentation-only phase. Environment probes recorded above; see TESTING.md §Phase 1.

---

## Open business decisions (need owner answers)
| # | Decision | Recommendation |
|---|---|---|
| D1 | When to upgrade to Business | Before Phase 5 payment testing beyond sandbox (staging + real-time backups) |
| ~~D2~~ | Supplier pay model | **Decided 2026-12-11 (owner):** supplier earns **cost price × qty**; Supermall keeps retail − cost |
| D3 | Customer shipping fee | One fee per order from a central zone × weight table; Supermall absorbs extra parcels (unified-store feel). Alternative: fee per supplier parcel (like Shopee) |
| ~~D4~~ | Settlement timing | **Decided 2026-12-12 (owner "go", recommended):** weekly, for items delivered and past the return window |
| D5 | Business registration status (DTI/SEC, BIR) | Required for PayMongo, couriers, invoicing; tell me what exists |
| ~~D6~~ | Can suppliers edit their cost price freely? | **Decided 2026-12-11 (owner):** changes go to admin approval; old cost applies until approved |
Defaults I'll use unless told otherwise: one supplier per product; COD on with ₱5,000 cap;
7-day returns; English only; Dokan Lite (Pro reconsidered in Phase 6).

---

## Decision log
| Date | Decision | Reason |
|---|---|---|
| 2026-12-14 | Phase 7 step 4 plan approved (4a refund copy + cancellations, then 4b returns) | Owner "yes" |
| 2026-12-14 | Core 0.26.0 (step 4a) installed live | Owner "yes" after the full local regression passed |
| 2026-12-14 | Phase 7 step 4b (returns) started | Owner "yes" |
| 2026-12-14 | 4b: the admin decides per return whether the item comes back (unticked for a missing item or one not worth collecting) | Default; R2 store pays collection |
| 2026-12-14 | 4b: suppliers see the customer's description and photos of returns of their items; customers see only a photo count | Default: the supplier needs them to judge the item; photos minimal (RA 10173) |
| 2026-12-14 | 4b: return photos kept with the order until the order is deleted | Default until a retention period is set with the lawyer |
| 2026-12-14 | Core 0.27.0 (step 4b) installed live | Owner "yes" after the full local regression passed |
| 2026-12-14 | 5: weekly build Monday 01:00 Manila; statement = last week that has ended; late items roll to the next open statement | Default; matches S2 (paid by Wednesday) |
| 2026-12-14 | 5: refunds after an item is on any statement become deductions (never edits); a deleted refund is not paid back automatically (admin adds an adjustment) | Default: statements only ever grow by new lines, so totals are auditable |
| 2026-12-14 | 5: COD amount on the slip only when the parts add up to the order (otherwise "ask the store") | Default: a wrong amount on a waybill is worse than none |
| 2026-12-14 | Phase 7 step 6 plan approved; T1: all order testing stays on the local copy (no test orders or users on live) | Owner "go" (recommended) |
| 2026-12-14 | Orders of the store's own products (seller is a store manager) are never on a supplier statement and not held: "nothing to pay" | Found in step 6 testing; a statement to the admin account would be wrong, and the weekly holds could block payouts |
| 2026-12-14 | Settlement build reads in pages, skips held orders, stops after 20 s and continues by itself | Keeps "Build now" inside the 30 s page limit and stops held orders from blocking newer ones |
| 2026-12-15 | Phase 7 approved as complete; Phase 8 plan to be written | Owner "yes" |
| 2026-12-15 | Phase 8 plan approved. M1 Yoast SEO free · M2 consent before any tracking · M3 MailPoet free if it works on Premium · M4 loyalty/referrals after launch · M5 AI chat built now, off until owner approves, owner enters the API key · M6 Meta Pixel prepared, off until ads | Owner "yes" (recommended) |
| 2026-12-14 | Core 0.28.0 (step 5) installed live; owner confirmed a recent live backup | Owner "yes" after the full local regression passed |
| 2026-12-14 | 5: week CSV shows payout method names only, not account numbers | S4 + RA 10173 data minimisation; details stay in Dokan → Vendors |
| 2026-12-14 | Phase 7 step 5 plan approved (settlements) | Owner "yes" |
| 2026-12-14 | S1: COD parcels are booked on the store's courier account(s) (cash remitted to the store); the amount to collect per parcel is printed on its packing slip | Owner "yes" (recommended); needs a courier business account before COD orders ship |
| 2026-12-14 | S2: statements close Sunday night (Manila), paid by Wednesday | Owner "yes" (recommended) |
| 2026-12-14 | S3: no minimum payout at launch | Owner "yes" (recommended) |
| 2026-12-14 | S4: supplier payout account details seen by admins only (Dokan → Vendors) | Owner "yes" (recommended) |
| 2026-12-14 | 4a: a fully cancelled supplier part is held ("do not send", no new parcels) until the refund, then becomes Refunded, instead of being set to Cancelled at approval | Default: one money path (WooCommerce Refund), avoids Dokan copying statuses; owner can change |
| 2026-12-14 | 4a: WooCommerce's customer refund emails are off for supplier parts | The customer gets one refund email from their own order, never a sub-order number |
| 2026-12-14 | R1 no change-of-mind returns at launch (damaged, defective, wrong, not as described, missing only; lawyer to confirm RA 7394) | Owner "yes" to recommended |
| 2026-12-14 | R2 store pays return shipping for valid returns; admin arranges pickup/drop-off | Owner "yes" to recommended |
| 2026-12-14 | R3 returns refunded after the item is received back | Owner "yes" to recommended |
| 2026-12-14 | R4 goodwill and delivery-fee refunds absorbed by the platform; supplier earnings unchanged | Owner "yes" to recommended |
| 2026-12-14 | R5 COD refunds paid by the owner outside the site (GCash/Maya/bank), reference recorded; customer account details not stored | Owner "yes" to recommended |
| 2026-12-12 | Late thresholds on Fulfilment: 2 days after payment to send, 7 days after sending to deliver (defaults, change on request) | Claude default (operational, not money); typical PH courier times; owner can change |
| 2026-12-12 | No "partly shipped" order status; customer order stays Processing until every part is sent | Fewer statuses for WooCommerce/Dokan/reports to handle; the customer's Delivery section already says "Partly shipped" |
| 2026-12-12 | D4: weekly settlements for items delivered and past the return window | Owner "go" on the recommended answers |
| 2026-12-12 | Return window 7 days after delivery (lawyer to confirm under RA 7394) | Owner "go" on the recommended answer |
| 2026-12-12 | Supplier marks "Delivered"; admin can correct | Owner "go" on the recommended answer |
| 2026-12-12 | Couriers listed: J&T Express, LBC, Ninja Van, Flash Express, Other (no API) | Owner "go" on the recommended answer |
| 2026-12-12 | Phase 7 plan approved | Owner "yes"; the four Phase 7 decisions not yet answered |
| 2026-12-12 | Phase 6 approved as complete | Owner "yes" after review summary; steps 0–7 live |
| 2026-12-11 | D2: supplier pay = cost price × quantity (not Dokan's retail − commission) | Owner choice (recommended): suppliers never see retail prices; margin protected |
| 2026-12-11 | D6: supplier cost changes need admin approval; old cost applies until approved | Owner choice (recommended): no surprise margin changes; every change logged |
| 2026-12-11 | Suppliers may propose new products; they stay "waiting for review" until the admin sets the retail price and publishes | Owner choice (recommended) |
| 2026-12-11 | D3: **one delivery fee per order** by region; Supermall absorbs extra supplier parcels. **Free shipping over ₱1,500.** COD allowed up to **₱5,000** | Owner answers (chat). Region amounts not chosen yet (question skipped) |
| 2026-12-09 | Stack WordPress + WooCommerce + Dokan on WordPress.com | Owner's choice; verified compatible (PHP 8.4, plugins in catalogue) |
| 2026-12-09 | Platform collects payments; scheduled supplier settlements | No PH split payments; central control |
| 2026-12-09 | Dokan Lite to start | No cost until a need is proven |
| 2026-12-09 | Atomic transfer approved; Business upgrade deferred | Owner decision. No staging until upgrade; no live payments/launch before it |
| 2026-12-09 | Settings applied as versioned code migrations (supermall-core) | No SSH/WP-CLI from Claude's workspace; gives audit trail and repeatability |
| 2026-12-09 | Reviews only from verified buyers | Trust; prevents fake reviews (owner can change) |
| 2026-12-09 | Store is **general merchandise**; launch with a full category tree | Owner: "just put all kinds of categories ready". 17 departments / 109 subcategories via migration 0003 (additive only) |
| 2026-12-09 | Brand = **infinitemalls** (site title) until a name/logo exist | Owner decision; text wordmark, no logo |
| 2026-12-09 | No real products yet | Owner has none; local demo data only, catalogue import path stays in Phase 4 |
| 2026-12-09 | Visual direction: colourful, warm (raspberry → flame → amber), own layout | Owner: "more colorful, like Shopee, red orangey but different shade and layout". Replaces the violet theme 0.2/0.3 |
| 2026-12-09 | Owner will sell poultry supplies (first samples: B-MEG Integra gamefowl feeds); short descriptions focused on bird age/stage | Owner instruction. Integra age ranges not confirmed (official site unreachable, resellers disagree): owner to confirm from bag labels |
| 2026-12-09 | Integra details left blank where online sources disagree; 5 products created on live (IDs 29–33), published at owner request without prices | Owner: "leave it blank for now". Official B-MEG site unreachable from Claude's environment; resellers conflict on 2500/3000/4000 and on ages. Before publishing: prices, bag sizes (variations), stage, feed form, photos (owner) |
| 2026-12-09 | Product images on hold | Owner: "leave the images for now". Copying other sellers' photos is not allowed (copyright); official B-MEG site unreachable. A uniform illustrated set was drafted (not uploaded; Claude's scratchpad only). Real photos from owner/supplier preferred |
| 2026-12-09 | Owner confirms they hold a licence to sell feeds (Bureau of Animal Industry) | Owner statement; licence details to be kept on file for compliance |
| 2026-12-09 | Category menus only list categories that have products | Avoids shoppers landing on empty pages; departments appear as products are added |
| 2026-12-09 | Phase-1 brief adds central pricing, supplier costs, packing slips, SEO/analytics scope | New requirements → plugin list updated (PDF Invoices & Packing Slips, Yoast SEO, Google for WooCommerce, Meta for WooCommerce, Nextend Social Login); Jetpack SEO to be turned off. Pending approval |

---

## Session log
- **2026-12-15:** Owner asked to optimise for AEO and GEO too: read-only checks done, step 1b plan proposed (G1–G3).
- **2026-12-15:** Step 1b approved (G1 allow all, G2 llms.txt on, G3 drafts) and built locally: AI crawler group, llms.txt via migration 0018, product brand/properties, Key facts block (theme 0.9.0), text drafts. All tests green. Deployed live (owner "yes"): logs clean.
- **2026-12-15:** Owner asked for the step 2 plan ("yes"): plugin source checked (Google plugins deny consent only in Europe by default; filters exist), plan proposed with C1–C3.
- **2026-12-15:** Step 2 approved ("go"); Complianz found unusable without its wizard, owner re-decided C1 ("yes": supermall-core banner). Built and tested: consent banner, Google denied for everyone, order attribution and Jetpack Stats behind Analytics consent; all suites green. Deployed live (owner "yes"): WP Consent API, then core 0.31.0; logs clean.
- **2026-12-15:** Owner asked for the step 3 plan ("yes"): MailPoet and WooCommerce source checked; plan proposed with E1–E3.
- **2026-12-15:** Step 3 approved ("go": E1 Sending Service free, E2 confirmation email, E3 partial tracking); email texts approved ("yes"); R1 not answered, (b) built as recommended. Built and tested locally (core 0.32.0); deploy OK requested.
- **2026-12-15:** Deployed Yoast SEO 29.1 and core 0.29.0 (owner "yes", backup confirmed): PHP log 0 entries, no 404/429/5xx (15 min). Live page output not yet read (Coming Soon).
- **2026-12-15:** Phase 8 step 1 approved (owner "yes") and built locally: Seo module, Yoast in the local stack, seo e2e, import photo-name check; core 0.29.0 built, full regression green. Waiting for owner OK to install Yoast and core 0.29.0 on live.
- **2026-12-15:** Phase 8 step 0 done (read-only on live; Yoast, MailPoet, Google for WooCommerce, WP Consent API, Complianz tried on the local copy and removed). Findings above; step 1 plan proposed.
- **2026-12-15:** Phase 7 approved (owner "yes"). Phase 8 plan written and proposed (decisions M1–M6).
- **2026-12-15:** Deployed core 0.28.1 (owner "yes", live backup confirmed): PHP log 0 entries, no 404/429/5xx (15 min). Phase 7 waits for owner approval.
- **2026-12-14:** Phase 7 step 5 live (core 0.28.0). Step 6 done locally: review, ISO-4–7, journey, load and phone checks; 3 faults found and fixed in core 0.28.1 (not deployed). Full regression passes.
- **2026-12-11:** Phase 5 steps 1, 2, 3 (fees pending), 4, 4a, 5a, 6, 7 done; live: core 0.9.0 → 0.14.0, theme 0.7.0 → 0.8.0 (migrations 0008–0013). Waiting on owner for steps 3 and 5.
- **2026-12-11:** Deployed core 0.8.0 (step 6). Phase 4 closed; Phase 5 plan proposed.
- **2026-12-09:** F0 discovery; CLAUDE.md/PROGRESS.md created.
- **2026-12-09:** Architecture & plugin recommendation; owner approved, transfer approved.
- **2026-12-09:** Owner completed the Atomic transfer. Installed & activated WooCommerce,
  Dokan Lite, PayMongo Hosted Checkout, Two Factor. Activation auto-created pages: Shop, Cart,
  Checkout, My account, Refund and Returns Policy (draft), Dashboard, Store List, My Orders,
  Vendor Onboarding. "Store List" conflicts with the unified store and will be handled in
  Phase 6 (deletion needs approval). Note: the PayMongo plugin header lists author "Cynder"
  (catalogue lists PayMongo). Confirm it's PayMongo's official integration before live keys.
- **2026-12-09:** Phase 2 built, tested locally and deployed (supermall-core 0.1.0 → 0.1.1).
  Live verification via PHP log. Awaiting approval for Phase 3.
- **2026-12-09:** Phase 3 built and tested locally; deployed supermall-core 0.2.0 + theme 0.1.0, activated,
  then 0.1.1 (focus-ring contrast fix), then 0.2.0 (violet redesign from the owner's reference). Owner said
  "change it then proceed to building".
- **2026-12-09:** New full brief (10 phases). Phase 1 redone to cover it: requirements,
  architecture, workflows, data model, costs, roadmap, limitations. Awaiting approval.
