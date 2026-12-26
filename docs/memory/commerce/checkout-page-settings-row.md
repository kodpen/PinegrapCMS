---
name: checkout-page-settings-row
description: How an order's checkout page finds its settings row (receipt, account switch, next page) outside the visitor's request: classic, designed, a row in both tables or none
module: order_completion
---

## Who asks for the row?
- `pg_order_checkout_page_row($page_id)` (`includes/fn/order_completion.php`): the completion from a payment service's message, a subscription renewal's receipt, PayTR's `merchant_ok_url`, the receipt link of "Your order was received" (`pg_completed_order_next_page_id()`). `submit_order()` does not: the handler that was posted to (`express_order.php`, `order_preview.php`) already names the table, and a page that is no checkout any more gives it no row (`checkout-page-no-longer.md`).

## Which table answers?
- `pg_order_checkout_type_pick()` (pure), in this order: the table the page's own type names, the table of the checkout widget the page carries now, `express_order_pages`, `order_preview_pages`; always one that has a row of the page.
- A designed page is `standard`, so its type names no table; its widget writes the row when it is drawn.

## Can a page have a row in both tables?
- Yes. A row is not deleted when the page's type changes or its Express Order widget gives way to Order Preview, so the older one stays with old settings. Only then is the page's layout read (`pg_sw_page_widgets()`).
- A checkout widget placed inside another shared component is not seen there; with two rows such a page gets `express_order_pages`.

## And in none?
- null: the plain-text receipt with the fixed subject, no account by the page's switch, PayTR returns to the checkout page (`pg_order_payment_page_settings()`).

## What about the account switch?
- `auto_registration` of the row holds on a designed page too. The designer's widgets have no setting for it: 0 on a row the widget made, kept on a page that was a classic checkout page before.

## What was the symptom?
- An order of a designed checkout page completed by the payment service's message sent the plain-text fallback receipt instead of the page's own (#18129): the table was picked by `page.page_type` alone.

Tests: `tests/order_completion_test.php`. Related: [[order-completion-from-payment]], [[payment-driver-paytr]]
