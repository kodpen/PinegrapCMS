---
name: widget-entity-measures
description: Weight, Length, Width and Height of a product on a designed page follow the Units choice: the bare value, its "with unit" twin, the variant switch, every other output of the four
module: widgets_entity_fields
---

## What do the bindings print?
- "Weight (number, in kg)" (`__weight`) and the three sizes: the figure in the site's Units choice (`pg_site_metric_units()`), no unit, no trailing zeros, the page's decimal mark, no thousands grouping. 1.25 kg prints "1.25", on a Turkish page "1,25".
- "Weight (with unit)" (`__weight_with_unit`, `__length_with_unit`, ...): "1.25 kg", "30 cm"; "2.7558 lb", "11.811 in" on a pounds site. Empty when none is set.
- `pg_sw_entity_measure()` (`includes/fn/widgets_entity_fields.php`) makes both, through `pg_measure_weight_text()`, `pg_measure_text()` and `pg_pb_measure_for_screen()`. The kind `measure` goes through it, so a new measure field cannot print the stored figure.

## Why is the plain binding bare?
- A page already designed may hold the unit typed beside it (architect, #19894). The label in the editor's list names the site's unit instead.

## What was the fault?
- Both printed the stored pounds and inches: a product of 1.25 kg showed "2.7558" on a kilogram site, one of 30 cm "11.811"; a pounds site showed "1.2500".

## Which outputs of a designed page carry the figures?
- Catalog card and product detail: all four. Favourites, the order view's item loop and the `order.items` list: the three sizes.
- The variant switch writes the weight and the three sizes again (`pg_sw_entity_variant_measures()`; one not set clears the figure shown before): from the page's payload (`$vproducts` in `widgets_catalog.php`) and from the `get_product` answer (`includes/panel/commerce.php`); both give the page's own text.
- "Show only when a value..." reads the bare figure in the site's unit: a condition typed in pounds on a kilogram site needs its number changed.
- None of the four is in the product feeds or the structured data for search engines (`includes/fn/product_feeds.php`, `seo.php`). One added there names a unit code (KGM, LBR, CMT, INH), never this text.
- The editor's canvas samples: `_sdMeasure()` with `software_metric_units` (`designer_screen.php`).

Tests: `tests/widget_entity_fields_test.php`.
Related: docs/memory/commerce/measure-units-helpers.md, docs/memory/commerce/site-units-hunt.md
