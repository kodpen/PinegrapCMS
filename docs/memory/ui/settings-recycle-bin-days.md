---
name: settings-recycle-bin-days
description: Where the Recycle Bin's days are set (Visitors and privacy › How long we keep data › Keep the Recycle Bin for): which bins read them, the limits, who changes them, what a shorter figure does
module: privacy_retention_overview
---

## Where are the Recycle Bin's days set?
- Site Settings › Visitors and privacy › How long we keep data (`pgset-retention`), field "Keep the Recycle Bin for" (#21483). Before, every bin read `config.recycle_retention_days` and no screen wrote it.
- It is a column of `config` (NOT NULL, default 30), not a `config_text` row: the save writes the column the readers already use.

## Which figures are taken, and who gives them?
- Whole days from 1 to 365 (`PG_RECYCLE_DAYS_MIN`, `_MAX`). 0, a figure outside or a word is refused at its field and nothing of the pane is saved (`pg_recycle_days_input()`).
- 0 is not "never": every reader takes 0 as 30, so the field refuses 0 and shows a stored 0 as 30 (`pg_recycle_days_applied()`).
- A stored figure over the limit (written by hand in the database) is shown and kept while it is not changed.
- An administrator alone. Another reader of the pane sees the row "Recycle Bin" in words, and a figure they post is left out. The change is in the audit trail with the old and new days.

## Which bins read them, and when?
- File Manager and catalogue: `pg_recycle_purge_if_due()`, at the first visit of the day to the File Manager or the catalogue's explorer (`config.recycle_last_purge`): folders, pages, files, page styles, short links, products, product groups.
- Workspace: `ws_wtable_bin_purge()` (tables, rows) and `ws_task_bin_purge()` (tasks) in `workspace_recurring_job.php`.
- Kept past the days: a page with submitted forms, a task with time on an invoice.

## What does a shorter figure delete at the save?
- Nothing. It holds from each bin's next cleanup. Tried on a sandbox with items 10 and 3 days old, 30 changed to 7: none left at the save, the 10-day ones left with the next cleanup and the 3-day ones stayed (confirmed 1, 2026-12-26).

Related: docs/memory/ui/settings-privacy-retention.md, docs/memory/workspace/task-bin.md, docs/memory/workspace/workflow-tables-bin.md
