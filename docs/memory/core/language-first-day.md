---
name: language-first-day
description: The day a language's week starts on (pg_software_language_first_day()): shipped first_day, else CLDR week data by region; picker options and the booking month follow it
module: software_languages
---

## Which day does a week start on?
- A shipped language (`en` Sunday, `tr` and `de` Monday): its catalog `first_day` (`software-languages.md`).
- Any other code (a front-end page in `fr`, `pt-BR`, `ar`): the country of its region, else the country the language is mostly written in; Monday unless that country starts on Sunday (0, US, BR, JP, IL, ...) or Saturday (6, EG, IR, ...), from the Unicode CLDR week data lists in `pg_software_language_first_day()`. `xx` is Monday.
- Before (bug hunt of the site date control, 2026-12-08) every code outside the shipped list started on Sunday: a French or Spanish visitor's calendar too.

## Where is it used?
- `get_date_picker_format()` and `get_date_time_picker_format()` write `firstDay: N` for any day but Sunday (a Saturday start was dropped before); `pg_booking.js` reads it (`firstWeekday()`), Turkish alone being Monday where a page has no options. `pg_fields.js` reads the day from the control's own tag first (`ui/date-field-site-order.md`).
- `pg_list_period_week_first_day()`: list screens and `get_calendar()` grids.
- The booking widget's month took Monday in Turkish only; it now reads the picker options the site loader prints.

## Where is it tested?
- `tests/site_datetime_hunt_test.php`, `tests/software_languages_test.php`.

Related: docs/memory/core/software-languages.md, docs/memory/ui/list-period-week.md
