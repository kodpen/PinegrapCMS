---
name: erp-auto-receipt-on-payment
description: The receipt a paid order writes by itself: when it runs, one receipt for one payment, its amount, account, till and rate, and what the order's ERP card says when none was written
module: order_auto_receipt
---

## When does a paid order write its receipt by itself?
- With Automatic receipts on (`erp-auto-receipts.md`) and the ERP on: when the order is marked paid (`pg_order_paid_steps()`) and at the end of every checkout and renewal that took the money (`pg_order_complete()`). Both call `pg_order_auto_receipt()` (`includes/fn/order_auto_receipt.php`); `includes/erp/auto_receipt_writer.php` writes it. Built for poll 449, #19813.
- It runs after the invoice the payment issues, so it closes that invoice. At a checkout and inside an open ERP transaction it waits for the end of the request; a payment rolled back there gets none.
- Nothing it meets refuses the payment. A refusal (locked books, nobody to credit) is one Site Log line.

## How is one payment kept to one receipt?
- `erp_order_payment_has_receipt()` is the one reader: money that stands on the order's invoice or was recorded for the order (`erp_cash_transactions.order_id`), less what went back. A gift card's part and a closed remainder do not count.
- It is asked under the order's invoicing lock, so a provider's message delivered twice writes one. The receipt that closes an invoice and marks its order paid, and the counter sale (`pg_local_order_complete()`), go through it too.
- Payment Received for many orders with a till: the person's till wins. `pg_order_auto_receipt_held()` holds the automatic one back for each order of the run, one without an invoice too, which the run names as having no receipt.
- A part that came with a receipt, then Payment Received: no second receipt; the rest stays open on the invoice, as the question says.

## What is in it?
- Amount: `orders.total`, which has the gift cards off. A part the cards left unpaid is added only for a transfer or a payment at the door; beside a provider's payment nothing on the order says how it came, so its receipt is recorded by hand.
- Account: the invoice's, else the one it would find or open. Till: `erp_auto_receipt_till()`. Rate: the order's own, or for a payment on a later day that day's recorded rate.
- `order_id` is the order, `created_by` 0, the description the order number and the provider's payment id. `erp_auto_receipts_of_order()` finds them again.

## What does an invoice issued later do?
- `erp_auto_receipt_tie()`, called for every invoice made from an order, ties those receipts to it and tells the connected accounting service of the payment. A receipt a person wrote is not tied by it.

## Which orders get none?
- A counter sale, a marketplace order, one on the customer's account, one invoiced outside or placed before the books start, one with no payment method.
- With foreign currencies off, an order in another currency only once it has an invoice.

## What does the order's ERP card say?
- `erp_auto_receipt_card_note()`: no till named, or the till deleted, taken off or in another currency, with Choose the till and Record a Receipt; and when Payment Received was taken back, that the receipt still stands; not for a counter sale whose receipts cover its total (`erp_auto_receipt_waits_again()`); and for an order freed from a cancelled invoice of several orders, no receipt.

## What is known and left?
- Bank transfer or payment at the door is read from today's text message switch (`pg_order_is_cod()`): an order placed before it was flipped goes to the other method's till.
- A provider's commission and its payout to the bank are a transfer and an expense by hand.
- A refund or a cancel takes it back: [[erp-auto-receipt-taken-back]].

Tests: `tests/erp_auto_receipt_writer_test.php`, `tests/order_payments_bulk_test.php`.

Related: docs/memory/erp/erp-auto-receipts.md, docs/memory/erp/erp-invoice-settlement.md, docs/memory/commerce/orders-bulk-payment-received.md
