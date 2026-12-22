---
name: workflow-table-round-trip
description: A Data table's download imported again (#17678): the money heading "Price (EUR)", 1.234 on a comma site, dates before 1900, number lists, and what does not come back
---

## How does "Price (EUR)" find its column again?
- `ws_wtable_import_match()` (`includes/workspace/wtable_import.php`): first every heading by its whole name, then a heading `ws_wtable_import_heading()` reads as name + currency in brackets, to the money column of that name in that currency. A column really called "Price (EUR)" is taken first; one name in two currencies is told apart.
- Another currency, or a column with none, is never matched: `reasons` names the column and both currencies, the confirmation writes it under the list ("Not matched: the file is in USD, the column Price is in EUR."), the API's dry run in `unmatched` (`source`, `reason`). The person may still choose the column by hand; `map` does the same over the API.
- A reason is told only for a currency `ws_wtable_import_currencies()` knows: TRY, USD, EUR, GBP and the site's `currencies` table. "Price (NET)", "Fiyat (KDV)" are plain names.
- The download leaves the currency out of the heading when another column is called just that (`ws_wtable_export_sheet()`), or both columns had one heading.

## What does a new table get?
- `ws_wtable_import_suggest()`, asked by the panel and by `ws_wtable_import_plan()` (API): amounts, or an empty column, under a heading naming a known currency are Money in it, called Price. The whole heading stays as the name when another column has that name ("Price (EUR)" beside "Price (USD)"), when the amounts name another currency, and when `types` asks for a type other than money.
- Money keeps 3 decimals when an amount is written with exactly three, else 2.

## Which values came back changed, and what was done?
- 1.234 (a number, or money with 3 decimals) came back as 1234 where the decimal mark is a comma. The CSV writes such a figure `1.2340` (`ws_wtable_export_figure()`; the import does not count that 0 as a decimal); a workbook's or .ods number cell is read as `1,234` there (`pg_products_import_to_csv(…, $comma)`, asked only by `ws_wtable_import_file_table()`).
- An Excel download turned a date before 1900-03-01 into another day; it goes as ISO text now (`ws_wtable_export_cell()`).
- 123456789012.34 was written 123456789012.3399963379 (`ws_wtable_screen_number_text()`, the screen too): 15 digits now.
- A number list "1.234, 2" in a new table was guessed Number and stored 1234.2: a mark before a space is no number now (`ws_wtable_import_number()`).

## What does not come back, and was left?
- Into a new table, status with few rows, person, record link and lists come as text (never guessed, `workflow-table-import.md`); a formula comes as its figures, a failed one as `#CODE`, which makes the column text.
- A text list whose only item holds ", " comes back as two items: the reader trims the line break that would tell them apart.
- A person who left the team is refused `not_person`, as the store refuses them anywhere; two people of one name read as the last.
- A column name over 116 characters, and the second of two columns with one name (money in two currencies aside), find no column.
- A CSV downloaded before this change still holds `1.234`.

## Tests
- `tests/workspace_wtable_import_values_test.php`: `_money_heading`, `_money_heading_new_table`, `_every_type_round_trip` (CSV and .xlsx, dot and comma).

Related: docs/memory/workspace/workflow-tables-export.md, docs/memory/workspace/workflow-tables-numbers.md, docs/memory/workspace/workflow-tables-import.md
