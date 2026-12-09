# CHANGELOG.md

All notable changes to the Supermall project. Format: date, phase, change.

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
