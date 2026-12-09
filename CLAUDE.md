# CLAUDE.md: Supermall permanent project instructions

These instructions apply to every session working on this project. Read this file and
`PROGRESS.md` before doing anything else. Detailed requirements are in `REQUIREMENTS.md`;
architecture and decisions are in `ARCHITECTURE.md`.

Project documents (update after every phase): CLAUDE.md, REQUIREMENTS.md, ARCHITECTURE.md,
PROGRESS.md, CHANGELOG.md, TESTING.md, DEPLOYMENT.md.

Development phases (one at a time, with owner approval between them): 1 environment &
architecture · 2 foundation · 3 design system & storefront · 4 catalogue & search ·
5 cart, checkout, payments, accounts · 6 supplier dashboards · 7 orders, fulfilment, logistics,
settlements · 8 marketing, AI support, SEO, analytics · 9 security, performance, QA ·
10 deployment & launch. Each phase **starts** with scope, dependencies, risks and acceptance
criteria, and **ends** with tests, fixes, docs, a PROGRESS update, a Git checkpoint and an
approval request.

## 1. Project summary

**Supermall** (project codename; the store currently trades as **infinitemalls**, owner decision
2026-12-09, until a name and logo are chosen) is a multi-supplier general-merchandise e-commerce platform for the
Philippines, in the style of Amazon, Shopee and Lazada.

- Launch catalogue: 500+ products from several suppliers.
- **Customers see one store.** It has one brand, one catalogue, one cart, one
  checkout and one customer account. Supplier identities are not shown by default.
- **Suppliers work privately.** Each supplier has a private dashboard where they
  manage their own products and stock, and see and fulfil only the orders
  assigned to them.
- **The platform owner (admin)** approves suppliers and products, sets
  commissions, handles customer service, refunds and disputes, and pays suppliers.
- Stack: WordPress, WooCommerce and Dokan.
- Market: the Philippines. Currency is PHP (₱), timezone Asia/Manila (UTC+8),
  language English at launch (Filipino may come later).

## 2. Working rules (non-negotiable)

1. **One phase at a time.** Only work on the phase marked `IN PROGRESS` in
   `PROGRESS.md`. Never start, scaffold or "quickly add" work from the next phase
   without the owner's explicit approval in chat.
2. **Quality before speed.** We are not rushing. Priorities in order:
   security, data integrity, maintainability, performance, scalability, then speed
   of delivery.
3. **Propose, then act.** For each feature: write a short plan (scope, approach,
   risks, acceptance criteria) → get approval → build → verify → update
   `PROGRESS.md` → report → wait for approval.
4. **No changes to the live/production site without confirmation.** Say exactly
   what will change before any write to the WordPress.com site: settings, plugins,
   themes, content, users or payments. Prefer staging.
5. **Never do these without explicit approval:** buy plans, domains or
   extensions; start the hosting (Atomic) transfer; launch the site
   (leave "Coming Soon"); change payment or payout settings; delete content or
   users; invite users.
6. **Do not build pages** until the feature that covers them is approved.
7. **Keep `PROGRESS.md` current.** Update it at the end of every working session
   and every completed step. Record decisions with their date and reason.
8. **Report honestly.** If something is untested, failed or skipped, say so.
9. **Ask when a decision belongs to the owner** (business rules, money, legal,
   branding). Otherwise use sensible defaults and record them.
10. **Don't invent APIs or plugin capabilities.** Verify hooks and endpoints against the
    installed versions. Don't assume courier or payment API access exists.
11. **No placeholders for critical business functionality** (payments, pricing, stock,
    settlements). Never claim something is complete unless it has been tested.
12. **No destructive database operations** without approval and a fresh backup. No untested
    code to production. Gateways stay in sandbox until the owner approves live mode.
13. **Native first:** WooCommerce/Dokan/WordPress.com features → free official plugin → custom.
    Paid plugins/services only with approval.

## 3. Environment facts (as inspected 2026-12-09)

### WordPress.com site
- Site: `https://infinitemalls.wordpress.com` (site ID **258637148**), title
  "infinitemalls".
- Platform: WordPress.com **Simple**. It is in "Coming Soon" mode and not launched.
- Theme: Assembler (`pub/assembler`).
- Content: one page ("About", ID 1). Front page shows latest posts.
- Settings: timezone Asia/Manila, language en_US.
- Plugins: **not available yet.** WordPress.com reports that the current plan
  already allows plugin installs, but the site must first be moved to
  WordPress.com's managed cloud hosting ("Atomic"). After that move the
  address becomes `infinitemalls.wpcomstaging.com` until a custom domain is
  attached. This is a one-way, owner-approved step.
- Access from Claude: through the WordPress.com MCP connector (site settings,
  content, media, menus, themes, global styles; plugin install/activate once
  on Atomic). WooCommerce and Dokan **settings** are not exposed as MCP tools.
  They need wp-admin, WP-CLI over SSH, or code.
- **Git remote:** `https://github.com/pamela1ne/infinitemalls` (private), branch `main`. Push after every checkpoint.

### Claude's working container
- Ephemeral cloud container. **Files here are lost when the session ends unless
  they are committed and pushed to a Git remote.** Repository: pamela1ne/infinitemalls (attached 2026-12-09).
- Available: PHP 8.3 CLI, Composer, Node 22, npm, Git, Python 3.13, Docker CLI.
- Docker daemon is not running at start but **can be started** (`dockerd`); Docker Hub
  images pull fine. MySQL/WP-CLI aren't installed locally (use containers).
- Network: GitHub (via git), Packagist, npm and Docker Hub are reachable. **Blocked:**
  WordPress.org downloads/API, `api.paymongo.com`, `api.xendit.co`.

## 4. Architecture (agreed baseline; see PROGRESS.md for open decisions)

