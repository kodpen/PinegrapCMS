---
name: order-discount-donation
description: An order discount is not taken off a donation: what it is worked out from, which lines share it for the tax, how an order placed before the rule is told apart, the functions to call (#18750)
module: ecommerce, order_discount_donation
---

## What is an order discount worked out from?
- From the total of the active lines that are not donations (`products.selection_type = 'donation'`): a percentage is that share of it, a fixed amount is at most it. A cart of donations only gets 0 and the offer does not count as applied: not shown, not counted as used.
- The conditions keep reading the full subtotal: an offer's minimum cart amount and the step of a stepped discount count the donation.
- A donation line takes no share of the discount, so the tax spreads it over the other lines only; a taxed donation keeps its whole tax.
- Owner (2026-12-23, agent channel poll 386): an order discount is not taken off a donation.
- 100.00 at 20% and a donation of 200.00 with 10% off: discount 10.00, tax 18.00, total 308.00. Before: discount 30.00 shared 10/20, tax 18.00, total 288.00.

## Which orders keep the earlier sharing?
- Orders placed before the rule began on the site: their discount was worked out over all lines and their tax charged that way.
- The moment is the `config_text` row `order_discount_donation_since` (unix time). `pg_order_discount_donation_since()` writes it when it is missing, a second back, so an order placed in the same second is after it. `submit_order()` asks for it before it places an order with a discount and a donation.
- `pg_order_discount_spares_donations($status, $order_date, $since)` (pure) decides. An unplaced cart always takes the new rule: `orders.order_date` is not 0 on a cart, it holds the time the cart was started, so the status is asked first. Never pass a cart's `order_date` on its own.

## Which functions does another place call?
- All in `includes/fn/order_discount_donation.php`, loaded by `ecommerce.php`. A line is `amount`, `rate`, `tax` and `'donation' => bool`; without the mark the earlier sharing stands.
- `pg_order_discount_order_lines($lines, $order_id)`: give it lines marked by `selection_type`; it takes the marks off an order placed before the moment (one query, only when a line is marked).
- `pg_order_discount_shares($discount, $lines)`: the discount per line, 0 on a donation. Not `pg_tax_spread()` with zero weights: when every weight is 0 that puts the whole amount on the first line.
- `pg_order_discount_amounts($lines)`: the amounts it is taken off. `pg_order_donation_items($order_id)`: the donation lines' ids, for lines read without `selection_type`; `pg_order_mark_donations($lines, $order_id)` sets the mark on rows with `order_item_id`.
- They take the marked lines as they are: `pg_order_charged_tax()`, `pg_order_line_charged_taxes()`, `pg_order_charges_reachable()`, `pg_gift_card_lines_part()`.
- A line whose product was deleted is not known as a donation and takes its share.

## Which places follow it?
- The cart, the express order page, the order preview, `submit_order()` and the order pages reading `pg_order_items_charged_tax()`; the invoice, documents, exports, returns and commission are in `order-discount-donation-callers.md`.
- Test: `tests/order_discount_donation_test.php`.

Related: docs/memory/commerce/offer-donation-lines.md, docs/memory/commerce/order-discount-charged-today.md, docs/memory/commerce/order-totals-overview.md
