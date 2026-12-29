---
name: price-changed-while-checkout-open
description: What a checkout page left open does when a price, a tax or an offer changes meanwhile: which change goes through at the amount shown and which sends the shopper back
---

## A product's price changes while the checkout page is open: what is charged?
- The price the shopper saw, up or down. The order line keeps its price from the last time the cart was priced; `submit_order()` does not price the lines again, on the express order and on the order preview alike. Architect (2026-12-27): left as it is.

## Which changes send the shopper back to see the new total?
- A total above the one the page posted ("the total has changed"): a tax rate raised, a gift card used up elsewhere. A lower total goes through.
- Gift cards or store credit that have to give more than the page showed, with the same message, also when nothing is left to pay (#23349). Before, a credit that covered the whole order paid a tax that came in with the address unseen, as the total due stayed 0.00.
- "Prices include tax" turned, or the shop's base currency moved: told by a notice, a lower total too.
- An offer that ended, was switched off or reached its limit: it is taken off and the total shown again.
- A line taken off or its quantity changed (product off, stock, places, limits): the cart is priced again before the page is shown.

## How does the submit know what the cards gave on the page?
- Each checkout page posts `gift_card_discount_shown` beside `total` (`pg_checkout_cards_shown_field()`, `order_checks.php`); the live tax and the shipping picker keep it up. What is posted only decides whether to ask again, never what is taken.
- A custom layout whose own form does not post it is read by what the server drew last for that order, kept in the session; with neither the order goes on as it is.
- Asked with instalments too, never on a payment's return. A checkout with no page (API, assistant) does not ask it.
- Test: `checkout_card_shown_test.php`.

## How was it found?
- Recorded checkouts on a sandbox (#22043), each change made between reading the page and Purchase Now.

Related: docs/memory/commerce/submit-order-checks-split.md, docs/memory/commerce/offer-use-at-submit.md
