# DEPLOYMENT.md: environments, deployment & configuration

Status: plan (Phase 1). Steps are filled in and verified during Phase 2 and Phase 10.

## Environments
| Env | Where | Purpose | Data |
|---|---|---|---|
| Local | Docker Compose (WordPress, MariaDB, WP-CLI) in the dev container | Development, automated tests | Seeded fake data only |
| Staging | WordPress.com staging site (**Business plan required**) | Integration, payment sandbox, UAT | Copy of production settings, test orders |
| Production | `infinitemalls.wpcomstaging.com` → custom domain later | Live store | Real data |

Until Business is purchased there is **no staging**. Work happens on the unlaunched
production site, payments stay in sandbox, and there's no launch (owner decision 2026-12-09).

## Deployment flow
1. Feature branch → PR → CI (lint, PHPStan, PHPUnit, isolation suite, e2e) must pass.
2. Merge to `main` → WordPress.com GitHub Deployment to **staging**.
3. UAT on staging → owner approval → deploy to production (manual trigger).
4. Post-deploy smoke test (home, product, cart, checkout sandbox, supplier dashboard).
5. Rollback: redeploy previous commit; database changes are forward-only migrations with
   tested down-steps, and a backup is taken before any migration.

**Never sync a staging database to production after launch** (it would overwrite orders).

## Configuration & secrets
- Secrets (PayMongo keys, webhook secrets, courier/API keys) live in WordPress.com-managed
  configuration or wp-config constants, **never in Git** or exported settings.
- Manual wp-admin setting changes are recorded in `docs/settings-log.md`.
- Gateway in sandbox mode until the owner approves live mode.

## Current deploy procedure (until GitHub Deployments is set up)
1. `cd plugins/supermall-core && vendor/bin/phpunit && vendor/bin/phpcs`
2. Local: `docker/fetch-plugins.sh`, `docker compose up -d`, activate, `docker/smoke.sh` must PASS.
3. Bump version in `supermall-core.php` (header + constant) and `readme.txt`.
4. Build ZIP: `scripts/build-plugin.sh OUTDIR` (only `supermall-core.php`, `src/`, `assets/`, `readme.txt`).
5. Connector: `wpcom-plugin-upload-request` → upload ZIP → `wpcom-plugin-upload` (sha256, overwrite) → activate if new.
6. Verify: `wpcom-site-logs-list` (php) shows no errors (web: no 5xx); confirm the version on the Status page.
   The log viewer can lag a few seconds, so re-check before concluding a line is missing.
7. Record in CHANGELOG.md and docs/settings-log.md.

**Theme (`themes/supermall`):** bump `Version` in style.css (it versions the CSS URL, busting caches) →
`scripts/build-theme.sh OUTDIR` (regenerates `theme.min.css` and `product.min.css`, which the theme loads, then zips) → re-test locally
with the minified CSS →
`wpcom-theme-upload-request` → upload → `wpcom-theme-upload` (sha256, `overwrite: true`; an active theme
goes live immediately) → check php + web logs. Rollback: re-upload the previous ZIP, or `wpcom-switch-theme`
to `assembler`.
Note: the `[supermall-core]` status line has only been logged during activation requests; use
WooCommerce → Supermall Status to confirm a version.
Network hosts this needs (allowlisted 2026-12-09): public-api.wordpress.com, downloads.wordpress.org, api.wordpress.org.

**Database tables:** migration 0015 (core 0.18.0) adds `{prefix}supermall_audit`. Re-installing an older ZIP
leaves the table in place (harmless; nothing reads it). The table is never dropped by the plugin.

**Since core 0.19.0** the ZIP must contain `templates/` (supplier email templates); `scripts/build-plugin.sh`
includes it. 0.19.0 adds no tables; it stores order-line meta `_supermall_unit_cost` and order meta
`_supermall_released_at` from the first order after install (older orders show "Not recorded" to suppliers).

