---
name: cart-charged-today
description: The cart's "Charged Today" and "Each Period" figures: what the order really charges (discount, tax, shipping), what they leave out, and when the line says "Tax is added at the payment step"
module: widgets_cart, renewal_words
---

## What does the cart's "Charged Today" hold?
- What the order charges when it is placed: `pg_cart_charged_today()` hands the cart's lines with their estimated taxes ([[cart-tax-estimate]]) to the checkout's own totals, `pg_express_order_live_totals()`. The order discount is off, the tax and the chosen methods' shipping are in, a shipping charged a minor unit lower included. No second calculation.
- Architect (2027-01-01): the figure equals what is charged with the order; a tax that is known is inside, for one that is not the line says that it is added at the payment step; the later payments follow the same rule.
- Left out, as from the cart's Total: gift cards and store credit, the card surcharge, a shipping whose method is not chosen yet (the tax and shipping notice names it).

## What does "Each Period" hold?
- `pg_cart_charged_later()` adds up the amounts `pg_renewal_order_lines()` gives (`amount`), those the notice above the button says in words: tax in, the order discount not taken off, a price change on the way counted.
- A subscription that starts today is in both figures, unless today's is its only payment. Otherwise the two come to the cart's Total.
- Both are empty, and `has_recurring_items` off, while nothing in the cart is first charged on a later day ([[subscriptions-said-before-buying]]).

## When does a word stand under them?
- `pg_cart_charge_tax_word()`, for the lines of each figure alone: "Estimated, final at checkout" while the tax in it is the cart's estimate; "Tax is added at the payment step" when there is no address of the buyer and the shop has no rate of its own to estimate by.
- None once the checkout took the tax, where the prices hold it, for goods without tax, or in a shop with no tax rate at all.
- The word is inside the token's value (`__cart_today_total`, `__cart_recurring_total`), so a saved design prints it without being saved again.

## What does the storefront API give?
- Neither figure: its cart has the totals of `pg_cart_totals()` alone.

## What was the symptom? (PR #24327)
- Both were sums of the line amounts: a mug of 19.00 and a later subscription of 29.00 at 8.25 %, shipping 12.00, showed 19.00 and 29.00 beside a Total of 63.96 while the order charged 32.57 and the renewal 31.39. Version 2026.4.10 shows it so too.

Tests: `tests/cart_charged_today_test.php`.

Related: docs/memory/commerce/cart-widget-rows-and-groups.md, docs/memory/commerce/express-order-widget-totals.md, docs/memory/commerce/order-discount-charged-today.md
