---
name: bug-hunt-areas-visitor-figures
description: The bug hunt of the visitor figures module (2026-12-05): day windows, the day split, the days moved to the rows, around midnight clock changes and range edges; one fault fixed (#13633)
module: visitor_figures
---

## What was hunted?
- `includes/fn/visitor_figures.php`: `pg_visitor_window_bounds()`, `pg_visitor_day_split()`, `pg_visitor_parts_move_days()`, `pg_visitor_summary_run()`, the parts' SQL, the days without a dimension, `pg_visitor_merge_rows()`, `pg_visitor_series()` by grain, the totals and breakdown.
- Their callers' windows were read for the same day-end fault: `includes/fn/visitor_periods.php` (`to_ts` from the next day's midnight), the alerts' today and yesterday, the API's day loop from noon. None had it.
- Earlier hunts: `bug-hunt-areas-visitor-statistics.md`, `bug-hunt-areas-visitor-retention.md`; not read again.

## What did it fix?
- PR #13633 "[iş] Bug hunt: visitor figures": the three places that ended a day with `strtotime('+1 day', $day_start) - 1` now end it before the next calendar day's own midnight, `pg_visitor_day_bounds()`. Where the clock springs forward at midnight (Cairo, Santiago, Asuncion) the next day's first hour was counted twice (`tests/visitor_figures_test.php`).

## Which issues did it open?
- None.

## What was read clean?
- The run of summarized days by noon steps, a cut day read from the rows, today never from the summary, neighbouring days of a source joined again after a move, a summarized day always holding a row of every dimension (the empty value included), the deeper read when both sources answer, the rest row kept out of the lists, the hour series on a 23- or 25-hour day.

## What is no fault?
- `summary_days` in a breakdown still counts a day moved to the rows: the totals come from the summary for it.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/visitors/visitor-figures-module.md
