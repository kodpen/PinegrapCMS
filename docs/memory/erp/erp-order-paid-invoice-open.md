---
name: erp-order-paid-invoice-open
description: What My Invoices, the overdue figures and the invoice's payment method say of an order that is paid while its invoice waits for the receipt, and of an order paid at the door
module: cash_on_delivery
---

## What does My Invoices say of a paid order whose invoice is still open?
- Paid, with nothing open: the order has `paid_at` and no part its gift cards left unpaid (`gift_card_short`). The balance and the overdue total leave the open part out; the ledger still waits for the receipt.
- One reader decides it for the reminders and for My Invoices: `erp_overdue_unpaid_documents()` (`includes/erp/notify.php`).
- Before (#19218) the invoice read "43 days overdue" beside an order that read Paid.

## Which payment method does the invoice of an order paid at the door carry?
- `KAPIDAODEME` ("Cash on delivery"), from `erp_order_payment_method_code()`, for an order `pg_order_is_cod()` names (#19401). Invoices issued before keep `EFT/HAVALE`.

Related: docs/memory/commerce/cash-on-delivery.md, docs/memory/erp/erp-storefront-hunt.md, docs/memory/erp/erp-overdue-reminders.md
