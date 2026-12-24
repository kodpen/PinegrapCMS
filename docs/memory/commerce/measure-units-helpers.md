---
name: measure-units-helpers
description: includes/fn/measure_units.php, the shared weight and size helpers: the site's Units reader, the typed decimal reader, the lb/in to kg/cm conversion and the unit label; who calls them
module: measure_units
---

## What does the module hold?
- `pg_site_metric_units()` (the Units choice, `config.ecommerce_metric_units`), `pg_pb_decimal_from_input()` (either separator), `pg_pb_measure_from_input($value, $field, $metric)` (typed figure to stored lb/in, four places), `pg_pb_measure_for_screen($stored, $field, $metric)` (stored to the box: kg 4 places, cm 3), `pg_measure_unit_label($field, $metric)`.
- `pg_measure_weight_text($stored, $metric)` and `pg_measure_dimensions_text($l, $w, $h, $metric)`: the Weight and Dim cells of the products list and the duplicate products list, "1.25 kg" and "30 x 20 x 10.5 cm" on a metric site, pounds and inches (″) as stored otherwise, empty for none.
- `pg_measure_text($stored, $field, $metric)`: the box's figure with its unit ("0.3 kg", "0.6614 lb"), zero written. `pg_measure_with_unit($value, $field)`: "300 g", "0,3 kg" or "12 in" as the stored pounds or inches, null for a bare figure or a unit of the other kind; its units are in `pg_measure_units()`.
- For files: `pg_measure_for_sheet()`, `pg_measure_unit_code()` (kg, cm, lb, in, never translated), `pg_measure_heading()` ("Weight (kg)" as field and unit), `pg_measure_from_unit()` (`products-sheet-units.md`).
- Loaded by `functions.php`. The first four lived in `product_builder.php` until UN2 of `site-units-setting` moved them here so the container screens need not load the product screen's library; names kept.

## Who calls them?
- The products list's Weight and Dim cells and their quick edit: `pg_pb_quick_edit_value()`, `pg_pb_quick_more_change()`, `pg_pb_quick_dimensions_change()` take `$metric`, null for the site's choice. Until the bug hunt of 2026-12-02 they stayed in pounds and inches on a metric site, and a figure typed there in kilograms was stored as pounds.
- The product screen (`product-screen-units-and-commission.md`), the shipping containers' form, list and quick edit (`ui/container-form-units.md`), and the product import's figure reader (`includes/fn/ecommerce.php`, `pg_pb_decimal_from_input()`).
- The Workspace's record changes, cards and drawers (`workspace/workspace-change-measures.md`).

Tests: `tests/product_screen_units_test.php`, `tests/site_units_lists_test.php`, `tests/container_form_test.php`, `tests/container_list_edit_test.php`.
