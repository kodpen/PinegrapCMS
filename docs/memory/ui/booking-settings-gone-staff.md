---
name: booking-settings-gone-staff
description: Settings › Bookings, a staff member whose panel account was deleted or switched off: the line says so, and More actions › Remove takes the member off the list unless a booking of theirs is ahead
module: booking_settings
---

## What does the list show for such a member?
- Architect (2026-12-19, agent channel note 39): a staff member whose panel account is deleted or disabled is listed with that state, not "Takes bookings", and the row can be removed.
- `pg_booking_settings_staff()` reads `user.user_id AS account_user_id` and `user_disabled_at` (when the column exists); `pg_booking_settings_account_state()` (pure) gives `deleted` (no user row), `disabled` (`user_disabled_at` > 0) or ''. The row's line then starts "Panel account deleted" or "Panel account switched off" (`pg_booking_settings_staff_line()`, `$member['account']`).
- Such a member is offered for no booking whatever the Takes bookings switch says (`commerce/booking-disabled-staff.md`), is not counted in "N take bookings", and a disabled account is not offered under Add a staff member.

## How is the member removed?
- Only on such a row: More actions › Remove (red, with a confirm), a submit button posting `booking_staff[<user id>][remove]=1` as the pressed button; the rest of the pane saves with it.
- The save refuses it while the member has a booking ahead (`requested`, `confirmed` or a hold still running, ending after now, `pg_booking_settings_upcoming_bookings()`): "This staff member still has bookings ahead: cancel them in Bookings, then remove the member.", on the drawer's Takes bookings switch.
- Otherwise `pg_booking_settings_remove_staff()` deletes the `booking_staff` row. Past and cancelled bookings keep their `staff_id`; their rows read through LEFT JOINs.
- A `[remove]` posted for a member whose account is fine is ignored, as is their row in that post.
- Before: no way to remove a member; staff were only switched off, and a deleted or disabled one still read "Takes bookings".
- Tests: `test_booking_settings_account_state`.

Related: docs/memory/ui/booking-settings-staff-rows.md, docs/memory/commerce/booking-disabled-staff.md
