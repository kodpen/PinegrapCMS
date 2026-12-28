---
name: stationery-wholesaler-hunt
description: Bug hunt of a stationery wholesaler that sells to offices (2026-12-28): forty lines at once by product code, last month's list again, boxes and single pieces, quantity price steps
---

## Which story was walked?
- An office orders forty lines at once by product code, orders last month's list again after prices changed and products were withdrawn, buys in boxes and single pieces, and crosses quantity price steps in the cart.

## What was fixed? (PR #22976)
- The Order Form widget's "Order by a list of codes" ran from one edge of the window to the other at 1440 px: it is drawn after the widget, outside its container. It has a container of its own now (`pasted-order-list.md`).

## What read clean?
- The pasted list on the site: a heading, tabs, semicolons and blanks, small letters, a code written twice, 46 lines at once. An unknown code, a product out of stock and one switched off are named and stay in the box.
- Quantity steps of 10, 20 and 50 in the cart, up and down, on one product and on the variants of a group together: the lowest price each time, also where a cut in stock moves the line across a step. The breaks of the "Quantity prices" list are the prices charged.
- Minimum and maximum quantity, each with its notice; a box and its single pieces take from one stock.
- The step price is the same in the cart, at checkout, on the order page, in View Order, on the printed order and on the ERP invoice (601.15 plus 49.59 tax).
- The same order again: a changed price is told with old and new price, a product switched off or out of stock is named and left out, a smaller stock cuts the quantity with a notice.
- Create Order with the same list: refused lines stay in the window with their reasons.

## What was left?
- The cart's "Applied Offers" names every step the cart has passed, not only the one charged: issue #22997, as another PR held `widgets_cart.php`.
- Create Order charges the list price: a counter sale takes no offer, so no quantity step either (`counter-sale-base-currency.md`, `api/api-orders-create.md`).
- "2 x PEN-03" and "PEN-05 5 pcs" are unknown codes: a line is the code, then the quantity.
- The shipped designs place no Reorder button; a site adds the binding `__reorder_url` to its order page.

## What was not walked?
- One product for several recipients of an order across a step, the "Quantity prices" list drawn on a page, a dealer's agreed prices beside the steps (`dealer-buys-hunt.md`).

Test: `tests/pasted_order_site_test.php`. Related: docs/memory/commerce/product-quantity-prices.md, docs/memory/commerce/order-history-reorder.md, docs/memory/commerce/order-hundred-lines-hunt.md