**Since core 0.20.0** migration 0016 sets Dokan's `dokan_rewrite_rules_needs_flashing` to "yes"; Dokan rebuilds its
dashboard addresses on the next page view and sets it back to "no". If `/dashboard/earnings/` shows "page not found"
after an install, visiting Settings → Permalinks and saving (no change) rebuilds them too.

**Since core 0.21.0** no new tables or migrations. New admin page WooCommerce → Supplier review; product imports
accept the "Supplier" and "Supplier cost" columns (see `docs/import/README.md`).

**Since core 0.22.0** no new tables or migrations. Dokan's product search on the supplier product form lists only that
supplier's own products, and suppliers get 403 for WooCommerce's size requests (they set size costs on the
product form only). Before each supplier-facing deploy run `bash tests/e2e/run.sh` locally; it includes the
isolation suite (`tests/e2e/isolation.js`).

**Since core 0.23.0** no new tables or migrations. New order status "Shipped" (`wc-shipped`); parcels are stored as
order meta `_supermall_parcels` on supplier sub-orders. If the plugin is ever deactivated, orders in "Shipped" keep
that status but WooCommerce no longer lists it: move them to Processing or Completed first.

**Since core 0.24.0** no new tables or migrations. New customer email "Parcel on its way" (WooCommerce → Settings →
Emails, on by default). The completed email's default subject and heading now say "delivered"; text the owner saves
there is kept. After deploy, check WooCommerce → Settings → Emails lists "Parcel on its way".

**Since core 0.25.0** no new tables or migrations. New admin page WooCommerce → Fulfilment; new customer email
"Delivery problem" (on by default). Customer orders now move to "Shipped"/"Completed" by themselves as supplier parts
are sent/delivered (only orders in Processing or Shipped). After deploy: open WooCommerce → Fulfilment (should say
"Nothing here." while there are no orders) and check the email is listed.

