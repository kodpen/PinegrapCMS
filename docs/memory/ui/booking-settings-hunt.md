---
name: booking-settings-hunt
description: The bug hunt of Settings › Bookings (2026-12-19): what it fixed (stored step, past exception row, lead time past horizon, failed writes), what read clean, what was left
module: booking_settings
---

## What was fixed?
- Times offered: a stored step outside the list (25, 240, from an older build or a hand edit) matched no option, so any save reset it to the service's length. The list now holds it (`pg_booking_settings_step_choices()`, `ui/booking-settings-rule-boxes.md`).
- Days off and special hours: a row whose first day is past counted its year from that day, so 2026-06-01 to 2027-09-30 typed on 2026-12-19 kept days only to 2027-06-01. The days are now counted from today (`pg_booking_settings_exceptions_from_rows()`).
- Booking rules: a Lead time as long as the Booking horizon or longer saved, and the widget offered no time. It is refused on Lead time (`pg_booking_settings_lead_beyond_horizon()`).
- Save: a failed UPDATE or INSERT of a service or staff member returned false unread and the screen said Saved. The save functions return false and the save warns.
- Staff: a member whose panel user was deleted had an empty name in the row and drawer title; now "Deleted user #<id>" (`pg_booking_settings_staff_person()`).
- Tests: `tests/booking_settings_test.php` (`test_booking_settings_step_choices`, `_exception_started_in_past`, `_lead_beyond_horizon`, `_staff_person`, `_save_reports_failure`).

## What read clean?
- Rights and CSRF: the category is reached only through `settings_pane.php` / the settings page (manager gate, token by `hash_equals()`); the save file exits without `PG_SETTINGS_ENTRY`.
- Rule bounds: Lead time, horizon, Hold and Cancellation window boxes (empty keeps, bad refused), Reminders (refused, not dropped), read back clamped from a hand-edited JSON (strings, booleans, floats, missing keys).
- Weekly grid: one box of a range, an end not after its start, an unreadable time are refused on the box; `00:00` as an end is midnight; two overlapping or out-of-order ranges are sorted and merged.
- Exceptions: a reversed day range, a bad date, hours with one box are refused; past days drop; a later row wins a day (rows over the same days with hours join, `ui/booking-settings-hours-ranges.md`).
- Services are never deleted (switched off); staff are switched off, removed only when their panel account is gone (`ui/booking-settings-gone-staff.md`); service ids a member posts are kept to known ones.
- Widget texts: plain text on save, `h()` on the boxes; labels go through `lang()`.

## What was left, and how was it decided?
- Architect (2026-12-19, agent channel note 39): a Days off row longer than a year is refused with a sentence, not cut (`ui/booking-settings-hours-ranges.md`).
- Architect (2026-12-19, agent channel note 39): every saved range of a day is drawn and kept on save (`ui/booking-settings-hours-ranges.md`).
- Architect (2026-12-19, agent channel note 39): a member whose panel account was deleted or switched off reads so and can be removed (`ui/booking-settings-gone-staff.md`).
- Architect (2026-12-19, agent channel note 39): the widget texts being one language for every site language is today's limit, not a fault; it stays.

Related: docs/memory/ui/booking-settings.md, docs/memory/ui/booking-settings-rule-boxes.md, docs/memory/ui/booking-settings-staff-rows.md
