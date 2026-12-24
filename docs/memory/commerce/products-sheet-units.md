---
name: products-sheet-units
description: Products export and import: the weight, length, width and height headings name their unit ("Weight (kg)"), a bare heading means pounds and inches (#19892)
module: ecommerce, measure_units
---

## Which unit does a products sheet hold?
- The one its heading names. The export (CSV and `.xlsx`, `export_products_f.php`) writes the four columns in the site's Units choice as "Weight (kg)", "Length (cm)" or "Weight (lb)", "Length (in)": the same letters in every panel language (`pg_measure_unit_code()`).
- A heading without a unit means pounds and inches on every site, as in every file exported before (#19982).
- Symptom fixed (#19892): on a site in kilograms and centimetres the export wrote 2.7558 for 1.25 kg and the import stored a typed 1.25 as pounds, with no unit named anywhere.

## Why does no figure move on the way out and back?
- `pg_measure_for_sheet()` writes the product screen's figure (4 places of a kilogram, 3 of a centimetre), so 2.7558 lb is written 1.25; where that figure would come back as another stored one it writes one place more (5 and 4).
- `pg_pb_measure_from_input()` divides by 0.45359237 and 2.54; the rounded 2.20462262185 moved the last place of a weight above some 70 million pounds.

## Which headings does the import read?
- `pg_measure_heading()`: "Weight (kg)", "WEIGHT ( KG )", "Weight [kg]", "weight_kg", "Weight kg"; every unit of `pg_measure_units()` (kg, g, mg, lb, oz; cm, mm, m, in, ft and their words). `pg_products_import_fixed_column()` asks it after the fixed names, so the import's match and the export's custom labels follow it.
- The cell goes through `pg_products_import_decimal_cell($column, $value, $unit)`: "1,25" and "1.250,5" are read as before, then converted. The column's top is asked of the converted figure.

## What refuses the whole file, before a row is written?
- `pg_products_import_measures()`: a unit in brackets the field is not measured in ("Weight (stone)", "Length (kg)"), and two columns of one measure ("Weight" and "Weight (kg)").
- A custom field labelled "Length (cm)" beside a bare `length` (a file exported before) stays the custom field; alone it is the length, as a fixed heading wins (`products-file-round-trip.md`). A new export writes such a field as `custom_field_<n>`.

## Where does the person see the unit?
- On Import Products, under the file box, as soon as a file is chosen: the import has no step between the button and the writing. The screen posts the file with `read_units=1` (`pg_products_import_units_script()`, `pg_products_import_units_answer()`), as Import Contacts asks its question; a workbook with more than one sheet lists each by name. On a site in kilograms and centimetres a bare heading adds how to name the unit; a refusal shows there too.

## What do the other sheets with a weight do?
- Workspace product drafts (`bulk_sources.php`): "Weight (kg)", "Ağırlık (kg)" and "weight_kg" are read in that unit, an unknown one is refused; a bare weight is in the site's Units there, as a figure typed in a drawer.
- WooCommerce: the unit of its own header, else kg. Shopify: always grams. Wix, Squarespace, Webflow: asked in the import's plan step. None reads the sizes.
- Shipping containers have no sheet. Variants are products and use these columns. Workflow tables have no weight field.

Tests: `tests/products_sheet_units_test.php`.
Related: docs/memory/commerce/measure-units-helpers.md, docs/memory/core/export-import-columns.md, docs/memory/commerce/import-decimal-cells.md
