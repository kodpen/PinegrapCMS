---
name: payment-method-pages
description: Whether the site's checkout pages draw a payment method that is switched on (pg_payment_method_pages()); a page's own layout must loop $payment_driver_methods; what Connections says of it (#21027)
module: payment_method_pages
---

## Why is a switched-on PayTR not seen at checkout?
- A page's own layout file (`data/layouts/<id>.php`) draws only what its code asks for, and an update never changes it. The starter site's five checkout pages (`express-order`, `quote`, `donation-payment`, `checkout-preview`, `order-preview`) have such files, and none loops `$payment_driver_methods`: PayTR and PayPal Checkout are not drawn there. They do draw PayPal Express Checkout and the gift card box.
- Generated and system layouts and the designer's checkout widgets draw every method.

## How is it read?
- `pg_payment_method_pages($method)`: the express order and order preview pages on the site (`pg_checkout_page_now()`: not in Drafts or the Recycle Bin), as `drawn` and `left_out` names.
- `pg_layout_draws_payment_method($code, $method)`: the method's variable among the code's tokens (`$payment_driver_methods`, `$paypal_express_checkout`, `$gift_card_code` for Givex), or a radio written by hand with the method as its value. A comment does not count.

## What do the pages of Connections say?
- `pg_payment_method_use_line()`: switched off; keys not complete; no checkout page; on every page "It is offered at checkout."; on some or none, the pages by name and what to do (draw the variable under Edit Layout, or Regenerate layout, which drops the page's own changes).
- PayTR, PayPal Checkout, PayPal Express Checkout and Givex ask it. The card gateways say "It takes the card payments now.": they are drawn as the card fields.

Tests: `tests/payment_method_pages_test.php`.
