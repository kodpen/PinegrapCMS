---
name: features-merged
description: Plan (owner 2026-12-22): the merging steps the six censuses of plan merge-candidates-census give: one search window and one list of record kinds, one task row, one file reader; SM, TM, FD steps
priority: 6
---

## What is asked?
- Owner (2026-12-22): features spread over several areas are merged. Each area was counted first (`plans/merge-candidates-census.md`); this plan holds the steps the architect wrote from a census. A step here changes nothing a person may do; what does is asked of the owner and written here once answered.
- A step reads its census first: it names the files, the functions and which side's way wins.

## Search (census `ui/search-boxes-merge-census.md`, `-proposal.md`)
- SM1 (M) The search window as one script: the dialog, field, list, keys, marks, headings and states of `workspace_palette.js` become one panel script that takes its source, its filters and what a choice does. The Workspace's box moves onto it and shows nothing new but a waiting sign and the panel's words of a failure. `ws_fold()` calls `pg_list_search_fold()`; `lower()` becomes `pgFoldTR()` with a fold that keeps the length for the marks.
- SM2 (M) after SM1: one list of record kinds. `ws_record_kinds()` holds columns and address for the ten kinds both boxes find; `search.php` and `ws_ref_search()` read it; `TYPE_META` goes and the server sends the address. The panel's scope wins: a manager no longer finds an administrator's account. A tag already written resolves as today.
- SM3 (M) after SM2: the panel's own kinds (menus, calendars, campaigns, styles, regions, short links) join the list.
- SM4 (M) after SM3: the panel's box on that window (`decisions-made-product-279.md`). `#SearchBox` and its part of `backend.src.js` go. Kept: screens and settings as the first group, Load More, the last search, the settings chip that opens after the window closed, the toolbar's `target=_parent`.
- SM5 (S) after SM4: the Workspace's window finds screens and settings as its last group, by the reader's rights.

## Tasks (census `workspace/tasks-merge-census.md`, `-2.md`)
- TM1 (M) The task row's parts as one set (column chip, priority, clip, notes, progress, "Made by", "Mark done", people menu) in `workspace_my_tasks.js`; `taskRows()` and `row()` only place them, `taskCard()` takes the chip and the icons. My Tasks' way wins. Starts once the faults the census opened on these rows are fixed.
- TM2 (S) after TM1: `barEmptyFound()` in a channel's List; one list of status icons in PHP; a channel's figures end the week by the language, as My Tasks.
- Kept: a channel's List keeps its cards (owner 2026-11-10); "today" by the reader's day or the site's is not changed here.

## Forms and Data tables (census `workspace/submissions-data-tables-merge-census.md`, `-2.md`)
- FD1 (M) One reader of a file's cells in `includes/fn/`: the table import's numbers, the form import's dates and formula guard; both imports call it, and a date is read by the site's date order in both.
- FD2 (M) Submitted Forms narrowed to one form offers its answers as columns, hidden at first, through `pg_submitted_form_export_fields()`.
- FD3 (S) Edit Submitted Form's fields and pills in the look.
- FD4 (M) A flow copies answers (`decisions-made-product-279.md`): once a form is picked, "Read a record" gives each answer as a value of its own, every type but file and signature; the row "Add a row to a table" writes keeps the submission's link.
- FD5 (S) after FD4: a ready flow "Form answers into a Data table".
- FD6 (M) after FD4: a submission deleted by its retention rule or an erasure takes the rows a flow added for it (`decisions-made-product-289.md`, schema 82); the summary and export count them and the linked rows kept.

## Close-out
- By the architect: MC2 and MC5 gave `plans/features-merged-2.md`; MC4 gave `plans/features-merged-3.md`. When every step has landed, what was decided moves to the areas' files and this file is deleted.

Related: docs/memory/plans/merge-candidates-census.md, docs/memory/ui/search-boxes-merge-proposal.md
