---
name: bug-hunt-areas-booking-agenda
description: The second bug hunt of the booking agenda (2026-12-05, PR #13780): view_bookings.php, edit_booking.php, includes/fn/booking_agenda.php; what it fixed, what read clean, what was left
module: booking_agenda
---

## What was the area?
- `includes/fn/booking_agenda.php`, `view_bookings.php`, `edit_booking.php`: the agenda views and periods, the status chips, who sees which staff member, the edit form's checks. The first hunt of these screens was #10399; the rules are in `ui/booking-agenda.md`.

## What did it fix? (PR #13780)
- A visitor's hold is written before the widget's details step, with no name, e-mail or phone. The edit screen asked for both on every save (and the name box was `required`), so Cancelled, the only move an expired hold offers, never saved. `pg_booking_agenda_change_errors()`: a booking without customer (`pg_booking_agenda_without_customer()`) kept or cancelled asks for neither; a typed address is still checked.
- A refused save of a cancelled, no-show or done booking put the stored name, e-mail, phone and notes back over the typed ones: the form posts no status field, and the screen waited for one. It now waits for `name`, which every form posts.
- Where the clock skips midnight (Santiago, Beirut), the week opened from that day started at 01:00 of its first day and left out bookings 00:00-01:00 there: `pg_booking_agenda_period()` builds the first day again from its date.

## What read clean?
- Scope: roles 0-2 every staff member, role-3 staff their own on the screens, the edit read (`pg_booking_agenda_scope_sql()`) and the new booking's offered staff; the staff filter; the chips and their default; the day and list periods and the ‹ › steps; the status moves and the expired hold; the write naming the status it moves from; cancel notes and events; the free-time check of a staff-made booking; the deposit facts.

## What was left, and why?
- Unticking every chip shows the default four again: an empty choice is the default by design (`pg_booking_agenda_status_filter()`).
- On a day the clock goes back, two free times with the same wall-clock label (01:00-01:30 twice) share one option key in New booking, so one is lost; only hours across the repeated hour meet it.
