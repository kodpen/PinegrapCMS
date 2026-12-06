---
name: visitor-pmax-overflow-move
description: A visitors table split into months whose pmax holds over 50,000 rows gets its months back by the copy-and-rename move (kind split), started by the general job, no button (#13810)
module: visitor_partitions, visitor_retention
---

## What happens when pmax is over the limit?
- `pg_visitor_partition_open_run()` still refuses `REORGANIZE PARTITION pmax` above `PG_VISITOR_PARTITION_OVERFLOW_MAX_ROWS` (50,000): it copies the rows while every visit waits. Marker: state `waiting`, reason `overflow`.
- The #426 copy-and-rename move then takes the table: `pg_visitor_move_kind($engine, 'monthly', $splittable, $overflow_full)` gives `split`. The copy is built with all months from the oldest visit (`pg_visitor_partition_plan_for()`), filled in chunks, swapped by `RENAME TABLE`.
- Architect (2026-12-06): the general job starts it, with no button; REORGANIZE keeps its 50,000-row limit; the card's Monthly partitions line says the move brings the months back.

## Why?
- Symptom (#13810): on a site with ~550+ visits a day whose job did not open months for two months, every new visit landed in `pmax` too, so it never fell under 50,000; the state stayed `overflow` for good and old rows went a chunk at a time, as if the table were not split.

## Where is "full" decided?
- `pg_visitor_partition_overflow_full($rows)` (pure, > limit) on `pg_visitor_partition_overflow_rows()` (COUNT with LIMIT 50,001).
- `pg_visitor_move_step()` counts it on each look; a `split` copy already under way is kept even if the cleanup took `pmax` under the limit meanwhile.
- `pg_visitor_move_due()` looks hourly, not daily, while the partition marker says `overflow`.
- `database_engine.php` reads the partition marker (no count on page load); the Split into months now button is hidden for this case; the alert shows the copy's progress, a failure (retried in a week) or a hold reason.

## What happens after the move?
- `pg_visitor_move_finish()` of a `split` move resets the partition marker (state empty, `checked_at` 0), so the next tick reads the new months and the overflow line goes.
- The hold reasons of the `split` kind apply: retention period set, no cleanup backlog, free disk (`pg_visitor_move_disk_needed()`), a week after a failure.

## What was not tried?
- Unit tests only (`tests/visitor_pmax_move_test.php`); no run on a MySQL 5.7 / 8 or MariaDB server.

Related: docs/memory/visitors/visitor-monthly-partitions.md, docs/memory/visitors/visitor-retention-and-cleanup.md
