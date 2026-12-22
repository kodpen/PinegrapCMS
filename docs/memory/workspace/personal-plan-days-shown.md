---
name: personal-plan-days-shown
description: My calendar's days in words: a plan of several days (length line, no time on later days, one list row), the rule's step, the range's title per language, the bar's title line
---

## What does the plan drawer say about a plan of several days?
- A repeating plan longer than a day says "Each time lasts 7 days" under First day and Last day; it follows the days, the hours, All day and Repeat as they change. People took "Last day" for the end of the repetition, which is "Repeat ends" (#18168).
- `planDays()` in `workspace_my_calendar.js` (pure, run in Node by the test): the calendar days covered; 0 for less than 24 hours (22:00 to 02:00 is no two days); an end at 00:00 does not reach its last day, so midnight to midnight is "Each time lasts 1 day". What the save accepts did not change.

## How is a plan of several days drawn?
- `ws_personal_plans_place()` gives each day's event `last` (Y-m-d) and `continues` (begun on an earlier day). `time` stays the day's midnight there, because the week's hour grid places by it; the chip, the list row and the block's tooltip leave it out.
- The List view names the plan once, on its first day in the range, with its span ("21.12.2026 – 27.12.2026"), as a task over several days. A phone's day list under the month names it on every day it covers.
- Plan items of the Planning Board (`ws_calendar_plan_place()`) do not carry `continues`: a timed one of several days still shows 00:00 on its later days (#18199).

## How is the rule named?
- `ws_personal_plan_repeat_label($frequency, $interval)`: "Every week", "Every 2 weeks"; the event's `repeat_label`, in the list row and the repeat icon's name.

## What does the day's menu offer?
- "New plan", "New task for this day", "Add to the Planning Board" (`add_to_board`, #18169). Elsewhere the same form is still opened by "Add to the plan".

## How is the range's title written?
- `ws_my_calendar_label()`, `ws_my_calendar_day_title()` and the dashboard's calendars card through `pg_date_day_month()` (`includes/fn/core.php`), always day first: German "21. – 27. Dezember 2026", "Di., 22. Dezember 2026", Spanish "21 – 27 de diciembre de 2026" (#18068).
- Only its first letter is a capital (`::first-letter`): `capitalize` would write "De Diciembre".

## When does the title have its own line?
- In a bar of 1000 px and less on this screen; the other calendars keep 800 px. Between 801 and 1000 px the title was cut by up to 210 px, and a French bar ran 9 px over.
- Measured on a sandbox (2026-12-22): five languages, three views, 19 widths from 320 to 1440 px: no title cut, no bar wider than the window.
- The hour column is 4.25rem at every width: "Ganztägig" was cut at 3.5rem.

Test: `tests/workspace_my_calendar_plan_days_test.php`.

Related: docs/memory/workspace/workspace-my-calendar.md, docs/memory/workspace/workspace-personal-plan-repeat.md, docs/memory/core/date-language-pattern.md
