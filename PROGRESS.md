# PROGRESS.md: Supermall development tracker

Status legend: `NOT STARTED` · `PROPOSED` · `APPROVED` · `IN PROGRESS` · `BLOCKED` · `DONE`
Rule: one phase at a time, and the next starts only after the owner approves it in chat.

---

## Current status (2026-12-09)
- **Phase 1** Environment, requirements, architecture: `DONE`, approved by owner 2026-12-09
- **Phase 2** Foundation: `DONE` 2026-12-09, **awaiting owner approval** (exceptions listed below)
- **Phase 3** Design system & storefront: `PROPOSED`
- **Pages built:** none
- **Site:** `infinitemalls.wpcomstaging.com` (ID 258637148), WordPress.com **Premium (monthly)**,
  **Atomic (managed hosting) since 2026-12-09**, Coming Soon, WP 7.2, PHP 8.4.28
- **Plugins active:** WooCommerce 11.3.1 · Dokan Lite 5.3.8 · PayMongo Hosted Checkout 1.3.2
  (not configured, no keys) · Two Factor 0.17.0 (not enforced yet). Installed per the earlier
  owner approval ("install the 4 plugins once the transfer finishes"). **Nothing configured.**

### Blockers for Phase 2
| # | Blocker | Owner action |
|---|---|---|
| ~~BL1~~ | ~~Atomic transfer~~ | **Done 2026-12-09** |
| BL2 | No Git remote, so all project files are lost when this session ends | Create a GitHub repo and attach it to the session |
| ~~BL3~~ | ~~WordPress.org downloads~~ | **Done:** allowlisted downloads.wordpress.org, api.wordpress.org, public-api.wordpress.com (2026-12-09) |
| BL4 | Business decisions D1–D6 (ARCHITECTURE/PROGRESS) | Answer in chat |

---

## Phases
| Phase | Scope | Status |
|---|---|---|
| 1 | Environment assessment, requirements, architecture, dependencies | DONE (approved) |
| 2 | Foundation: Atomic, Git repo, local Docker stack, WooCommerce + HPOS, Dokan Lite, base config, `supermall-core` skeleton + CI | DONE (awaiting approval) |
| 3 | Design system, homepage, navigation, responsive storefront | NOT STARTED |
| 4 | Catalogue, search, filtering, product pages, import of 500+ products | NOT STARTED |
| 5 | Cart, checkout, payments (PayMongo sandbox), customer accounts, social login | NOT STARTED |
| 6 | Supplier dashboards, permissions, isolation, product management, central pricing | NOT STARTED |
| 7 | Order routing, fulfilment, shipping & logistics, returns, settlements | NOT STARTED |
| 8 | Marketing automation, AI support, SEO, analytics | NOT STARTED |
| 9 | Security testing, performance testing, QA | NOT STARTED |
| 10 | Deployment, documentation, launch preparation | NOT STARTED |

Prerequisites by phase: Business plan (staging, real-time backups) **before Phase 5 goes
past sandbox** · PayMongo merchant account before Phase 5 live testing · courier accounts before
Phase 7 API work · lawyer/accountant review before Phase 10.

---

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
| D2 | Supplier pay model | Supplier earns **cost price × qty**; Supermall keeps retail − cost |
| D3 | Customer shipping fee | One fee per order from a central zone × weight table; Supermall absorbs extra parcels (unified-store feel). Alternative: fee per supplier parcel (like Shopee) |
| D4 | Settlement timing | Weekly, for items delivered and past a 7-day return window |
| D5 | Business registration status (DTI/SEC, BIR) | Required for PayMongo, couriers, invoicing; tell me what exists |
| D6 | Can suppliers edit their cost price freely? | Changes go to admin approval |
Defaults I'll use unless told otherwise: one supplier per product; COD on with ₱5,000 cap;
7-day returns; English only; Dokan Lite (Pro reconsidered in Phase 6).

---

## Decision log
| Date | Decision | Reason |
|---|---|---|
| 2026-12-09 | Stack WordPress + WooCommerce + Dokan on WordPress.com | Owner's choice; verified compatible (PHP 8.4, plugins in catalogue) |
| 2026-12-09 | Platform collects payments; scheduled supplier settlements | No PH split payments; central control |
| 2026-12-09 | Dokan Lite to start | No cost until a need is proven |
| 2026-12-09 | Atomic transfer approved; Business upgrade deferred | Owner decision. No staging until upgrade; no live payments/launch before it |
| 2026-12-09 | Settings applied as versioned code migrations (supermall-core) | No SSH/WP-CLI from Claude's workspace; gives audit trail and repeatability |
| 2026-12-09 | Reviews only from verified buyers | Trust; prevents fake reviews (owner can change) |
| 2026-12-09 | Phase-1 brief adds central pricing, supplier costs, packing slips, SEO/analytics scope | New requirements → plugin list updated (PDF Invoices & Packing Slips, Yoast SEO, Google for WooCommerce, Meta for WooCommerce, Nextend Social Login); Jetpack SEO to be turned off. Pending approval |

---

## Session log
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
- **2026-12-09:** New full brief (10 phases). Phase 1 redone to cover it: requirements,
  architecture, workflows, data model, costs, roadmap, limitations. Awaiting approval.
