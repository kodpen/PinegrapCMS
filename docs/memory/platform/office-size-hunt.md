---
name: office-size-hunt
description: Bug hunt of Excel column widths, row heights and Freeze top row (office_size.php, the grid's sizes, PR #16376): the width units fixed, what read clean, what was left
module: office_size
---

## What was fixed (PR #16376)?
- The grid drew every column 5 px wider than Excel and its Column width… field showed the file's number: a `<col>` width already holds the cell padding (ECMA-376 18.3.1.13), and `widthPx()` added 5 px again. A column set to 20 in Excel opened as 20.71 (150 px); 20 typed here opened in Excel as 19.29.
- Now the file's width is drawn by the standard's formula, the field shows and takes Excel's characters and converts them (`charsOf()`, `widthFromChars()`, `pg_office_view.js`); the save's entry and `office_size.php` are unchanged (the file's width, up to 255). Units: `office-sheet-sizes-grid.md`. Tests: `tests/office_size_units_test.php`.

## What read clean?
- Request: non-numbers, strings, null, 0, negatives, past 255 / 409, rows past 1,048,576, columns past the grid's 200 refused; two decimals kept.
- Width: an entry split around the column keeps style and hidden; a new entry in its place by `min`, also before every other; `<col></col>` with an end tag; a list left empty goes; taking off a width no entry names leaves the part byte for byte.
- Height: a row made in a gap, after the last row, in an empty `<sheetData/>`; taking off; rows without `r` refused (`sheet`).
- Freeze: a split (not frozen) pane replaced, its active pane's selection kept as `bottomLeft`; every view of the sheet frozen; off keeps a plain split and takes out frozen columns with the rows; a sheet without views gets one after `sheetPr`/`dimension`. Every result well-formed.
- Order in one save: sizes move with inserted and deleted rows and columns as the server does (`office-sheet-rows-columns-hunt.md`).

## What was left?
- Taking a width off a `<col>` that keeps a style leaves `<col min max style>` with no `width`; not opened in Excel to see which width it uses.
- A column inserted between two columns of one width that are separate `<col>` entries (each set here) is drawn with that width, but the file's new column has none: the grid cannot tell one entry from two.
- Splitting an entry adds `customWidth="1"` to the parts beside the column that had a width without it.
