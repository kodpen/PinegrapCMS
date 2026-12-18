---
name: product-customs-fields
description: products.hs_code and origin_country (2026.11.0, 11.0.130, #3408): customs data per product, empty is the shop default; product screen, copy, import/export, products API
module: product_customs
---

## What are the two columns?
- `products.hs_code VARCHAR(16) NOT NULL DEFAULT ''`: the Harmonized System code, or a national tariff number (Turkey's GTİP: 12 digits with dots). Digits in groups split by single dots, at most 16 characters, trimmed (`pg_product_hs_code_parse()`).
- `products.origin_country CHAR(2) NOT NULL DEFAULT ''`: ISO 3166-1 alpha-2 of the country the goods were made in, upper case, from the whole current ISO list, not the shop's `countries` table: goods come from countries a shop never ships to (`pg_product_origin_country_parse()`).
- The list (`pg_product_origin_countries()`, #3952): the sales map's without AN, CS, plus CW, SX, BQ, MF, BL.
- AN/CS (`pg_product_origin_retired_countries()`) are never offered but still parse, so a product holding one saves, copies and declares as before; the picker keeps it under its old name. A label setting holding one shows "None" and drops it on the next save (settings selects keep only listed values).
- Empty means "use the shop default" of the label driver's customs block (`carrier-label-customs.md`). A line with no HS code anywhere refuses the label (#3408), never a guessed code.
- Step `upgrade_2026_11_0_product_customs()` (11.0.130), `install_add_column()` only; a fresh install runs it like every step. Readers ask `pg_product_customs_ready()` (exact-name `pg_schema_has()`) first.

## Where are they edited and carried?
- Product screen (`product_builder.php`): two fields in the Shippable panel after Extra Shipping Cost, a hint "Empty uses the shop default of the label service"; the country picker's first option is "Shop default", names in the panel language with the code. Saved in `pg_pb_common_from_post()` through `pg_product_customs_from_post()`, so every variant of a set takes them (a property of the goods, like weight). `pg_pb_validate_product_post()` refuses a bad value with `output_error()` before any write (`pg_product_customs_problem()`), rather than saving it empty.
- Copy: `duplicate_product()` and `duplicate_products.php` add `pg_product_customs_copy_sql($row)` beside the compare-at price; a stored value the screen would refuse is copied as ''.
- Export (`export_products_f.php`): `hs_code`, `origin_country` after `compare_at_price`; the .xlsx `hs_code` column is Text (product-customs-hunt.md).
- Import: same headings; `pg_product_customs_import_row()` normalises the cells, a bad cell leaves the whole row out and is named in its own error; an empty cell leaves the stored value.
- Import's HS cell (#16416): `pg_product_hs_code_import_cell()` keeps a stored code a spreadsheet rewrote, refuses a short new one (`product-hs-code-import.md`).
- Labels (C2 #3449): the line query reads both; Shippo declares them with the shop defaults of its settings (`carrier-label-customs.md`); Sendcloud as `parcel_items` (C3 #3474, `carrier-label-sendcloud-customs.md`).
- External API (#3975): the product object carries `hs_code`/`origin_country` (null for '' or a site before 11.0.130); `POST /products` and `POST /products/{id}` take both (nullable, '' clears) through `api_products_customs_param()`: the screen's parsers, 422 on a bad value, 503 without the columns, read before the dry run. Tests: `tests/api_product_customs_test.php`.
- Products › Modify Selected (#8533): both, set or cleared, once the columns exist; a bad or empty "Set to" refuses the submit (`product-mass-edit-checks.md`).
- Not yet: the product list's in-place edit.

## Why these rules?
- One HS code for a mixed catalogue misdeclares goods, so the code is per product with a shop fallback (#3408 (c)). Two empty columns change nothing on a running site.
- A letter or space inside a code is refused, not stripped: the carrier would declare a code nobody wrote.

Related: commerce/carrier-label-shippo.md, commerce/carrier-label-sendcloud.md, workflow/decisions-made-schema-5.md
