# FAQ and category texts: DRAFTS for owner approval (Phase 8 step 1b, decision G3)

Status: **draft, not published.** Written 2026-12-15 only from rules already confirmed and running on the site.
Items marked **[OWNER: …]** need your answer before publishing; lines that depend on something not switched on yet
are marked **(only once …)** and stay out until then. Nothing here names a supplier.

Where each rule comes from (so the text never drifts from the site):
- Delivery zones NCR, Luzon, Visayas, Mindanao; free delivery from ₱1,500: migration 0013 (live 2026-12-11).
- Cash on Delivery up to ₱5,000: `CodLimit` (live 2026-12-11). COD is switched on only after the courier business
  account (open owner item).
- Cancelling before shipping, returns for faulty/wrong items within 7 days of delivery with photos, admin review:
  Phase 7 steps 4a/4b (live 2026-12-14). The 7 days still wait for the lawyer's check (RA 7394).
- One order, parcels tracked on the order page, "Parcel 1 of 2": Phase 7 step 2 (live).
- Card/GCash/Maya through PayMongo: **only once** the PayMongo account and live mode are approved.

Publishing plan: the FAQ becomes a page "Help & FAQ" (slug `faq`) built with Yoast's free **FAQ block**, which adds
FAQ structured data matching the visible text; it is added to llms.txt in Yoast. Category texts go into each
category's description (shown above the products, and used as its search description).

---

## Help & FAQ (page)

### Ordering

**Do I need an account to order?**
No. You can check out as a guest. An account lets you see all your orders, track parcels and ask for a cancellation
or return from the order page.

**Can I order from several departments in one checkout?**
Yes. Everything goes into one cart and one checkout, and you get one order confirmation. Large orders may arrive in
more than one parcel; your order page shows each parcel as "Parcel 1 of 2", and so on.

### Delivery

**Where do you deliver?**
Anywhere in the Philippines: Metro Manila (NCR), Luzon, Visayas and Mindanao.

**How much is delivery?**
Delivery is free on orders of ₱1,500 and up. For smaller orders the delivery fee is shown at checkout before you pay.
**[OWNER: delivery fees per area, once set; then this answer can list them.]**

**How long does delivery take?**
**[OWNER: usual delivery times per area, e.g. "NCR 2–4 days, Luzon 3–6, Visayas and Mindanao 5–10", or leave this
question out until you know them.]**

**How do I track my order?**
Open your order in My Account. Each parcel shows its courier, tracking number and status as soon as it is sent. You
also get an email when a parcel ships.

### Payment

**How can I pay?**
**(only once COD is switched on)** Cash on Delivery for orders up to ₱5,000.
**(only once PayMongo is live)** Card, GCash, Maya and other online methods through PayMongo's secure page; we never
see or store your card details.
**[OWNER: confirm which of these are on at launch.]**

**Why can't I choose Cash on Delivery?** *(only once COD is switched on)*
Cash on Delivery is available for orders up to ₱5,000. For larger orders please pay online.

### Cancellations and returns

**Can I cancel my order?**
Yes, for items that have not been sent yet. Open the order in My Account and choose "Request cancellation". We check
it and confirm by email; if you already paid, the refund follows.
**[OWNER: how refunds are paid back (same payment method? GCash for COD orders?) and in how many days.]**

**Can I return an item?**
If an item arrives damaged, defective, wrong, not as described or missing, request a return within 7 days of
delivery from your order page, with up to 3 photos. We review every request and tell you the next steps by email.
We do not accept change-of-mind returns.
**[OWNER/LAWYER: confirm the 7 days and the reasons (RA 7394); who pays return shipping.]**

### Contact

**How do I contact you?**
**[OWNER: customer-service email (and phone/Messenger if any), and opening hours.]**

---

## Category texts (Poultry & Farm Supplies, the live catalogue)

Short, factual, no health or performance claims (feeds and animal vitamins: BAI rules; product claims only from the
manufacturer's label). Each: 2–3 sentence intro + 3 questions shown under it.

### Poultry & Farm Supplies
Feeds, vitamins and equipment for backyard and commercial poultry, delivered anywhere in the Philippines. Shop by
stage, from chick starter to breeder, and by feed form: mash, crumble or pellet.
- *How do I choose a feed?* Match the feed to your birds' stage (the "Bird Stage" filter) and follow the feeding
  guide on the bag.
- *What bag sizes are there?* Each product lists its bag sizes; the price per kg is shown on one-size bags.
- *Is delivery free?* On orders of ₱1,500 and up, anywhere in the Philippines.

### Gamefowl Feeds
Feeds for gamefowl at every stage: chick booster, grower, stag developer, conditioning and breeder feeds.
- *Which feed for my birds' age?* Use the "Bird Stage" filter: Chick (starter), Grower, Stag (developing),
  Conditioning, Adult / Breeder.
- *Mash, crumble or pellet?* Chicks usually start on crumble; follow the manufacturer's guide on each bag.
- *Can I order several brands at once?* Yes, everything goes into one cart and one checkout.

### Broiler & Layer Feeds
Feeds for meat birds (broilers) and egg layers, from starter to finisher and layer mash.
- *Starter, grower or finisher?* Follow your birds' age and the feeding guide on the bag.
- *How much do hens eat?* See the manufacturer's guide on each product; it differs by brand and breed.
- *Is there a price per kg?* Shown on one-size bags under "Key facts".

### Vitamins & Supplements
Vitamins and supplements for poultry. Use only as the label directs.
**[OWNER: before listing, confirm each product's BAI/FDA registration (CLAUDE.md §6); the text makes no health
claims.]**

### Feeders & Drinkers
Feeders and drinkers for chicks to adult birds, in different sizes and materials.
- *Which size do I need?* Check the capacity and the number of birds in each product's details.

### Poultry Equipment
Equipment for raising poultry: brooding, housing and handling.
- *Is assembly needed?* See each product's details.

---

## Tagline (site description; used on the home page, in AI data and llms.txt)
Options (pick one or write your own):
1. "Everyday goods and farm supplies, delivered anywhere in the Philippines"
2. "Shop everything in one cart, delivered across the Philippines"
3. "Your online mall for home, farm and everyday needs"
