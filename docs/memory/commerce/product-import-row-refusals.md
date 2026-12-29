---
name: product-import-row-refusals
description: Product import rows left out and why each list says so (too large, not whole, not a number, in the Recycle Bin); an update finds its product by id (PR #4917)
---

## Which rows does import_products.php leave out, and how are they named?
- Each refused row goes into one list, named after the import on the product list as `number (name)` (up to 50), and nothing of it is written. The first refused cell decides the list:
  - a price, compare-at price or extra shipping cost that is not an amount (`rows_not_amounts`), or one above `PG_PRODUCT_PRICE_MAX` / with more than 15 digits (`rows_price_too_large`, "…is too large (at most ₺21.474.836,47)", the top through `pg_money_text()` in the base currency);
  - a weight, length, width or height above decimal(12,4)'s top (`rows_decimal_too_large`), or a decimal cell or stock cell that is no number at all (`rows_not_numbers`);
  - a stock cell with a fraction or a minus sign (`rows_quantity_not_whole`, "…is not a whole number of zero or more"), or one above the column (`rows_quantity_too_large`);
  - days of a membership renewal or a private access that are no whole number of zero or more (`rows_days_not_whole`, `pg_pb_import_row_days()`);
  - a name or short description longer than its varchar(100) column (`rows_text_too_long`, `pg_products_import_row_text_too_long()`, characters not bytes): cut, each re-import added the product again (#5308);
  - any other text longer than its column, custom fields too (`pg_product_run_long_cells()`, `includes/fn/product_import_run.php`), named with its column;
  - a tax rate cell that is no number or outside 0..100 (`rows_tax_rate_not_valid`, `pg_tax_rate_problem()`): `parse_tax_rate()` stored 100 for 150 (#5309);
  - an HS code or country of origin that cannot be stored (`rows_not_customs`);
  - a content that is no amount with a unit (`rows_not_content`, `product-content-doors.md`);
  - a product in the Recycle Bin (`rows_binned`).
  - a yes/no cell that is neither (`rows_not_yes_no`), or a new code that is another product's barcode (`rows_code_is_barcode`): `product-file-every-week-hunt.md`;
  - a contact group a User-role user cannot reach (`rows_contact_group_denied`); a row without a code (`rows_no_name`): bug hunt #14076.
  - a Minimum Quantity above the Maximum Quantity, with what the product keeps already (`pg_products_import_quantities_problem()`, the product screen's rule; #23446). A minimum alone on a new product is taken.
- The readers are pure, in `includes/fn/ecommerce.php`: `pg_products_import_price_read()` (`cents`, `too_large`), `pg_products_import_row_prices()` (adds `too_large`), `pg_products_import_row_decimals_problem()` (`''`, `not_number`, `too_large`), `pg_products_import_quantity_refusal()` (`not_whole`, `not_number`, called once `pg_products_mass_quantity_value()` gave null).

## What happens to a row whose product is in the Recycle Bin?
- The product lookup reads `recycled` when the bin's upgrade step has run (`pg_catalog_bin_ready()`); a binned product's row is left out and listed ("…because their product is in the Recycle Bin"), whether Update Existing Products is on or off. A binned product still holds its code (`pg_product_name_holder()`), so the row cannot create a new one either.
- Before (#4718, PR #4917) the import updated the binned product and counted it.

## How does an update find its product?
- `UPDATE products … WHERE id = <the id the name lookup found>`; it used to be `WHERE name = …`, which changed every row of that name.

## What guards it?
- `tests/import_products_test.php` (price read, row prices, quantity refusal, the lists and messages, the bin check before Update Existing Products, the update by id), `tests/import_decimal_comma_test.php` (decimal problems).

## When does an update drop the product's tag cloud keywords?
- When the row takes the product off sale; an empty `enabled` cell leaves the product and its keywords alone, as the tag cloud follows the stored row (`product-import-keywords-form-values.md`). Before, `$enabled == 0` held for an empty cell on PHP 7 and deleted an enabled product's keywords.
