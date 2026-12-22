---
name: database-answer-time-measure
description: How the Database Engine screen measures the database server's answer time (twenty reads by key, median and slowest), its "Query answer time" row, and the two findings slow server and small buffer pool
module: db_maintenance
---

## What is measured?
- `pg_db_answer_time($catalog)` in `includes/fn/db_maintenance.php`: twenty single-row reads by primary key, each `SELECT SQL_NO_CACHE <key> FROM <table> WHERE <key> = <id>`, timed one by one; nothing is written. Answers `median`, `slowest` (ms) and `reads`, or null.
- The table: the largest InnoDB table of the catalog whose primary key is one whole-number column (`pg_db_answer_time_pick()`); a table with a text or two-column key falls to the next largest; none at all gives no figure (row shows "—").
- The ids: spread evenly from MIN to MAX of the key (`pg_db_answer_time_ids()`), both ends included; a range shorter than twenty is read round again, so a one-row table still gets twenty reads. An id with no row is still a read by key.
- A server that refuses `SQL_NO_CACHE` is read without it from that read on; a failed read gives no figure.
- The second argument `$read` (a callable taking the SQL) stands in for the reads; the screen check shows the slow case with one that waits.

## Where is it shown?
- Database Engine (`database_engine.php`), the server facts card: "Query answer time" under "Buffer pool", as "6.2 ms (slowest 41 ms)" (`pg_db_answer_time_label()`). `pg_db_answer_ms()` prints every figure: two decimals under 1 ms (a sandbox shows "0.05 ms"), one under 10 ms, none above, judged on the rounded figure: 9.97 prints "10", 0.998 "1.0" (#17392).
- Measured each time the screen is opened and put into the facts as `answer_time`; never in a page build of another screen. The general job keeps an hourly record for System Status and the day's range (`database-answer-time-record.md`).

## Which findings does it give?
- Both in the Findings card through `pg_db_table_findings()`, level warning, ordered among warnings by this database's InnoDB bytes. Both end with "The host sets innodb_buffer_pool_size; nothing on the site changes it."
- `answer_slow`: the median at `pg_db_answer_slow_ms()` (5 ms) or more: "The database server answers slowly: a read by key takes N ms; under 1 ms is usual. Every screen pays this for each of its queries."
- `buffer_pool_small`: `innodb_buffer_pool_size` smaller than the sum of data and index bytes of the catalog's InnoDB tables (MyISAM not counted): "InnoDB memory (X) is smaller than this database's InnoDB tables (Y): the server reads them from disk."
- No measure or an unread pool size gives no finding.

## Why?
- A shared host with a 128 MB buffer pool answered each query in 4 to 25 ms and every screen took 20 to 30 s; finding it took an afternoon (`platform/database-answers-slowly.md`). A sandbox answers in about 0.1 ms.

## What tests it?
- `tests/db_answer_time_test.php`: median, threshold, summary, table pick, ids, label and both findings from made-up facts.

Related: docs/memory/data/table-engines-and-row-size.md, docs/memory/data/database-engine-hunt.md, docs/memory/platform/database-answers-slowly.md
