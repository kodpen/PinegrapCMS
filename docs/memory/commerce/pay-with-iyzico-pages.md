---
name: pay-with-iyzico-pages
description: Which checkout pages offer Pay with iyzico (every shipped one; a site's own layout file only when it draws it), and what a page says when no payment method is left (#21379)
module: checkout_page_methods
---

## Where is Pay with iyzico offered?
- On every checkout page the software ships: the system and the generated layout of the order preview and of the express order, the starter site's five files (donation and quote pages too), the designed Express Order and Order Preview. A shop whose only method it is takes orders on each, gift cards on or off.
- Conditions on all of them: switched on with its keys, no recurring line, a currency it takes.
- The Orders list's filter and the order report's "Payment Method" list it (`payment-method-lists.md`).
- Symptom fixed: such a shop's order preview took orders only while gift cards or offline payment opened its payment part, and its classic express order never did.

## What about a page's own layout file?
- It gets the method only when the file draws it: `$pay_with_iyzico`, or its radio written by hand (`pg_checkout_page_draws_iyzico()`). A file that does not is neither offered nor counted it, or its one card would turn into one radio beside a method nobody sees.
- An order preview file that does not draw it keeps what it had: beside another open method or the gift card box, iyzico still counts and, alone, is posted by the hidden field.
- Nothing changes such a file: no migration step, no helper that rewrites or wraps it. What an update does with the starter's files: `starter-checkout-payment-methods.md`.

## What does a page say when no method is left?
- `pg_checkout_no_method_left()`, asked of the methods the page really offers: "there is not an available payment method", and no purchase button. A gift card is no method; its box stays, and once a card covers the total the button is back.
- Asked whenever the submit asks for a method: something to pay today, or a line paid again later at a total of 0.
- The designed Express Order: `data-pg-eo-none` on the box of the methods; the page's script takes the purchase buttons away while there is something to pay, since the total moves on the page.
- Symptom fixed: with gift cards on, or on the design with a recurring line, the button stayed and could only answer "A payment method is required."

Tests: `tests/checkout_page_methods_test.php`, `tests/starter_checkout_methods_test.php`, `tests/express_order_payment_fields_test.php`.

Related: docs/memory/commerce/payment-method-lists.md, docs/memory/commerce/checkout-driver-keys-required.md, docs/memory/commerce/checkout-on-account-custom-layout.md
