---
name: product-import-saved-numbers
description: What Import Products does with values a spreadsheet changed: a shortened GTIN, MPN or code keeps the stored one, a changed product ID or a price made a date (Ara.50) leaves the row out
module: sheet_import
---

## What goes wrong?
- A products CSV opened and saved in a spreadsheet loses the first zeros of a GTIN, an MPN or a code of digits, and Excel shortens twelve digits or more to 8,69053E+12. Import Products stored that over the right number and said nothing.

## What does Import Products do now?
- With Update Existing Products on, a cell that is only what a spreadsheet left of the product's stored number is not written: the stored number stays, the rest of the row is imported.
- A notice of the result names each cell as "row (product): heading" ("These products kept their stored number, …").
- The rule is `pg_sheet_damaged_number()` (`includes/fn/sheet_import.php`); `pg_products_import_damaged_numbers()` (`import_products_f.php`) applies it to the columns `gtin`, `mpn`, `code` and the four custom fields, read with the product lookup in `import_products.php`.
- `pg_sheet_damaged_date()` beside it: a stored 10-12 that comes back as 10.Ara, 12-Oct or 12/10/2026 is kept as well.
- The HS code has its own rule, with dots: `product-hs-code-import.md`.

## What happens to a new product, or one without a number?
- A shortened 8,69053E+12 has lost its digits, so the field is left empty and named: "Line n: Column gtin: the spreadsheet shortened the number to …", the sentence of Import Contacts (`pg_sheet_shortened_number_problem()`). The product is imported. Before, the text itself was stored as the barcode.
- `pg_products_import_shortened_numbers()` finds such cells. On an updated product with another number on file, the stored one stays and is named as kept.
- Only one digit, an optional fraction and `E+nn` count (`pg_sheet_shortened_number()`): 8E12, AB-8E12 or SKU-1E+12 are codes and are stored as written, and so is a cell equal to the one on file.

## What if the product ID or the price was changed? (#21117, PR #21131)
- A product ID not on file that is shortened (8,69E+12), or is a stored one without its first zeros, is no new product: the row is left out with the reason (`pg_key_code_import_damaged()`, as Import Key Codes). Before, it was added beside the original.
- A price that is a date leaves the row out by name: Turkish Excel shows 12.50 as Ara.50 and 5.10 as 05.Eki (LibreOffice 10/05/2026). Before, Ara.50 was read as 0.50 and 05.Eki as 5.00, the month taken for a currency. `pg_sheet_date_cell()` knows the months of the languages Excel writes; `pg_products_import_price_read()` refuses such a cell for every importer.
- A description of more than one line whose rows were then split with Text to Columns: `pg_products_import_broken_row()` refuses the file with the row, only in a file with the export's always filled columns. Before, the description was cut and a product was made of the rest.

## What is the known gap?
- First zeros dropped from a new product's number cannot be seen: there is nothing to compare with. Nor can a product ID that became a date (10-12 as 10.Ara): the row makes a new product.
- Taking the first zeros off a stored number on purpose is done on Edit Product, not by an import.

## Tests
- `tests/sheet_saved_numbers_test.php`, `tests/csv_rows_in_cells_test.php`.

Related: docs/memory/platform/csv-rows-in-one-cell.md, docs/memory/platform/spreadsheet-round-trip.md, docs/memory/commerce/product-hs-code-import.md, docs/memory/commerce/import-products-hunt.md
