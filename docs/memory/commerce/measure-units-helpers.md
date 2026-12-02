---
name: measure-units-helpers
description: includes/fn/measure_units.php, the shared weight and size helpers: the site's Units reader, the typed decimal reader, the lb/in to kg/cm conversion and the unit label; who calls them
module: measure_units
---

## What does the module hold?
- `pg_site_metric_units()` (the Units choice, `config.ecommerce_metric_units`), `pg_pb_decimal_from_input()` (either separator), `pg_pb_measure_from_input($value, $field, $metric)` (typed figure to stored lb/in, four places), `pg_pb_measure_for_screen($stored, $field, $metric)` (stored to the box: kg 4 places, cm 3), `pg_measure_unit_label($field, $metric)`.
- Loaded by `functions.php`. The first four lived in `product_builder.php` until UN2 of `site-units-setting` moved them here so the container screens need not load the product screen's library; names kept.

## Who calls them?
- The product screen (`product-screen-units-and-commission.md`), the shipping containers' form, list and quick edit (`ui/container-form-units.md`), and the product import's figure reader (`includes/fn/ecommerce.php`, `pg_pb_decimal_from_input()`).

Tests: `tests/product_screen_units_test.php`, `tests/container_form_test.php`, `tests/container_list_edit_test.php`.
