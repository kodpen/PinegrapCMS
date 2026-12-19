---
name: booking-settings-hunt
description: The bug hunt of Settings › Bookings (2026-12-19): what it fixed (stored step, past exception row, lead time past horizon, failed writes), what read clean, what was left
module: booking_settings
---

## What was fixed?
- Times offered: a stored step outside the list (25, 240, from an older build or a hand edit) matched no option, so any save reset it to the service's length. The list now holds it (`pg_booking_settings_step_choices()`, `ui/booking-settings-rule-boxes.md`).
- Days off and special hours: a row whose first day is past counted its year from that day, so 2026-06-01 to 2027-09-30 typed on 2026-12-19 kept days only to 2027-06-01. The year now starts at today (`pg_booking_settings_exceptions_from_rows()`).
- Booking rules: a Lead time as long as the Booking horizon or longer saved, and the widget offered no time. It is refused on Lead time (`pg_booking_settings_lead_beyond_horizon()`).
- Save: a failed UPDATE or INSERT of a service or staff member returned false unread and the screen said Saved. The save functions return false and the save warns.
- Staff: a member whose panel user was deleted had an empty name in the row and drawer title; now "Deleted user #<id>" (`pg_booking_settings_staff_person()`).
- Tests: `tests/booking_settings_test.php` (`test_booking_settings_step_choices`, `_exception_started_in_past`, `_lead_beyond_horizon`, `_staff_person`, `_save_reports_failure`).

## What read clean?
- Rights and CSRF: the category is reached only through `settings_pane.php` / the settings page (manager gate, token by `hash_equals()`); the save file exits without `PG_SETTINGS_ENTRY`.
- Rule bounds: Lead time, horizon, Hold and Cancellation window boxes (empty keeps, bad refused), Reminders (refused, not dropped), read back clamped from a hand-edited JSON (strings, booleans, floats, missing keys).
- Weekly grid: one box of a range, an end not after its start, an unreadable time are refused on the box; `00:00` as an end is midnight; two overlapping or out-of-order ranges are sorted and merged.
- Exceptions: a reversed day range, a bad date, hours with one box are refused; past days drop; a later row wins a day.
- Services are never deleted (switched off), staff are never removed (switched off); service ids a member posts are kept to known ones.
- Widget texts: plain text on save, `h()` on the boxes; labels go through `lang()`.

## What was left?
- Product question: a Days off row longer than a year is cut at a year without a word; should it be refused instead?
- Product question: a day with more ranges than the screen shows (more than two weekly, more than one dated, only from a hand edit or another writer) loses the extra ones on the next save.
- Product question: the widget texts are one language for every site language.
- Product question: a member whose panel user was deleted or switched off still reads "Takes bookings" in the list (the widget offers them no time, `commerce/booking-disabled-staff.md`), and there is no way to remove the member.

Related: docs/memory/ui/booking-settings.md, docs/memory/ui/booking-settings-rule-boxes.md, docs/memory/ui/booking-settings-staff-rows.md
