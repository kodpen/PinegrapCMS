---
name: bug-hunt-areas-visitors-table-retention
description: The bug hunt of the visitors table retention (2026-12-08, #14301): which rows and tables visitor_retention.php removes and which never; one fault fixed, what read clean
module: visitor_retention
---

## What was hunted?
- `includes/fn/visitor_retention.php`: `pg_visitor_cleanup_run()` and its bounds (the boundary, the summary it waits for, the backfill ceiling, the chunk windows, the month drop), and the parts that drop or replace whole tables: the move to InnoDB (copy, last passes, swap, check, removal of the old table) and the rebuild.
- An earlier hunt of the same file: `bug-hunt-areas-visitor-retention.md`; its fixes were not read again.

## What did it fix?
- PR #14301: rows the cleanup removed while the move to InnoDB was filling its copy came back at the swap. The move copies again only the visits whose `stop_timestamp` moved, so a row removed after it was copied stayed in `visitors_innodb`.
- It happened with the hourly cleanup during a long copy, a month dropped meanwhile, and "Clean up visitor records now" after "Move to InnoDB now"; the rows stayed until the next pass removed them again.
- Each chunk is now removed from the copy too, and no month is dropped while a copy is there (`pg_visitor_cleanup_copy_table()`, `tests/visitor_retention_test.php`).

## Which issues did it open?
- None.

## What was read clean?
- The boundary and the summary's covered day, the summary's day order and the totals row written last, the backfill ceiling (the cursor is counted through, so ids up to it go) and no month dropped while it is behind, contiguous id windows that pick up a failed chunk on the next run, the lock shared by cleanup, move and rebuild.
- The move: the copy dropped only before the swap, the old table dropped only after every row within the period is found in the new one, a lost marker leaving the old table in place, the IP clearing held while the copy is filled.
- The rebuild removes no row.

## What could not be verified?
- No database in the hunt's session: the fix is covered by a pure test and a source test only.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/visitors/visitor-retention-bounds.md
