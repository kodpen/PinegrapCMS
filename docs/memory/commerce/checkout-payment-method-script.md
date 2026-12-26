---
name: checkout-payment-method-script
description: software.init_payment_method() (frontend.src.js and its .min twin): which checkout pages print it, what follows the chosen method, a page without card fields (#18428), its test
---

## What does it do?
- On the classic express order and order preview pages, their custom layouts and the designer's Order Preview widget, it follows the chosen payment method: the card fields (`.credit_debit_card`) and their `required`, the surcharge rows (`.surcharge_row`, `.surcharge_total_row` in place of `.total_row`).
- And the label of `.purchase_button` (`data-paypal-label` while PayPal Express Checkout is chosen, `data-iyzico-label` for Pay with iyzico; its own text for any other method, and where the layout prints no such label).
- A single method comes as a hidden `payment_method` field and is read before the radios.
- The designer's Express Order widget does not print it; its own scripts are in `includes/fn/widgets_express_order.php`.
- The designed forms (Express Order and Order Preview widgets) get the button's words from `pg_payment_button_script()` (`includes/fn/payments.php`): it finds the form by id and each `submit_purchase_now` button keeps its own words to go back to. Symptom before (#21182): a designed button never named PayPal or iyzico, a classic one never iyzico.

## What on a page without a card number field?
- The card fields are left alone (`require_card_fields()`); everything else works as on a page with one.
- Symptom before (#18428): with card payments off, `Cannot read properties of undefined (reading 'prop')` in the console, and the surcharge rows and the button's label no longer followed the choice.

## Why are the rows hidden with `!important`?
- The Order Preview widget's rows carry Bootstrap's `d-flex` (`display: flex !important`), which beats the plain inline `none` of jQuery's `slideUp()`. `hide()` in the function sets `display: none !important` after the slide, `show()` takes it back first. Symptom before: the widget listed the total, the card surcharge and the total with it for every method.

## Where is the test?
- `tests/payment_builtin_keys_test.php` runs the designed forms' script. `tests/checkout_payment_method_script_test.php` runs both twins under Node on a stand-in for jQuery. The twin is patched by hand: edit both.

Related: docs/memory/commerce/payment-method-lists.md, docs/memory/commerce/payment-hosted-classic-pages.md, docs/memory/designer/order-preview-widget.md
