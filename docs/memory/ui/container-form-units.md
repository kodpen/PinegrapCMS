---
name: container-form-units
description: The shipping containers' form, list and quick edit show and take weight and sizes in the site's Units choice (kg/cm or lb/in), stored in pounds and inches; the limits in metric units
---

## In which units are the figures typed?
- In the site's Units choice (`pg_site_metric_units()`, `commerce/product-screen-units-and-commission.md`), since UN2 of `site-units-setting`: one box each for `length`, `width`, `height`, `weight`, labelled by `pg_measure_unit_label()`. The old Inches/Cm and Pounds/Kg radios, the `lengthcm`/`weightkg` boxes and their script converter are gone.
- The edit screen opens the stored figures through `pg_pb_measure_for_screen()` (kg to 4 places, cm to 3). The save writes them through `pg_container_figure($value, $field, $metric)`: decimal comma read, a metric figure converted by `pg_pb_measure_from_input()`, four places of inches and pounds, blank 0.
- `$metric` (validate, save) is null for the site's choice, a bool, or a list of the fields typed in metric (`pg_container_typed_metric()`).

## What are the limits in metric units?
- A metric figure is checked once converted. The box's `max` and the refusal ("must not be greater than …") use `pg_container_measure_max($field, $metric)`: 253999999.9997 cm, 45359236.9999 kg, the column's top cut (never rounded up) to four places, printed with the unit. The smallest size box takes 0.001 cm (0.0004 in, still above zero at four places).

## What do the list and the quick edit show?
- The list's cells and the quick edit fields convert too: `list-table-quick-edit-containers.md`.

Related: docs/memory/commerce/measure-units-helpers.md, docs/memory/ui/container-shared-form.md
