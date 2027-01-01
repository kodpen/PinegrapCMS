---
name: order-return-on-account
description: A return of an unpaid order put on the customer's account: no refund, enter 0, the return invoice is the credit; what staff and the customer read
module: returns
---

## How are goods of an unpaid order on the account credited?
- By the return invoice, not by a refund. The Payment Refund card says there is no money to give back and to enter 0; the return invoice then opens with the same lines. Not invoiced yet: issue the invoice first (`on_account` of `pg_return_refund_plan()`, `pg_return_refund_waiting_text()`, #20422).
- Before, it told staff to press Payment Received on the order, for money that had not come.

## What if the return invoice is not written at once?
- View Order's "Return or cancellation" step asks for it until the goods stand on a return invoice, and the form opens with them alone (`erp_order_returned_unpaid()`, `erp_order_credit_open()`, `includes/erp/refund_cover.php`, #23361). Before, once the form was left the card said "Every document is done." and the customer still owed the goods they had sent back.

- A return invoice for a part of a unit (nine wet bags of a pallet, 0.1364) settles that unit: staff typed what the customer is given (`erp_order_credit_units()`, #24240). Before, the step went on asking, said that no return invoice had been issued and opened the form with the other 0.8636, which would have credited the whole pallet. A second whole unit that came back is still asked for.
- Units taken off an unpaid counter sale by a refund of 0 are asked for the same way (`counter-sale-refund-by-lines.md`).

## What is read afterwards?
- `pg_return_without_money()`: refunded with 0, nothing refunded on the order, and the order on the account or its payment not arrived when the return was closed (`pg_return_closed_before_payment()`; paid later changes nothing). Staff read "No money was given back…" on the return, for a payment that "had not arrived in full": it may have come in part ([[return-refund-part-paid]]), the customer "Return closed" on the order page. Before, both read that the money had gone back.
- The stored status stays `refunded`; the API answers it. No refund e-mail goes out, as for every refund of 0.

## And once the customer paid the rest?
- A later return, and a cancellation, give back at most what was paid: the order's total less what its return invoices credited before the payment (`pg_order_credited_unpaid()`, `order-cancel-deposit-owed.md`). Before, the whole total was offered.

## What of an affiliate's commission?
- It stays as it is, as after a partial refund. All Commissions and Edit Commission mark the order "Order with a return invoice" (`order_returned` of `pg_commission_order_refund_sql()`, #24257), so whoever pays it sees that goods went back. Before, nothing was said: the badges read refunded money alone.

Tests: `tests/order_cancel_deposit_test.php`, `tests/produce_wholesaler_test.php`, `tests/erp_refund_cover_test.php`. Related: docs/memory/commerce/order-returns-refund.md, docs/memory/erp/erp-credit-limit-and-on-account.md
