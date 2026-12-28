---
name: turn-of-the-year-hunt
description: Bug hunt of the turn of the year (2026-12-22): days of another year shown without their year, the expense years; how the clock was moved, what read clean, what was left
---

## What was fixed?
- A day of another year was written like one of this year. It now carries its year on a Workspace task's due date (`ws_task_due_label()`: "Mon 04.01.2027" in December, "Thu 31.12.2026 (overdue)" in January), a time entry's day (`ws_task_time_present()`), a channel's day line (`dayLineText()` in `workspace.js`), a flow's note (`noteDay()` in `workspace_flow.js`) and the chat's list and messages (`formatTime()` in `chat_backend.src.js`).
- PHP writes such a day with `ws_day_label_told($date)`, a range with `ws_day_range_label()`, or `ws_mail_invitation_day($date, $year)` where the reader's year is given; `ws_day_label()` alone never says the year.
- Expenses, Period: only this year and last year were offered, so on 1 January the year before last left the list. It goes back to the first expense's year (`erp_expense_period_years()`).

## How is the clock moved in a sandbox?
- `apt-get update`, then `libfaketime`. MariaDB and `php -S` both start with `LD_PRELOAD=…/libfaketimeMT.so.1 FAKETIME="@2027-01-02 10:00:00"`: with only one moved, `NOW()` and `time()` disagree. `tools/showcase/seed.php` runs under `faketime` by its absolute path.
- The browser keeps the real day: Playwright's `clock.install()` moves it.
- The unit tests run under `faketime` too; one run takes about 3.5 GB, so at most two at once.

## What read clean?
- The unit tests on 31 December 2026 and 1 January 2027: only checks of a file's own time failed, from the moved clock.
- Repeating invoices and expenses on the 31st, run on 31 December, 1 January, 31 January, 28 February, 31 March and after a nine-month gap: every month once, back to the 31st, numbers from 1 again in 2027 under `issue_year` 2027.
- Visitors (Last 7 days, This month, Last month, 90 days with the period before), Order Report and visitor report by year, month and day, All Orders, ERP dashboard, Profit, VAT Report, Cash Flow (ISO weeks by `oW` and `YEARWEEK(…, 3)`), goals' spans, planning board and calendars over the week of 28 December.
- Read in the code: subscriptions' next charge, task series, scheduled messages and flows, yearly events and holidays (29 February), membership, gift card, offer, key code and store credit end days (the last day counts whole), the e-document threshold, visitor partitions, the accountant's monthly pack, the backup name.

## What was left?
- Nothing open: the Order Report's year arrows (#17949, `ui/list-period-navigator-and-clock.md`), the bell's "This year" on a reached goal (#17950) and `29.2` typed in a command (#17951) were fixed after it.
- By design: the conversation timeline's rail (34 px) names a day without its year; its card says it.
- Not tried: a real payment provider's renewal, an e-document sent across the year, marketplaces, e-mail campaigns.

Tests: `tests/turn_of_the_year_test.php`.

Related: docs/memory/workspace/assistant-talk-view-hunt.md, docs/memory/erp/erp-recurring-documents.md
