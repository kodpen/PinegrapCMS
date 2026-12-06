---
name: bug-hunt-areas-visitor-retention
description: The bug hunt of visitor row retention (2026-12-05): the retention boundary, the daily summary's day, the pruning run and the rows it keeps; three faults fixed, one left for a bug issue
module: visitor_retention
---

## What was hunted?
- `includes/fn/visitor_retention.php`: the retention period and its input, `pg_visitor_retention_cutoff()`, the summary's day order and day writing, `pg_visitor_cleanup_run()` with its lock, budget, backfill ceiling, month drop and primary-key chunks, the preview, the button's result text.
- The earlier hunt of this file (`bug-hunt-areas-13.md`, `visitors/visitor-retention-bounds.md`) fixed the oldest day past start-0 rows; not read again.

## What did it fix?
- The PR "[iş] Bug hunt: visitor row retention", three faults, each with its test:
- Where the clock springs forward at midnight (Cairo, Santiago, Asuncion), a day starts at 01:00 and `strtotime('+1 day')` from there ended it at 01:00 of the next day: the summary counted the next day's first hour in both days. A day now ends at the next calendar day's own midnight, `pg_visitor_day_bounds()` (`tests/visitor_summary_days_test.php`).
- In the same zones the retention boundary, counted back from today's first moment (01:00 on such a day), landed at 01:00 of the day N days back: without the summary that day's first hour went a day early. The boundary is now the first moment of the calendar day N days back (`tests/visitor_retention_test.php`).
- `pg_visitor_last_id_before()` looked up the last id only for a latest start above 0: where every row before the boundary had start 0, nothing was removed while the card kept counting them as older than the period and the button said no older records were left. A start of 0 is now removed like any row before the boundary (source test in `tests/visitor_summary_days_test.php`; no database in the hunt's session to run it on).

## What was left, and why?
- `includes/fn/visitor_figures.php` ends a day with `strtotime('+1 day', $day_start) - 1` in three places (the window bound, the day split, the day parts): the same one-hour overlap after a midnight clock change. Outside the hunt's file; its `bug` issue could not be opened from the hunt's session, so the PR body names it for a coordinator to open. `pg_visitor_day_bounds()` is the fix.

## What was read clean?
- The input bounds (0 or 7–3650), the summary's day order and the hourly rewrite of the last two days, the totals row written last, the rest row, `pg_visitor_summary_covered_until()`, the backfill ceiling and the month drop held while it is behind, the chunk WHERE and its pauses, the GET_LOCK pairing, the marker and when a pass is due.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/visitors/visitor-retention-bounds.md, docs/memory/visitors/visitor-daily-summary.md
