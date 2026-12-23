---
name: product-import-saved-numbers
description: Import Products and a GTIN, MPN or code a spreadsheet shortened (0012345678905 saved as 12345678905 or 1,23457E+10, issue #18001): an updated product keeps its stored number, the result names it
module: sheet_import
---

## What goes wrong?
- A products CSV opened and saved in a spreadsheet loses the first zeros of a GTIN, an MPN or a code of digits, and Excel shortens twelve digits or more to 8,69053E+12. Import Products stored that over the right number and said nothing.

## What does Import Products do now?
- With Update Existing Products on, a cell that is only what a spreadsheet left of the product's stored number is not written: the stored number stays, the rest of the row is imported.
- A notice of the result names each cell as "row (product): heading" ("These products kept their stored number, …").
- The rule is `pg_sheet_damaged_number()` (`includes/fn/sheet_import.php`); `pg_products_import_damaged_numbers()` (`import_products_f.php`) applies it to the columns `gtin`, `mpn` and `code`, read with the product lookup in `import_products.php`.
- The HS code has its own rule, with dots: `product-hs-code-import.md`.

## What is the known gap?
- A new product has no stored number to compare with: its cell is stored as the file has it, a shortened 8,69053E+12 too.
- Taking the first zeros off a stored number on purpose is done on Edit Product, not by an import.

## Tests
- `tests/sheet_saved_numbers_test.php`.

Related: docs/memory/platform/spreadsheet-round-trip.md, docs/memory/commerce/product-hs-code-import.md, docs/memory/commerce/import-products-hunt.md
