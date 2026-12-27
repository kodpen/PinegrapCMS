---
name: assistant-chains-census-bookings
description: Census of assistant chains, bookings and site events: confirm, move, cancel, the mail, the calendar, the deposit's refund; the functions, their refusals and what the kinds lack
---

Read in code on 2026-12-26, not tried: findings, not rules.

## What holds for every line?
- Screen `edit_booking.php`: its POST branch is inline and redirects, but every part it calls stands without it. Right: `pg_booking_agenda_user_scope()` (`includes/fn/booking_agenda.php`): roles 0 to 2 every booking, role 3 their own as staff. The kind `booking` asks the same (`ws_ai_agenda_allowed()`).
- Kind `booking` (`includes/workspace/ai_agenda_kinds.php`): actions `create`, `update`, `email`; `ask_always`; tier 3. Writer `ws_change_write_booking()`.
- Only the screen compares `updated_at` (`pg_booking_agenda_form_stale()`) and says whether a message went out.
- No calendar entry is written: the Work Calendar and the Google or Outlook sync read confirmed bookings (`pg_booking_calendar_items()`). A chain needs no calendar step.

## Confirm?
- `pg_booking_agenda_moves_now()`, `pg_booking_agenda_status_write()` (returns bool), `pg_booking_agenda_audit()`, `pg_booking_agenda_move_announce()`; a held one through `pg_booking_confirm()` (`includes/fn/bookings.php`). `pg_booking_agenda_status_write()` alone checks no move, writes no audit line and mails nobody.
- Refuses: a status that cannot follow, a time taken meanwhile (database error 1062). It does not ask whether the deposit was paid.
- Sends event `booking.confirmed`, the e-mail when its campaign profile is on, the SMS when switched on. Way back: cancel only.
- Kind: there (`status` = confirmed).

## Move?
- `pg_booking_move()` (`includes/fn/booking_move.php`) checks, locks, writes, logs and tells by itself; answers ok, closed, staff, time, taken, changed or error. The caller gives the staff it may choose (`pg_booking_move_targets()`).
- Only a requested or confirmed booking that has not begun. Way back: move again while the old time is free.
- Kind: there (`staff_id`, `start_at`, `notify`) through `ws_booking_move_write()`, the same function. A move and a status are two changes.

## Cancel?
- The functions of Confirm; the reason goes to the notes (`pg_booking_cancel_notes()`). Event `booking.cancelled`; the customer is told until the booking's end (`pg_booking_cancel_tells_customer()`). No way back, no quiet cancel. A request is declined by cancelling it.
- Kind: there (`status` = cancelled, `reason`).
- It touches neither the order nor the money.

## Refund of what was paid?
- The deposit is an order's payment: the booking screen only links to the order, and the refund is View Order's.
- Cancelling that order may cancel the booking: `pg_booking_deposit_order_cancelled()` (`includes/fn/booking_deposit_back.php`), field `cancel_booking` of the `order` kind. The customer is then told, and a booking step after it has nothing left to do: it must count as done.
- A refund without a cancel leaves the booking and tells the staff (`pg_booking_deposit_order_refunded()`).
- A chain cancels and refunds: [[assistant-chain-booking]].

## The mail again?
- "Send the link again": `pg_booking_link_again_send($id, $now)` (`includes/fn/booking_link_again.php`), answers sent, closed, no_mail or failed. It does not ask the person's scope: the caller does. Kind: there (`email`).

## No-show and Done?
- Kind: there, from the booking's start. No-show tells nobody; Done announces `booking.completed`.

## Site events (another record)?
- `edit_calendar_event.php` and `add_calendar_event.php` save inline. Kind `calendar_event`, right `calendars`: create, update, delete.
- The screen can notify the people who reserved (`pg_calendar_event_notice_send()`, `includes/fn/calendar_event_notice.php`) on a delete or a move; the kind notifies nobody.
- Cancelling one date of a series: `pg_calendar_event_date_remove()` (`includes/fn/calendar_event_remove.php`). No kind.

Related: docs/memory/workspace/assistant-chains-census.md, docs/memory/workspace/assistant-booking-move.md
