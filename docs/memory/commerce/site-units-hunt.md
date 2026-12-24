---
name: site-units-hunt
description: Bug hunt of 2026-12-02 on the site's Units choice (UN1, UN2): what it fixed (the product lists' Weight and Dim cells and quick edit) and what read clean
---

## Which area?
- The site-wide Units choice of the finished plan `site-units-setting` (UN1, UN2, landed 2026-12-01/02): `config.ecommerce_metric_units`, `pg_site_metric_units()`, Site Settings › Ecommerce › Shipping › "Units of measure", the product screen's boxes, the shipping containers' form, list and quick edit, `includes/fn/measure_units.php`.
- Given by a coordinator; product picture tiles (PT1) and the products bulk edit were held by other PRs and left alone.

## What did it fix?
- The products list and the duplicate products list printed Weight in lb and Dim in inches on a metric site, and the list's quick edit opened and stored both as pounds and inches: 1.25 typed as kilograms was stored as 1.25 lb. Now `pg_measure_weight_text()`, `pg_measure_dimensions_text()` and the quick edit's `$metric` (`commerce/measure-units-helpers.md`).

## What read clean?
- Both separators at four places on the product screen and the containers; a kilogram round trip returns the typed figure; the posted `convert_to_metric_system` is ignored; the column missing reads as pounds and inches and the settings choice is not drawn.
- The settings search finds the choice by "units", "kg" and "birim"; a new installation writes 1, an upgraded site keeps 0.
- `shipping.php` and the carriers' requests take the stored pounds and inches. The designed pages' `__weight` was listed here as clean and was not: it follows the site's units since #19894 (`designer/widget-entity-measures.md`). The API and the product sheet name their unit: #19887, #19892.
- A product copy copies the stored columns; group mode writes the converted figures to every variant; a container's quick edit converts only the changed figure.

## What was left as it is?
- Saving a product or container unchanged on a metric site can move a figure typed earlier in pounds or inches by 0.0001 to 0.0002 (four places of pounds and inches are finer than four of kg and three of cm); not worth a fault.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/measure-units-helpers.md
