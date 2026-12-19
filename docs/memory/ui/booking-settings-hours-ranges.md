---
name: booking-settings-hours-ranges
description: Settings › Bookings, a staff member's Weekly hours and Days off and special hours: until midnight, every stored range drawn and kept, a row longer than a year refused
module: booking_settings
---

## How is a time until midnight typed?
- An end typed `00:00` is saved as `24:00` and a stored `24:00` shown as `00:00` (`pg_booking_settings_box_end()`); `00:00`-`00:00` is the whole day (#8599).

## Are all of a day's ranges shown?
- Architect (2026-12-19, agent channel note 39): the screen draws every saved time range of a day, and a save never drops a range the screen did not show.
- Weekly hours: a day's first two ranges sit in its row (`h<day>a`-`d`); each further pair gets a row of its own under the day (`data-pg-booking-more`, boxes `e`-`f`, `g`-`h`…, `pg_booking_settings_box_key()`). `pg_booking_settings_hours_fields()` gives four boxes at least and two a range past two; `pg_booking_settings_hours_from_fields()` reads a further pair while it is posted. "Copy the first day to every day" empties the further rows of the other days.
- Days off and special hours: a day with several ranges is one row per range over the same days (`pg_booking_settings_exception_rows()`). On save a later row still wins a day, but rows with hours over exactly the same first and last day join their ranges (`pg_booking_settings_exceptions_from_rows()`).
- Before: a weekday showed its first two ranges and a dated day its first; a save then dropped the rest (only a hand edit or another writer stores more).
- Walk-in queue places (`edit_queue_place.php`) share the exception functions, so their dated rows show every range too; their weekly grid still draws four boxes a day.

## How long may a Days off row be?
- Architect (2026-12-19, agent channel note 39): a row longer than a year is refused with a translated sentence, not cut short.
- Days are counted from today (a first day in the past does not count): 366 days at most. A longer row is named in `long` by `pg_booking_settings_exceptions_from_rows()` and writes nothing; the save marks `x_from[]` with "A day off or special hours row covers a year at most. Split a longer time off into rows of up to a year, or switch off Takes bookings." and opens the member's drawer.
- A queue place refuses it with "A row of days off covers a year at most: split a longer one into rows of up to a year."
- Before: such a row was cut at 366 days without a word (from today since the Settings › Bookings hunt, from its first day before that).
- Tests: `test_booking_settings_long_time_off_refused`, `_every_weekly_range`, `_every_dated_range` in `tests/booking_settings_test.php`.

Related: docs/memory/ui/booking-settings-staff-rows.md, docs/memory/ui/booking-settings-hunt.md
