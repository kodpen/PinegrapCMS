---
name: product-page-payment-ways
description: Which ways to pay the product page's Checkout Options table names: only what the checkout would offer a customer who buys now; several checkout pages, subscription, market, cost (#24280)
module: product_payment_ways, widgets_catalog
---

## Which ways to pay does a product page name?
- Those the checkout would offer a customer who buys the product now: `pg_product_payment_ways($product)` (`includes/fn/product_payment_ways.php`, loaded by the table) asks the checkout's own list, `pg_payment_checkout_methods()`, with the facts of the order there is not yet.
- Architect (2027-01-01): the product page asks the function the checkout asks, no second measure is written; cash on delivery keeps the same rule.

## When is bank transfer named?
- `pg_offline_payment_would_offer($order_id)`, which asks `pg_offline_payment_offered()`: with "Only on specific orders" off; else for a cart staff allowed it for; else while a checkout page on the site that the visitor may open offers it on every order.
- With several such pages one is enough: the page a customer will check out on is not known here. A page in a member or private folder counts only for who may open it; a sign-up folder is open to all.
- Before, the table named it in every shop with offline payments on (also cash on delivery), although the checkout offered it to nobody.

## And the other rows?
- Cash on Delivery: with bank transfer, its texted code on, and goods to hand over in the product or the cart (`pg_order_hands_over()`'s rule).
- A recurring product with a price (or a donation by the month), or one in the cart: no redirect method, no account. The price is the product's; of a variant set the first product counts.
- Card: gone while no card brand is on. Keys of a redirect method: `checkout-driver-keys-required.md`.
- A market's visitor: the methods that take that market's currency (`market-payment-methods.md`), by the market the cart would be put in.
- The redirect drivers (PayTR, PayPal Checkout, an add-on's) have a row under their own name.
- No row left: the tab goes.

## What does the editor's canvas show?
- Which methods are switched on (`_pg_civ_payment_settings(false)`), whoever looks: the box, the cart and the product are not asked.

## What does it cost?
- Only a layout that has the table asks. A product page of the Online Store template: 153 queries before; 155 now with the box off (the two drivers' settings), 153 to 156 with it on (sandbox, 2027-01-01).
- The pages that always offer it are kept in `data/cache/offline-payment-pages.json` under the page cache's generation, ten minutes at the longest. Reading them costs about 10 queries a checkout page, 29 a page that was one (it is drawn once to look for the widget): 297 queries with five such pages, 153 on the next view.

## What is not named yet?
- The ways Stripe offers beside the card (iDEAL, BLIK, …).
- The card of a shop without a payment gateway, which the checkout takes for charging by hand.
- A checkout page's own layout file may leave a method out (`payment_method_pages.php`); the table does not read it.

Tests: `tests/product_payment_ways_test.php`, `tests/catalog_item_view_payment_methods_test.php`.

Related: docs/memory/designer/catalog-item-checkout-options-tab.md, docs/memory/commerce/offline-payment-offered.md
