---
name: csv-rows-in-one-cell
description: A comma CSV export a spreadsheet with a semicolon list separator saved with each row in one cell: how pg_csv_open() takes the rows apart again, when it refuses the file, which importers read it
module: csv_rows_in_cells
---

## Why did Import Products say "The file has no name column" to its own export?
- Excel in a language whose list separator is `;` shows a comma file with every row in column A and saves each row back as one quoted cell (#21117, PR #21131): `"name,""price"""`. The header was one unknown heading.
- Opening takes the quotes off the first cell and leaves the rest. A `;` in the row's text splits it into more cells, a line break in a text starts a new row, and a quote right after either is lost: `style="color:red;">` comes back as `style="color:red;>`.

## What does pg_csv_open() do with it?
- `pg_csv_rows_apart()` (`core.php`) hands the open file to `pg_csv_rows_in_cells_handle()` (`includes/fn/csv_rows_in_cells.php`): cells joined with `;`, lines of a text with a line break, the first cell's quotes put back. Each row must then be well formed and as wide as the headings. A row keeps its line number.
- The lost quote is put back only inside an attribute, before `>` or another attribute.
- Told from the headings, or from one of the first 50 rows when the headings were never quoted (the Contacts export). Any other file keeps its handle.
- A workbook saved in this state reads the same way: its converted CSV goes through `pg_csv_open()` too.

## When is the file refused?
- Error `rows` with the line the row begins on; nothing is imported, `pg_csv_open_message()` says to export an Excel workbook. One doubtful row refuses the whole file.
- Doubt: a row of another width; text typed beside the row; a line of a text that is a number, date, yes/no or `#NAME?`; a line that may have ended in `;` (the sheet's empty cells hide it); a quote in a split text that belongs to no attribute.
- So a catalog whose descriptions end with a line break is refused, not repaired: the next line begins with a lost quote.
- LibreOffice with the wrong separator (`"name"",""price"`, tried with LibreOffice 24) takes other quotes off and is always refused.

## What cannot be seen?
- A quote lost where a text has an unpaired one: right after a `;`, at the start of a line (`&nbsp;"x`), or beside a stray `="`. In 24,000 made-up files, full of such texts on purpose, 37 came back so, 6,854 whole, and the rest were refused.

## Who reads through it?
- Every caller of `pg_csv_open()`: products, contacts, users, submitted forms, campaign profiles, key codes, tracking numbers, order payments, supplier feeds.
- Not: Import My Site's readers (`includes/import/`, opened with `fopen()`), translations, ERP accounts and bank statements, short links, notes and Data tables (they hold the bytes, `pg_csv_bytes_utf8()`).

## Tests
- `tests/csv_rows_in_cells_test.php` with `tests/fixtures/spreadsheet_saved/`: `libreoffice-*` and the workbook were saved by LibreOffice, `excel-*` and `google-sheets` were made by hand.

Related: docs/memory/platform/spreadsheet-round-trip.md, docs/memory/commerce/product-import-saved-numbers.md, docs/memory/core/csv-import-feedback.md
