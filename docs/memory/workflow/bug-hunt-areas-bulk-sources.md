---
name: bug-hunt-areas-bulk-sources
description: Bug hunt of the bulk product draft sources (bulk_sources.php, PR #14388, 2026-12-08): what was read, the four faults fixed, what was left and why
---

## What was read?
- `includes/workspace/bulk_sources.php` whole: the list reader, the header fold and map, the layout of rows, the file reader, the channel file's checks, `ws_bulk_create_card()`. Read only: `ws_bulk_create_input()` and `ws_bulk_create_rows()` in `bulk.php`, `ws_command_product_bulk()` / `_file()` in `commands.php`, `ws_wtable_import_file_table()`, `pg_products_import_price_read()`.
- Read clean: right checks (read, post, product right, same channel, deleted message), the 200-row cap with a header and with blank rows, the file reader's blank-row skip and BOM.

## What was fixed? (PR #14388)
- No header, a measure taken as the price: "Kupa | 350 ml | 129,90" drafted a price of 350,00, as did "12 adet" or "Model 2024"; the import's reader takes any letters around the figure. Now `ws_bulk_bare_price()`: a cell is a price only with no word but a currency code (TL, TRY, USD, EUR, GBP, any three capitals) beside the figure.
- No header, an amount above the price column dropped in silence, or a smaller cell after it taken instead. Now refused: "Row N: X is too large for a price."
- With a header, the same amount was refused as "is not a price"; now named too large, as `import_products.php` names it.
- The card's checks named a row by its zero-based place in the card ("rows[3]: …", "already on row 1"), not the number the person counts (header and blank rows). `ws_bulk_table_rows()` now returns `lines`; a name twice is refused there with both rows' numbers; `ws_bulk_row_error()` turns a check's "rows[i]: " into "Row N: ".

## What was left, and why?
- A header-mode quantity written with a thousands point ("1.000") is read as 1 by `ws_change_value()` in `changes.php`; a sheet's number cell arrives as 1000, so only a pasted Turkish range meets it, and the fix belongs to the shared value reader. Not filed.
- A title row above the header makes the header a product row: the reader looks at the first row only, as documented in `workspace/workspace-bulk-sources.md`.

Related: docs/memory/workspace/workspace-bulk-sources.md, docs/memory/workflow/bug-hunt.md
