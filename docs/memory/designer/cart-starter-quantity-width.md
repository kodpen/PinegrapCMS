---
name: cart-starter-quantity-width
description: The cart widget's "Product cards" starter on a phone: why the quantity box pushed Remove out of the card, the grid row that holds both, how a page made earlier is repaired (#19026)
module: widgets_starters
---

## Why was Remove drawn outside the product card on a phone?
- The quantity box was `form-control form-control-sm w-auto` in a flex row that did not wrap. `w-auto` gives a number box the browser's own width (236 px in Chromium), wider than the card's text column at 390 px, and the page scrolled sideways (#19026).

## How is the row built now?
- In `_pg_st_shopping_cart()` (`includes/fn/widgets_starters.php`) "Quantity and Remove" is a Bootstrap `row`: the box fills a column, Remove stands in a `col-auto` and goes below when the two do not fit.
- Rule for a starter: a number box takes its width from a column, never from `w-auto`.

## What about a page made from the starter earlier?
- It keeps the design it has; no stored design is changed.
