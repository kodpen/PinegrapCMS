---
name: widget-entity-measures
description: A product's Weight, Length, Width and Height on a designed page follow the site's Units choice: the bare binding, its "with unit" twin, and what every other output of the four figures does
module: widgets_entity_fields
---

## What do the four bindings print?
- The figure in the site's Units choice (`pg_site_metric_units()`), without a unit: a product of 1.25 kg prints "1.25" on a kilogram site.
- A second binding beside each gives it with the unit: "1.25 kg".

## Why is the plain binding bare?
- A page already designed may hold the unit typed beside it.

Related: docs/memory/designer/widget-entity-fields.md, docs/memory/commerce/measure-units-helpers.md
