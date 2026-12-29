---
name: checkout-total-decimal-remainder
description: Express Order and Order Preview asked for a way to pay at a Total Due of 0.00 (credit or gift card pays all): the total summed in decimals is made whole by pg_amount_whole() (#23447)
module: order_currency
---

## What was the symptom? (#23447)
- An order that store credit, a gift card or a discount pays whole still drew "Payment" and asked "Please select one of these options" with about one amount in eight: 7.99 + 0.80 - 8.79 leaves 1.8E-15, which is above zero.

## Where is the total made whole?
- `get_express_order.php` and `get_order_preview.php` add up in decimals, each in its built-in and its custom layout. `pg_amount_whole()` (`includes/fn/order_currency.php`) rounds that total to the hundredth twice: before the cards are asked, and once they are taken off. Every later question (`$total > 0`, the hidden `total` field, the surcharge) reads the whole figure.
- A new amount added to one of these totals goes before the first call. A real 0.01 stays 0.01 and asks for a way to pay.
- Never ask a decimal sum `> 0` without it.

## Which places never had the remainder?
- They count in minor units, whole numbers: `submit_order.php`, the designed Express Order (`pg_express_order_charged_totals()`), the storefront API's totals and confirm, booking deposits, form fees, part payments. The designed Order Preview reads `get_order_preview()`.
- The receipt, its text mail and the order view take the total from the order's header (`pg_order_page_figures()`); the cart page only prints its total.

Test: `tests/checkout_total_whole_test.php`.

Related: docs/memory/commerce/order-totals-overview.md, docs/memory/commerce/order-nothing-to-pay-hunt.md, docs/memory/commerce/express-order-payment-fields.md
