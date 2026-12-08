---
name: list-view-excel-export-file
description: Plan list-view-excel-export, the file's contract: which columns and rows a view export holds, how a cell becomes text or a typed value, the row limits and the refusals
priority: 6
---

## Which columns are in the file?
- The browser sends the keys of the shown columns in their shown order. The server keeps the ones the list's own columns hold (`$source['columns']`), in that order; a key it does not know is dropped.
- Never a column of kind `actions` or `image`. The first column (the record's name) is always in.
- With no usable key sent: the list's columns that are not `hidden`, in the list's order.
- The first row is the headings (`heading`), bold and frozen.

## Which rows?
- Rows selected: those rows. None selected: every row of the view, not only the batches the browser has loaded.
- A server list: the list's parameters, the search and the sort as the rows action reads them (`pg_panel_list_table_rows()`); a selection as bulk actions read it (`pg_list_table_selection_parse()`, `pg_list_table_selection_where()`).
- A list printed whole sorts and searches in the browser: the browser sends the ids of the rows it shows, in the order it shows them; the server keeps the rows with those ids, in that order.

## How does a cell get its value?
- A cell that carries an export value (`pg_list_cell_export()`, VX1) is written as that: a number, a date, a date and time, or text.
- Every other cell is the text of its HTML: scripts and styles dropped, a `<br>` or the end of a block read as a space, tags stripped, entities decoded, white space collapsed. With no text left, the first `aria-label` or `title` in the HTML.
- Never a number or a date guessed from shown text: "1.250,00" stays text until the list's row function gives the value. So a product code, a barcode, a phone number or a postcode keeps its leading zero.
- Text is an inline string through `pg_list_excel_text()` (`platform/list-excel-export-limits.md`), so a cell starting with `=` is no formula.
- Money is typed only on a list whose rows are all in the site's currency: the amount from the integer minor units with `round()`, never `(int)`, two decimals, no symbol. A list whose rows may differ in currency keeps the shown text.
- A check cell is "Yes" or empty.

## What are the limits?
- At most 100,000 rows from a server list, 20,000 ids from a list printed whole. Above it no file: "This view has {n} rows; at most {max} can be exported at once. Narrow the list with a filter or the search."
- The workbook is streamed to a temporary file (`pg_xlsx_write_book()` holds one sheet's rows as they are asked for), sent, then deleted. A failed query or write deletes it and refuses.
- The count of data rows written equals the count read: checked before the file is sent.

## What is the file called, and what is logged?
- `<list name>-<YYYY-MM-DD>.xlsx`, the name from the list's key (`view_products` gives `products`); the sheet's title is the list's label.
- One line in the site log (`log_activity()`): the list, the count of rows, the user.

Related: docs/memory/plans/list-view-excel-export.md, docs/memory/platform/list-excel-export-limits.md, docs/memory/ui/list-table-driver.md
