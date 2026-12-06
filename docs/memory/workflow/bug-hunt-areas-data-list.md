---
name: bug-hunt-areas-data-list
description: The bug hunt of the Workspace Data list (includes/workspace/wtable_list.php, 2026-12-05): the one fault it fixed and what read clean
---

## What did the Data list hunt read?
- `includes/workspace/wtable_list.php` with `tests/workspace_wtable_list_test.php` and `tests/workspace_wtable_bulk_delete_test.php`, and the calls of the screen `workspace_wtables.php` (list view, bulk Delete, the list's script).

## What did it fix?
- The line under the title Data said "1 tables" to a person with one table: `ws_wtable_list_count_text()` had one plural text. One table now reads "1 table" (`'1 table'` key); pinned in `test_ws_wtable_list_count_text`.

## What read clean?
- Scopes, their counts and picks (a channel table counts only under Channels), the bar's segments and select, the deleted option of the select.
- Cells: escaping of names, descriptions, owners, channels and confirms; sort values (the browser compares numbers as numbers, so Canvases sorts right without a number kind).
- Bulk Delete: ids (positive, once, at most 200), a table read but not owned is named, one out of reach only counted (`ws_wtable_delete_check()` answers not_found first), the texts.
- The deleted list's cells and the expiry day.

## What was seen but left?
- The phone card's place line writes `#name` for a private channel too, where the wide list draws a lock: a look question, not fixed.
