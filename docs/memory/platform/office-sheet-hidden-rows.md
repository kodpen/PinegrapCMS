---
name: office-sheet-hidden-rows
description: Rows and columns hidden in an Excel file (by hand, by a stored filter, size 0) are left out of the preview's grid; "3 hidden rows, 1 hidden column" and Show under the sheet; find, CSV, edits, saves
module: office
---

## Does the preview draw a row or a column hidden in the file?
- Not since PR #19259: they are left out, in the File Manager (panel, Quick Look, file window) and a channel's Preview, looked at or edited. A line under the sheet says how many ("3 hidden rows, 1 hidden column") with "Show", which draws them; the button is then "Hide". A sheet that hides nothing has no line. Before, they were drawn like any other.
- Architect (2026-12-23): hiding is how the file is laid out, not an access rule; whoever may read the file may read them.

## What counts as hidden?
- .xlsx: a `<row>` or `<col>` with `hidden` (a stored filter sets it on its rows) or a height or width of 0 (`pg_office_size_hidden()`). .xls: the flag or a size of 0 in the ROW and COLINFO records (`Pg_Sheet_Xls_Reader::pg_note_hidden()`), handed over by `pg_sheet_rows()`'s fifth argument.
- .ods is not told apart: its hidden rows are drawn.
- Counted among the rows the server sent and the columns the grid has: a file hiding every column after its last is not said to hide 16,000, and hidden rows take their place in the 2,000 rows read.

## How does the grid get them?
- Every row is still sent, a hidden one with `hide: true`; the hidden columns are `sizes.hidden`, a list of 0-based numbers, present only when there are any. A width of 0 is not sent as a width, so Show draws the column at its text's width.
- `arrange()` leaves the hidden rows out unless the sheet's view has `all` (Show). A hidden column's cells stay in the table with the `hidden` attribute, because a cell's place in its row is its column: code walking `tr.cells` skips `hidden` ones.
- Show holds per sheet while the view is open; a save draws the file again, with them left out.

## What do the other tools do with them?
- Sort, Filter by value, find and Download as CSV go over what is drawn: hidden rows and columns only after Show. The header row is the first row drawn.
- Arrows and Tab step over them; copy, paste, Ctrl+D and Delete leave the hidden cells inside a selection as they are. A format or a border is laid on the whole range, hidden cells included.
- Row numbers and column letters stay the file's, so a typed cell lands in its own row; a save leaves the rows and columns hidden. Inserting or deleting a line moves the hidden marks (`shiftSheet()`).
- "Save as data", a table import, Pinegrap AI and the file API read the whole file, hidden or not.

## What was checked?
- `tests/office_sheet_hidden_test.php`: both readers, a save below hidden rows, the grid's order, find, CSV, counts and moves (Node).
- Sandbox, Chromium: a channel's Preview at 1,440 and 390 px, light and dark; Quick Look and the File Manager's panel; keys, paste, clear, fill down, Show, a save read back. Not tried: Firefox, Safari.

Related: docs/memory/platform/office-sheet-tools.md, docs/memory/platform/office-sheet-sizes.md
