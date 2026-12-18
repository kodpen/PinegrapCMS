---
name: office-sheet-rows-columns-hunt
description: Bug hunt of inserting and deleting Excel rows and columns (office_shift.php, PR #16306): the four faults fixed, what read clean, what was left
module: office_shift
---

## What was fixed (PR #16306)?
- Deleting the row or column of the workbook's last formula left an empty `xl/calcChain.xml`, which Excel reports as damage. Now `pg_office_xlsx_shift_chain()` answers '' and the chain goes with its relationship and content type through `pg_office_xlsx_chain_removal()` (`office_edit.php`), as a cell edit already did.
- A frozen pane's `topLeftCell` was set to A1 when its row was deleted (deleting the first row under a frozen header row), or moved into the frozen rows when the header was deleted. The pane rule that replaced this fix (#16426): `office-sheet-frozen-pane-shift.md`.
- A page break's `id` is the zero-based row (column) it lies above; the code read it as the row before the break, so deleting a page's last row took the break away. Now it moves with the first row of the next page; deleting that row takes the break out.
- A range or `col` width entry wholly pushed past row 1,048,576 or column XFD by an insert was kept on the last line: two width entries for XFD made Excel repair the file. Now `pg_office_shift_span()` gives null for it, as for a single cell.
- Tests: `tests/office_shift_test.php` (frozen pane, page breaks, pushed off the grid, chain emptied).

## What read clean?
- References and formulas: `$` forms, whole rows and columns, quoted sheet names, own-sheet prefixes on both ends, intersections, `#REF!` for deleted cells, functions like `LOG10(`, E-notation numbers, structured and external references.
- Shared formulas (group and relative references across the line refused), array formulas, data tables; merges across the line refused; a merge, link or ignored error of the deleted line alone dropped with its empty list.
- The refusals: tables, pivots, defined names, other parts naming the sheet, the parts of `pg_office_shift_refused_parts()`, extension lists with ranges, protected sheets, a cell on the last line on insert.
- The panel (`pg_office_view.js`): `shiftSheet()` moves rows, cells, widths, locks and merge ranges as the server does; a column's `at` is 0-based there and sent by letter; the frozen row count changes as the server changes `ySplit` (`office-sheet-frozen-pane-shift.md`).

## What was left?
- An internal link's `location` on the sheet itself is not moved; Excel does not move it either.
- A shape's `textlink` in another sheet's drawing (`xl/drawings/`) that names this sheet is not looked for.
- A row inserted above a frozen header once kept `ySplit` and moved `topLeftCell` down a row, hiding the header; fixed by #16426 (`office-sheet-frozen-pane-shift.md`).
