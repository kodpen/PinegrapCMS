---
name: assistant-booking-move
description: The assistants propose a booking's move or hand-over as a change card (staff_id, start_at, notify): free times they read, whose rights count, when the card is out of date, no undo
module: booking_move
---

## What does the card propose?
- An update of the kind `booking` (`includes/workspace/ai_agenda_kinds.php`): `staff_id` (the new staff member), `start_at` (the new time; the day alone for a whole-day service) or both, and `notify`, on when left out. Code: `includes/workspace/change_booking_move.php`.
- The card is headed by number, service, time and staff member; old and new stand side by side by name and as "from – to" times. `ws_booking_move_fill()` always puts "Tell the customer" on it.
- While the tick is on it says how the customer is told (`ws_booking_move_warning()`): by e-mail, text message, both, or that no message reaches them; it asks `pg_booking_message_ways_now()`, as Edit Booking does. Apply asks with the same sentence.
- A status and a move are two changes; a reason goes with a cancellation only; a new booking takes no `notify`, and neither does a cancellation: its customer is always told.

## Whose rights count, and who writes?
- The person's who applies: `ws_booking_move_laid()` reads `pg_booking_move_targets()` with their agenda scope, at the proposal and again at Apply. A member who sees only their own bookings moves them in time and hands none over.
- `ws_booking_move_check()` asks `pg_booking_move_slots()` and `pg_booking_move_refusal()`; the write is `pg_booking_move()` (`commerce/booking-move.md`). The Site Log names who is signed in, over the API the person who applies.

## What if the booking or the time changed meanwhile?
- Time taken, booking cancelled or started, service gone: the card fails with the words of Edit Booking, nothing is written, nobody is mailed.
- Moved or handed over since: out of date. Each move field keeps service, staff member and start in `from_booking` (`ws_booking_move_state()`), so a card that names only the time is caught too. Confirmed since, or a new note: still applies.

## Can it be undone or applied under a leave?
- No. The customer was mailed, so moving back is a second move with its own mail, on a card of its own. The kind keeps `ask_always`, its fields are tier 3 and `ws_agent_undo_reverse()` gives nothing: it asks every time.

## How are the free times found?
- Claude: `GET /bookings/slots?booking=&day=`. Pinegrap AI: `read_module` kind `booking_times`, the same route run for the asker (`api_bookings_slots_for()`): `from` the day, `of_id` the booking, or `search` a service's id for a new one. Its starts are told in the site's zone (`ws_booking_move_times_told()`), as `start_at` takes them.
- A `datetime` field of any kind also takes a moment with its offset ("…Z") and keeps the site's local time (`ws_change_local_moment()`); of an hour the clocks repeat, the one the site would not read back is refused.
- Pinegrap AI gives both in one call (`fields`); given one field alone, a hand-over whose hour is taken waits for `start_at` (`ws_booking_move_half()`), `notify` alone waits for the move; beside a status it is refused at once (assistant-refused-field-leaves.md).

Test: `tests/workspace_change_booking_move_test.php`.

Related: docs/memory/api/api-booking-move.md, docs/memory/commerce/booking-move.md, docs/memory/workspace/pinegrap-ai-agenda-writes.md, docs/memory/workspace/workspace-change-moves.md
