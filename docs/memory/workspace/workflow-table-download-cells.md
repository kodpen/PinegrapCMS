---
name: workflow-table-download-cells
description: Data table download: a looked-up checkbox with no linked row is empty, looked-up money names its currency, a date that is none stays as stored, ticks read in every panel language
module: software_languages
---

## What does a looked-up checkbox download as when the row links to nothing?
- Empty, as on the screen. `ws_wtable_lookup_values()` leaves the cell out both for an unticked linked box and for no linked row, so `ws_wtable_export_sheet()` looks at the row link: a lookup is empty unless its linked row has a text in `WS_WTABLE_LINKS_KEY` of the people list. That covers no link, a linked row in the bin and one deleted.
- Symptom before (#17873): "No" for an order without a customer.

## Which heading does money from another table get?
- The same as a money column: `Credit (EUR)`, by the column a lookup or rollup shows (`ws_wtable_lookup_target_of()`), and without the currency when another column is called just that. A count, or a table the reader does not read, names none.
- Symptom before (#17874): a bare figure with no currency anywhere in the file; a lookup Price in EUR beside a money column Price in TRY was matched to that column on import.

## How is a stored date shown that is none?
- As stored: `ws_wtable_screen_date_text()` writes a day or an hour the site's way only when it reads back the same. `2026-02-30` was shown as 03/02/2026 (#17875). The store refuses such a date; only a row written past it holds one.

## Which words does a tick column come back from?
- The download writes `lang('Yes')` / `lang('No')`, so the import knows the words of every panel language, whichever the panel speaks now (#17997): `pg_yes_no_words()` in `includes/fn/software_languages.php`, the one list.
- It is written out, as reading four language packs costs about 80 MB; `tests/software_languages_test.php` lays it against each offered pack, so a new panel language fails until its two words are added.
- `ws_wtable_import_checkbox()` adds what a spreadsheet writes for TRUE and FALSE in those languages (WAHR, VERDADERO, VRAI), x and ✓. Change type reads through it too.
- The ERP accounts import has its own list with further words (`erp_import_parse_yes_no()`).

## Tests
- `tests/workspace_wtable_export_test.php`, `tests/workspace_wtable_import_test.php`, `tests/workspace_wtable_import_values_test.php`, `tests/workspace_wtable_screen_test.php`, `tests/software_languages_test.php`.

Related: docs/memory/workspace/workflow-tables-export.md, docs/memory/workspace/workflow-table-round-trip.md, docs/memory/workspace/workflow-table-import-values.md
