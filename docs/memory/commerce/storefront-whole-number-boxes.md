---
name: storefront-whole-number-boxes
description: Number of Payments, the points to convert and the quantity of a return request are read as typed: "1,5" is refused with its box named and kept, "1.250" is 1250 where the site groups that way
module: ecommerce, widgets_order_form, store_credit_points, store_credit_account, returns
---

## How are the other whole-number boxes of the storefront read?
- By `pg_cart_posted_quantity()`, the reader of the quantity boxes ([[cart-posted-quantity]]): digits, or a figure grouped by the site's thousands mark. Anything else is refused, the box is marked and shows what was typed.
- They are text boxes with the digit keyboard: a number box dropped the comma of "1,5" and 15 was sent. `tests/storefront_whole_number_boxes_test.php` refuses a number box there.
- A custom layout a running site already stores keeps its number box until someone edits it; the server reads it all the same.

## Who reads the number of payments?
- `pg_of_payments_check()` for all of them: the order form, the classic cart, the classic Express Order, the designed cart (`cart_action.php`). It also holds the range of ClearCommerce and First Data.
- A refused number leaves the line the number it had. Before, the classic cart and Express Order wrote the typed text into the number column, and only the two gateways' ranges were asked.
- A design saved with a number box needs no change: `pg_sw_cart_schedule_control()` sets the type (kind `whole`).

## What does a typed 0 do as the number of payments?
- It is refused on the order form, the cart and the express order, classic and designed: "Number of Payments may not be 0. Leave it empty for no limit." (architect, 2027-01-01). "00", "0,0" and " 0 " are the same 0.
- Why: 0 is stored for "no limit", so who typed 0 started payments without an end and was not told.
- An empty box is still no limit. ClearCommerce and First Data need a number, so a 0 there gets their range ("requires a value from 2-999.") and no advice to leave the box empty.
- Stored zeros stay. Every screen shows a stored 0 as an empty box, so a line posted back untouched is not refused. For the same reason the classic screens bring a refused "0" back as an empty box beside the message; the designed cart keeps it, marked.
- The storefront API and the customer's subscription page take no number of payments; they use the product's. In the panel and the key API, 0 on a product stays "until it is cancelled".

## Who reads the points to convert?
- `pg_credit_points_posted()`; plain digits pass whole, since a balance can have ten of them. `convert_reward_points.php` marks the field `points` of the `my_account` form.
- `pg_credit_account_points_box()` gives the box its value and mark, read before the page prints its messages, which clears the form. Both classic layouts (`my_account.php`, `my_account_system.php`) and the designed section draw it.

## Who reads the quantity of a return request?
- `order_return.php`, through `pg_return_posted_quantities()`. `pg_return_check_lines()` names the product in its refusal ("Mug: enter the number of items to return as a whole number.").
- The API sends its quantities to `pg_return_check_lines()` directly: a figure there follows no site's separators, so "1.250" stays refused.
- `pg_return_quantity_box()` marks what the customer has to fix: no whole number, or more than may still go back. A designed form takes the mark as `__return_item_qty_invalid`.
- The classic pages draw the mark as a red border of their own: a site's theme need not know `is-invalid`.
- The staff form ("Record a Return Request", `add_return.php`): [[return-record-quantity-boxes]]; the "Fit for sale" boxes of a return: [[return-fit-for-sale-boxes]].

Related: docs/memory/commerce/storefront-quantity-boxes-text.md, docs/memory/commerce/order-returns-customer.md, docs/memory/commerce/store-credit-points.md, docs/memory/commerce/subscriptions-number-of-payments.md
