---
name: end-of-month-hunt
description: Bug hunt of the 29th, 30th and 31st of a month (2026-12-23): periodic surveys, calendar rules on a month's last day, last year's window on a leap day; what read clean, what was left
module: feedback_sends
---

## What was fixed?
- Periodic NPS: a round started on 31 January came on 3 March (`+1 months`), so February had none. `pg_feedback_periodic_due()` steps with `pg_repeat_date()` in the site's zone; in UTC, a round of 1 March 09:00 in Sydney counted from 28 February.
- A person's own calendar on the Work Calendar: "the last day of the month" (`BYMONTHDAY=-1`) and "the 31st, or the last day" (`BYMONTHDAY=31,-1;BYSETPOS=1`, as Pinegrap's own event files write it) showed the first occurrence only. The holiday feed had the same gap for the last day of February. Both read them through `ws_ical_month_day()`.
- New dashboard, compared with last year: `-1 year` from 29 February is 1 March. On that day Visitor Summaries, Ecommerce Summary, Recovered carts and Pipeline were set against 1 March, and a period holding it drew 1 March twice.

## How is a date a year back worked out on the dashboard?
- `pg_dashboard_year_back($time)`: 29 February is set against 28 February.
- `pg_dashboard_year_back_start($midnight, $days)`: the window ends on the last day's date a year back and is never shorter than the period; with a 29 February in the period the days before it move one back. The visitors' days follow the same rule.
- A whole last day ends a day after its own start, never "a year before the next midnight": beside a leap day that is none or two days.

## How does a step by months keep its day?
- `pg_repeat_date($first, …, $k, $day)` from the first date, or with the day kept (`core/repeat-date-rule.md`).
- The periodic survey keeps only its last round's time, so after February its rounds stay on the 28th. No round is skipped; keeping the 31st would need a column.

## What read clean, in the code?
- Money: `pg_subscription_next_charge_at()`, repeating ERP invoices and expenses, cash flow forecast, payment terms and memberships (counted in days), recurring commissions, late fee (a month is thirty days).
- Dates: calendar events and their export, task series, personal plans, scheduled messages and flows, yearly events, content review dates, booking month steps.
- Reports: "last month" of Visitors, Order Report, Profit, accountant, Report AI, goals, customer values, delivery scorecard and feedback report: all step from the 1st.

## What was left?
- The first charge of a legacy gateway's recurring profile (`submit_order.php`) starts 30, 90, 180 or 365 days on while the profile repeats by calendar months; `pg_order_recurring_commission_start()` follows it. One shift of the first date, no double charge.

Tests: `tests/feedback_sends_test.php`, `workspace_personal_ical_test.php`, `workspace_holiday_feed_test.php`, `dashboard_v2_pipeline_test.php`.

Related: docs/memory/platform/turn-of-the-year-hunt.md, docs/memory/core/repeat-date-rule.md
