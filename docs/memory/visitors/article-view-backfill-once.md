---
name: article-view-backfill-once
description: The old per-view rows of articles are counted into submitted_form_view_stats once: the start set once, a day's counts and the cursor in one transaction, what doubled them before
module: seo
---

## Why were article views doubled or tripled?
- The step of 2026.4.1 set `sfv_rollup_cutover`, `_cursor` and `_done` every time it ran, and the counter adds. The steps run again from Repair Software doubled every old view; an update from 2026.3.1 cut several times made 3 of 1.
- The step sets them only while `sfv_rollup_cutover` is 0, so a repeat goes on from the cursor.

## Can a cut count a day twice?
- No. `pg_sfv_backfill_chunk()` writes the day's counts and moves the cursor in one transaction. The counts go first: `config` is MyISAM before 2026.4.8 and its cursor does not roll back.
- The cursor moves only from the value that was read (`ROW_COUNT()`), so of two requests on one day the second takes its counts back.

## Are doubled numbers put right?
- No: a daily row does not say which half came twice.

Tests: `tests/article_views_backfill_test.php`.

Related: docs/memory/visitors/article-view-daily-bucket.md, docs/memory/visitors/visitor-rollup-consistency.md
