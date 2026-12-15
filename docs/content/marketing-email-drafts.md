# Marketing email drafts (Phase 8 step 3), NOT APPROVED

Drafted 2026-12-15 for owner approval (G3). Nothing here is published or sent until approved.
Every marketing email ends with MailPoet's footer: the store name, the address MailPoet requires
([OWNER] business address), "Unsubscribe" (one click) and "Manage subscription".
No supplier name, supplier email or cost price appears in any email (checked by the tests).
Sender: "infinitemalls" <[OWNER] address on your own domain, Phase 10>.

## 1. Opt-in box (checkout and account registration, unticked)
> Email me offers and tips from infinitemalls (you can unsubscribe at any time)

## 2. Confirmation email (sent only after the box is ticked; E2)
**Subject:** Please confirm your subscription to infinitemalls
> Hi,
>
> Thanks for asking to hear from infinitemalls. Please confirm by clicking the button below.
> If you didn't ask for this, ignore this email and you won't hear from us.
>
> [Yes, subscribe me]

## 3. Welcome (sent 10 minutes after the confirmation click)
**Subject:** Welcome to infinitemalls
> Hi [first name, or "there"],
>
> You're on the list. We'll email you about new products, offers and practical tips. Not every day,
> and only things we think are useful.
>
> - Delivery across the Philippines; pay by card, GCash, Maya or cash on delivery [OWNER: list only what is live at launch]
> - Returns within 7 days of delivery (see our Returns page)
> - Questions? Reply to this email or write to [OWNER customer-service email]
>
> [Shop now]

## 4. Abandoned cart (one email; signed-in customers who confirmed their subscription; 1 hour after the cart goes quiet)
**Subject:** Still thinking it over?
> Hi [first name, or "there"],
>
> You left these items in your cart:
>
> [product name, picture and price for each, from the store's own product data]
>
> Your cart is saved. Prices and stock can change, so the price at checkout is the one that counts.
>
> [Go to my cart]

One email per cart, never a second reminder. Guests are not tracked (no MailPoet cookies at the "partial" level).

## 5. Review request (day 8 after delivery, after the 7-day return window)
**Subject:** How was your order [order number]?
> Hi [first name, or "there"],
>
> Your order arrived a week ago. Would you tell other customers what you think? It takes a minute
> and helps them choose.
>
> [product name and picture for each item] [Write a review]
>
> Something not right? Reply to this email and we'll help.

Sent only if the order is still "Completed" on day 8 (fully refunded or cancelled orders are skipped).
**[OWNER R1, see PROGRESS]** an order with only *some* items returned is still "Completed" and would get this email.

## 6. Back in stock (WooCommerce built-in, not MailPoet)
WooCommerce's own wording, in the store's email design: the customer asks on the product page, confirms by
clicking the link in a first email, then gets one email when the product is back. Not a marketing list.

## 7. Poultry tips after purchase
Waits for the approved poultry category texts (docs/content/faq-and-category-drafts.md). Drafted after those.
