---
name: event-check-in-awaiting-payment
description: Ticket check-in marks a ticket whose order awaits its payment (#20509): the list, the answer to a code, the file, the API's order_awaiting_payment; check-in is as before
module: event_check_in, event_check_in_list
---

## Is the door told that a ticket's order is not paid?
- Yes (PR #20534): a gray "Awaiting Payment" pill beside the guest in the list of Ticket check-in (`event_check_in.php`) and on the answer to a scanned or typed code, and the last column, "Payment", of its CSV and Excel file. Before, the door saw nothing and the office found the open amount days later (#20509).
- Architect (channel message 8057): a mark only. No question, no lock, no colour that reads as a refusal; a ticket goes out before the payment, and that stays. It says neither the amount nor the way of payment; whoever may open the screen sees it, no new right.
- Gray, because amber on the answer card already means "Already checked in" and rose a refusal. The words are the Orders list's pill (`Awaiting Payment`); the key `Awaiting payment` is a filter's name and reads wrong as a mark in Turkish.

## Which code reads it?
- `pg_check_in_awaiting_payment($ticket)` in `includes/fn/event_check_in_list.php`: true, false, or null. It asks `pg_order_awaiting_payment()`, the reader of View Order, the Orders list and the API's order; the door has no rule of its own.
- `pg_check_in_payment_columns_sql()` are its columns, added to the statement that reads the tickets (LEFT JOIN `orders`): no query a row. A new screen that lists tickets adds them and calls the function.
- `pg_check_in_awaiting_text($ticket)` gives the words or ''. The row (`pg_check_in_row_out()`) and the answers that name the guest (valid, used, other event) carry them as `awaiting`.

## What does the API answer?
- `order_awaiting_payment` on `EventTicket` (`GET /calendars/events/{id}/tickets`, its MCP tool and the OpenAPI text come from the same schema).
- null: not told (a void ticket, an order that is gone). false: no payment is awaited, which is not "money came": an order with nothing to pay is false too.
- The `ticket.checked_in` webhook does not carry it.

## What does it say for the unusual order?
- Partly paid: marked until the payment is recorded whole; also the part gift cards left open (`gift_card_short`).
- Nothing to pay (total 0): no mark.
- A payment its service still holds, a card not charged yet, payment on delivery, an order on the customer's account: marked while `paid_at` is 0, as the Orders list's Awaiting Payment.
- A bank transfer from before the store recorded payments (`pg_transfer_payment_unknown()`): no mark, nobody knows.
- Cancelled or returned: "Voided" alone.
- A booking's deposit is an order of its own: its ticket, if its product gives one, follows the deposit's payment, not the rest of the booking's price.
- Ticket passed on: marked beside the new guest's name; the order is what awaits. Series ticket: marked on every date until paid.
- A counter sale (Create Order) stores no payment method, so it is never marked; what its Payment card calls "Unpaid" comes from the ERP's receipts (`pg_order_view_counter_payment()`), which this does not read.
- Payment recorded while the list is open: the refresh button reads it again; a row redrawn after a check-in or undo shows the state of now.

Tests: `tests/event_check_in_awaiting_payment_test.php`, `tests/event_check_in_door_test.php` (the script).

Related: docs/memory/commerce/event-check-in-list.md, docs/memory/commerce/event-tickets-api.md, docs/memory/commerce/event-tickets-check-in.md
