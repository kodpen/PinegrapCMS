---
name: new-site-units
description: A new site starts in the units of its country (pounds and inches in the United States and Liberia, else kilograms); who never gets the step, why no sample figure is converted
module: install_first_day, install_owed
---

## Which units does a new site start with?
- Architect (2026-12-29, issue #23211): pounds and inches in the United States and Liberia, kilograms and centimetres in every other country; running sites are not touched. Before, every new site started in kilograms.
- `pg_install_metric_country($country)` is the rule; the owed last step `metric_units` writes `config.ecommerce_metric_units` 0 or 1 and the installer's list says which. The country is the one chosen on the first step, whatever the language; without one the language's home country (English: the United States).
- The territories chosen as a country of their own (Puerto Rico, Guam) start in kilograms: the ruling names two countries.

## Who never gets the step?
- An upgrade: the migration only adds the column, default 0. A restored backup keeps its own value.
- A running site updated while the state of an installation begun with an older package still waits: only a state that carries `metric_units` (`pg_install_owed_new()`) owes the step, as `search_closed` does. Before, such a site would have been turned to kilograms by the update.
- It runs once: units changed in Site Settings stay.

## Why is no sample figure converted?
- The columns hold pounds and inches on every site; the choice changes only what screens show and take. A kilogram product is 2.2046 lb on one site and 1 kg on the other, never 1 lb.
- Classic sample site: weights 45, 5, 3, 1.5 and 0.25 are pounds and read so on a US site (20.4117 kg for 45 on a German one); no sizes, no containers.
- Design templates: their products are made with weight and sizes 0. Texts naming a unit ("Weighs about 9 kg", "30 × 40 cm") are words with their unit and stay.
- The baseline brings no product and no container. Shipping methods charge by weight points (`primary_weight_rate` × the product's points), a number without a unit.

Tests: `tests/install_units_test.php`. Related: docs/memory/commerce/product-screen-units-and-commission.md, docs/memory/commerce/measure-units-helpers.md, docs/memory/platform/install-region-built.md, docs/memory/platform/install-owed-steps.md
