---
name: import-date-order-line
description: The line on Import Contacts, Import Users and Import Key Codes that names the date order before the import: when it shows, the shared parts behind it, why key codes can have two lines
module: import_dates
---

## What do the three screens say about dates?
- Under the file box, before Import is pressed: "Dates are read month first: 05/04/2026 is 4 May 2026." (or day first). Before, 05/04/2026 in an expiration_date column was stored as 4 May on a month-first site without a word.
- The sentence is `pg_import_cell_date_order_text()`, the one of Import Submitted Forms and the Data tables' import. The order stays the site's (`DATE_FORMAT`); it is no choice.

## When does it show?
- When the chosen file's expiration_date column holds a date that would be another day with day and month the other way round: 05/04/2026, not 31/12/2026, 05/05/2026 or 2026-04-05. A file without such a date brings no line.
- The screen's script posts the whole file with `read_dates=1`. Without an answer the line is shown: it is true of any file.

## Why can Import Key Codes show two lines?
- `pg_key_code_import_date()` reads a date with dots day first on every site: a Turkish Excel writes 31.12.2026 back into the export whatever the site's order is (PR #1060). Slashes and dashes follow the site's order.
- So on a month-first site 05/04/2026 is 4 May and 05.04.2026 is 5 April. The line then names the writing the file has: "Dates are read day first: 05.04.2026 is 5 April 2026." for dots, both lines for a file with both.
- On a day-first site both writings read alike and one line says it.
- The example is read by the screen's own reader, so the line cannot say another day than the cells get.

## Which parts are shared?
- `includes/fn/import_dates.php`, used by Import Submitted Forms too: `pg_import_dates_line()` (the markup), `pg_import_dates_script()`, `pg_import_dates_answer()` (the JSON), `pg_import_dates_marks()` over `pg_import_dates_two_ways()` (which cells count). A screen gives only its headings' readers.

## Tests
- `tests/import_dates_test.php`; the sentence itself in `tests/import_cell_test.php`.

Related: docs/memory/ui/submitted-forms-import-date-order.md, docs/memory/core/import-cell-reader.md, docs/memory/commerce/key-code-import.md
