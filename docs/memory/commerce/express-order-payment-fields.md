---
name: express-order-payment-fields
description: Express Order widget: card fields shown and required only while the card pays, no payment method asked at a total of 0 (#18494); syncPayment(), the parts that listen, what the server checks
module: widgets_express_order, sms_codes
---

## When does the widget show the payment methods and the card fields?
- Methods: while something is due, that is a total above 0 or a line paid again later (`pg_payment_order_recurring()`), the measure of `submit_order()` and the classic page. Else "No payment is required for this order." stands in their place.
- Card fields: only while the method picked, or the only one, is Credit/Debit Card. They are `required` only then.
- `has_payment` of a converted layout (`pg_eo_layout_flags()`) and the widget's full payment section follow the same measure.

## Where is it decided?
- `syncPayment()` in `_eo_render_widget_js()`, the only script for it, on the box `_eo_payment_box_html()` draws (`data-pg-eo-methods`, `-recurring`, `-hosted`). It runs on load, on a method change, a shipping pick, a live tax answer and on `pageshow`. An offer code or a gift card draws the page again.
- While nothing is due the `payment_method` controls are disabled, so none is posted, and one `change` event tells the parts that follow the method by themselves. Those read a disabled method as none: `assets/js/payment_hosted.js` (`chosenMethod()`), the cash-on-delivery code (`pg_sms_cod_field_html()`). A new such part must do the same.
- Where the payment service draws the card fields, a page drawn at a total of 0 has no box of it: the site's own card inputs stay hidden when the total rises, and the first submit draws the page again with the box.

## What does the server check?
- Unchanged: a free order is placed without a method; "A payment method is required." where something is due, whatever total was posted.

## What was the symptom? (#18494)
- One other method only: the card fields stood under it, for the toggle script came only with several methods. A total of 0: the card was picked and required, so the browser refused a free order.

Test: `tests/express_order_payment_fields_test.php` (Node).

Related: docs/memory/commerce/checkout-payment-method-script.md, docs/memory/commerce/express-order-method-and-quantities.md
