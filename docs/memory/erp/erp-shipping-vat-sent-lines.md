---
name: erp-shipping-vat-sent-lines
description: Which lines of an order share the shipping's VAT: those with a recipient, not the gift card, download or donation beside them; from which order on, and where the mark is made (#23376)
module: charges_untaxed
---

## Which lines share the VAT inside the shipping?
- Architect (2026-12-29): the lines that have a recipient (`order_items.ship_to_id` above 0); every line only when none has one. A gift card, a download or a donation is in no parcel. Before, an e-mailed gift card of 25.00 at 0 % beside cloth of 18.60 at 9 % took 3.99 of a shipping of 6.95 out of the VAT (#23376).
- The card surcharge and the instalment charge are a share of what is paid, so they stay shared by every line.
- Goods that are sent but come to nothing (a free sample) have no weight to share by: every line shares then, as before. When nothing at all is left of the order the sent lines share by their amounts before the discount: `erp-charges-vat-goods-free.md`.

## Where is it decided?
- `pg_orders_shipping_apart()` marks such a line `unsent` (`pg_order_lines_unsent()`); `pg_order_charge_shipping_groups()` leaves it out. The checkout (`pg_order_charges_reachable()`), the invoice (`erp_order_charge_lines()`), the taxes by name and the tax report (`pg_order_charge_taxes()`) all read that one mark; a page that copies the lines hands on `apart` and `unsent`.
- It is read only for an order whose lines have more than one rate; with one rate nothing changes.

## What of the orders placed before?
- They keep the shares they were settled with, whenever their invoice is written, and an issued invoice is never touched. The first cart that holds both kinds of line at two rates writes the moment into `config_text` `shipping_sent_since`; an order is shared the new way when it was placed after it.
- Only orders of type `online`: the others carry no shipping of the checkout.

Tests: `tests/charges_untaxed_test.php`.

Related: docs/memory/erp/erp-order-charges-vat.md, docs/memory/commerce/charges-of-an-untaxed-buyer.md
