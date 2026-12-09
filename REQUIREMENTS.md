# REQUIREMENTS.md: Supermall business & functional requirements

Version 1.0 · 2026-12-09 · Source: owner brief (Phase 1). Status of each
requirement: `N` = native (WooCommerce/Dokan/WordPress.com), `P` = existing plugin,
`C` = custom development (`supermall-core` / theme), `D` = decision needed,
`X` = needs an external account, credentials or contract.

## 1. Business model
- B1. Centralised multi-supplier e-commerce platform, Philippines first, international later.
- B2. ≥ 500 products at launch across multiple categories. Architecture must scale to
  tens of thousands of products and many (incl. international) suppliers.
- B3. Customers perceive **one retailer**. Supplier identities are hidden by default.
- B4. Suppliers work internally through dashboards: assigned products, stock,
  fulfilment. **Suppliers ship directly to customers.**
- B5. Supermall controls pricing, branding, customer experience, payments and
  customer service.

## 2. Storefront pages
| ID | Page | Source |
|---|---|---|
| PG1 | Homepage (banners, flash sale + countdown, featured, best-sellers, new arrivals, recommendations, recently viewed) | C (theme) + N blocks |
| PG2 | Shop / catalogue | N + C (theme) |
| PG3 | Category pages | N + C |
| PG4 | Search results (autocomplete) | P (Jetpack Search) / C |
| PG5 | Product page (gallery + zoom, variations, reviews, stock, delivery estimate, Buy Now) | N + C |
| PG6 | Cart | N (Cart block) |
| PG7 | Checkout (guest + account) | N (Checkout block) + payment plugin |
| PG8 | Order confirmation | N |
| PG9 | Customer account | N + C |
| PG10 | Order history | N |
| PG11 | Order tracking (multi-shipment timeline) | C |
| PG12 | Wishlist | C |
| PG13 | Notifications | C |
| PG14 | Promotions & vouchers | N (coupons) + C (page) |
| PG15 | Customer support centre | C / P (D) |
| PG16 | FAQ | content + C (schema) |
| PG17 | Returns & refunds portal | C |
| PG18–23 | About, Contact, Privacy, Terms, Shipping Policy | content (legal text needs professional review) |
| PG24 | Supplier login | N (Dokan) + C (branding, 2FA) |
| PG25 | Supplier dashboard | N (Dokan) + C |
| PG26 | Administrator dashboard | N (wp-admin, WooCommerce Analytics) + C (profit, fulfilment, supplier KPIs) |

## 3. Customer features
| ID | Requirement | Source |
|---|---|---|
| CU1 | Registration & login | N |
| CU2 | Guest checkout | N |
| CU3 | Social login (Google, Facebook) | P + X (app credentials) |
| CU4 | Search with autocomplete | P/C |
| CU5 | Filtering & sorting | N (product filter blocks) / P (Jetpack Search) |
| CU6 | Variations | N |
| CU7 | Gallery & zoom | N |
| CU8 | Reviews, ratings, verified-purchase badge | N |
| CU9 | Wishlist | C |
| CU10 | Product comparison | C |
| CU11 | Add to cart / Buy Now | N / C |
| CU12 | Vouchers & promo codes | N |
| CU13 | Stock indicators | N + C (display) |
| CU14 | Shipping fee calculation | C (central rate table) |
| CU15 | Estimated delivery dates | C |
| CU16 | Multiple saved addresses | C |
| CU17 | Secure checkout | N + payment plugin |
| CU18 | Order tracking | C |
| CU19 | Cancellation & refund requests | C |
| CU20 | Notifications (email + on-site) | N (email) + C (on-site) |
| CU21 | Personalised recommendations | C (rule-based first, AI later) |

## 4. Payments
- PA1. GCash, Maya, credit/debit cards, online banking, COD; international methods later.
- PA2. Official gateway integration (PayMongo primary, Xendit fallback). **X:** merchant account (business registration required).
- PA3. Payment verification, signed webhooks, duplicate-transaction prevention, status sync,
  failed-payment recovery, refunds, transaction records, reconciliation.
