---
name: booking-agenda
description: Booking agenda (view_bookings.php, edit_booking.php, #6231): views, who sees what, staff-made bookings, status moves, cancel reason, audit, search
module: booking_agenda
---

## What do the screens show?
- `view_bookings.php`: `?view=day|week|list` (week by default), `?date=` (else today), `?staff=<booking_staff id>` (-1: no staff member), `?resource=<id>` ([[booking-agenda-rooms]]), `?status[]=` chips. `pg_booking_agenda_period()` (pure): wall-clock days of the site zone, real start/end (a week over a clock change: 7 days ± 1 h), ‹ › dates: a day, the week from `pg_list_period_week_first_day()`, or the date's month for the list.
- Day and week draw a card per day, bookings from `pg_booking_agenda_rows()` laid out by `pg_booking_agenda_by_day()` on every day they touch (`booking-past-midnight.md`). The list view: the month's rows printed on the list table driver (`view_bookings`, browser mode). `.pg-bookings-week` columns may shrink (backend.src.css).
- Default chips: requested, confirmed, no-show, done; cancelled and held only when chosen (`pg_booking_agenda_status_filter()`).
- Menu: Calendars › Bookings, once a `booking_services` row exists and the viewer's scope is not false. Role 3 without calendar access: the Calendars row links to Bookings.

## Who sees what?
- `pg_booking_agenda_scope($role, $staff_id)`: roles 0-2 every staff member (null), a role-3 user with an enabled `booking_staff` row only their own (`staff_id`), anyone else nothing (false: 403). Screens, list action and search go through `pg_booking_agenda_user_scope()`; `edit_booking.php` reads the row with `pg_booking_agenda_scope_sql()` (another's is "not found").

## How is a staff-made booking written?
- A GET step chooses staff, service (only those the staff member gives) and the day; `pg_booking_agenda_free_slots()` runs `pg_booking_slots()` over the staff member's hours, other bookings and Workspace busy times (`pg_booking_agenda_ws_busy()`: own, department, company `ws_events`; read by `pg_booking_ws_ranges()`). No visitor's lead time or horizon. Starts: one service length apart, and the site's (`step_minutes`).
- The POST checks `pg_booking_agenda_check()` (staff gives the service, a time, a name, a valid e-mail or a phone), that the start is still offered, then `pg_booking_confirm()` with no id (source `panel`, status confirmed or requested): `'taken'` is "This time has just been taken".
- A choice change reloads; the typed details wait in sessionStorage `pg_booking_draft` (read once).
- "Move or hand over" of an existing booking: `commerce/booking-move.md`.

## How do status changes and cancels work?
- A change keeps the name and contact rule (`pg_booking_agenda_change_errors()`; not for a hold without details cancelled, #13780). The cancel reason shows with Cancelled chosen. Source label: `pg_booking_agenda_source_label()`.
- Moves: `pg_booking_agenda_moves_now()` = `pg_booking_can_move()` limited to confirmed/cancelled/no-show/done; a hold past `hold_until` only cancels; No-show/Done: `booking-agenda-start-rules.md`. A live hold confirmed here goes through `pg_booking_confirm()` with its id (stores the manage token).
- Other changes are one UPDATE `WHERE id AND status = <status read>` (`pg_booking_agenda_status_write()`, shared with the API); false: "changed meanwhile". A cancel writes `slot_at = NULL` in the same UPDATE and appends "Cancelled: <reason>" to the notes (`pg_booking_cancel_notes()`): there is no reason column.

## What goes into the audit trail?
- `pg_audit()` type `booking`, actions create / update / cancel, label `#id`, fields from `pg_booking_agenda_audit_fields()`: service, staff, start, end, status, source, `notes_length` and, where there are any, `resources`. Name, e-mail, phone and notes stay out (erasure). `audit_view.php` links the type to `edit_booking.php?id=`.

## How does the panel search find a booking?
- `includes/panel/search.php`: type `booking`, by name, service, e-mail, phone or number, the viewer's scope applied, holds left out (`workspace/workspace-record-kind-search.md`), sub line = time and e-mail.

Related: docs/memory/commerce/bookings-model.md
