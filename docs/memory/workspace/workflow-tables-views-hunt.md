---
name: workflow-tables-views-hunt
description: Bug hunt of the Data table views, pickers, downloads, My tables and the customer card's rows (#15613 to #15723; hunt #15892): what was fixed, what read clean, what was left
---

## What was fixed?
- The API's rows listing and `GET /workspace/tables/{id}/export` kept every row when `where` was no JSON list (`{...}`, broken JSON): `ws_wtable_query_active()` read the null as no query, so the refusal written for it never ran. Now 422 (`workflow-tables-query.md`).
- "Clear" beside the filter tags led from the Calendar or Gallery back to the Table view; it now keeps `$view_qs` (view, column, month), as each tag's "×" and the bar's own Clear already did.

- Second hunt (2026-12-22): on a phone the Calendar of a month with no row was a blank card; it says "No row in this month." (`workflow-table-calendar.md`).

## What read clean?
- CSV: the byte order mark, every text cell and heading behind `pg_csv_formula_guard()`, numbers and ISO dates unguarded; xlsx writes text as inline strings only. The screen's filtered download reads the query as the rows card does; the API checks view access.
- Calendar: wall-clock dates (no zone shift), days stepped at noon, month edges and the weeks around them, rows without a date counted after the filter, the "+" day's value, the address kept on save.
- Gallery: covers through `ws_task_files_read()` for the reader, linked texts through `ws_wtable_link_texts()`, the page offset kept.
- My tables on Today: each id passes `ws_wtable_for(..., 'view')`, binned tables left out.
- Pickers: the search answers writers only and kinds the column and reader allow. The customer card's table rows pass `ws_wtable_access()`.

- Second hunt, seen on a sandbox: an empty table, one with no column, no picture column, 205 rows, a filter that keeps none, the longest name, a read-only share, a private channel's table (refused, its download too), a linked table the reader does not read (the link worded so, its lookups empty, downloads too), a refused save coming back to its month with what was typed, My tables.

## What was left?
- Issues of the second hunt: #17857 (a Gallery page past the last row says "No row yet"), #17858 (New row keeps the day of the Calendar's "+" pressed before it), #17873 (a looked-up checkbox downloads as No with no linked row), #17874 (looked-up money downloads without its currency), #17875 (a stored 30 February shows as 2 March).
- The Board view took no filter (the head hid "Filter" there), while Table, Calendar and Gallery took the query bar's filter and sort; since #16037 it keeps it (`workflow-table-board.md`).
