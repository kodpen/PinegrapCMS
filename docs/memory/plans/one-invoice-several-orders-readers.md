---
name: one-invoice-several-orders-readers
description: Plan one-invoice-several-orders, steps OI2-OI9: the files each reader step converts, what every step proves, the door's screen in words
---

## What does every reader step do?
- It greps its files for an invoice's `order_id` and for `erp_invoice_id`, and turns each read into a call of `includes/erp/invoice_orders.php`. The PR lists each read under its question: typed? which orders? this order's invoice? this line's order?
- A read wrong for several orders is put right; one that cannot be (a paper for one order alone) refuses with a sentence and never picks the first order.
- Tests, red first, for the pure parts. On a sandbox the step makes a combined invoice with `erp_invoice_from_orders()` (three orders, one with shipping) and walks its group; an invoice of one order and a typed one read as before.

## Which files has each step?
- OI2 stock: `erp/order_bridge.php`, `erp/stock.php`, `erp/stock_plan.php`, `erp/api_stock.php`, `erp/order_profit.php`, `erp/books_start.php`.
- OI3 money: `erp/settlement.php`, `erp/auto_receipt_writer.php`, `erp/api_allocations.php`, `erp/over_allocated.php`, `erp/late_fee.php`, `erp/order_exchange_money.php`, `erp/credit_paid_orders.php`, `erp/open_deposits.php`, `erp/held_money.php`, `erp/bank_import.php`, `erp/aging.php`, `erp/order_credit_tie.php`, `workspace/change_erp_payment.php`, `fn/order_payments_bulk.php`, `fn/order_part_payment.php`, `fn/order_paid_mail.php`, `fn/cash_rounding.php`.
- OI4 returns and cancel: `erp/returns.php`, `erp/return_unsent.php`, `erp/refund_elsewhere.php`, `erp/refund_cover.php`, `erp/order_refund.php`, `fn/returns.php`, `fn/return_tickets.php`, `fn/shipment_correction.php`, `view_return.php`.
- OI5 screens, print, mail: `edit_erp_invoice.php`, `edit_erp_invoice_draft.php`, `erp_invoices.php`, `add_erp_invoice.php`, `add_erp_manual_invoice.php`, `erp/document.php`, `erp/mail.php`, `erp/invoice_manual.php`, `erp/invoice_search.php`, `erp/invoice_recurring.php`, `erp/order_flow.php`, `erp/files.php`, `erp/storefront.php`, `erp/india_papers.php`, `erp/accountant.php`, `erp/export.php`, `fn/order_summary_sheet.php`, `fn/order_search.php`.
- OI6 delivery notes: `erp/waybills.php`, `add_erp_waybill.php`, `erp/invoice_ship_date.php`.
- OI7 e-documents: `erp/edoc/parasut.php`, `erp/edoc/isbasi.php`, `fn/parasut.php`, `workspace/change_order_parasut.php`. The worker reads each provider's reference before it writes.
- OI8 the rest: `erp/api_resources.php`, `erp/api_documents.php`, `erp/events.php`, `api/outbound/orders.php`, `api/outbound/invoice_push.php`, `fn/accounting_sync_xero.php`, `fn/accounting_sync_quickbooks.php`, `fn/accounting_sync_payout.php`, `fn/privacy_vat_ids.php`, `fn/privacy_export.php`, `local_sale.php`, `fn/local_order.php`. The API's invoice gets `order_ids` beside `order_id` (0 on a combined one); webhooks the same.
- Paths are under `pinegrap/includes/`, a bare name at the root. The lists are a grep of 2026-12-30: an unlisted reader a step meets in its group is its own.

## What is the door? (OI9)
- Orders without an Invoice (`erp_orders_to_invoice.php`): the bulk bar gets "One invoice for the selected orders" beside "Invoiced outside Pinegrap", for who may write in the ERP.
- A press opens a review, built as the Orders list's bulk "Payment Received" (`commerce/orders-bulk-payment-received.md`): the orders that will stand on the invoice (number, day, total), the refused ones with their reasons, the sum, the issue day (today), the series, then "Write the invoice". Nothing is written before that press.
- After it: a notice with the invoice's number, linked; the orders leave the list.
- A source test lists the files that may still name `erp_invoices.order_id`; a new one fails it.
- Screen check in both themes, the review's speed measured; the walk of a café's month: four orders, one invoice, part payment, full payment, one line returned, a second month's invoice cancelled.
- PR body: `[NEW] Added one invoice for several orders of an account, from Orders without an Invoice.`
