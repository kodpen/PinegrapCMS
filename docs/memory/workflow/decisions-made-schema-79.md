---
name: decisions-made-schema-79
description: Decisions made, schema part 79 (2026-12-22): perf_stats primary key (hour_start, bucket_key), idx_hour goes; three indexes on ws_mail_items and aclfolder; none on perf_log.duration_ms
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-78.md`.

## Does the primary key of perf_stats start with the hour? (owner, 2026-12-22, agent channel poll, message 5094)
- Before: PRIMARY KEY (`bucket_key`, `hour_start`) with `idx_hour`. The key starts with a hash, so one hour's buckets lie all over the table; the Performance Log and the dashboard's performance cards read a period, and on a slow database server that read from disk is the screen's time (`platform/database-answers-slowly.md`).
- Measured on a sandbox by step SQ2 of `plans/slow-screens-query-count.md` (#17499), pages read on a cold opening with 220,000 buckets: last 24 hours 2,656 to 138, last 7 days 3,465 to 952, last 30 days no gain (3,465 to 3,733). The time on a slow server was estimated from the pages, not measured.
- Asked with two choices: change it, or wait for the next problem reports (the change that reads the table once instead of three times landed on 2026-12-21). Owner: "Değişsin".
- Decided: PRIMARY KEY (`hour_start`, `bucket_key`); `idx_hour` is dropped, the new key covers it. No new column or table.
- Shape: one migration step of the open version. It reads the key's present order and skips when it already starts with `hour_start`; the key change and the drop of `idx_hour` go in one ALTER, so the table is rebuilt once. The table holds at most 200,000 buckets (`PERF_MONITOR_MAX_ROWS`).
- Running sites: `INSERT ... ON DUPLICATE KEY UPDATE` in `perf_monitor_shutdown()` stays as it is, the two columns are unique as before; no row is rewritten or lost.

## Are the three indexes the slow screens lacked added? (owner, 2026-12-22, agent channel poll, message 5076)
- Found by the steps of `plans/slow-screens-query-count.md` (#17470, #17467, their "Missing index" sections); no new column or table.
- Asked with three choices: all three, only the two measured ones, none. Owner: "Üçü de eklensin".
- `ws_mail_items` `idx_conversation_direction` (`conversation_id`, `direction`, `id`): the menu's unread mail count, run on every panel page of a person who reads a mailbox, 320 ms to 32 ms on a trial installation. `idx_conversation` (`conversation_id`, `id`) stays.
- `ws_mail_items` `idx_box_blocked` (`box_id`, `blocked_at`): the Blocked e-mail view's query, 1,319 ms to 0.2 ms at the same place.
- `aclfolder` `idx_user_folder` (`aclfolder_user`, `aclfolder_folder`): the table had no index, so every read of a person's folder rights walked it whole; 20,000 rows: 2.5 ms to 0.06 ms. A plain index, not UNIQUE: two rows for one person and folder may exist.
- Shape: one migration step of the open version with `install_add_index()` alone, safe to run twice; a step of its own (11.0.342, `data/screen-read-indexes.md`).

## How did the architect settle the rest? (architect, 2026-12-22)
- The PR measures the rebuild on a 200,000 row table and a write before and after; a rebuild past the upgrade's pass budget or a dearer write comes back to the architect before the step is written.
- The dashboard's readers (`includes/dashboard/brief.php`, `widgets/widget_23.php`, `v2/cards/perf.php`) are passed through EXPLAIN with the new key.
- No index on `perf_log.duration_ms`, not asked of the owner: it made the last 24 hours read more pages (42 to 171), costs a write on every slow request, and was dropped in 2026.3.1 for that (`platform/performance-monitor-cost.md`).

Related: docs/memory/platform/performance-monitor-cost.md, docs/memory/ui/performance-log-screen.md
