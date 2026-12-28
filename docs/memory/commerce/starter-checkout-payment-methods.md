---
name: starter-checkout-payment-methods
description: The starter site's five checkout layouts draw every connected payment method (PayTR, PayPal Checkout, Pay with iyzico): the shared row pg_payment_checkout_row_html() and its test (#21027)
module: payments
---

## Which methods do the starter site's checkout pages draw?
- Every method the page is offered, in all five files of `data/backups/english_default/layouts/`: `express-order` (256), `donation-payment` (476), `quote` (497), `checkout-preview` (101), `order-preview` (1077).
- Card (Stripe and iyzico included), PayPal Express Checkout, Offline Payment, "Put it on my account": their own markup in each file. PayTR, PayPal Checkout and any driver added later: `foreach ($payment_driver_methods …)` calling `pg_payment_checkout_row_html()` (`includes/fn/payments.php`), the one place their row is written.
- Pay with iyzico: its own markup in all five, as in the generated layouts (`pay-with-iyzico-pages.md`).
- Symptom fixed: a new shop connected PayTR or PayPal Checkout and nobody could pay with it. On the order preview pages Pay with iyzico was counted but not drawn, so a lone card beside it became one radio.
- Every method that pays through a service is offered only with its keys stored (`checkout-driver-keys-required.md`).

## How does the row look?
- `pg_payment_checkout_row_html($method, $label, $number_of_payment_methods, $boxed)`: a heading while it is the only method (the page posts it in its hidden field), else a radio. `$boxed` true: the theme's drawn radio (`.radio-option`), as the four pages have; false: Bootstrap's plain radio, as `express-order` has.
- The loop's own words are kept, so Connections finds `$payment_driver_methods` in the file and the layout converter reads the loop as the widget's rows (`layout_convert.php`, both maps).

## What does a new payment method need?
- Nothing in the layouts when it is a redirect driver. A new built-in method needs its markup in the five files: `tests/starter_checkout_methods_test.php` draws each file with each method and fails for one that is not drawn.

## Does a running site get it?
- No. The files are copied to `data/layouts/` at installation. The update package leaves `data/backups/english_default/` out (`BP_UPDATE_EXCLUDES`, `.github/release/build_packages.php`), and an update changes no checkout page's file under `data/layouts/`; Connections says which pages leave a method out and what to do.
- The old Turkish starter's files (`tests/fixtures/turkish_default/`) stand for such sites and are not changed.

Related: docs/memory/commerce/payment-method-lists.md, docs/memory/commerce/checkout-on-account-custom-layout.md
