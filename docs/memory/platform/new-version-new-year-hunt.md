---
name: new-version-new-year-hunt
description: Bug hunt of 2026.11.0 over New Year (2026-12-28): what landed since 22 December, played from 29 December to 5 January on a moved clock; fixed, read clean, left
---

## What was fixed?
- A day of another year without its year, in what is read later: a plan's reminder, "This meeting is over", leave days ("Leave entered for you", "is away on …"), the days a person stands in for, the days in the planning board's conflicts, the last day on the Coming up card, "prices were sent again" of a marketplace. `ws_day_label_told()` and `ws_day_range_label()` add it; a range carries it on both days.
- A Site keeper digest begun before midnight and answered after it was kept as the new day's, so the new day got none. It counts as the day it was begun on (`ws_keeper_digest_moment()`).
- Three unit tests of the invoice payment went red from 1 January 2027 (#22765): a test helper called every day after 2026-12-31 a day to come. A stand-in for "in the future" uses a year far ahead or `date()`.

## How was it played?
- `libfaketime` with an offset file read by MariaDB, `php -S` and the command line (`FAKETIME_TIMESTAMP_FILE`, `FAKETIME_CACHE_DURATION=1`), so the clock moves without a restart. The file stands where the mysql user can read it (`/run/mysqld/`).
- `php job.php --now` every 5 minutes round the two midnights and every hour between them, 29 December 23:40 to 5 January 00:31; then the panel in English and Turkish at 31 December 22:30, 1 January 00:20 and 5 January on a site in Istanbul, and at 31 December 21:58 on one in New York.
- For the unit tests: an offset (`FAKETIME=+<seconds>`, not `@<date>`), `FAKETIME_DONT_RESET=1` and `FAKE_UTIME=1`. Child programs and file times then move with the clock, and a red test is a real date fault; without them about fifty fail for nothing.
- The whole suite on five moved clocks (1 and 4 January 2027 in UTC and Istanbul, 29 February 2028 in Istanbul): nothing red by the date but one test's fixed day of April 2027, mended.
- With PHP itself in Istanbul time four tests are red on any day: three `test_workspace_forward_told_*` and `test_form_view_newest_activity_falls_back_to_a_number` expect UTC. The code is right.

## What read clean?
- Every job and flow once, none skipped or doubled: daily 23:55 and 00:00, working days (1 January left out as a holiday), Monday and Friday, every second Monday, monthly on the 31st and the 1st, yearly on 31 December and 1 January, every 5 hours, scheduled messages at 23:59 and 00:00, plan reminders, overdue notices.
- Repeating tasks: monthly on the 31st, weekly with a lead, every two weeks, yearly on 29 February, one that ends on 1 January.
- Invoice numbers of 31 December and 1 January issued on both sides of midnight: by year, by a fiscal year from April, GİB and continuous.
- The periods on 1 January: orders, order report, customer report, visitors, tax report (Q1 2027), cash flow, expenses, profit, accountant's pack, aging, shipping report; the Board's Timeline, both calendars, bookings, event visitors.
- Read in the code: booking slots and closed days, preorder dates, access and membership end days, tax exemptions, guest links, volunteer hours and certificates, the Site keeper's day, week and month, the automatic backup's name.

## What was left?
- #22734: a design template's footer kept the year it was opened in; a page made since prints the year of the day it is read (`designer/copyright-year.md`).
- #22752: the Site keeper's list of runs names a day of last year without its year.
- "Today" for a person in another time zone: not looked into here.
- Not tried: a real payment around midnight, a subscription's renewal at a provider, a real assistant's answer after midnight, the Coming up card and the planning board's conflicts on a screen.

Tests: `tests/turn_of_the_year_test.php`, `tests/site_keeper_digest_test.php`.

Related: docs/memory/platform/turn-of-the-year-hunt.md
