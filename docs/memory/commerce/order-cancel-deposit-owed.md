---
name: order-cancel-deposit-owed
description: An order cancelled with a deposit on it owes the deposit back in full, marked paid or not: which receipts count, who reads the figure, what the cancel box says (#20688)
module: order_part_payment
---

## What does a cancelled order with a deposit owe?
- All that came in, less what was refunded, and never more than the order asked for: 463.50 of an order of 1,545.00 is owed back as 463.50 (architect, 2026-12-25, #20688). Before, it owed nothing while unmarked, with no flag and no banner, and the whole 1,545.00 once Payment Received was pressed.
- The cancel is flagged `manual_required`; nothing is refunded by itself. The money goes back by hand.

## Which money counts?
- `pg_order_cancel_received($order)` (`includes/fn/order_part_payment.php`), and `pg_order_cancel_received_sql()` in the sums: with the ERP on, an `Offline Payment` order not on the customer's account, or a counter sale whatever it was paid with.
- What is settled on the order's invoice, without gift cards, a closed remainder and a return's credit; plus receipts tied to the order (`erp_cash_transactions.order_id`) less what of them pays any invoice. The order card's "Cancel the invoice" step ties a receipt before it frees it, so the figure stays after it.
- A receipt in another currency counts at the rate of the day it came in, as the ERP card's Refund step counts it (`pg_order_cancel_foreign_sql()`, #24033); the invoice's rate where none is recorded, and for a counter sale. Before, 115.00 USD for 100.00 EUR owed 95.83.
- A receipt that was cancelled does not count.
- Goods credited on a return invoice before the payment were never paid for (`pg_order_credited_unpaid_sql()`, #22668): 111.96 asked, 30.00 of bottle deposits credited, 81.96 paid, 81.96 is owed back; before, 111.96.
- On the customer's account it is the smaller of its return invoices and the gap its receipts leave. Goods credited after the payment count only beyond what was refunded: refunded goods had been paid for (#23061): 354.87 marked paid with a receipt of 100.00, 38.97 returned and refunded, leaves 315.90; before, 276.93.
- With no receipt in the books, on account or not, it is the return invoices made by `paid_at`. There goods credited after the payment take nothing off. An unpaid order on account owes nothing.
- Null when the books name nothing: then `paid_at` decides, as before (`order-cancel-refunded-payment.md`).

## Who reads it?
- `pg_order_cancel_refund_owed()` and its SQL twin, so the order's Refund Pending banner, the orders list's card, the dashboards, the API, "Mark refund as processed", store credit and Restore name one figure; `pg_order_cancel_payment_plan()` through its `$received`.
- `pg_order_part_payment_received_sql($tied)`: the Payment card's "Received so far", the lists' pill and its search. 
- The cancel box: "$463.50 came in for this order and is owed back in full. It will NOT be refunded automatically. Send it back to the customer."
- A counter sale names no payment method: its deposit is flagged too, and the instruction says to give the amount back to the customer. One paid in full is not flagged. Its Payment card after the invoice is cancelled: `counter-sale-order-screen.md`.
- A counter sale that was invoiced and not paid in full owes nothing once its deposit pays another sale or its receipt was cancelled (`pg_order_cancel_nothing_left()`, #23104): cancelled for dearer cloth, its $300.00 on the new sale's invoice, it read "Refund Pending · $963.43", its whole total. The banner says "Nothing is left to give back". A transfer keeps its mark: `refund-money-used-elsewhere.md` asks there.

## What does it not know?
- A receipt whose allocation was removed by hand on the invoice's screen, or one that paid several invoices, is not tied when the invoice is cancelled: `paid_at` decides then.

## How is it checked?
- `tests/order_cancel_deposit_test.php` (the SQL over SQLite, the plan, the box's line).

Related: docs/memory/commerce/return-refund-part-paid.md, docs/memory/erp/erp-order-cancel-and-refund.md
