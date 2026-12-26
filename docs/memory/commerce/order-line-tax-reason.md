---
name: order-line-tax-reason
description: order_items.tax_reason, the short code that says why an order line was sold without tax: the codes, their order, who writes it, why an empty one says nothing
module: order_tax_reason
---

## What does the column say?
- Why an order line was sold without tax, kept with the order: the zones and products of today cannot tell a zone of 0 % from no zone, or exempt goods from an exempt buyer. Owner (2026-12-26): yes to the column, for 2026.11.0.
- The papers of an order read it (`papers-follow-the-tax-reason.md`); what a shop charges does not depend on it.

## Which codes are there, and in which order are they asked?
- `goods_exempt`: the product is not taxable.
- `goods_zero`: the product's own rate is 0, or its rate class gives 0 where the EU list sets the rate.
- `buyer_exempt`: the order is Tax-Exempt.
- `reverse_charge`: a VAT id VIES confirmed, for the lines `pg_vat_line_reverse_charged()` names.
- `no_zone`: the address is in no tax zone and no rate list stands for it.
- `zone_zero`: the address is in a zone of 0 %.
- When two are true the first one stands. The goods come first because a paper's title follows the goods (`papers-follow-the-tax-reason.md`); the buyer comes before the address because the rate is worked out in that order (`pg_buyer_line_tax_rate()`).
- One list, `pg_order_tax_reasons()`; one place that picks, `pg_order_tax_reason()` (pure, `includes/fn/order_tax_reason.php`). A code is stored: never rename one or change its meaning.

## What does an empty code say?
- Nothing. The line is taxed, or older than the column, or its tax was never worked out: Tax switched off, no address yet, a product deleted since, a form's fee order, a marketplace's order. A reader never takes it for "taxed": the rate says that.
- A line at a rate above 0 whose tax comes to 0 (a gift) is a taxed line.

## Why has a certificate no code of its own?
- The reason is the same, an exempt buyer; the certificate is its proof. A line outside the certificate's place is taxed or takes its address's reason, as `pg_tax_mode_at()` decides it.

## And a line collected at the shop?
- It has none: its tax is taken on the recipient's address like a delivery's, so it can say `no_zone`. A text that says "delivered to" asks the shipping method too (`pickup` of `pg_orders_tax_reason_lines()`).

## Who writes it?
- `update_order_item_taxes()`, in the UPDATE that writes the line's tax: classic and express checkout, split shipping, a line saved for later. A line taxed again loses its code there.
- `pg_local_order_complete()`: the counter sale and `POST /orders`, on the store's own zone.
- The renewal order and an exchange order (`pg_order_follow_write()`), taken anew for their day like `tax_country`; an amount kept without tax that nothing explains that day stays empty.
- Switching Tax off empties it on the open carts (`open-cart-tax-switches.md`).
- An exchange or a return writes no order line. An order placed again goes through the cart.
- New code that writes `order_items.tax_rate` writes the reason in the same statement. A line whose tax is unchanged is not written, so the reason stands in that comparison (`pg_order_line_tax_held()`).

## What does the step cost?
- `VARCHAR(16)` ASCII with an empty default, added last with `ALGORITHM=INSTANT`: the rows are not touched (MySQL 8.0.12, MariaDB 10.3.2 and later). Older servers copy the table. Not an ENUM: a further reason needs no ALTER.

Tests: `tests/order_tax_reason_test.php`.

Related: docs/memory/commerce/papers-follow-the-tax-reason.md, docs/memory/commerce/no-tax-outside-the-tax-area.md, docs/memory/commerce/eu-vat-reverse-charge-lines.md, docs/memory/commerce/open-cart-tax-switches.md
