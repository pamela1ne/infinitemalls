# Cookie banner and Privacy Policy (analytics section): drafts for owner approval

Status: **DRAFT, not approved.** Phase 8 step 2 (2026-12-15). The banner text below is what supermall-core 0.31.0
shows (in `src/Privacy/Consent.php`); change requests are made there. A lawyer review together with the other legal
pages is recommended (Data Privacy Act of 2012, NPC rules). `[OWNER]` marks what only you can decide.

## 1. Banner (shown until the visitor chooses; "Cookie settings" at the bottom of every page reopens it)

**Title:** Cookies on infinitemalls

**Text (analytics only, as now):** We use necessary cookies to run the store (cart, sign-in, checkout). With your
permission we also use analytics cookies to see how the store is used. Nothing optional is used until you choose,
and you can change your mind any time under "Cookie settings". *(+ link "Privacy Policy" once that page is published)*

**Text (once an ads plugin is installed, decision C3):** We use necessary cookies to run the store (cart, sign-in,
checkout). With your permission we also use analytics and marketing cookies. Nothing optional is used until you
choose, and you can change your mind any time under "Cookie settings".

**Buttons:** Reject · Accept · Settings (Save choices)

**Choices under "Settings":**
- **Necessary** (always on): cart, sign-in, checkout and remembering this choice.
- **Analytics** (off until ticked): Records which website or link brought you to the store (saved with your order) and
  lets Google Analytics and WordPress.com Stats count visits and purchases, so we can improve the store. They do not
  get your name or contact details. *(Names only the services that are switched on.)*
- **Marketing** (only shown when an ads plugin is installed): Lets advertising partners (Google, Meta) measure our ads
  and show you relevant ones.

A choice is kept for 180 days, then the visitor is asked again. `[OWNER]` keep 180 days (recommended) or shorter.

## 2. Privacy Policy: section to add (draft page ID 44, not published)

> **Cookies and analytics**
>
> **Necessary cookies.** Our store uses cookies that it needs to work: to keep your cart, keep you signed in, process
> checkout and remember your cookie choice. These are always on.
>
> **Analytics (only with your consent).** If you choose "Accept" or tick "Analytics":
> - we record which website, search engine, AI assistant or link brought you to the store, and save it with your
>   order (WooCommerce order attribution);
> - Google Analytics 4 (Google LLC) counts page views, products viewed, items added to the cart, checkouts and
>   purchases (order number, amount and products). Google may process this data outside the Philippines. We do not
>   send your name, email, phone number or address to Google, and Google's advertising features are switched off;
> - WordPress.com Stats (Automattic Inc.) counts page views.
>
> If you choose "Reject", none of this is used. You can change your choice at any time with "Cookie settings" at the
> bottom of every page; when you withdraw, the analytics cookies are deleted.
>
> **How long.** Your choice is kept for 180 days. Google Analytics keeps data for `[OWNER: 2 or 14 months; recommend
> 14]`. Order attribution stays with the order as long as the order record is kept.
>
> **Your rights.** Under the Data Privacy Act of 2012 you may ask to access, correct or delete your personal data,
> and complain to the National Privacy Commission. Contact: `[OWNER: privacy / customer-service email]`.

## 3. What is not used
No Meta (Facebook) Pixel, Google Ads, TikTok or other advertising tags until you decide to advertise (decision C3);
the banner then gets the "Marketing" choice and this policy a matching paragraph, for your approval.
