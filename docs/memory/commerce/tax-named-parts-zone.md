---
name: tax-named-parts-zone
description: Where a tax zone's named taxes are typed: the Taxes card of the tax zone form, the All Tax Zones list, `taxes` on the API's tax zone routes and the assistant, `taxes` in a region file's zone
module: tax_parts
---

## Where are a tax zone's named taxes written?
- In the Taxes card of the tax zone form, as `taxes` on the API's tax zone routes and in the assistant's proposal, and as a `taxes` key in a region file's zone.
- `pg_store_tax_zone_save()` takes them last: a list replaces the zone's names and makes `tax_zones.tax_rate` their sum, `[]` takes the names away, `null` leaves them. A caller that passes `null` must not change the rate of a zone with names.
- A tax zone cannot be copied, so nothing copies its taxes.

## What is refused?
- `pg_zone_taxes_typed()` reads every door but the region file's SQL: each rate 0 to 100 with a comma or a point and three decimals kept; a name for each of two or more, at most 50 characters, none twice (the assistant's lines drop a repeated line, and a report has a row a name); together no more than 100 %.
- One row without a name is a zone with one unnamed tax: no row is stored.

## How does the form behave?
- `pg_tax_zone_form_taxes_card()`: a row a tax (`tax_names[]`, `tax_rates[]`), Add tax, the total under them. One row alone has no remove button and its name is not required. A row left wholly blank beside another is dropped.
- A refused name or rate draws the form again with the message under its box, as typed (250 stays 250). Before, a refused rate was an error page that lost what was typed.

## What does the API answer?
- GET gives `taxes` ([] without names) beside `rate`. `rate` sent with `taxes` must be their sum; `rate` alone to a zone with names is 422 unless it equals the sum, so a zone read and sent back unchanged passes; `taxes: []` with `rate` makes it one unnamed tax. One function: `api_store_tax_zone_taxes()`, for the assistant too, whose lines are "GST: 5".

## How does a region file name them?
- `'taxes' => array(array('name' => array('string' => 'GST'), 'rate' => '5.000'), …)`; the names go through `lang()` as the zone's does, and `tax_rate` must be their sum (`pg_install_region_problems()`). `ca.php` has it (`platform/install-region-own-states.md`).
- `pg_zone_taxes_seed_sql()` writes them in one INSERT after the zone's links: `LAST_INSERT_ID()` is the zone's id only until rows with ids of their own are written.

## What do the screens cost?
- Sandbox, 2026-12-25: All Tax Zones 43 queries with 1 zone and with 101 of two taxes (`pg_zone_taxes_by_zone()` reads them once); Create Tax Zone 39, Edit Tax Zone 53 to 55.

Related: docs/memory/commerce/tax-named-parts.md, docs/memory/ui/tax-zone-shared-form.md, docs/memory/ui/list-table-quick-edit-tax-zones.md, docs/memory/api/api-store-zone-writes.md, docs/memory/platform/install-region-files.md
