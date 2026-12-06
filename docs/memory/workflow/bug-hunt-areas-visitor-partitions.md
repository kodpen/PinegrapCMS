---
name: bug-hunt-areas-visitor-partitions
description: Bug hunt of the visitors table monthly partitions (2026-12-05): bounds, names, plan, SQL, layout, month turns; two faults fixed (#13803), one issue (#13810)
module: visitor_partitions
---

## What was hunted?
- `includes/fn/visitor_partitions.php`: month bounds and names, `pg_visitor_partition_plan()`, `_alter_sql()`, `_layout()`, `_to_open()`, `_to_drop()`, `_support()`, `_convert()`, `_drop_run()`, `_open_run()`, the card text.
- Its callers: the cleanup's month drop (`visitor_retention.php`), the daily look in `job.php`, the 2026.4.10 step, the move's split copy, the card on `database_engine.php`.
- The month functions were run in eleven zones with clock changes at midnight (Havana, Asuncion, Cairo, Santiago, Apia, Lord Howe, Beirut, St Johns, Chatham) over 2020-2027: bounds rise, the current month is in the plan, a later look opens no name twice.

## What did it fix?
- PR #13803: a month starts at the first of two midnights. In Havana the clock falls back from 01:00 to 00:00 on the first Sunday of November (1 November 2026); `mktime()` answered the second midnight, so October's partition was named `p202611` and November opened as `p202611_<bound>`. `pg_visitor_partition_month_start()` steps back to the first one.
- PR #13803: a failed opening of the coming months is tried every hour; the activity log got the same line every hour. Now only a failure after one that did not fail, or with another error (`pg_visitor_partition_failure_new()`).

## Which issues did it open?
- #13810: a `pmax` over 50,000 rows never gets its months back on a site with more than about 550 visits a day; how to bring them back is a decision.

## What was read clean?
- Year turns, months that start in a skipped midnight hour, the plan's 36-month floor and a future oldest visit, the ALTER's key widening, the layout checks (MySQL 5.7 expression without backticks, MAXVALUE, names between backticks), the drop never taking the last month or `pmax`, the drop held while the rollup backfill is behind, the server check (MySQL 8 by version, plugin elsewhere), the file patterns and the restore without partitions.

## What is no fault?
- A sliver month named `pNNNNNN_<bound>` after a change of the site's time zone: decided in the code and `visitors/visitor-monthly-partitions.md`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/visitors/visitor-monthly-partitions.md
