---
name: xlsx-writer-cell-text
description: What the shared xlsx writer does to every text and number so Excel and LibreOffice open the file: bad UTF-8, XML-illegal characters, the 32,767-character cell, NAN and INF (PR #16228)
module: xlsx_write
---

## What does the writer clean in every text?
- `pg_xlsx_clean_text()` (`includes/fn/xlsx_write.php`), used by `pg_xlsx_xml()` for every cell, heading, sheet name and number format: bytes that are no UTF-8 become U+FFFD; control characters except tab, line feed and carriage return, and U+FFFE and U+FFFF are dropped.
- Before PR #16228 only the lists' Export to Excel cleaned bytes (`pg_list_excel_text()`). Elsewhere one bad byte made the sheet's XML not well formed: Excel refused the workbook and LibreOffice opened it empty, every row lost.
- A sheet name is cleaned before `pg_xlsx_sheet_title()` swaps the forbidden letters, so a bad byte never becomes the `?` Excel refuses in a name.

## How long may a text cell be?
- At most 32,767 characters, counted before escaping (`pg_xlsx_cell_xml()`), in all four writers' text cells: `pg_xlsx_sheet_rows()`, `pg_xlsx_typed_cell()`, `pg_xlsx_write_layout()` head and data. Longer text made Excel repair the file and drop the cell.
- The cut is plain. A workbook read back by an import cuts first with its own mark: the Catalog Manager's product workbook (`commerce/products-file-round-trip.md`, decision in `decisions-made-product-178.md`). A workflow table text holds at most 10,000 characters, so its download is never cut.

## What happens to NAN and INF?
- `pg_xlsx_sheet_rows()` wrote `<v>nan</v>` and `<v>inf</v>`, which Excel repairs. A float or `array('money' => …)` that is not finite is now written as text (`NAN`, `INF`, `-INF`), as `pg_xlsx_write_layout()` already did.

## How wide are the columns?
- As wide as their amounts, numbers and dates (`pg_xlsx_value_width()`, `pg_xlsx_cols_xml()`); a column of text keeps the sheet's own 8.43. The accountant's workbook keeps its laid out widths and only grows them (`erp_accountant_sheet_widths()`).
- Before (#24257), "Export to Excel" named no width: every date with a time and every amount from 10,000.00 was shown as `###` in Excel and LibreOffice until the reader widened the column; the accountant's pack, VAT report, Profit and loss and Expenses did the same from about a hundred million up.
- `pg_xlsx_write_book()` streams its rows, so it keeps blanks for a hundred columns before `<sheetData>` and writes the widths there afterwards.
- Test: `tests/xlsx_column_width_test.php`.

Related: docs/memory/platform/list-excel-export-limits.md, docs/memory/platform/xlsx-export-hunt.md
