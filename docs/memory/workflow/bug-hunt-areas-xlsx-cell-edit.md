---
name: bug-hunt-areas-xlsx-cell-edit
description: Bug hunt of xlsx cells edited in the file window's sheet editor and saved back (2026-12-01): what was fixed, what read clean, what was left
---

## Which area and files?
- A .xlsx opened in the sheet editor of the file window, a cell (number, date, text, formula, empty) edited and saved back to the same file: `includes/fn/office_edit.php`, `includes/fn/office_sheets.php`, the sheet parts of `assets/js/pg_office_view.js` and `office.php`. Started after #12605 (comma decimals, the panel's decimal mark, room for the grid).
