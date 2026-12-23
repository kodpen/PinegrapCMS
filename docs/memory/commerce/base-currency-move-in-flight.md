---
name: base-currency-move-in-flight
description: An order priced before a move to another base currency and completed after it (BC2b) keeps the old code and the move's rate; how it is told, which orders keep what they have, what stays open
module: base_move_in_flight
---

## Which orders does it hold for?
- One whose amounts were written in the old base and that completes after the move began. The job leaves it out: its order date is later than the move (`base-currency-move-orders.md`).
- It gets the old code and the move's rate while it completes, never later from the job. A payment already started is not stopped; a new submit is held until the prices are converted (`base-currency-move-sale-places.md`).

## How is it told from an order of the new base?
Never by a date or by "a payment was started": by what the completing request holds (`includes/fn/base_move_in_flight.php`, pure functions).

| Way | What tells it | Where it is written |
|---|---|---|
| a request that began before the new base was saved | its `BASE_CURRENCY_CODE` is still the old one | `pg_order_complete()`, in the completing UPDATE |
| the payment service's message | the currency it names, for the order's own payment and whole total | `pg_payment_callback_receive()`, before the message is compared with the order |
| the visitor back from a payment page | `currency` in the driver's state, which `pg_payment_call()` adds at `authorize` | `pg_payment_call()`, once the driver took the payment |

- The driver of a return reads the order in the asked currency; without it Stripe and PayPal refused a payment already taken, and a message ended as "not for its own payment" with the order left incomplete.
- A cart the job marked with the old code, whose payment was asked in the new base (started between the save and the job), is put back to the new code, rate 1.
- A finished move still counts for a message and a return: the job may be faster than the shopper. For the request's own base it counts only when it ended after the request began, so an old record says nothing of a base set back by hand.

## Which base is its commission in?
- The new one: `pg_order_complete_commission()` gives `pg_order_commission_base()` the move's new code when the request is of the old base (`pg_base_move_old_request()`), for the commission and the recurring commission profile (5.00 at 0.8 is 4.00). The visit's total is counted the same way.

## What does it cost a shop that does not move?
- One read of the record (`pg_base_move_read()`, a primary key) for each `pg_order_complete()`; measured 90 to 91 queries. A message or a return asks nothing while the payment's currency is the order's.

## Which orders keep what they have?
- A renewal (`renewal` in the context), a counter sale and an API order (`pg_local_order_complete()`), a marketplace order (written complete), and an order that names the old or the new base. A market's in a third currency has a rule of its own (`base-currency-move-priced-before.md`).

## And a market's order, an open preview?
- `base-currency-move-priced-before.md`, with what is still open.

Tests: `tests/base_move_in_flight_test.php`.

Related: docs/memory/commerce/base-currency-move-orders.md, docs/memory/commerce/base-currency-move-job.md, docs/memory/commerce/payment-callback.md
