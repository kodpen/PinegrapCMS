---
name: orders-bulk-payment-received
description: Payment Received for many selected orders on the Orders list (bulk bar): which orders it takes, the review before it records, the till, date and receipts with the ERP on, what one failure does
module: order_bulk
---

## How are the payments of many orders recorded at once?
- Orders list, bulk bar: Payment Received. A carrier that collected on delivery, or a bank statement with many transfers, pays for many orders in one go; before (#19402) each order was opened and its own Payment Received pressed.
- The dialog first asks the server what the selection holds and writes nothing: how many orders wait, their sum by currency (never one sum over two currencies), and which orders are left alone, by reason and number.
- The confirm sends the orders with the amounts that were shown. An order that was paid, cancelled or changed in amount meanwhile is left alone and named.

## What is recorded on each order?
- What its own Payment Received records, through the same function (`pg_order_record_payment()`): the paid date, the Site Log line, the invoice issued on payment, the buyer's e-mail, the audit line. There is no second rule.
- One function records one order, `pg_order_payments_record_one()`, and one the list, `pg_order_payments_record()`; a carrier's list read from a file calls the same two.
- An order that fails is named with its reason and the ones after it are still recorded.

## What happens with the ERP on?
- One active till and one date for the whole list; each order's open invoice gets its own receipt over what it is short of. A viewer who may not record receipts (`erp_can_record_receipt()`) is asked for neither, and only the orders are marked, as on the order screen.
- A till holds one currency: an order in another one is left alone and named, never written into the till at a rate.
- The receipt carries the order (`erp_cash_transactions.order_id`), so whoever records receipts later finds the one that is there.
- The order and its receipt are one transaction: a receipt that is refused leaves the order waiting.

Related: docs/memory/commerce/orders-list-bulk-actions.md, docs/memory/commerce/cash-on-delivery.md, docs/memory/commerce/order-paid-mail.md, docs/memory/erp/erp-bank-statement-matching.md