**Since core 0.26.0** no new tables or migrations (request data is order meta). New: refunds of items on a customer
order are copied to the supplier part; customer "Cancel items" on My Account → order (signed-in customers); tab
WooCommerce → Fulfilment → Cancellation requests; three emails ("Cancellation request updates", "New cancellation
request" to the admin email, "Items cancelled (supplier)"), on by default. After deploy: open Fulfilment →
Cancellation requests (should say "Nothing here.") and check the three emails are listed in WooCommerce → Settings →
Emails. Refunds made before 0.26.0 are not copied (there are no live orders).

**Since core 0.27.0** no new tables or migrations. New: customer returns with photos. Photos are stored in
`wp-content/uploads/supermall-returns-<random>/` (created on the first photo; option `supermall_return_photos_dir`),
not in the media library; keep that folder in backups and never share its address. The Fulfilment tab is now
"Customer requests". After deploy: open Fulfilment → Customer requests ("Nothing here."), check the three request
emails in WooCommerce → Settings → Emails (titles changed), and confirm on WooCommerce → Status → System status that
the server's "Max upload size" is at least 5 MB (if lower, larger photos are refused with a clear message).

**Since core 0.32.0** (Phase 8 step 3: marketing emails) no migration, no options written by the plugin. Adds
`Marketing\MailPoetRules` (does nothing until MailPoet is active) and a daily Action Scheduler job
`supermall_mailpoet_staff_check` (scheduled on the first admin page view). Needs **MailPoet free 5.48.0** (WordPress.org
`mailpoet`, owner OK). Order (core **before** MailPoet, so MailPoet's first copy of existing accounts is covered):
1. confirm a recent Jetpack backup of the live site; install core 0.32.0; check PHP log and web 404/429/5xx (15 min);
2. install and activate MailPoet from the catalogue; **skip its welcome wizard's "import / subscribe everyone"
   choices**; check the logs again;
3. MailPoet → Settings (the dashboard warning lists anything still different):
   - Basics: "Subscribe in registration form" **on**, list = the newsletter list (not "WordPress Users");
     "Sign-up confirmation" **on**; sender name "infinitemalls" (address: Phase 10 own-domain email);
   - WooCommerce: "Opt-in on checkout" **on**, list = the newsletter list, label "Email me offers and tips from
     infinitemalls (you can unsubscribe at any time)"; "Subscribe old WooCommerce customers" **off**; "Use MailPoet
     to customise WooCommerce emails" **off**;
   - Advanced: Tracking **Partial**;
   - Send with: the site's own email until the owner has a MailPoet Sending Service key (free plan; key pasted by the
     owner; own-domain sender and SPF/DKIM in Phase 10);
4. WooCommerce → Settings → Products → Inventory: "Allow customers to sign up for back-in-stock emails" on (the
   confirmation click is forced by supermall-core);
5. owner builds the three automations in MailPoet → Automations with the approved texts
   (`docs/content/marketing-email-drafts.md`), each with its **Delay** step (supermall-core refuses to activate an
   order/cart automation without one): Welcome (someone subscribes → wait 10 min → email, once per subscriber);
   Abandoned cart (cart abandoned 30 min → wait 30 min → email with the cart block); Review request (order status
   changed to Completed → wait 8 days → email with the order's products, "Write a review"). supermall-core stops the
   review email for supplier sub-orders and for orders that are refunded, cancelled or have a return/cancel request;
6. **do not** turn on WooCommerce's beta "Customer review request" feature (it emails every buyer itself);
7. record every setting in `docs/settings-log.md`.
Rollback: deactivate MailPoet (subscribers and confirmations stay in its tables); re-upload core 0.31.0 only with
MailPoet deactivated (without 0.32.0, MailPoet's own defaults apply: full tracking, order emails without a delay,
supplier access to MailPoet screens).

**Since core 0.31.0** (Phase 8 step 2: cookie consent) no migration. Needs **WP Consent API 2.1.0** (free, WordPress.org
`wp-consent-api`); Google Analytics for WooCommerce 2.5.1 (`woocommerce-google-analytics-integration`) is optional until
you have a GA4 property. Each plugin install needs the owner's OK. Order:
1. install and activate WP Consent API (nothing visible changes yet);
2. install core 0.31.0. The banner appears at once because WooCommerce order attribution is on (it now waits for
   "Analytics" consent; before, it ran for everyone). Jetpack Stats also waits for "Analytics" (Jetpack 16.5 reads
   WP Consent API; its script from stats.wp.com is held back by supermall-core);
3. check: PHP log and web 404/429/5xx (15 min); owner, signed in or in a private window: banner shown, "Reject"
   closes it, "Cookie settings" at the bottom reopens it;
4. GA4 (when the owner has a property): install Google Analytics for WooCommerce, then WooCommerce → Settings →
   Integration → Google Analytics: paste the Measurement ID (`G-…`); leave the other boxes as they are
   (supermall-core switches off "advertising features" whatever the box says). Record in `docs/settings-log.md`.
Rollback: re-upload core 0.30.0. Without supermall-core's "opt-in" setting WP Consent API reports no consent manager,
so order attribution, Jetpack Stats and (if installed) Google Analytics track **every visitor without asking**, as
before 0.31.0. If you roll back, deactivate Google Analytics for WooCommerce until the banner is back.

**GA4 property settings (owner, in Google Analytics → Admin, once):**
- Data collection and modification → Data retention → **14 months**; Google signals → **off**.
- **AI assistants channel:** Data display → Channel groups → Create new channel group (copy of the default) → Add new
  channel "AI assistants", condition *Source* matches regex
  `chatgpt\.com|chat\.openai\.com|perplexity\.ai|gemini\.google\.com|copilot\.microsoft\.com|claude\.ai|meta\.ai|you\.com`
  → move it **above "Referral"** → Save. Reports → Acquisition → Traffic acquisition → choose the new channel group.
- WooCommerce also shows each order's source in Orders (Origin column) for visitors who accepted Analytics, so AI
  referrals are visible there without GA4.

**Search Console and Bing Webmaster Tools (owner; probably only after launch, Coming Soon blocks verification):**
Search Console → add property (URL prefix) → "HTML tag" → copy the code into Yoast → Settings → Site connections →
Google; submit `sitemap_index.xml`. Bing Webmaster Tools → "Import from Google Search Console" (or the same Yoast
field for Bing). Record in `docs/settings-log.md`.

**Since core 0.30.0** migration **0018** sets Yoast's `enable_llms_txt` to on (old value recorded; skipped, not
failed, if Yoast's options are missing). Yoast then writes `/llms.txt` as a file. Order:
1. install core 0.30.0 first, then theme 0.9.0 (the theme's single-product template uses the core `supermall/key-facts`
   block; with the old core the block is simply empty);
2. check: PHP log and web 404/429/5xx (15 min); a product page shows "Key facts"; the owner (signed in) checks
   `/robots.txt` (AI crawler group, only when the site is public) and `/llms.txt` (Shop listed, no cart/checkout/
   account/dashboard);
3. owner checks WordPress.com's "prevent third-party data sharing" setting is **off** (decision G1), otherwise it tells
   AI crawlers to stay away.
Rollback: re-upload core 0.29.0 and theme 0.8.0; to switch llms.txt off, Yoast → Settings → Site features → llms.txt.

**Since core 0.29.0** no migration. Needs **Yoast SEO free 29.1** installed and active first (owner OK). Order:
1. install and activate Yoast SEO from the WordPress.com plugin catalogue (slug `wordpress-seo`); skip Yoast's setup
   wizard (the settings that matter are enforced by supermall-core);
2. install core 0.29.0;
3. check: PHP log and web 404/429/5xx (15 min); Yoast → Settings shows author archives, date archives and media
   pages off; Jetpack SEO: if a page source shows two `<title>` or two descriptions, turn off Jetpack's SEO tools
   (Jetpack → Settings → Traffic) and record it in `docs/settings-log.md`;
4. while "Coming Soon", read `/sitemap_index.xml` through a WordPress.com preview link (ask the owner before creating
   one) or the owner checks it in a signed-in browser: no author sitemap, no cart/checkout/account/dashboard pages.
Rollback: deactivate Yoast (WordPress titles and sitemaps return; supermall-core keeps the private pages out of them)
and/or re-upload core 0.28.1.

**Since core 0.28.1** no migration. After deploy: WooCommerce → Settlements still opens; after the next build, orders
of the store's own products are counted under "left out: nothing to pay" instead of "No cost recorded at checkout".
A build that reaches its 20-second limit says "built in part"; press Build now again.

**Since core 0.28.0** migration **0017** adds two tables (`supermall_statements`, `supermall_statement_lines`); it
changes no existing data. **Before installing:** confirm a recent Jetpack backup of the live site exists. It runs on
the first site request after the update. After deploy: open WooCommerce → Settlements (should say "No statements yet."
and show the Build now button), check the two new emails ("Supplier statement paid", "Supplier statements ready") in
WooCommerce → Settings → Emails, and check WooCommerce → Status → Scheduled Actions for
`supermall_settlements_build` (pending, next Monday 01:00) after opening any admin page. Withholding stays 0% until
the accountant confirms. Payouts are recorded only; the site never sends money.

## Product imports on live (from Phase 4 step 6)
Follow `docs/import/README.md`. Rules: every file passes `scripts/check-import.php` first; new products
arrive as drafts with one batch tag per file; before the first large import, confirm a recent site backup
exists (Jetpack backup status); import in files of at most 2,000 rows; undo = Products → batch filter →
Move to Trash. The 5 Integra products (IDs 29–33) are converted with an ID-based update file, not re-imported.

## Checklist: Phase 2 setup
- [x] Owner starts Atomic transfer; confirm plugins become manageable
- [x] GitHub repository created & attached; pushed (`pamela1ne/infinitemalls`, private, 2026-12-09)
- [x] Network allowlist for WordPress.org downloads (local stack)
- [x] Install & activate: WooCommerce, Dokan Lite, Two Factor, PayMongo (others in their phases)
- [x] WooCommerce: HPOS on, PHP currency, units (kg/cm), taxes off pending accountant. **Store address pending owner**
- [x] Check WordPress.com limits: memory 512M, exec 850 s, object cache on, WP-Cron on
- [ ] Connect GitHub Deployments for `supermall-core` and theme
