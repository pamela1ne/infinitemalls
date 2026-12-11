# Settings log: manual / non-code changes to the WordPress.com site

| Date | Change | By | Reversible? |
|---|---|---|---|
| 2026-12-09 | Site moved to WordPress.com managed hosting (Atomic); address → infinitemalls.wpcomstaging.com | Owner | No (one-way) |
| 2026-12-09 | Installed + activated WooCommerce 11.3.1 | Claude (MCP) | Yes |
| 2026-12-09 | Installed + activated Dokan Lite 5.3.8 | Claude (MCP) | Yes |
| 2026-12-09 | Installed + activated Two Factor 0.17.0 | Claude (MCP) | Yes |
| 2026-12-09 | Installed + activated PayMongo Hosted Checkout 1.3.2 (no API keys, not enabled at checkout) | Claude (MCP) | Yes |
| 2026-12-09 | Auto-created by plugins: pages Shop(7), Cart(8), Checkout(9), My account(10), Refund and Returns Policy(11, draft), Dashboard(12), Store List(13), My Orders(14), Vendor Onboarding(15) | WooCommerce/Dokan | Yes |
| 2026-12-09 | Uploaded + activated Supermall Core 0.1.0, updated to 0.1.1 | Claude (MCP) | Yes |
| 2026-12-09 | Migration 0001: currency PHP (₱ left, `,` `.`, 2 dp), country PH, sell to PH only, ship to sell countries, taxes off, kg/cm, manage stock, hold stock 60 min, low stock 5, guest checkout, signup at checkout & my-account, login reminder, reviews on, verified-buyer label + required. Old values stored in option `supermall_migrations` | supermall-core | Yes (old values recorded) |
| 2026-12-09 | Migration 0002: `dokan_selling.new_seller_enable_selling` = manually; `dokan_appearance.hide_vendor_info` = email, phone, address | supermall-core | Yes |
| 2026-12-09 | Updated Supermall Core 0.1.1 → 0.2.0 (adds storefront blocks; no settings changed) | Claude (MCP) | Yes |
| 2026-12-09 | Installed theme Supermall 0.1.0, **activated** (was Assembler), updated to 0.1.1 | Claude (MCP) | Yes (reactivate Assembler) |
| 2026-12-09 | Updated theme Supermall 0.1.1 → 0.2.0 (redesign; no settings changed) | Claude (MCP) | Yes (re-upload 0.1.1) |
| 2026-12-09 | Updated theme Supermall 0.2.0 → 0.3.0 (listing pages; no settings changed) | Claude (MCP) | Yes (re-upload 0.2.0) |
| 2026-12-09 | Updated Supermall Core 0.2.0 → 0.3.0; migration 0003 created 126 product categories (17 departments + subcategories) | Claude (MCP), owner request | Yes (delete categories; none have products) |
| 2026-12-09 | Updated theme Supermall 0.3.0 → 0.4.0 (colourful redesign; no settings changed) | Claude (MCP), owner request | Yes (re-upload 0.3.0) |
| 2026-12-09 | Updated Supermall Core 0.3.0 → 0.4.0; migration 0004: `dokan_general.enabled_more_products_tab` = off, `dokan_general.show_vendor_info` = off (old values recorded); code guard hides supplier tabs, cart "Vendor" line, order-item vendor link | Claude (MCP), owner "go on" | Yes (old values in `supermall_migrations`) |
| 2026-12-09 | Updated theme Supermall 0.4.0 → 0.5.0 (product page; no settings changed) | Claude (MCP) | Yes (re-upload 0.4.0) |
| 2026-12-09 | Updated Supermall Core 0.4.0 → 0.5.0; migration 0005 created category Poultry & Farm Supplies + 5 subcategories; migration 0006 created attributes Bird Stage, Feed Form, Bag Size (8 terms) and brand B-MEG | Claude (MCP), owner "okay" | Yes (delete; nothing uses them yet) |
| 2026-12-09 | Updated theme Supermall 0.5.0 → 0.6.0 (brand/bird stage/feed form filters, bag-size pills; no settings changed) | Claude (MCP) | Yes (re-upload 0.5.0) |
| 2026-12-09 | Created 5 **draft** products (IDs 29–33): B-MEG Integra 1000, 2000, 2500, 3000, 4000; category Poultry & Farm Supplies › Gamefowl Feeds, brand B-MEG; short description only where sources agree (1000 "Chick booster. Crumble.", 2000 "Grower feed."); no price, sizes, stage or form | Claude (MCP), owner: "leave it blank for now" | Yes (delete drafts) |
| 2026-12-09 | **Published** the 5 Integra products (IDs 29–33), no prices yet (not purchasable; "Read more" on cards). Site still Coming Soon | Claude (MCP), owner: "show it on live" | Yes (set back to draft) |
| 2026-12-09 | Updated theme Supermall 0.6.0 → 0.6.1 ("Price coming soon" instead of an empty price panel) | Claude (MCP) | Yes (re-upload 0.6.0) |
| 2026-12-09 | Updated Supermall Core 0.5.0 → 0.6.0 (search suggestions endpoint + script; adds option `supermall_suggest_version` and short-lived transients) and theme 0.6.1 → 0.6.2 (dropdown styles) | Claude (MCP), owner "go" | Yes (re-upload previous versions) |
| 2026-12-09 | Updated Supermall Core 0.6.0 → 0.7.0 (recently-viewed block; no settings or options added, history kept only in the visitor's browser) and theme 0.6.2 → 0.6.3 (block on home and product pages) | Claude (MCP), owner "yeah ok" | Yes (re-upload previous versions) |
| 2026-12-11 | Updated Supermall Core 0.7.0 → 0.8.0: migration 0007 sets attribute Bag Size sort order `menu_order` → `name_num` (old value recorded in `supermall_migrations`); adds "Import batch" filter on wp-admin Products; import checker code (not run on the site) | Claude (MCP), owner "deploy" | Yes (set Bag Size sort back to "Custom ordering" in Products → Attributes; re-upload 0.7.0) |
| 2026-12-09 | Network allowlist (Claude's environment, not the site): downloads.wordpress.org, api.wordpress.org, public-api.wordpress.com | Owner approved | Yes |
| 2026-12-11 | Updated Supermall Core 0.8.0 → 0.9.0 (hides supplier details in orders, shipping and emails; migration 0008 sets Dokan `show_register_as_vendor` → off, old value recorded in `supermall_migrations`) and theme 0.6.3 → 0.7.0 (cart and checkout styles) | Claude (MCP), owner "yes" | Yes (Dokan → Appearance: turn "show register as vendor" back on; re-upload 0.8.0 / 0.6.3) |
| 2026-12-11 | Updated Supermall Core 0.9.0 → 0.10.0: migration 0009 sets `woocommerce_checkout_phone_field` → required (old value recorded in `supermall_migrations`); checkout adds required Barangay field and PH mobile-number check | Claude (MCP), owner "yes" | Yes (WooCommerce → Settings → Checkout / checkout block: phone back to optional; re-upload 0.9.0) |
| 2026-12-11 | Created draft pages (not published): Privacy Policy (ID 44, slug privacy-policy) and Terms and Conditions (ID 45, slug terms-and-conditions), for legal review | Claude (MCP), owner "yes" | Yes (delete drafts) |
| 2026-12-11 | Updated Supermall Core 0.10.0 → 0.11.0 and theme 0.7.0 → 0.8.0 (My Account styles, no Downloads menu, no supplier fields on registration). Migration 0010 sets `show_avatars` → 0 (no Gravatar); migration 0011 sets `woocommerce_product_wishlist_enabled` → yes (WooCommerce wishlist, experimental) and queues a rewrite flush. Old values recorded in `supermall_migrations` | Claude (MCP), owner "go" | Yes (Settings → Discussion: Show avatars on; wishlist off: set `woocommerce_product_wishlist_enabled` back to `no` with a small migration (experimental features may not appear on WooCommerce → Settings → Advanced → Features); re-upload 0.10.0 / 0.7.0) |
