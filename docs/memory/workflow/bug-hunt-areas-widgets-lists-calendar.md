---
name: bug-hunt-areas-widgets-lists-calendar
description: Bug hunt of the calendar view grid lists (2026-12-08): a day lost where clocks jump at midnight, fixed; what read clean; #14587 left
module: widgets_lists_calendar
---

## Which area was hunted?
- `includes/fn/widgets_lists_calendar.php` (the four `calendar.*` list sources and `pg_sw_list_calendar_rows()`), with what feeds it in `_render_system_widget_calendar_view()` and the classic grid `_pg_sw_calendar_grid_html()` (`includes/fn/widgets.php`). Tests: `tests/widget_lists_calendar_test.php`.

## What did the hunt fix?
- Where clocks jump forward at midnight (America/Santiago, Asia/Beirut, Asia/Amman) that day starts at 01:00. The grid stepped `+1 day` from it, kept the 01:00 and passed the grid's closing midnight: September 2026 in Santiago drew 34 days, its last week six cells and the classic grid an unclosed row.
- The same step lost the last day of an event spanning the jump, and a weekly view stepped back from that Sunday (Monday first) started at 01:00, so the events of its Monday were filtered out.
- Now `pg_sw_calendar_grid_days($start, $end, $max)` makes each day from its date; the lists, the classic grid, the multi-day spread and the month reads use it, and the range filter compares dates (`designer/widget-lists-calendar.md`).

## What read clean?
- Week start Monday and Sunday: heads, padding, the ISO week of the week's Monday (53 for the week of 28 December 2026, Sunday first too).
- Months starting on each weekday and February in leap and common years: four to six whole weeks, the month's own days not outside.
- Padding days hold no events; an event lasting several days or past midnight is on each of its days; today's mark; the empty grid and the upcoming view (nothing published); escaping once.
- The first day of the week is the widget's `week_start` setting, not the language: a setting, not a fault.

## What was left?
- #14587: an event that started before the month or week shown (29 September to 3 October on October's grid) is on none of its days there; the renderer keeps occurrences by start date only. Whether it also joins the event loop and the count is a behaviour question, so an issue.
