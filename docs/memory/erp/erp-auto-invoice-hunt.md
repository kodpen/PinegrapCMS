---
name: erp-auto-invoice-hunt
description: The bug hunt of the automatic invoice from an order and its e-document: what was fixed, what read clean, what was left
---

## Which area was hunted?
- The automatic invoice (`pg_erp_auto_invoice()` in `includes/fn/ecommerce.php`, `erp_auto_invoice_*()` in `includes/erp/order_bridge.php`), its marketplace triggers and invoice push, and the e-document step that follows it.
