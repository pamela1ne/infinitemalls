# PROGRESS.md: Supermall development tracker

Status legend: `NOT STARTED` · `PROPOSED` · `APPROVED` · `IN PROGRESS` · `BLOCKED` · `DONE`
Rule: one phase at a time, and the next starts only after the owner approves it in chat.

---

## Current status (2026-12-09)
- **Phase 1** Environment, requirements, architecture: `DONE`, **awaiting owner approval**
- **Phase 2** Foundation: `PROPOSED`, blocked on the items below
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
| BL3 | Local dev stack can't download plugins from WordPress.org | Approve adding `downloads.wordpress.org` + `api.wordpress.org` to this environment's network allowlist (I'll request it in Phase 2) |
| BL4 | Business decisions D1–D6 (ARCHITECTURE/PROGRESS) | Answer in chat |

---

## Phases
| Phase | Scope | Status |
|---|---|---|
| 1 | Environment assessment, requirements, architecture, dependencies | DONE (awaiting approval) |
| 2 | Foundation: Atomic, Git repo, local Docker stack, WooCommerce + HPOS, Dokan Lite, base config, `supermall-core` skeleton + CI, theme skeleton | PROPOSED |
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
- **2026-12-09:** New full brief (10 phases). Phase 1 redone to cover it: requirements,
  architecture, workflows, data model, costs, roadmap, limitations. Awaiting approval.
