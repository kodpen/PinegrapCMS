---
name: visitors-late-sections
description: The costly sections of the Visitors overview fetch themselves after the page over a long period of a large site: which, when, the request, its rights, one at a time, no script, seconds
module: visitor_periods
---

## Which sections come after the page, and when?
- `pg_visitors_later_parts()` (`pinegrap/includes/visitors/later.php`): Content, Pages and Google and the "Most viewed" lines of the traffic chart when the period holds over 100,000 rows of `visitor_content_hourly`; Page speed over 10,000 rows of `page_vitals_hourly`. The chart and its tiles are in the page at once.
- Only the open tab's parts are asked for; Overview has none.
- Asked with `SELECT 1 ... LIMIT 1 OFFSET <limit>` on the day: 0.02 to 0.03 s. Under the limit the page is drawn whole, as on every small site.
- Why these: seconds over a year on MariaDB / MySQL were Content 5.8 / 4.9, Page speed 3.0 / 1.8, the chart's lines 2.9 / 3.6 (with the chart), Pages and Google 2.3 / 1.5; every other section together under 3.

## What is the request?
- `visitors.php?tab=<tab>&<period>&later=<part>`, with `speed_device`, `speed_order` and `pages_sort` kept. It answers JSON: `html` (the section as the page draws it) or, for `traffic`, `notes` and `heading`.
- It asks the sign-in and the right again: 401, then 403 (`pg_visitors_later_may()`, the rule of `validate_visitors_access()`), 404 for an unknown part. A refusal is a sentence the frame shows with "Try again".
- A new section that takes over a second on a large site: name it in `pg_visitors_later_parts()`; its own file does not change.

## How are two heavy reads kept apart?
- The script (`laterParts()` in `pg_visitors.src.js`) asks for one part at a time, the section named in the address (`#speed`) first; a failed part does not stop the next. Leaving the page drops the request.
- The server holds a `GET_LOCK` per person for the read, 25 s of waiting, then 503: two tabs do not read at once. The session is closed first, so other screens are not held up.

## What if there is no script?
- Each frame has a `<noscript>` link "Show this section" to the same address with `whole=1`, which draws everything in the page.

## What does a print show?
- What is there at that moment: a section still on its way prints its heading with "Loading…", never nothing. After the last one a print is that of the whole page.

## What must stay the same as in the whole page?
- The chart's lines use the points as the series names them (`pg_visitors_later_points()`: a month is `2026-12`). With the first days of `pg_visitor_period_buckets()` the end of each month was left out and the counts were 3 % low.
- Table ids of a late part carry its name (`pg_visitors_table_id()`), else "Show all" opened a table of the page.

## What did it change?
- Seconds until the page / until the last section, a year on the site of [[visitor-screens-measured-large]]: MariaDB 3.1 / 16.8 (whole 16.4), MySQL 2.5 / 13.0 (whole 14.4). 30 days: 1.9 / 4.8 and 2.0 / 2.3, only Page speed waits.
- The sum is not smaller; an index for Page speed was measured and not wanted (92 MB for one section).

## Tests?
- `tests/visitors_later_test.php`; the queue runs in Node there.
