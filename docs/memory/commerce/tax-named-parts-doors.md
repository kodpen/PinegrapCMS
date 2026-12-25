---
name: tax-named-parts-doors
description: Which door writes the named parts of an order's tax, when a removed line takes its parts along, and how a refund or a return is asked by name
module: tax_parts, tax_parts_order
---

## Who writes the parts of a line's tax?
- Every door that writes `order_items.tax_total` calls `pg_order_line_tax_parts_save($order_id, $lines, $taxes, $step)` beside it, with all of the order's lines: `update_order_item_taxes()` (cart, checkout, express order, preview), `pg_local_order_complete()` (the counter sale and `POST /orders`), `pg_subscription_renewal_order_write()`.
- Each line names its `place` (country, state); the zone is the one `get_tax_rate_for_address()` takes the rate of. The counter's is the shop's own country and state.
- An open cart is written at each tax pass, so it follows a zone that changes; a placed order is not written again. A renewal is a sale of its own day and takes the zone's names of that day.
- A marketplace order has no parts: its tax comes from the marketplace, not from a zone.

## Which lines have no parts?
- One charged no tax at rate 0 (exempt, reverse charge, not taxable, zero-rated), one in no zone or on the EU list, one in a zone without names. In a partly exempt order the taxed lines alone have them.

## How many queries does it cost?
- Not one a line. Without named zones a tax pass makes 2 more, with them 6 when nothing changed and 8 when it did, at 1 and at 40 lines (measured on MariaDB, PR #20836). Rows equal to the stored ones are not written.

## When are the parts of the shipping and the surcharges written?
- Once, in `pg_order_complete()` after the saved lines are gone: `pg_order_charge_tax_parts_save()` in `tax_parts_order.php`, which is loaded only for an order with parts. `order_item_id` is NULL.
- The tax is the one the order's invoice takes out of the charges: `pg_order_charge_taxes()` is the core copy of `erp_order_charge_lines()`; `tests/tax_parts_doors_test.php` holds the two equal. Change both together.
- Goods of a zone without names beside named ones have their share of the charges' tax in a part whose name is empty; a printed line without a name reads "Other tax" (`tax-named-parts-shown.md`).

## What takes the parts away?
- `pg_tax_parts_lines_left($ids)` where one line goes: `remove_order_item()`, `pg_order_drop_saved_lines()`, `pg_cart_held_remove()`, `remove_item_from_cart.php`. A new place that deletes a line calls it too.
- The till's and a marketplace order's own line deletes do not: those lines have no parts while they can be deleted, and the sale's completion writes the order's lines whole.
- Switching the Commerce tax off clears open carts (`pg_tax_parts_open_carts_clear()`). A reorder starts a new cart with parts of its own.

## What does an order, a refund or a return answer by name? (`tax_parts_order.php`)
- `order_tax_parts` holds a line's tax before the order discount, as `order_items.tax_total` does. `pg_order_tax_parts_charged()` gives what is left after it: with every taxed line named, the lines come to `orders.tax`; the charges' parts are in the prices and come on top.
- `pg_order_tax_parts_back()`: the names' share of the money given back so far. `pg_order_refund_state()` says whether all, some or none; a part refund takes the tax by money back / paid, as `erp_order_profit_revenue()` does.
- `pg_return_tax_parts($return_id)`: the share of the returned goods, after the refunded returns before it, so the pieces of a line add up to the line.
- Nothing given back is stored: a refund and a return keep no tax of their own, and the parts as sold do not change. No screen, report or API answer asks these three yet.

Related: docs/memory/commerce/tax-named-parts.md, docs/memory/erp/erp-order-charges-vat.md, docs/memory/commerce/cart-line-removal.md
