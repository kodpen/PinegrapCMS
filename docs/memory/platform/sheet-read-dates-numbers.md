---
name: sheet-read-dates-numbers
description: Dates in and out of a workbook (1904 count, Excel's days before 1900-03-01, a date before 1900 as text), how the reader writes an .xls number, the import CSV's backslash escape (#13545)
module: sheet_read
---

## How is a date cell counted?
- A `d` cell is a day count from 1899-12-30; a value under one day is a time alone, a fraction of a day, in any workbook.
- A 1904 workbook (old Mac files) adds 1,462 days only to a value of a day or more (.xlsx `pg_sheet_xlsx_cell()`, .xls `Pg_Sheet_Xls_Reader::pg_cell()`). Before #13545 a time alone came out as 1904-01-01 10:30:00.
- Excel takes 1900 for a leap year: its days 1–59 (1900-01-01 to 1900-02-28) are moved one day on by `pg_sheet_excel_serial()`; day 60 (the 29 February that never was) and later stay. Before #13545, 1900-01-01 read as 1899-12-31. An .ods writes dates as dates and needs none of this. Products > Import's own .xlsx walk and the .xlsx preview call it too: `xlsx-early-1900-dates.md`.

## How is an old date written to a workbook?
- `pg_xlsx_date_serial()` gives Excel's own number: 1900-01-01 is 1, 1900-02-28 is 59, 1900-03-01 is 61. A day before 1900 has none: it gives null, and that cell alone holds the date as text; the column's other dates stay date cells (#17887). Before, 1890-05-06 came out as 1909-08-25.
- A typed `d` cell (`pg_xlsx_write_book()`) holds the reader's count, not Excel's: make it with `pg_xlsx_date_cell($value)`, never from `pg_xlsx_date_serial()`. `pg_xlsx_typed_cell()` turns it into Excel's number, so an .xls saved as .xlsx keeps those days.
- LibreOffice counts no 29 February 1900: it shows those 59 days a day early in any workbook Excel wrote, ours too.
- Tests: `tests/xlsx_write_cells_test.php`.

## How is a number written?
- .xls: to Excel's 15 significant digits, `sprintf('%.15G')`. PHP's `(string)` keeps 14: a 15-digit tracking or reference number read as `1.2345678901234E+14` (#13545).
- .xlsx and .ods: the file's text, cut to 15 significant digits by `pg_sheet_number_text()` only when it has more and a point or an exponent: Excel writes a formula's result with 17 (`117.99999999999999` for 118). A whole number of any length stays; so does a large one that 15 digits would only write in exponent form. Products > Import's own .xlsx walk does the same.
- A figure under 0.0001 stands in the file as `4.0000000000000003E-5`; `pg_sheet_small_number_text()` writes it out, `0.00004`, in all three kinds. The Data import reads Excel's CSV form `4E-05` too. Before #23240 the exponent was no number to the importers.
- The bank import then rounds a fraction to two decimals (`erp_bank_sheet_value()`): `1250.0000000000002` is now `1250`, the same amount.

## How does the import CSV survive a backslash?
- Every importer reads the CSV with `fgetcsv(…, '"', '\\')`: inside quotes a backslash takes the next character as it is. `pg_sheet_import_csv_line()` leaves a quote after a backslash single and writes an unpaired trailing backslash after the closing quote (`"C:\temp"\`).
- Before #13545 a cell ending in a backslash swallowed its closing quote and the next cell, so the row's columns shifted; `say \"hi\"` came back with doubled quotes.

Related: docs/memory/platform/sheet-reader.md, docs/memory/platform/sheet-import-upload.md
