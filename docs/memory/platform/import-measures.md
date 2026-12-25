---
name: import-measures
description: Weight, length, width and height of products imported from WooCommerce, Shopify, Squarespace, Webflow and Wix: which file carries them, whose unit is read or asked, what a variation keeps
module: importers
---

## Which export carries what?
- WooCommerce: weight and sizes, the unit in each heading ("Weight (kg)", "Length (cm)").
- Squarespace and Webflow: weight and sizes, no unit named; the plan step asks both.
- Wix: weight alone, no unit named; asked.
- Shopify: `Variant Grams` alone, always grams. No size column.
- Until 2026-12-24 every reader left the sizes out and the writer stored 0.

## How is the unit found?
- `pg_import_woocommerce_measure_columns()` reads it from the heading, any case, a point after it allowed; a heading without one is kg or cm, WooCommerce's defaults. WooCommerce offers kg, g, lbs, oz and m, cm, mm, in, yd; `pg_measure_units()` knows them all.
- A unit nobody knows ("Length (cubit)") is never guessed: the plan step then shows the unit's row with nothing chosen and the heading named under it. Before, an unknown weight unit was taken as kilograms.
- The rows are `weight_unit` and `dimension_unit` (`pg_import_measure_unit_row()`): "Unit of the Weight column" starts on pounds, "Unit of the Length, Width and Height columns" on inches, as `products` keeps them. "Leave out" (`none`) drops the figures.

## How are they stored?
- `pg_import_measure($figure, $unit, $field)`: pounds or inches, four places; '' for none, a figure too large for the column and an unknown unit.
- An item carries `weight`, `length`, `width`, `height` already converted, or the figure as written under `weight_figure`, `length_figure`, `width_figure`, `height_figure`; `pg_import_product_measures()` turns those with the units asked. An import started before sizes were asked leaves them out and takes the weight as pounds.

## What does a variation keep?
- Its own weight and sizes; one it leaves empty is the product's (`pg_import_product_variant_measures()`). Before, every variation took the product's weight, for Shopify, Squarespace, Webflow and Wix the first variation's.
- `pg_catalog_variant_set_product()` takes them from the variant's row before the set's shared ones.

Tests: `tests/import_woocommerce_test.php`, `import_squarespace_test.php`, `import_webflow_test.php`, `import_wix_test.php`, `import_shopify_test.php`.
