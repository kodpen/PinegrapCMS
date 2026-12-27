---
name: product-form-asked-before-payment
description: An order is not paid while a required field of a product's own form, or of a set's part, is empty; every road that starts a payment, what a payment's return does, what View Order says (#21899)
module: product_form_pieces, bundle_part_forms
---

## Where is a required product form field asked before the payment?
- In `submit_order()`, before anything is charged, for every line of the order: `pg_product_form_missing_told()`. Every payment of a cart's order starts there (the order preview and the Express Order call it, whatever the payment method is), so a line added in a second tab after Checkout, a cart that came back and a field made required since are all asked.
- Before, a line's own field was asked at the cart's Checkout press alone, and an order was paid with it empty.
- The sentence is the cart's: "Product: Field is required.", for a set "Part: Field is required.", the last with a link to the cart.

## What does a payment that comes back do?
- Architect (2026-12-27): it is never stopped. The order is placed, and View Order names what is empty ("The buyer was not asked for the details of Cup (Name)"), while the line waits to be sent.

## And an order the staff or an application enters?
- Nothing is refused: neither goes through `submit_order()`. View Order names the empty fields, as for a set's parts.

Related: [[cart-bundle-part-forms]], [[personalised-goods-hunt]], [[product-bundle-parts-forms]]
