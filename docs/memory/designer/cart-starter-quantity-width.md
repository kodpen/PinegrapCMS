---
name: cart-starter-quantity-width
description: The cart widget's "Product cards" starter on a phone: why the quantity box pushed Remove out of the card, the grid row that holds both, long names, how a page made earlier is repaired (#19026)
module: widgets_starters
---

## Why was Remove drawn outside the product card on a phone?
- The quantity box was `form-control form-control-sm w-auto` in a flex row that did not wrap. `w-auto` gives a number box the browser's own width (236 px in Chromium), wider than the card's text column at 390 px, and the page scrolled sideways (#19026).

## How is the row built now?
- In `_pg_st_shopping_cart()` (`includes/fn/widgets_starters.php`) "Quantity and Remove" is a Bootstrap `row`: the box fills `col-6 col-sm-4 col-xl-3`, Remove stands in a `col-auto` and goes below when the two do not fit (PR #19029).
- Measured on a sandbox with 100 as the quantity: the box is 100, 90 and 77 px wide at 390, 360 and 320 px, and Remove stays beside it in English, Turkish, German, French and Russian.
- Rule for a starter: a number box takes its width from a column, never from `w-auto`; a flex row holding a box or a button carries `flex-wrap`.

## What did a long product name do?
- One long word in the name (a German compound) widened the page too, in both cart starters and both product page starters. The name now carries `text-break`; at 320 px a long word breaks inside the word, because the row total beside it keeps one line.

## What about a page made from the starter earlier?
- It keeps the design it has; no stored design is changed. The shop repairs it in the designer: select the quantity box and change its class `w-auto` to `w-50` (tried at 390, 360 and 320 px).

## What was measured and left?
- The product page's quantity box stands in a column already. The one-page checkout has no starter; its box has its own floor ([[express-order-quantity-box-width]]) and its page did not scroll sideways.

Test: `tests/widget_starters_quantity_width_test.php`.
