---
name: erp-exchange-invoice-owed
description: What the ERP reads as owed on an exchange order's invoice before the return invoice: the unpaid difference, in bulk Payment Received, the late fee, My Invoices, the invoice e-mail, the forecast
module: order_payments_bulk
---

## What does the buyer owe on the invoice of an exchange order?
- The order's unpaid difference (`pg_order_short_asked()`), at most what the invoice is open by; nothing once it is paid. The return paid the rest.
- The books are not touched: the invoice stays open by the return's part until staff issue the return invoice and move the first receipt (`commerce/order-exchange-press.md`), so Invoices, Aging, the statement and the API's `open` keep the ledger's figure.
- `erp_exchange_orders_asked()` (`includes/erp/order_exchange_money.php`) gives the difference by order; only orders with `follows_kind` `exchange` have an entry.

## Which places read it?
- Payment Received for many orders and the carrier's or bank's file (`pg_order_payments_invoice_part()`): the amount shown and the receipt. The mark clears `gift_card_short`, so the part is read before it.
- The late payment fee and the held money it uses: the return's part is off from the day the order was made (`erp_exchange_invoice_reductions()`). A receipt moved to the invoice later is first that same part and is not counted twice.
- My Invoices: open amount, overdue total and balance. The invoice e-mail's "Amount due". The cash forecast. The amount the receipt form starts with, while the difference waits.
- The reminders read it through `erp_overdue_unpaid_documents()`.

## What did it do before (#22749)?
- An exchange of 18.00 with 4.00 to pay: the bulk run wrote a receipt of 18.00 into the till, the fee ran on 18.00, My Invoices and the e-mail asked for 18.00.

Tests: `tests/order_payments_bulk_test.php`, `tests/erp_order_paid_or_on_road_test.php`, `tests/order_short_asked_test.php`.

Related: docs/memory/erp/erp-exchange-receipt-follows.md, docs/memory/commerce/order-exchange-rest-told.md, docs/memory/erp/erp-order-paid-invoice-open.md, docs/memory/erp/erp-late-fee.md