- PA4. No raw card data stored. Hosted checkout only.
- PA5. Sandbox testing before live mode.

## 5. Supplier dashboard
Suppliers **can**: view assigned products · edit authorised product fields · update stock ·
receive, accept and process assigned orders · print packing slips · update fulfilment status ·
submit tracking numbers · see shipping info needed to fulfil · view earnings & settlement
history · view performance reports · respond to authorised return requests · get notifications.

Suppliers **cannot**: see other suppliers' data · see platform financials (retail margin,
other costs) · change retail prices · change branding · see unnecessary customer data
(no email, no order history, no payment details) · see or change admin settings.

All rules are enforced **server-side** and covered by automated isolation tests.

## 6. Administrator
Supplier onboarding/approval · product approval workflow · product & category management ·
bulk import/export · central retail pricing · supplier cost management · commission &
margin management · inventory monitoring · order management · supplier assignment ·
payment reconciliation · supplier settlements · refunds · customers · promotions & coupons ·
sales reports · supplier performance · support management · audit logs · roles & permissions.
KPI dashboards: revenue, gross profit, order volume, AOV, best-sellers, low stock,
fulfilment performance.

## 7. Order workflow
1 validate stock & price → 2 validate payment → 3 create central order → 4 resolve supplier
per line → 5 create supplier fulfilment orders → 6 notify suppliers → 7 suppliers ship →
8 collect tracking → 9 sync statuses → 10 notify customer → 11 calculate settlements →
12 record every transaction and status change.
Edge cases: multi-supplier orders, partial shipments, partial cancellations, failed payments,
inventory conflicts, returns, partial refunds.

## 8. Shipping & logistics
Supplier-specific origins · zones · weight- and location-based rates · free-shipping promos ·
multiple shipments per order · tracking sync · delivery status updates · failed delivery ·
return-to-sender. Couriers to evaluate: J&T Express, LBC, Ninja Van, Flash Express, others.
**No courier API is assumed.** Each needs a merchant account/contract (X).

## 9. Marketing & automation
Abandoned cart · welcome series · order confirmation · shipping notifications · post-purchase ·
review requests · segmentation · loyalty/rewards · referrals · flash sales · bundles ·
cross-/up-sell · reactivation · back-in-stock · AI support chatbot (recommendations, order
tracking, FAQ, human escalation).

## 10. SEO & analytics
SEO URLs · dynamic metadata · Product/Breadcrumb/Organization schema · XML sitemaps ·
canonicals · robots.txt · faceted-navigation indexation control · internal linking · category
architecture · image optimisation · Open Graph · GA4 · GTM · Search Console · Merchant Center ·
Meta Pixel readiness · conversion tracking · Core Web Vitals · answer-engine / AI-search
discoverability.

## 11. Performance & scalability
Efficient queries · HPOS · object cache · CDN · image compression · WebP/AVIF · lazy loading ·
optimised JS/CSS · efficient search · background processing · scheduled tasks · DB indexes
where needed · monitoring & error logging · measured with a realistic catalogue.

## 12. Security & compliance
RBAC · input validation/sanitisation · output escaping · CSRF (nonces) · SQLi/XSS prevention ·
secure API auth · webhook signature verification · rate limiting · brute-force protection ·
secure credential storage · automated backups · audit logging · admin 2FA · customer data
protection. Philippine compliance (needs professional verification): Data Privacy Act
(RA 10173), Internet Transactions Act (RA 11967), Consumer Act (RA 7394), BIR invoicing,
VAT and e-marketplace withholding (RR 16-2023).

## 13. Non-functional
Mobile-first · accessible (WCAG 2.2 AA target) · original brand identity, no generic
"AI look" · lightweight animations · skeleton loading states · works on slow mobile networks.