### Hosting
- Production: WordPress.com with hosting features enabled (Atomic). **Business
  plan or higher is recommended** because it adds staging sites, real-time backups,
  SSH/WP-CLI, GitHub deployments, CDN/edge cache and priority support.
- Always have a staging site. All changes go to staging first, then production.
  **Temporary exception (owner decision 2026-12-09):** the site stays on Premium
  for now, which has no staging. Until the Business upgrade, work happens on the
  unlaunched production site. No real orders or launch until staging exists.

### Commerce model: "unified storefront, private suppliers"
- WooCommerce is the single catalogue, cart and checkout.
- **Central pricing:** only admins set retail prices; suppliers enter a cost price.
  Supplier earning = cost × qty (proposed, see PROGRESS D2).
- Dokan provides supplier (vendor) accounts, supplier dashboards, per-supplier
  product ownership, order splitting (one customer order → one sub-order per
  supplier) and commission tracking.
- Dokan is configured so that the public sees **one store**:
  - vendor store pages, store listing, "sold by" labels, vendor contact
    forms and vendor reviews are turned off or hidden;
  - suppliers cannot change prices or publish without admin review (setting to be
    confirmed);
  - the customer receives **one** order confirmation and tracking from Supermall.
- **Money flow: platform collects all payments.** Stripe Connect / PayPal
  split payments are not used. Stripe does not onboard Philippine merchants, and
  central collection matches the unified-store model. Suppliers are paid on a
  schedule (e.g. weekly or bi-weekly) less commission, through Dokan's withdraw/payout
  ledger. Payouts go out by bank transfer, GCash or Maya.

### Payments (Philippines)
- Primary candidate: **PayMongo** (cards, GCash, Maya, GrabPay, online
  banking, QR Ph). Alternatives: Xendit, Dragonpay. Cash on Delivery should be
  available but can be restricted (order value cap, verified customers).
- Card data is never stored on our servers. Only hosted or tokenised gateways are used.

### Shipping
- Ships from several supplier origins, so shipping is calculated per supplier
  sub-order (Dokan vendor shipping) or as a flat/zone rate absorbed by the platform.
  This business decision is still open.
- Candidate couriers: J&T Express, LBC, Ninja Van, Flash Express, or an
  aggregator. Zones are NCR, Luzon, Visayas and Mindanao.

### Code organisation
- **No edits to WooCommerce, Dokan or theme core files. Ever.**
- All custom PHP lives in a site-specific plugin: `supermall-core` (namespaced
  `Supermall\`, PSR-4, Composer autoload, PHP ≥ 8.1).
- Design: custom lightweight block theme `supermall` (no parent, no page builder),
  versioned in Git. Repo layout is in ARCHITECTURE.md §6.
- Configuration that can be code (constants, filters, settings exports) is
  code. Settings changed by hand in wp-admin are recorded in
  `docs/settings-log.md`.
- Version control: one Git repository holding `supermall-core`, the child theme,
  docs and this file. Deploy to WordPress.com via GitHub Deployments.

### Local development
- Target: Docker Compose stack (WordPress + MariaDB + WooCommerce + Dokan Lite)
  for development and automated tests. It needs the Docker daemon and access to
  WordPress.org (see blockers in PROGRESS.md).

## 5. Coding standards

- PHP: WordPress Coding Standards (PHPCS `WordPress` ruleset) + PHPStan
  (level 6+, with WordPress and WooCommerce stubs).
- JS/CSS: `@wordpress/scripts` (ESLint, Stylelint, Prettier).
- Security, every time:
  - sanitise input (`sanitize_*`), escape output (`esc_*`), validate types;
  - nonces + capability checks (`current_user_can`) on every action, AJAX and
    REST route (with a real `permission_callback`);
  - `$wpdb->prepare()` for every query that uses variable data;
  - a supplier must never be able to read or change another supplier's products,
    orders, customers or payouts. Test this explicitly for every supplier-facing feature;
  - never log or expose secrets, API keys or customer personal data.
- Performance:
  - WooCommerce **HPOS** (High-Performance Order Storage) on from day one;
  - no unbounded queries (`posts_per_page => -1`) on the front end; paginate;
  - cache expensive results (object cache / transients) and invalidate
    them deliberately;
  - do background work (emails, syncs, imports) through Action Scheduler,
    not during page loads;
  - images are WebP/AVIF, lazy-loaded, sized correctly; budget per page set in
    the performance feature.
- Each feature ships with test notes; automated tests are added for business logic
  (PHPUnit), and supplier-isolation checks are written for anything supplier-facing.
- Commits: small and descriptive, one feature per branch.

## 6. Compliance (Philippines): to be confirmed with a lawyer/accountant

- **Data Privacy Act of 2012 (RA 10173)** and NPC rules: privacy notice,
  consent, data minimisation, breach procedure, supplier data-sharing
  agreements (suppliers receive customer shipping details).
- **Internet Transactions Act of 2023 (RA 11967)**: e-marketplace duties
  (merchant verification, disclosures, complaint handling).
- **Consumer Act (RA 7394)**: price display, returns, warranties.
- **BIR**: official receipts/invoicing, VAT; the e-marketplace withholding
  rules (RR 16-2023) may apply to payouts to suppliers.
- **Animal feeds / veterinary products (BAI, RA 1556):** owner confirms a feed licence is held (2026-12-09);
  keep its details on file. Vitamins/medicines for animals may need separate registration. Confirm before listing.
- Brand/name: check the "Supermall" name with IPOPHL before investing in
  branding, because it is close to existing mall brands.

## 7. Key references
- WooCommerce developer docs: https://developer.woocommerce.com/
- Dokan developer docs: https://dokan.co/docs/
- WordPress.com developer docs: https://developer.wordpress.com/docs/
