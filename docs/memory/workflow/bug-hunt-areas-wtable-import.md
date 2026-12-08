---
name: bug-hunt-areas-wtable-import
description: Bug hunt of a file or note table brought into a workflow table (wtable_import.php, the API's workspace.tables.import, 2026-12-08): what was fixed, what read clean, what was left
---

## Which area and files?
- The import of a CSV, spreadsheet or note table into a workflow table: `includes/workspace/wtable_import.php`, the import route of `includes/workspace/api_wtables.php` (`ws_api_wtables_import()` and its helpers), tests `tests/workspace_wtable_import_test.php`, `tests/workspace_wtable_import_check_test.php` (`workspace/workflow-table-import.md`, `workspace/workflow-tables-import.md`).
- Hunted in the PR `[iş] Bug hunt — table import`.

## What was fixed?
- A CSV with a BOM and a quoted header (Excel's "CSV UTF-8", many exporters) kept the quotes on its first column name (`"Name"`): the name matched no column and a new table took the quotes. The BOM is skipped before parsing now.
- A negative amount with its sign before the currency (`-$12.50`, `-₺12,50`) was no amount: a money column holding a refund was guessed as text and the cell refused. The sign goes to the amount now.
- On a table with a key, the API's dry run counted rows that change a row by key as rows added, refused them past the room, and took a new row without its key. It counts them as `updated` now, without room, and refuses a keyless new row `key_empty`, as the write does.
- The separator was counted on the first line as written, quoted names included: a header like `"Sizes (S; M; L)"`, and every spreadsheet (its cells all quoted), split on `;`. Only the marks outside quotes count now.
- A file with a blank line above its header took `;` from the blank line, so a comma file came in as one column. The first line with values names the separator now.

## What read clean?
- Header names (empty, repeated, cut), numbers with the site's decimal mark, dates, ticks, the type guess (code-like numbers, status), cell values per type, matching by name, the kept file and its path checks (Windows names too), note tables (code fences, titles, formulas, tags), "Save as data" (worksheet index, rights), the keyed write, the API's pairs, types, one-of fields and the file's reach and size.

## What was left?
- A refused row's line counts the rows the reader kept: blank lines dropped above it make the number smaller than the line in the file. Keeping the file's own line needs the kept table's form changed; not taken up.
