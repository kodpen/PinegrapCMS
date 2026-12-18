---
name: sheet-reader-hunt
description: Bug hunt of the importers' sheet row reader (pg_sheet_rows(), .xlsx/.ods/.xls, 2026-12-18): what was fixed (17-digit numbers, a workbook read by its content), what read clean, what was left and why
module: sheet_read
---

## What was read?
- `includes/fn/sheet_read.php`, `includes/sheet_read_xls.php` and the library paths they lean on (`excel_reader2.php` FORMULA/STRING), the .xlsx helpers in `includes/fn/office.php`, and the callers: `includes/fn/sheet_import.php`, `import_products_f.php`, `includes/erp/bank_import.php`.

## What was fixed?
- 17-digit numbers: Excel writes a formula's result with 17 significant digits (`=B2*1.18` as `117.99999999999999`, 0.03 as `2.9999999999999999E-2`); every importer took that text into the record (a contact field, a product column). `pg_sheet_number_text()` gives a .xlsx or .ods number to 15 significant digits, as .xls already was; Products > Import's own .xlsx walk too (`sheet-read-dates-numbers.md`).
- A workbook whose name says another format: a bank's statement saved as .xlsx under `.xls`, an .ods named `.xlsx`, an .xls named `.xlsx` were refused with "The file could not be read." by the bank import and Products > Import (they go by the name).
- `pg_sheet_file_kind()` reads the first bytes: OLE is .xls, a zip with the OpenDocument spreadsheet mimetype .ods, another zip holding a workbook (or any zip named .xls) .xlsx. `pg_sheet_rows()`, `pg_sheet_names()` and `pg_products_import_to_csv()` use it; what the content does not name keeps the name's reader.
- Tests: `tests/sheet_read_test.php` (both), `tests/products_import_sheet_test.php` (the product walk), `tests/erp_bank_import_test.php` (the amount text).

## What read clean?
- .xlsx: rows and cells without `r`, gaps, an empty `<row/>`, rich-text shared strings (runs joined, phonetic `rPh` left out), inline strings with runs, `t="b"`, `t="e"`, `t="str"`, strict `t="d"` dates, 1900 and 1904 dates, a time alone, leading-zero formats, hidden sheets counted with the rest (the sheet question lists them), chart sheets left out, parts found through the relationships.
- .ods: repeated rows and cells, empty runs, row and column groups, covered cells, `text:s`/tab/line-break, comments left out, error cells, the ceilings.
- .xls: SST across CONTINUE records, CODEPAGE for BIFF5 text, BOOLERR, formula results of each kind (a text result after a SHRFMLA or ARRAY record still comes through the library's STRING handling), RK signs, dates by format, 1904.

## What was left, and why?
- A Turkish bank's ".xls" that is an HTML table was left as a new reader for the architect; it is read since (`sheet-reader-html-table.md`).
- A BIFF5 (Excel 95) formula's text result after a shared formula record is read by the library without the code page: such files are rare, and the fix would move the walk's FORMULA/STRING pairing.
- Excel's East Asian built-in date formats (ids 27-36, 50-58) are not dates: no Turkish or English Excel writes them.
- An .xls is read whole by the library (about 40 bytes of memory a byte of file); the upload limit bounds it, as before.
