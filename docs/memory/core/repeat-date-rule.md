---
name: repeat-date-rule
description: One function gives the k-th date of a repeat, pg_repeat_date(): task series, personal plans, ERP expenses and invoices; month ends, the kept day, the script twin, copies left
module: repeat_date
---

## Where is the k-th date of a repeating record worked out?
- `pg_repeat_date($first, $frequency, $interval, $k, $day = null)` in `includes/fn/repeat_date.php`, pure. k = 0 is the first date; a month or a year without the day takes its last day, and the next one that has it is back on it (31 January, 28 February, 31 March).
- Three functions ask it and keep their names: `ws_recurrence_nth()` (task series), `ws_personal_plan_repeat_day()` (personal plans), `erp_expense_recurring_step()` (ERP expenses, and through it repeating invoices and the cash forecast).
- The module is not in the manifest of `functions.php`: the three files load it themselves with `require_once`.

## Why the fifth argument, the day?
- The ERP steps from its last date, not from the first one, so that date may already be cut to a short month's end. It passes the day it keeps (`day_of_month`): 28 February with day 31 goes on to 31 March.
- A personal plan cut on a short month's last day passes its `repeat_day` (`workspace/personal-plan-month-end-cut.md`).

## What does an unknown frequency do?
- Monthly, as task series always read it; `ws_personal_plan_repeat_day()` turns it into yearly first, as plans always did. The saves let none through.

## What must change together?
- `nth()` in `assets/js/workspace_recurrence.js` works the same dates out for the task page's preview: a changed rule goes there too.

## Which files still have a month step of their own?
- `pg_content_review_next_date()` (`fn/content_review.php`), `ws_event_in_year()` (`workspace/schedule.php`), `ws_scheduled_next_run()` and `ws_scheduled_year_day()` (`workspace/scheduled.php`), the site calendar's rule (`fn/calendar.php`). A new repeat uses `pg_repeat_date()`.
- Before (#17907) the three rules above were three copies of it. `tests/repeat_date_test.php` keeps those copies and compares every frequency over month ends and leap days in five time zones.

Related: docs/memory/workspace/calendars-merge-census-2.md, docs/memory/erp/erp-recurring-invoice-day.md
