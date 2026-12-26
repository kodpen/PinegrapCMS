---
name: list-period-week
description: Week's first day (pg_software_language_first_day()): the list screens' period navigator, the get_calendar() grids and the whole weeks of the Workspace's calendars (pg_list_period_whole_weeks())
module: list_period
---

## Which day does a week start on?
- `pg_list_period_week_first_day()` (`includes/fn/list_period.php`) is the language's first day, `pg_software_language_first_day(lang(array('info' => '')))`: 1 Monday (Turkish, German), 0 Sunday (English), a front-end language by its CLDR week (`core/software-languages.md`); the same choice as the date pickers' `firstDay` in `get_date_picker_format()`.

## Where do the ‹ Week › arrows go?
- `pg_list_period_week_steps($range)` returns `previous` and `next` (the week before and after the one the range starts in) and `current` (this week). The orders, submitted forms, contacts, order report and visitor report screens read it.
- Before (#2039, last part) each screen built Sunday-to-Saturday weeks itself with `strtotime('last sunday')`, about 40 lines per screen.
- `pg_list_period_week($timestamp, $offset, $first_day)` steps days with `mktime()`, so a week across a daylight saving change or the year end stays seven whole days.

## How does the navigator know a range is a week?
- `pg_period_unit($range, $first_day = null)` (`includes/fn/output.php`) calls seven days that start on the week's first day a week; null reads `pg_list_period_week_first_day()`, so the unit menu marks the weeks the screens step to. It used to accept only a Sunday start.

## Do the calendars use it?
- Yes. `get_calendar()` (`includes/fn/calendar.php`) reads `pg_list_period_week_first_day()` for the monthly grid (head order from `pg_calendar_day_order()`, padding cells from `pg_calendar_month_padding()`, row breaks compared with `date('w')`, never the English `date('l')` name) and for the weekly range and its ‹ › arrows (`pg_list_period_week()`). Before (fixes #3328) the Turkish panel's Calendars screen, the dashboard calendar card and the site calendar view pages started on Sunday.
- The designer `calendar_view` widget keeps its own `week_start` setting; its Day with times view starts on the language's day.

## Who counts the whole weeks of a month?
- `pg_list_period_whole_weeks($period, $first_day = null)` (`list_period.php`): the days (Y-m-d) of the whole weeks that hold a month (`Y-m`), or of the one week that holds a day (`Y-m-d`); null takes `pg_list_period_week_first_day()`. Callers: the Work Calendar, My calendar (month and week) and the server-drawn grid of Sends' and a Data table's Calendar (`pg_calendar_grid_days()`, `ui/calendar-grid.md`). A new grid calls it, never its own `date('N')` sum.
- Before, each of the four counted its own weeks, always from Monday, so an English panel's Workspace started on Monday while its Calendars screen started on Sunday.
- The weekday heads are read off the first seven days drawn (`ws_calendar_weekday_heads()`, or the loop of a server-drawn grid), and the weekend off each day's own `weekend`: neither counts columns.
- Still Monday whatever the language: the Planning Board, the time sheet's weeks ("this week" from Monday), the task page's day picker (it stays, `plans/features-merged-3.md`), the dashboard's cards.

Test: `tests/calendar_whole_weeks_test.php` (against the four old counts over 168 months in three zones, Sunday and Saturday first, the heads).

Test: `tests/calendar_week_start_test.php` (column order, padding for both first days, no Sunday week left in the module), `tests/list_period_test.php` (Monday and Sunday weeks, a Sunday start on a Monday-first site, a clock change, the year end, the navigator recognising its own weeks, no screen keeps its own Sunday week) and `tests/output_test.php` (`pg_period_unit()` with both first days).
