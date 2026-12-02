---
name: bug-hunt-areas-order-emails
description: The bug hunt of the e-mails an order sends its customer (2026-12-02): receipt (HTML and plain text), shipped, cancellation, refund and the set password link; what was fixed and read clean
---

## Which area was hunted?
- The e-mails an order sends to its customer: the receipt (`pg_order_complete_receipt()`, `get_order_receipt.php`, `get_order_receipt_in_plain_text.php`, `templates/order_receipt.php`), the shipped e-mail and its tracking link, the cancellation and refund e-mails, and the set password link of an account the order opened.
