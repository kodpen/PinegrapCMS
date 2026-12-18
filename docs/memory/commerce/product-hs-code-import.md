---
name: product-hs-code-import
description: Import Products and an HS code a spreadsheet rewrote (0901.21 as 901.21, issue #16416): the stored code is kept, a new short code is refused, the general rule is not tightened
module: product_customs
---

## What goes wrong?
- A products CSV opened and saved in a spreadsheet loses zeros in a code it reads as a number: `0901.21` comes back `901.21`, `6109.10` as `6109.1`, `2716.00` as `2716`, `090121` as `90121`. A code with two dots or more stays text.
- `pg_product_hs_code_parse()` takes any digit groups split by dots, so Import Products stored those with no warning and a label declared a code nobody wrote (issue #16416, found by the hunt of #16410). The .xlsx export keeps the column as text since #16410; a CSV cannot.

## Why is the general rule not tightened?
- Architect (2026-12-18, agent channel message 3699): the parser also reads stored codes. With a tighter rule a stored `6109` would count as empty on a label and fall to the shop default, so a running site's declaration would change in silence (`product-customs-fields.md`).
- The product screen, Modify Selected, the API and the labels stay as they are. The fix is at the import's door, where a file cannot say whether `2716` was typed or was `2716.00`.

## What does Import Products do with an HS cell?
- The rules are for a cell with at most one dot, the only shapes a spreadsheet reads as a number.
- A cell equal as a number to the product's stored code but written otherwise is the stored code rewritten by a spreadsheet: the stored code stays, the row is imported, and the result says so in a notice line.
- Any other cell that changes the code, or comes for a new product, is a full code: at least 6 digits in all and, with a dot, a first group of 4 digits. Else the row is left out as a bad cell is today, and its error says a spreadsheet may have dropped a zero: format the column as text or use the .xlsx export.
- A cell written as the stored code is under no rule: a shop importing its own export keeps a 4-digit code.

## What is the known gap?
- For a new product, an undotted code of 8, 10 or 12 digits that lost its leading zero (7, 9 or 11 digits) passes: Japan's codes have 9 digits, so an odd count cannot be refused.

## Where is it built?
- The fix of issue #16416 (#16494): `pg_product_hs_code_import_cell()`, pure, with `pg_product_hs_code_number()`, in `includes/fn/product_customs.php`. `import_products.php` reads the stored `hs_code` with the product lookup and applies the rules in the update branch and the new-product branch, after the contact-group check, so a row left alone because Update Existing Products is off is not named.
- Tests: `tests/product_hs_code_import_test.php`.

Related: docs/memory/commerce/product-customs-fields.md, docs/memory/commerce/products-file-round-trip.md, docs/memory/commerce/carrier-label-customs.md
