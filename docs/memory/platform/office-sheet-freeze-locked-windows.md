---
name: office-sheet-freeze-locked-windows
description: Freeze top row is not offered on a workbook whose windows are locked (workbookProtection lockWindows): the reader's sizes.locked and the grid's freezable() (#13339, PR #13387)
module: office_size
---

## What does the sheet editor do with locked windows?
- A .xlsx whose `workbookProtection` has `lockWindows="1"` (Excel's Protect Workbook with Windows, openpyxl `workbook.security.lockWindows = True`) cannot have its panes changed: the save refuses a freeze there as `size_windows` (`office-sheet-sizes.md`).
- So the grid does not offer it: the head menu and a cell's menu leave out Freeze top row and Unfreeze rows. Column width… and Row height… stay. A row frozen in the file is still drawn frozen.

## How does the grid know?
- `pg_office_xlsx_read()` (`includes/fn/office.php`) asks `pg_office_size_windows_locked()` once on the workbook part and puts `locked: true` in each sheet's `sizes`; an open workbook carries no `locked` key.
- In `assets/js/pg_office_view.js`, `sheetSizes()` keeps `locked` in its copy, so a sheet the list changed (`listBook()`, `sizeSheet()`) keeps it; `freezable(sheet)` (exported as `pgOfficeView.sheetSizes.freezable`) is false there, and `sizeItems()` adds the freeze item only when it is true.

## Why?
- Seen (#13339): the menu offered Freeze top row, the grid drew row 1 frozen, and Save was refused whole ("Change n of m was not saved. …"): the cells typed beside it were not saved until the freeze was undone. Found by the sheet editor formats bug hunt (#13338); fixed by PR #13387.

## What checks it?
- `tests/office_size_test.php` (`test_office_size_reader_windows_locked`): the reader marks every sheet with `lockWindows`, none with `lockStructure` only or no protection.
- `tests/office_sheet_sizes_test.php` (`test_office_sheet_sizes_windows_locked`): `freezable()` on the sheets as sent and after a width in the list.

Related: docs/memory/platform/office-sheet-sizes.md, docs/memory/platform/office-sheet-sizes-grid.md, docs/memory/platform/office-sheet-head-menu.md
