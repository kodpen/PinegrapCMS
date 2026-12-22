---
name: database-answer-time-record
description: The hourly answer-time record (last 48 medians in a cache file), the System Status row while the six-hour median is slow, and the day's range on Database Engine
module: db_maintenance
---

## What does the hourly run keep?
- Part `db_answer_time` of `job.php` calls `pg_db_answer_hourly_run()`: once an hour (`pg_db_answer_record_due()`) it takes DA1's measure (`pg_db_answer_time()`, twenty reads by key, `database-answer-time-measure.md`) and adds the median to `data/temp/db_answer_time.json`.
- A cache file, not a table: `{"checked_at": unix, "medians": [{"at": unix, "ms": float}, …]}`, oldest first, the last 48 kept (`pg_db_answer_record_keep()`, two days). A lost file is rebuilt by the next runs.
- The file is stamped before the reads, so a run that stops halfway waits an hour; a run with no figure (no table fits, a failed read) only stamps.
- One run at a time: the run takes `db_answer_time.json.lock` (flock, non-blocking) and reads the record again under it; a tick that finds it held leaves the run to the holder. Before, two overlapping ticks of the general job (it is not locked against itself) each added a median for the same hour (#17392).
- A stamp ahead of the clock (the server's time set back) makes the run due at once; it held the run off until that hour came round (#17392).
- Between runs a tick costs one small file read.

## When does System Status show it?
- Row "Database Answer Time" (chip label "Answer time", warning, link `database_engine.php`) only while the median of the medians of the last six hours is 5 ms or more (`pg_db_answer_slow_row()`, the threshold `pg_db_answer_slow_ms()`). One slow hour among six does not raise it; a healthy site or an empty record gains no row.
- Text: "over the last six hours a read by key took N ms; under 1 ms is usual", ending with the host's `innodb_buffer_pool_size`. Value: "N ms".
- Not scored: the title has no weight in `$check_weights`, as the host's server is no fault the site can fix. In `pg_maintenance_scan_fix_map()` with kind `none`.
- The card reads the record and never measures in a page build (`ui/dashboard-first-paint-cost.md`).

## What does Database Engine add?
- The "Query answer time" row: the measure of the moment, then " · last 24 hours 0.5–12 ms" from `pg_db_answer_day_range()` / `pg_db_answer_day_label()`, the lowest and highest hourly median of the last day. When both print alike (one run, or close runs) it is one figure, " · last 24 hours 6.2 ms"; it read "6.2–6.2 ms" (#17392). Without a record, the measure alone.

## What tests it?
- `tests/db_answer_record_test.php`: the file's shape, keep-48, due once an hour, the six-hour median and when the row shows, the day's range and its label.

Related: docs/memory/data/database-answer-time-measure.md, docs/memory/platform/database-answers-slowly.md, docs/memory/platform/general-job-parts.md
