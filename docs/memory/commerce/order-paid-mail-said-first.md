---
name: order-paid-mail-said-first
description: The window that asks before a payment is recorded says the buyer is told by e-mail, only when one will go: View Order, a submitted form's fee, the Orders list's bulk dialog, the API's customer_notice
module: order_paid_mail, order_payments_bulk
---

## Does Payment Received say that the buyer gets an e-mail?
- Yes, before it is pressed (#20019): the window on View Order, and that of Record an offline payment on a submitted form, end with "The buyer is told by e-mail." (`pg_order_paid_mail_line()`).
- Nothing is said when none goes: a marketplace order, an order without an address, a site without a sender address, or a press that records one part while another is still awaited.
- The symptom: #19391 made the press e-mail the buyer, and the window did not mention it.

## Who decides whether one goes?
- One reader, `pg_order_paid_mail_notice()`: the sending's own rules (`pg_order_paid_mail_amount()`, `pg_order_paid_mail_to()`), asked about the order as the record will leave it. The API's `customer_notice` is its answer. A new window asks it too, never a rule of its own.

## What does the bulk dialog say?
- `pg_order_payments_mail_text()`, on the Orders list and on Import Payments: every customer is told, "{var:1} of these {var:2} orders", or nobody.
- The run records a gift card part and the order's own payment one after the other, so an order waiting for both counts as told (`pg_order_payments_mails()`).

Tests: `tests/order_paid_mail_test.php`, `tests/order_payments_bulk_test.php`.

Related: docs/memory/commerce/order-paid-mail.md, docs/memory/commerce/orders-bulk-payment-received.md
