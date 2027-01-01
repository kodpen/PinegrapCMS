---
name: order-returns-first-refund-ceiling
description: A return's first refund through the payment service gives at most what is left on the order once the ERP card paid some back by hand, and its question names that payment
module: returns, return_refund_less
---

## How much can a return's first refund through the payment service give?
- At most what is left on the order by `pg_order_refund_left()`, the measure of every other refund: of 93.30 with 65.00 paid back by hand, 28.30. Architect (2027-01-01, channel messages 14457 and 14458).
- Only through the service. A refund recorded as made another way is as before: no money goes out, and a payment by hand written first is its counterpart. Store credit is not held to it either.
- `pg_return_refund_plan()` carries `service_left` and `paid_by_hand` (null where the order's payment cannot go back through a service); `remaining` stays the figure of the other ways. `pg_return_refund_plan_for($plan, 'driver')` puts `service_left` in its place for the split and for "was it the last of the money".

## Which symptom did it fix?
- 93.30 paid, all of it paid back from the ERP card, then a return of 43.30: the service gave 43.30 more. With 21.65 by hand the order then read 50.00 left, not 28.35 (left open by #24179).
- 2026.4.10 has no return requests: not affected.

## What does a person read before the press?
- The payment may be this very refund, written first, and nothing on the order tells. So the ceiling alone does not stop 21.65 by hand and 43.30 through the service. Architect: a warning, no refusal.
- `pg_return_service_warning()` names the sum and says to record the refund as made another way if that payment is its record: on the Payment Refund card of View Return, first in the question of its button, on an assistant's card (`ws_return_service_warning()`). The question of the rest of a return says it too; its card has its own sentence.
- Above the ceiling `pg_return_service_refusal()`, inside `pg_return_rest_refusal()`, adds to cancel a payment recorded by mistake. The screen, the API (422 on `amount`, dry run too) and the assistant's card give this one sentence.
- Nothing left for the service: View Return does not offer it and opens on "Record a refund made another way".
- Only the sum is named, never the till, the account or the document.

## What does the API say?
- `paid_back_by_hand` beside `refund_suggested`, on one return that can be refunded and in a refund's rehearsal: 0 for none, null where no service can be asked. The assistant's read of a return has it too.

## What is left after it?
- A payment before a first refund through the service that asked the ceiling reads as other money, as before any refund that asks it: 28.35. Before a recorded one (`return_manual`) it reads as its counterpart: 50.00.
- That it asked is kept with its attempt, settled too: `"ceiling":true` in `order_refund_attempts.details` (`erp_paid_back_refunds()` reads it).

## What does an older order say?
- A refund through the service sent before this has no such mark and reads as it did: a payment staff wrote before it is its record. Nothing to put right.
- Without the mark (tried on a sandbox): 43.30 written by hand as the record, then 43.30 by the service, and the till's catch-up wrote a second payment out of 43.30 and moved the account.

## What is left?
- Store credit for a return asks no ceiling: with everything paid back by hand it can still be given (seen on a sandbox, 2027-01-01).
- "Total after refund" on View Order and on the customer's page takes off the order's own refunds alone; View Order names the payment by hand beside it.

Tests: `tests/return_refund_less_test.php`, `tests/returns_without_goods_test.php`, `tests/order_refund_paid_back_test.php`, `tests/api_returns_test.php`. Tried on a sandbox over a stand-in of Stripe (confirmed 1, 2027-01-01).

Related: docs/memory/commerce/order-refund-after-erp-paid-back.md, docs/memory/commerce/order-returns-refund-the-rest.md
