---
name: customer-quantity-screens
description: Where a product's maximum for one customer is set and shown: Edit Product, product page, cart, checkout, Create Order's warning, the bell, the subscription page and the designer value
module: customer_quantity_screens
---

## Where is it set?
- Edit Product > Stock and order quantity, under Max. Quantity: the switch "Count the customer's earlier orders too" and "Days counted" (empty: every earlier order). Stored in `products.maximum_quantity_scope` and `maximum_quantity_days`; what they mean: `customer-quantity-limit.md`.
- The Workspace's product proposals carry both fields.

## Which screens show the sentence to a shopper?
- Product page (classic and designed), cart, express order and order preview, at the line. Text comes from `includes/fn/customer_quantity_screens.php`: `pg_customer_quantity_labels()` for products, `pg_customer_quantity_line_labels()` for an order's lines. A product with scope 0 shows nothing.
- `functions.php` loads neither this file nor `customer_quantity_limit.php` (which this file loads itself): each branch of a page that asks loads it by a plain `require_once` just before. A test in `tests/customer_quantity_limit_test.php` finds a function that does not.
- It is the `sentence` of `pg_customer_quantity_left()`, so a guest reads the shop's own limit and a signed-in customer with a confirmed address reads how many are left.
- A product tied to a calendar event shows only the rule on its page: each date counts by itself and no date is chosen yet. Its cart line, which has a date, shows the count.
- On a product group with attributes the sentence follows the chosen product (`frontend.src.js`).

## Which designer values draw it?
- "Maximum for one customer": `__customer_quantity_label` (product), `__item_customer_quantity_label` (cart and express order line), `__line_customer_quantity_label` (order preview line). New starters and converted classic layouts hold it.
- A page designed before the value existed shows no sentence until the value is placed on it. The cart and the submit hold the limit all the same, and their message says why.

## What does Create Order do past the limit?
- It warns with the number left and stays open. Complete the sale sends the key of the warning on screen (`limit_seen`); `pg_local_order_complete()` stops only when the warning differs from the one staff saw, such as after another customer is picked.
- A sale completed past the limit writes `past_maximum_quantity` on the order's history with who did it (`pg_customer_quantity_passed_log()`).
- `POST /orders` never passes it: it refuses with `customer_quantity_limit`.

## What of an order that is paid and goes past the limit?
- It is taken, never refused after the money has moved. `pg_order_complete()` calls `pg_customer_quantity_paid_notify()`: one bell line (`customer_quantity`) and the same history entry.

## What does a subscription show?
- Its page in the panel has a "Max. Quantity" row while it is active, past due or paused and its product has scope 1: renewals count to the maximum and are never refused.
