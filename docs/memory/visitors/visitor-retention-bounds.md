---
name: visitor-retention-bounds
description: Which visitors rows the retention cleanup removes and which it never removes: the boundary, the summary and backfill limits, the chunk WHERE, failed queries, rows without a start time
module: visitor_retention
---

## Which rows does the cleanup remove?
- `pg_visitor_cleanup_run()` removes rows with `start_timestamp < delete_before` only. `delete_before` is the retention boundary (`pg_visitor_retention_cutoff()`: the first moment of the calendar day `visitor_retention_days` back, site clock, 01:00 where that day's midnight is skipped), lowered with the summary on to midnight of the first day from the oldest visit not yet summarised (`pg_visitor_summary_covered_until()`).
- Whole months first (`pg_visitor_partition_drop_run()`, partitioned tables only), then chunks: `DELETE … WHERE id > cursor AND id <= upper AND start_timestamp < delete_before`, windows of the primary key up to `pg_visitor_last_id_before(delete_before)`.

## Which rows does it never remove?
- With retention 0: none (only the summary, IP clearing and text pruning run).
- A day the summary has not written (its totals row, `dimension = ''`, is written last). A failed `db()`/`db_value()` is fatal outside the upgrade runner, so a run cannot go on deleting after a failed summary query; only the chunk `DELETE` goes through `db_q()`, and a `false` there ends the removal for this run (backlog kept, next tick retries).
- Rows above the hourly rollup backfill cursor (`config.visitor_rollup_cursor`, inclusive) while it is behind; no month is dropped then.
- A row with an id above `last_id` that started before the boundary (written out of order) waits until the boundary passes a later row.
- No month is dropped while the move to InnoDB fills its copy (`visitors_innodb`, `pg_visitor_cleanup_copy_table()`); each chunk is removed from the copy too. Before (#14301): rows removed after they were copied came back with the copy at the swap, since the move copies again only visits whose `stop_timestamp` moved.

## Why does the oldest day skip rows without a start time?
- `pg_visitor_oldest_day()` reads `MIN(start_timestamp) … WHERE start_timestamp > 0`, like the partition plan, the removal preview and the text pruning. Before (fixed in the visitors-table-retention bug hunt): one row with start 0 read as an empty table, so the summary wrote no day, System Status showed no lag, and the removal went up to the full boundary with nothing summed.
- A start-0 row is still removed (0 is before any boundary): `pg_visitor_last_id_before()` takes a latest start of 0 as a row, not as none (visitor row retention bug hunt, `bug-hunt-areas-visitor-retention.md`). Test: `tests/visitor_summary_days_test.php`.

## What did the hunt read clean?
- Cutoff across daylight saving, the 60 % summary budget, the day order, chunk sizes (InnoDB 5,000, MyISAM 1,000 with pauses), `GET_LOCK` against two runs, and the rule that upgrades delete nothing (`visitor-retention-and-cleanup.md`).

Related: docs/memory/visitors/visitor-retention-and-cleanup.md, docs/memory/visitors/visitor-daily-summary.md
