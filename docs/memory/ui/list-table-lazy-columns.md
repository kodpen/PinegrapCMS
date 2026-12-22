---
name: list-table-lazy-columns
description: A lazy column of the list table driver: hidden at first, its cells read only while it is shown, one read a batch; the source's lazy callable, the rows request's shown and ids, the waiting cell
module: list_table
---

## What is a lazy column?
- A column spec with `lazy` (`pg_list_table_column()`): always hidden at first, hideable, never sorted, never a quick edit field. For values that cost a query of their own and that few people show. Used by Submitted Forms' answers (`submitted-forms-answer-columns.md`).
- The source's `lazy` callable takes `(ids, column keys)` and answers id => key => `pg_list_cell()`, or `false` when its query failed (the batch then fails; never an empty column). It is called once a batch, and never while no lazy column is shown.
- Not for a source with its own `page` callable (it reads its batches itself).

## How does the server know what is shown?
- The columns menu's choice lives in the browser (localStorage), so the page is printed without lazy cells. `pg_list_table_show($source, $keys)` marks the shown ones from the request: the rows action's `shown`, the Excel export's `columns`.
- A row has no cell at all for a lazy column that was not read (`pg_list_table_row_data()`); a form with 60 fields prints 60 headings, not 60 empty cells a row.

## What does the browser do?
- `lazyShown()` names the shown keys in every rows request. For rows already on screen `Driver.fillLazy()` asks `list_table_rows` with `ids` (at most 500, `pg_list_table_lazy_max()`) and `shown`: the answer holds the ids and the lazy cells alone. The ids are read again under the list's own WHERE, so a record out of the viewer's reach has no row there.
- It runs when a column is shown, when a list opens with one kept shown, and after a batch that was asked before the column was shown.
- Until its value is there a cell is a waiting one ("…", `data-pg-wait`); a failed request says so in the list's foot with "Try again". A record missing in the answer gets an empty cell and is not asked for again.
- The Details panel and the phone card show a lazy value only once it was read, unlike other hidden columns.
- `columnsMove()` keeps the stored place of keys the list does not have now, so moving a column under one form keeps the order of another form's answers. Reset clears every choice of the list.

## Where is it tested?
- `tests/submitted_forms_answer_columns_test.php` (server), `test_list_table_js_lazy_columns` (Node).

Related: docs/memory/ui/list-table-driver.md, docs/memory/ui/list-table-driver-browser.md
