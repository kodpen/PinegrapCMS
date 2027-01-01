---
name: booking-cancel-deposit-order
description: The unpaid deposit order of a cancelled booking (#22845): when it is cancelled too, "Also cancel the unpaid order" in Edit Booking, which orders stay, what the lists say
module: booking_cancel_order
---

## What happens to a booking's unpaid deposit order when the booking is cancelled?
- Architect (2026-12-28, #22845): it is cancelled together with the booking when the deposit is all it holds, by the one function of any order cancel. The mirror of "Also cancel the booking" ([[booking-deposit-given-back]]).
- Before (#22864): it stayed open, so the customer could still pay for a booking that was gone and the accounting listed it to be invoiced.
- An order with other goods, with an invoice (here or outside) or with any money on it stays. A paid deposit stays as decided before.

## Where does the rule stand?
- In `pg_booking_changed($id, 'cancelled')` alone, before the event and the message: Edit Booking, the agenda, the customer's page, My bookings, the API, MCP and the assistant's card all pass it. The erasure of a person cancels by its own UPDATE and calls `pg_booking_cancel_order_end()` itself.
- `pg_booking_cancel_order_kind()` (pure) decides: `goes`, or stays as `paid`, `paying` (a payment on its way), `invoice`, `goods` (more than one line), `shared` (another booking that stands rests on it). It is read again under `pg_order_cancel_lock()`, so one paid meanwhile is left.
- The cancel is `process_order_cancellation()` with `unpaid_only`, no refund tried, the reason "The booking was cancelled: …".
- A new road that cancels a booking calls `pg_booking_changed()`; it needs nothing else.

## Which orders are left without a word?
- One never placed (`incomplete`, a hold given back or run out): it stands in no list, and its payment is refused or only recorded.
- One already cancelled: the order's own cancel that takes its booking along ends nothing twice.

## What do staff see?
- Edit Booking, under "Reason for cancelling": the switch "Also cancel the unpaid order", on at first; for an order that stays, the line that says why. A refused save keeps the switch as it was left. The order is named by the reader's right ([[workspace-change-warning-by-right]]); the log names both numbers.
- An order waiting for an offline payment goes too; the switch's line says the money may already be on its way.
- An order that stays carries the pill "Booking cancelled" in Orders, a contact's orders and Orders without an invoice (`pg_booking_cancel_order_marks()`, one query a page).
- The API and the assistant have no such switch: the order goes, and the assistant's card says so before.

## What does the customer read?
- `booking_manage.php` says it in the cancel question, "Its unpaid order is cancelled too.", or that the order stays and whom to ask.
- One message: the booking's own, with "Its unpaid order was cancelled too."; the order's cancellation e-mail is left out. Where no booking e-mail goes (profile off), the order's own goes as for any order.

## What if money arrives while the booking is cancelled?
- Whichever is written first stands: an order paid by then stays, a booking cancelled by then gets the payment recorded. A cancel between the payment's read and its write of the booking is written again (`pg_booking_deposit_mark_again()`, #23917); before, the booking kept "Deposit not paid" beside a paid order.

## What if money arrives after the cancel?
- It is recorded on the cancelled order and on the booking (`record` of `pg_booking_deposit_outcome()`), never books again, and the order shows money to give back ([[booking-deposit-late-payment]]).
- A cancelled booking is never set back (`pg_booking_can_move()`): the same hour is booked again with an order of its own. Restoring the order on its own screen does not bring the booking back ([[order-restore]]), and the lists then mark it.

Tests: `tests/booking_cancel_order_test.php`.

Related: docs/memory/commerce/booking-deposit-given-back.md, docs/memory/commerce/booking-deposits.md, docs/memory/commerce/order-cancellation-flow.md
