---
name: order-preview-asks-billing-widget
description: The designer's Order Preview widget asks the buyer's details on a site without a billing page: where the block stands in a saved tree, what each payment service is sent (#23925)
module: widgets_order_preview, order_preview_billing
---

## What does the widget ask?
- What the classic page asks, from the same function (`pg_order_preview_billing_open()`, `order-preview-asks-billing-rule.md`): no list of fields, check or sentence of its own. `get_order_preview()` opens the fields before it takes the tax and hands the widget `billing_asked`.
- A site with a page that takes the billing details draws and posts as before.
- Before, a widget's order was sold with no name, e-mail address or phone, and with no tax on goods not shipped.

## Where does the block stand in a saved tree?
- `pg_op_place_billing_fields()` puts a mark in the tree, so no saved tree changes: in place of the billing details it reads out (`__billing_*` values), whose box and heading stay. The "Change" link and the details go; lines about the order (PO number, tax exemption, reverse charge) stay.
- A tree that reads out no detail gets the block in front of its `has_payment` part, under "Billing Information" in the look of the first heading in that part; with neither, in front of the purchase button.
- It runs before the visibility bindings: a detail without a value would take its box away, so a `billing_has_*` condition on the box is dropped.
- The fields replace the mark after `prepare()` (`pg_order_preview_billing_into_layout()`): a value name typed into a field (`^^__cart_total^^`) stays text.
- `pg_order_preview_billing_html()` has a third shape, `widget`: the billing widget's columns, `form-label`, `form-select`.

## What happens to a page a browser still holds from before?
- It comes back with the fields and the sentence of an incomplete billing step; nothing is written, charged or placed.

## What is each payment service sent?
Sandbox with stand-in services, guest, 2026-12-31 (confirmed 1, 2026-12-31):
- iyzico card, 3-D Secure and Pay With Iyzico: all 10 buyer fields filled (id, name, surname, identity number, e-mail address, phone, address, city, country, zip code) beside the IP, and the 5 of the billing and of the delivery address. The id (`Guest`) and the identity number are the driver's own.
- PayTR: all 4 (e-mail address, name, address, phone).
- One recipient: the address is that recipient's. Two recipients: the page asks it.
- Cash on delivery with the SMS code: the code goes to the phone typed on the page, before the order is sent.
- A refused 3-D Secure comes back with the fields filled.

## How fast is the page?
- 167 queries and 50 ms with the block, 125 queries and 39 ms on a site with a billing page (one product, sandbox). None is a query a row; most of the difference is the search for a page that takes the billing details.

Tests: `tests/order_preview_widget_test.php`, `tests/order_preview_billing_test.php`, `tests/submit_order_incomplete_step_test.php`.

Related: docs/memory/commerce/order-preview-asks-billing-rule.md, docs/memory/designer/order-preview-widget.md, docs/memory/commerce/cash-on-delivery.md
