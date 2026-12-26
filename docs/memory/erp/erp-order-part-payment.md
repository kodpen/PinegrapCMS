---
name: erp-order-part-payment
description: An order whose bank transfer came only in part: what View Order, My Account and Print Order say, and what Payment Received asks
module: order_part_payment
---

## What does an order say when a receipt covers only a part of it?
- View Order's payment pill reads "Partially paid", the counter sale's word and pill (`pg_order_view_part_paid_pill()`), and its Payment card names "Received so far" and "Still to be paid" (#18673, PR #18934). Before, it read only "Awaiting bank transfer".
- My Account's order page (both layouts) carries a notice above the order with the same two amounts; Print Order names the rest beside the status.
- Amounts are in the order's own currency. What came in is `pg_order_erp_received()`, what is left while the order waits is `pg_order_cod_remainder()`: no second rule. Goods on a return invoice are not owed (`pg_order_erp_returned()`, #19390); once a return gave money back nothing is left (`commerce/return-refund-part-paid.md`).
- Only an `Offline Payment` order with something received; an order on the customer's account, a gift card shortfall and an order paid in full read as before.

## What does Payment Received do with the rest?
- Its question names what came in, what is still to be paid, and that the invoice stays open for the rest until a receipt is recorded. It marks the order paid and writes nothing in the ERP.
- Afterwards the pill reads "Paid" and the Payment card still names "Received so far" and "Open on the invoice". My Account shows no notice then: the shop has said the order is paid.
- The open amount carries a Record a Receipt link for who may record one (`erp_can_record_receipt()`), and the save returns to the order. The receipt that closes the invoice takes the open amount away; the order keeps its paid date and the steps of a paid order do not run a second time (`pg_order_mark_paid()` writes only while `paid_at` is 0).

## And a cancelled order?
- The Payment card names only what came in; there is no payment pill and nothing is asked of the customer. What came in is owed back in full: `commerce/order-cancel-deposit-owed.md`.

## Do the order lists and the customer's order view say it?
- Yes: the Payment pill of All Orders and of a contact's orders, the list's search and the status text of the designer's Order View widget and the printed order summary read "Partially paid" (#18944, PR #20247). Before, they read "Awaiting bank transfer" or "Awaiting Payment".
- A list reads the receipts and returns of all its rows in one query (`pg_order_part_payments()`), never one a row. The search asks the same rule in SQL (`pg_order_part_payment_unmarked_sql()`): the two are changed together.
- Left as they are, because still true: the second Status pill "Awaiting Payment" of the lists, the Awaiting Payment filter, and the REST API's `payment.awaiting_payment`.

## How is it checked?
- `tests/order_part_payment_test.php`, `tests/order_summary_sheet_test.php`.

Related: docs/memory/erp/erp-awaiting-transfer-orders.md, docs/memory/commerce/counter-sale-order-screen.md, docs/memory/commerce/cash-on-delivery.md
