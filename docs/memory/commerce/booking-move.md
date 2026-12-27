---
name: booking-move
description: The shop moves one booking in time or hands it to another staff member on Edit Booking ("Move or hand over"): who may, which times, the one UPDATE under both locks, the customer's mail tick
module: booking_move
---

## What does "Move or hand over" do?
- `edit_booking.php?id=<id>&move=1`: another staff member who gives the booking's service, another day or time, or both. The booking keeps its id, status, customer, notes, source, deposit order and paid mark.
- Offered for a requested or confirmed booking that has not started and whose service still exists (`pg_booking_move_open()`); a service switched off for new bookings does not stop it. The new end follows the service's length as it is now.

## Who may be chosen?
- `pg_booking_move_targets()`: `pg_booking_offered_staff()` with the viewer's scope, kept to those who give the service, the present member first. A member who sees only their own bookings gets themselves alone, so they move in time and hand none over; a forged `staff_id` is refused by the same list.
- A service nobody takes has one target, "No staff member", drawn as text. A member who takes no bookings any more is no target; their booking shows a notice on Edit Booking (`pg_booking_move_member_gone()`, viewers of every booking only).

## Which times are free?
- `pg_booking_move_slots()`: the agenda's (`pg_booking_agenda_free_slots()`), whose last argument leaves the booking's own row out of the busy ones. No visitor's lead time or horizon. The own start is left out while the member stays the same; with another member it is offered whenever they are free then, also off their steps (#20250).

## How is it written?
- `pg_booking_move()` is the one function for every caller: the refusal (`closed`, `staff`, `time`, `taken`), then `pg_booking_move_write()`: the locks of both members (lower id first), the overlap check without the own row, one UPDATE of staff, start, end and slot `WHERE` id, status, start and staff as read; 1062 is `taken`, 0 rows `changed`.
- Then the audit line (type `booking`, the staff member and times that changed) and `pg_booking_changed($id, 'rescheduled', $tell, $booking)`, whose event says where the booking stood (`api/api-booking-move.md`). The Site Log line names who is signed in; the API passes its owner's name. With "Tell the customer" unticked the event `booking.rescheduled` is still announced; only the mail and text stay out. Calendars and reminders read the row.
- "Tell the customer" is drawn ticked, and its help names what goes: e-mail, text message, both, or nothing, then with a link to Settings › Bookings › Messages; the cancel field on Edit Booking too (`pg_booking_message_ways_now()`, `pg_booking_message_ahead_text()`, #20235, #20197). The first move makes the site's moved-booking e-mail: [[booking-mail-profiles]].
- The form carries `updated_at`: a stale one answers "changed meanwhile" and stays on the step, member, day, time and tick kept in the address (`pg_booking_move_url()`).

- What was really made is said after the change: [[booking-untold-customer]].

## How is the step drawn?
- `pg_booking_move_step_html()`: a GET form for member and day (a change reloads; without script a button "Show free times"), the times as radio buttons in a wrapping `pg-seg`. New booking draws its times as a select.

- A time that would change the room names the new one, and the notice after the move says from which to which (`ui/booking-agenda-rooms.md`).

## What is not offered?
- Handing over all of a member's bookings in one action: the second choice of poll 402, not taken (`workflow/decisions-made-product-323.md`).
- A change of the service; a move of a cancelled, done or no-show booking or of a hold.
- A move by dragging on the Workspace calendar: refused as before (`workspace/workspace-bookings.md`).

Test: `tests/booking_move_test.php`.

Related: docs/memory/api/api-booking-move.md, docs/memory/commerce/booking-manage.md, docs/memory/ui/booking-agenda.md, docs/memory/commerce/booking-disabled-staff.md
