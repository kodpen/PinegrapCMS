---
name: bug-hunt-areas-personal-plan-repeat
description: The bug hunt of Workspace repeating personal plans (2026-12-05, PR #13673): three faults fixed around clock changes and empty series, what read clean
---

## Which area did this hunt read?
- `includes/workspace/personal_plan_repeat.php` (plans on My calendar repeating every day, week, month or year, until a day or a number of times), its callers in `personal_plans.php` and `api_personal_plans.php`, and `tests/workspace_personal_plan_repeat_test.php`.

## What did it fix?
- Last day one day early: a series ending on a day the clocks go forward showed "Last day of the repeat" as the day before, and any later save dropped the last time. `ws_personal_plan_repeat_present()` took the elapsed length off the end; it now reads the last start on the wall clock.
- A time ending before it starts: a daily 02:30-03:00 plan on the spring-forward day showed 03:30-03:00. `ws_personal_plan_time()` keeps the first time's length when the moved end is not after the moved start.
- Empty series: "This and the following" on the first time left (earlier ones deleted alone) or deleting the last time left alone kept a plan with no time on the customer card, in the history and in the API list. `ws_personal_plan_drop_if_empty()` removes it; times changed out of it before stay as plain plans (`repeat_of` 0).

## What read clean?
- Month ends and 29 February (`ws_personal_plan_repeat_day()`), the first time a span looks at, counts and last days in `ws_personal_plan_repeat_until()`, fall-back days, the reminder arming and the time a reminder line names.
- A repeat end past 2106 (yearly, 999 times) overflows `repeat_until` (INT UNSIGNED), but the session's non-strict `sql_mode` clamps it to 2106 and the save goes through: no fault for a living user.

## What could not be checked?
- The database part of the empty-series removal: CI runs without a database; the pure check `ws_personal_plan_has_time()` is tested.
