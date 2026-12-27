---
name: api-bookings
description: Bookings API (BK8): list, get, free slots, staff-made create, status, move and cancel through the agenda's write path, bookings:* for roles 0-2 and role-3 staff (own rows), events
---

## Which routes are there?
- `GET /bookings` (status comma list, staff_id, service_id, resource_id, from, to; by `start_at` then id, cursor on both; holds only when `status` names `held`).
- `GET /bookings/slots?service=&staff=&day=&booking=`, `GET /bookings/{id}`, `POST /bookings`, `POST /bookings/{id}/status` (confirmed, no_show, done), `POST /bookings/{id}/move` (`api-booking-move.md`), `POST /bookings/{id}/cancel` (reason).
- All in `includes/api/resources/bookings.php`. MCP tools come from the same rows. `/bookings/slots` sits before `/bookings/{id}` (first match wins).
- The writes take `dry_run`. Services and staff hours are changed in the panel; rooms, devices and a service's needs: `api-booking-resources.md`.

## Which code do they share with the agenda?
- Slots: `pg_booking_agenda_free_slots()` per enabled staff member who gives the service, or under `staff_id` 0 for one nobody takes (staff rules: no lead time or horizon), so `POST /bookings` accepts exactly the starts the slots route offers; anything else is 409 `slot_taken`, as is `pg_booking_confirm()`'s `'taken'` (unique key hit at the same moment).
- Create: `pg_booking_agenda_check()` (422 naming the field), then `pg_booking_confirm()` without an id, source `api`; it announces `booking.created` (+ `booking.confirmed`).
- Status and cancel: `pg_booking_agenda_moves_now()` decides (409 `booking_state`); a live hold confirmed goes through `pg_booking_confirm()` with its id, every other move through `pg_booking_agenda_status_write()` (the agenda's UPDATE, moved out of `edit_booking.php`, WHERE names the status read; 0 rows is 409 `booking_state` "changed meanwhile", a failed query 500 `server_error`: `api_booking_write_failure()`).
- A hold with no name, or no e-mail address or phone yet, is not confirmed: 409 `booking_state`, also on a dry run (`api_booking_confirm_blocked()`, the agenda's `pg_booking_agenda_change_errors()`). Before, it became a confirmed booking of nobody.
- A 1062 in that write is 409 `slot_taken`: a request without its slot (a late deposit's) confirmed while another booking sits on its start (`commerce/booking-deposit-late-payment.md`). A cancel's reason goes into the notes with `pg_booking_cancel_notes()`.
- Every write leaves the agenda's audit line (`pg_booking_agenda_audit()`). `pg_booking_agenda_move_announce()` announces the move: a request confirmed, a non-hold cancelled, or done (`booking.completed`); no-show announces nothing. The `booking.*` events are in `api_webhook_events()`.

## What does a Booking carry?
- `api_booking_present()` (pure): ids, service and staff names (null when gone), user_id (null without an account), name, e-mail, phone, notes (null when empty), ISO UTC times, status, source, hold_until (only on a hold), order_id, order_number and paid_at of a deposit (null without; `pg_booking_deposit_rows()` reads the number), `resources` (what it took). Never `manage_token` or `slot_at`.

## Who may delegate it?
- `bookings:read` / `:write` in `api_scope_groups()`; ceiling in `api_owner_scopes()`: roles 0-2, and a role-3 user with an enabled `booking_staff` row (`pg_booking_agenda_user_scope()`). Every handler narrows rows with `pg_booking_agenda_scope_sql()`: another staff member's booking is 404, their staff id on slots or create is 404 / 422.
- 503 `service_unavailable` before the bookings upgrade.

Test: `tests/api_bookings_test.php`.

## What did the bug hunt of 2026-12-22 read clean?
- Role-3 rows (own bookings only, 404 for others), the list's filters, cursor and sort, free times across clock changes, create's checks and the taken start, dry runs, the deposit fields, no `manage_token` in an answer.

Related: docs/memory/api/api-booking-resources.md, docs/memory/api/api-booking-move.md, docs/memory/commerce/bookings-model.md, docs/memory/ui/booking-agenda.md, docs/memory/commerce/booking-messages.md
