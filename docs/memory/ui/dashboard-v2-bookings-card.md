---
name: dashboard-v2-bookings-card
description: New dashboard Bookings card (DG9): the agenda's scope and readiness as its gate, today's bookings (six, from the first not over), the requested count from today on, tags and links
---

## Where is it?
- Card id `bookings`, title "Bookings", `bi-calendar-check`, category Team after Calendars, width S, no period, no compare. Gallery line "Today's appointments in order, and the ones waiting for a yes", sketch `timeline`, NEW. In no preset. Plan step DG9 of `dashboard-card-gallery`.
- `includes/dashboard/v2/cards/bookings.php` (`pg_dashboard_v2_card_bookings()`, pure `pg_dashboard_v2_bookings_view()` and `pg_dashboard_v2_bookings_pick()`), renderer `pgDash.renderers.bookings` in `assets/js/pg_dash_cards_team.js` on the shop list (`pgDash.tagList`, `.pg-dash-bookings`).

## Who is offered it?
- Gate `bookings`, `pg_dashboard_v2_bookings_gate()`: the Calendars module on (the menu's Bookings sits under it), `pg_booking_ready()`, at least one `booking_services` row, and `pg_booking_agenda_user_scope()` not false (roles 0-2; a role-3 user with an enabled `booking_staff` row). Otherwise not offered.
- A staff member sees only their own bookings, as on the agenda: the rows and the count are read with their staff id (`ui/booking-agenda.md`).

## What does it show?
- Today (the site zone's day, `pg_booking_agenda_period('day')`) through `pg_booking_agenda_rows()` with the agenda's default statuses (requested, confirmed, no-show, done; held and cancelled left out). A booking begun yesterday and still on today is among them, its time with the date.
- Six rows (`PG_DASHBOARD_V2_BOOKINGS_ROWS`): from the first booking not over yet, earlier ones filling up to six; the last six once all are over. A booking over reads muted.
- Row: "09:30 · Haircut"; under it the person's name, ", with <staff>" only for whom sees every staff member; tag the agenda's status label (Requested warn, Confirmed good, No-show bad, Done plain). It opens `edit_booking.php?id=`.
- Foot: "N wait(s) for a yes" in the warn tag, the requested bookings from today's midnight on (`pg_booking_agenda_requested_count()`, a range on `idx_start`), none at 0; link "Bookings" to `view_bookings.php?view=day`. Empty: "No bookings today.".
- The drawing's tag "Asked" is the agenda's "Requested": one name for one status.

## Tests?
- `tests/dashboard_v2_bookings_chats_cards_test.php` (entry, gate, the pick and its bound, the view).

Related: docs/memory/ui/booking-agenda.md, docs/memory/ui/dashboard-v2-chats-card.md, docs/memory/commerce/bookings-model.md
