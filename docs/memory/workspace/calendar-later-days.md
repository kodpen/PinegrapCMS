---
name: calendar-later-days
description: An item with hours over several days on the Work Calendar and My calendar (plan item, booking, own iCal calendar, site event): first, last and continues, no time on the later days, one row in the List
module: calendar
---

## What does a calendar show on the later days of an item with hours?
- The title without a time. Before, each later day read "00:00 …", as if the item began at midnight there (#18199).
- The Work Calendar's day drawer, the card "+N more" opens and the tooltip name the span ("From 21.12.2026 to 23.12.2026"), as they do for a task over several days. My calendar's List names the item once, on its first day in the range, with the span.

## Which fields carry it?
- `first` and `last` (Y-m-d) and `continues` (begun before this day), beside `time` and `until`. `ws_calendar_event_days()` in `includes/workspace/calendar.php` makes them for whatever is kept as two moments (plan items, bookings, own iCal events, own plans); `ws_site_calendar_place()` makes them from the site's stored days.
- `time` stays the day's midnight ("00:00") on a later day: the week's hour grid places the item by it, and the day's list is ordered by it. A screen that writes the time reads `continues` first.
- `last` is the day before when the item ends exactly at midnight.

## What was looked at and left?
- The Planning Board's cells (`includes/workspace/schedule.php`) carry a `time` of their own, without `continues`: a plan item of several days still reads "00:00" there on its later days.

Tests: `tests/workspace_calendar_later_days_test.php`, `tests/workspace_calendar_plan_place_test.php`.

Related: docs/memory/workspace/workspace-calendar-month-days.md, docs/memory/workspace/personal-plan-days-shown.md, docs/memory/workspace/workspace-site-calendars-layer.md
