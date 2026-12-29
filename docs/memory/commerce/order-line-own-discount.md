---
name: order-line-own-discount
description: A marketplace order's line keeps the discount the marketplace gave it wherever an order's discount is shared over the lines; where it is read, when the division stays, what a new reader does (#22926)
module: order_discount_donation
---

## What does a line of a marketplace order take of the order's discount?
- Its own amount, as the marketplace gave it: 3 books at 20.00 with 10.00 off beside a chair at 90.00 gives the books 10.00 and the chair nothing. A return of one book suggests 16.67.
- Before, the order's one discount was divided by value (6.67 % off every line, 18.67 for the book), so refunds, the invoice and the tax by rate were off for both lines.

## Where does the amount come from?
- From `lines_json` of the order's `marketplace_order_map` rows (one a package): `discount_total`, else the unit `discount` times the quantity (`mp_line_cancel_discount_share()`). There is no column for it.
- A held line names its row by `order_item_id`. After a cancelled piece both the held line and the row are lower, so they go on fitting.

## When is the discount still divided by value?
- When the amounts do not fit the order as it is now: a held line without `order_item_id` (imported before the ids were kept), a line whose price times quantity is no longer the held one, a line's discount above its amount, or held discounts that do not add up to `orders.discount` (changed by hand).
- An order no marketplace wrote is divided as before, to the cent.

## What of a coupon on the whole marketplace order?
- It is in the lines' own amounts already: a connector adds it to each line's `discount_total` (Etsy's receipt discount is shared by `pg_etsy_discount_shares()`), and the import writes `orders.discount` as their sum (`mp_order_totals()`). Nothing adds a coupon to a placed order, so own amounts never stand beside a rest.

## What does a new reader do?
- Give the lines, keyed by `order_items.id` (or each with `order_item_id`), to `pg_order_discount_order_lines($lines, $order_id)`. It sets `own_discount` on every line or on none, and `pg_order_discount_shares()` goes by it.
- A reader of many orders asks `pg_order_line_discounts($order_ids)` once and passes the order's entry as the third argument, `array()` for none.
- A reader that divides by itself takes `pg_order_discount_weights()`, not the lines' amounts. The own amounts are weights, so an order put in the base currency is shared alike.
- `pg_order_discount_own($lines)` says whether the lines have their own. Their `tax_total` is the tax after the discount, so it is not lowered again.

## Which places need no lookup?
- A cart or an order being placed on the site: `pg_legal_document_cart_order()`, `submit_order()`, the cart widgets, `pg_order_untaxed_recipients()`, `pg_order_commission()`. A marketplace order never passes them.

Related: docs/memory/commerce/order-discount-donation-callers.md, docs/memory/commerce/marketplace-order-line-cancel.md
Test: `tests/order_line_own_discount_test.php`.
