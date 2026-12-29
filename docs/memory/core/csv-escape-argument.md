---
name: csv-escape-argument
description: Every fgetcsv(), fputcsv() and str_getcsv() call passes enclosure '"' and escape '\\': PHP 8.4 deprecates leaving the escape out; why '\\' and not '', and the test that holds it
---

## Why does every CSV call pass its escape character?
- Leaving `$escape` out of `fgetcsv()`, `fputcsv()` or `str_getcsv()` is deprecated from PHP 8.4, because its default is to change. On 8.4 and later the unit tests stopped with an ERROR at `import_products_f.php:721`; sites saw nothing, since the product hides `E_DEPRECATED` (`error-reporting.md`).
- Fixed in #1450: 25 calls in 11 files (the six `import_*.php`, `import_products_f.php`, `add_theme_file.php`, `includes/erp/audit.php`, `includes/translate/jobs.php`) pass `'"', '\\'`; a two-argument `fputcsv()` also gets its separator `','`. The ERP bank statement, export and import, the short link import and the notes import passed it already.

## Why '\\' and not ''?
- `'\\'` is what PHP has always used, so nothing any file reads or writes changes on any version and the XLSX-to-CSV step of an import keeps matching.
- `''` follows RFC 4180, as spreadsheets do: a field holding `a\"b` is written `"a\""b"` instead of `"a\"b"`. Each setting misreads the other's form (`"a\"b"` read with `''` gives `a\b"`), so switching changes how such a field reads and writes: a change of its own. The product feeds and the visitor report export write CSV by hand for this reason (commerce/product-feeds.md, `csv-formula-guard.md`).
- Import Contacts reads an uploaded CSV with `pg_csv_escape_char()` (`''` from PHP 7.4), as the panel exports are written, and a converted workbook with `'\\'`, as `pg_sheet_import_csv_line()` writes it: `pg_contact_import_csv_escape()` (#17739). Before, an exported cell ending in a backslash swallowed the cells after it, the e-mail among them.
- The panel's list imports, tracking numbers, the payments file and the System Theme CSV read a row with `pg_csv_row_read()`, which takes either way; ERP exports write with escape `"\0"`, the same bytes as `''` (`platform/panel-files-round-trip-hunt.md`, #23527).
- The content import reads every export with `"\0"` (`platform/import-csv-cells.md`).

## How is it held?
- `tests/csv_escape_argument_test.php` reads every PHP file under `pinegrap/` with the tokenizer, the vendored libraries excluded in `tools/phpcs.xml` left out, and lists each call with too few arguments. PHPCompatibility's `RemovedProprietaryCSVEscaping` sniff has no entry left in `tools/phpcs-baseline.json`, so a new call without the argument fails CI there too.
