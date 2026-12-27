---
name: orders-bulk-payment-received
description: Payment Received for many selected orders on the Orders list (bulk bar): which orders it takes, the review before it records, the till, date and receipts with the ERP on, what one failure does
module: order_payments_bulk
---

## How are the payments of many orders recorded at once?
- Orders list, bulk bar: Payment Received. A carrier that collected on delivery, or a bank statement with many transfers, pays for many orders in one go; before (#19402) each order was opened and its own Payment Received pressed.
- The dialog first asks the server what the selection holds and writes nothing: how many orders wait, their sum by currency (never one sum over two currencies), and which orders are left alone, by reason and number.
- Left alone too: an order waiting for PayPal, Stripe or a card nobody charged (`service`). That money comes from no carrier or bank; its own screen words and records it.
- At most 500 orders a run (`pg_order_payments_max()`).
- The confirm sends the orders with the amounts that were shown. An order that was paid, cancelled or changed in amount meanwhile is left alone and named; without an invoice its total is compared again under its lock, as the payment is written.

## What is recorded on each order?
- What its own Payment Received records, through the same function (`pg_order_record_payment()`): the paid date, the Site Log line, the invoice issued on payment, the buyer's e-mail, the audit line. There is no second rule.
- A part the gift cards left unpaid and the order's own payment are two presses on the order screen; the run makes both.
- One function records one order, `pg_order_payments_record_one()`, and one the list, `pg_order_payments_record()`; a carrier's list read from a file calls the same two.
- An order that fails is named with its reason and the ones after it are still recorded.

## What happens with the ERP on?
- One active till and one date for the whole list; each order's open invoice gets its own receipt over what it is short of. A viewer who may not record receipts (`erp_can_record_receipt()`) is asked for neither, and only the orders are marked, as on the order screen.
- A till holds one currency: an order in another one is left alone and named, never written into the till at a rate.
- The receipt carries the order (`erp_cash_transactions.order_id`), so whoever records receipts later finds the one that is there.
- An order whose invoice is open: the mark and its receipt are one transaction, so a refused receipt leaves the order waiting.
- An order whose invoice the payment itself issues (ERP settings, "Is issued on its own once the order is paid") is marked first; a receipt refused then is named beside the recorded payment.
- No open invoice: marked paid without a receipt, and named. A shop with no active till is not asked for one and gets no receipts.

## How does the carrier's one sum on the bank statement find these receipts?
- A statement line matches one till movement of exactly its amount (`erp/erp-bank-statement-matching.md`), never a sum of receipts: written straight into the bank's till, they leave the line open.
- So the receipts go into a till kept for the carrier, and one Transfer of the sum goes to the bank: the line matches the transfer. The dialog says so. Tried with a statement file: the line is matched.
- A fee the carrier kept: `orders-bulk-payment-fee.md`.

## Can an application do this?
- One order at a time: `POST /orders/{id}/payment` (`amount` is optional; another one than the order waits for is 409 `amount_mismatch`, compared under the order's cancel lock). No route takes many. With the ERP on, `POST /erp/receipts` closes one invoice at a time, and an Offline Payment order is marked paid by it.

Tests: `tests/order_payments_bulk_test.php`.

Related: docs/memory/commerce/orders-bulk-payment-fee.md, docs/memory/commerce/orders-list-bulk-actions.md, docs/memory/commerce/cash-on-delivery.md, docs/memory/commerce/order-paid-mail.md, docs/memory/erp/erp-bank-statement-matching.md
