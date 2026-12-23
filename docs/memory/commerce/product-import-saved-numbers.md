---
name: product-import-saved-numbers
description: Import Products and a GTIN, MPN or code a spreadsheet shortened (issue #18001): a product on file keeps its number, a new one is left empty (8,69053E+12); the result names both
module: sheet_import
---

## What goes wrong?
- A products CSV opened and saved in a spreadsheet loses the first zeros of a GTIN, an MPN or a code of digits, and Excel shortens twelve digits or more to 8,69053E+12. Import Products stored that over the right number and said nothing.

## What does Import Products do now?
- With Update Existing Products on, a cell that is only what a spreadsheet left of the product's stored number is not written: the stored number stays, the rest of the row is imported.
- A notice of the result names each cell as "row (product): heading" ("These products kept their stored number, …").
- The rule is `pg_sheet_damaged_number()` (`includes/fn/sheet_import.php`); `pg_products_import_damaged_numbers()` (`import_products_f.php`) applies it to the columns `gtin`, `mpn` and `code`, read with the product lookup in `import_products.php`.
- The HS code has its own rule, with dots: `product-hs-code-import.md`.

## What happens to a new product, or one without a number?
- A shortened 8,69053E+12 has lost its digits, so the field is left empty and named: "Line n: Column gtin: the spreadsheet shortened the number to …", the sentence of Import Contacts (`pg_sheet_shortened_number_problem()`). The product is imported. Before, the text itself was stored as the barcode.
- `pg_products_import_shortened_numbers()` finds such cells. On an updated product with another number on file, the stored one stays and is named as kept.
- Only one digit, an optional fraction and `E+nn` count (`pg_sheet_shortened_number()`): 8E12, AB-8E12 or SKU-1E+12 are codes and are stored as written, and so is a cell equal to the one on file.

## What is the known gap?
- First zeros dropped from a new product's number cannot be seen: there is nothing to compare with. A product name (its key) that was shortened is stored as the file has it.
- Taking the first zeros off a stored number on purpose is done on Edit Product, not by an import.

## Tests
- `tests/sheet_saved_numbers_test.php`.

Related: docs/memory/platform/spreadsheet-round-trip.md, docs/memory/commerce/product-hs-code-import.md, docs/memory/commerce/import-products-hunt.md
