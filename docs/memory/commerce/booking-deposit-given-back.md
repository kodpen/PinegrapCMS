---
name: booking-deposit-given-back
description: A booking whose deposit order was refunded or cancelled (#19474): Deposit refunded, Deposit partly refunded, Deposit order cancelled, and the switch "Also cancel the booking" on the order's cancel
module: booking_deposit_back
---

## What does a booking say once its deposit's order was refunded or cancelled?
- Architect (2026-12-24, #19474): the label tells the truth wherever the deposit is named, read from the order's own records, with no new column. Before, only `bookings.paid_at` was asked, so it read "Deposit paid" after the order was cancelled and refunded.
- `pg_booking_deposit_back($order)` alone decides (pure): `refunded` as `pg_order_refunded_in_full()` says, `cancelled` (a cancelled order whose money is still owed, or never came), `partly`, `unpaid` (Payment Received was taken back), else nothing. A restored order reads as before.
- `pg_booking_deposit_rows()` lays it on booking rows as `deposit_back`; the agenda, a booking's own reader and My bookings pass through it. A new reader of `bookings` must too, or it reads "Deposit paid".
- Both amounts stand beside a part refund, and beside "Deposit order cancelled" when a part went back before; gift card money counts in them, in the order's currency (`pg_booking_deposit_words()`).
- An order deleted later leaves its end as `booking_deposit_ended_<order id>` in `config_text` (`pg_booking_deposit_end_keep()`, #22671), or the booking read "Deposit paid" again.
- "Deposit awaiting refund" stays on a request until the whole refund is recorded; then the customer may cancel it again.
- API: `deposit_state` and `deposit_refunded` on a booking, `deposit_state` in `booking` of `GET /orders/{id}`. The booking e-mails name none.
- A deposit paid on arrival goes back at the counter: `pg_order_refund_way()` (`cash_on_delivery.php`) gives an empty method for it, as for a counter sale (#23113).

## Can staff cancel the booking together with the order?
- Yes, for a booking not yet begun: "Also cancel the booking", on at first, in View Order's cancel window, its refund window (only when the whole amount goes back), a row's Cancel Order and Cancel Selected on the orders list (one switch for all, with the count), and the Workspace (`cancel_booking` of the order kind: the drawer, and on a card when left out).
- `process_order_cancellation()` takes the answer as its last argument and runs `pg_booking_deposit_order_cancelled()` once. The booking is cancelled through the agenda's own write and announcement, so its time, e-mails, events and calendar follow.
- When no e-mail or text of that cancel was made (its profile switched off, no address), staff read "No message about the cancelled booking was sent to the customer: …" (`untold` of `pg_booking_deposit_order_cancelled()`, also in the API's `booking_note`, #20585): the order's own cancellation e-mail names no booking.
- A booking already begun is only named. Who may not open the booking gets no switch; a forged one is not obeyed.
- The Site API and MCP keep the booking; `cancel_booking: true` needs `bookings:write`. The answer says what became of it (`booking`, `booking_note`).

## What when nobody was asked?
- The unpaid order job, a marketplace, a flow or scheduled action that does not name `cancel_booking`, an API cancel without the parameter, a return refunded whole: the booking stays, and its staff member gets one bell line ([[booking-tells-staff]]).
- A refund made on the payment service's own screen is not written on the order, so the label stays "Deposit paid" until staff record it; the bell line goes all the same.

## What does a restore of the order do?
- It does not book the booking again: its time may be taken. Restore Order says so (`order-restore-says-missing.md`). `pg_booking_deposit_mark_paid()` called again changes nothing on a booking already marked paid.

Tests: `tests/booking_deposit_back_test.php`

Related: docs/memory/commerce/booking-deposits.md, docs/memory/commerce/booking-deposit-order-names-day.md, docs/memory/commerce/booking-deposit-refund-no-cancel.md, docs/memory/commerce/order-cancellation-flow.md
