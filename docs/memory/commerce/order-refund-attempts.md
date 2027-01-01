---
name: order-refund-attempts
description: The table order_refund_attempts: a refund is written down before the payment service is asked; its states, what an open attempt holds back, how an unclear one is settled
module: order_refund_attempts
---

## What is a refund attempt?
- One row of `order_refund_attempts`, committed by `pg_refund_attempt_start()` before the payment service is asked: View Order, a return, the cancellation's void, the API and MCP. A row that cannot be written stops the refund; nothing is sent.
- `attempt_key` is the refund's own name at the service (`payment-refund-result.md`); `amount` is in minor units of the order's currency.
- `details` (JSON) keeps what the booking needs, lines and gift cards among it: written by `pg_refund_attempt_details_text()`, read by `pg_refund_attempt_details()` and by nothing else, NULL once settled, but for the sum asked for where the service gave less (`asked`).
- States: asked, done, refused, unclear, checked (settled by a person). "asked" without an answer counts as unclear after 5 minutes (`pg_refund_attempt_is_unclear()`): the process ended in between.
- Orders refunded before the update have no row. Rows go with their order.

## What does an open attempt hold back?
- While one is asked or unclear, no door sends another refund, restores the order or voids it: the screen names the attempt, the API answers 409 `refund_unclear` with its id in `error.id`. There is no way past it but settling it.
- Nor is an exchange order made of any return of that order. What an exchange order holds of the money is never sent again (`pg_refund_attempt_to_send_again()`).
- What the return's lines gave stays until the refund is booked; a cancel of the order ends it (`order-cancel-access-ends.md`).
- The buyer reads the return as before the refund was asked for, not "Money refunded" (`pg_return_refund_unconfirmed()`).
- A cancellation goes through without the void; the attempt's outcome then sets its refund, also when the answer comes a moment later: the status is read again before booking, and the buyer gets the refund's e-mail. Gift cards a refused or unclear refund gives back expire with the cancelled order (`pg_order_refund_cards_cancelled()`, #24053).

## How is an unclear attempt settled?
- "Ask … Again" on View Order, and `job.php` (part `refund_attempts`, every 15 minutes, for 30 days): `pg_refund_attempt_ask()` asks what became of this one refund and never sends money. "None" is believed only an hour after it was sent.
- "I Checked: It Went Out" or "It Did Not", from the Manager role up; the only way for a service without `refund_result()`, whose attempt has no button to ask.
- Everything goes through `pg_refund_attempt_settle()`, once. Paid books what a refund answered at once books (`pg_order_refund_book()`, `pg_return_refund_book()`, `pg_refund_attempt_book_cancel()`) and ties the `order_refunds` row. Not paid puts back the gift cards held for it, and the return.
- A gift card used meanwhile stays; the others stop.

## What if the service gives back less than was asked?
- The sum it names is booked, kept on the attempt and told (`pg_order_refund_given()`, #24053); the rest can be refunded again. Before, the asked sum was booked. A return's refund does the same since #24095: [[order-returns-refund-given-less]]; its rest goes out with a second refund of the return: [[order-returns-refund-the-rest]].

## What of a refund the service accepted and that failed there later?
- `refund-came-back.md`.

## Who decided?
- `workflow/decisions-made-product-356.md`; the table: `workflow/decisions-made-schema-113.md`.

Screen: `includes/fn/order_refund_attempt_panel.php`. Tests: `tests/order_refund_attempts_test.php`. Related: docs/memory/commerce/payment-unclear-answers.md, docs/memory/commerce/order-returns-refund.md, docs/memory/api/api-refund-through-service.md
