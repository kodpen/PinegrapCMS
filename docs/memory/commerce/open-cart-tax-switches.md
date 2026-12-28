---
name: open-cart-tax-switches
description: Tax or Allow tax-exempt switched off while carts are open: the Commerce save takes the stored tax and the ticked exemption off them (pg_open_cart_tax_clear()), which carts are left alone and why
module: open_cart_tax
---

## What happens to open carts when Tax is switched off?
- The Commerce settings save calls `pg_open_cart_tax_clear()` (`includes/fn/open_cart_tax.php`) after it wrote the switches: `tax_total`, `tax`, `tax_rate`, `tax_country`, `tax_reason` of every incomplete order's lines are emptied. It runs on every save with Tax off, so a shop that switched it off earlier is put right by its next save.
- Before: no page took the tax again or printed it, but `submit_order.php` adds up `order_items.tax_total`. The total was higher than the one shown, so "the total has changed" refused the order at every try; with an iyzico installment, which skips that check, the hidden tax was charged.

## And when Allow tax-exempt is switched off?
- `orders.tax_exempt` of the open carts goes to 0: the tax pass reads the column, not the switch, so a box ticked earlier kept the cart without tax to the end. The next checkout page takes the tax and shows it.
- An order with a VAT id VIES confirmed (`orders.vat_id`) keeps its reverse charge: it is not the box's answer (`eu-vat-checkout.md`).

## Which carts are left alone?
- One sent to a payment service in the last day (`orders.transaction_id` set): the service's message is matched against the total it was given (`payment-callback.md`). After a day it is cleared too.
- Placed orders: they keep and show what they were charged (`order-page-stored-figures.md`).

## What does switching Tax on do?
- Nothing to clear: every checkout page takes the tax before it shows a total.

Test: `tests/open_cart_tax_test.php`; the statements were run on MariaDB with one order of each kind.
