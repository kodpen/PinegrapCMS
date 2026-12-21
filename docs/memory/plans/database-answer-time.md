---
name: database-answer-time
description: Plan (2026-12-21): the site says when its database server answers slowly; steps DA1 the Database Engine figure and findings, DA2 the hourly record, DA3 the Performance Log
priority: 7
---

## Why?
- On a running site every screen took 20 to 30 s while PHP, CPU and disk were free: each query cost 4 to 25 ms, because the host's InnoDB memory was 128 MB for a whole shared server. Finding it took an afternoon in the host's tools (`platform/database-answers-slowly.md`).
- The product moved its tables to InnoDB and already reads the buffer pool's size (`pg_db_server_facts()`), but names no fault in it and measures no answer time. The site should say it in one line.

## Which steps?
- DA1 (S) The Database Engine screen measures the answer time and names two findings.
- DA2 (S) The hourly run keeps the figure; System Status shows a slow server.
- DA3 (S) The Performance Log reads its summary in one pass.

## What does DA1 change?
- A pure-edged helper in `includes/fn/db_maintenance.php` times twenty single-row reads by primary key spread over the id range of the database's largest InnoDB table, each with `SQL_NO_CACHE`, and answers the median and the slowest in milliseconds; nothing is written. A table without a numeric key falls to the next largest; none at all gives no figure.
- `database_engine.php`, the card that lists the server's facts: a row "Query answer time" under "Buffer pool", as "6.2 ms (slowest 41 ms)", measured when the screen is opened.
- Two findings in the Findings card through `pg_db_table_findings()`, drawn as the findings there are. Both end with what to do: the host sets `innodb_buffer_pool_size`; nothing on the site changes it.
- The median at 5 ms or more: "The database server answers slowly: a read by key takes N ms; under 1 ms is usual. Every screen pays this for each of its queries."
- The buffer pool smaller than the catalog's InnoDB data and index bytes: "InnoDB memory (X) is smaller than this database's InnoDB tables (Y): the server reads them from disk."
- Tests: the median and the threshold as pure functions; the finding's rows from made-up facts. Screen check on a sandbox at 1440 and 390 px, both themes; the slow case shown by a test double, as a sandbox answers in 0.1 ms.
- About 250 lines. Any time.

## What does DA2 change?
- Beside the hourly table health check (`check_and_repair_database_tables()`) the cron run takes DA1's measure and keeps the last 48 medians in a cache file, not a table: twenty reads an hour.
- System Status draws a warning row only while the median of the last six hours is 5 ms or more, with the figure and a link to the Database Engine screen; a healthy site gains no row. The Database Engine row adds the day's range beside the measure of the moment.
- The card reads the record and never measures in a page build (`ui/dashboard-first-paint-cost.md`). After DA1. About 200 lines.

## What does DA3 change?
- `view_performance_log.php` groups `perf_stats` three times for its summary, its slowest list and its memory list, then sorts `perf_log` by duration: on that site the screen ran into the server's 60 s limit with the two tables at 60 MB.
- Measure first on a sandbox seeded to that size; then one grouped read of `perf_stats` for the period, the three tables made from it in PHP. The slowest requests keep their query unless the measure names it; an index is a schema change and is asked, not added.
- The figures before and after go into the PR and `ui/performance-log-screen.md`. No screen changes. About 200 lines. Any time.

Related: docs/memory/platform/database-answers-slowly.md, docs/memory/data/table-engines-and-row-size.md, docs/memory/data/database-engine-hunt.md, docs/memory/ui/performance-log-screen.md, docs/memory/platform/performance-monitor-cost.md
