---
name: tax-zone-overlap-notice
description: The tax zone form warns of a country or state another tax zone covers on the same level, and which is charged; the list's notices after Create, Save and Delete
---
## What does the help line under States say?
- Under States, `pg_tax_zone_form_states_help()`: "Leave a country's states unchosen to cover the whole country. Choose states to cover only those." (owner poll 29, TZ2).

## What does the form say about another zone on the same places?
- `pg_tax_zone_form_overlaps()` (pure) finds each country this zone covers whole, and each state it names, that another tax zone covers on the same level (`pg_tax_zone_form_levels()`); the older zone (lower id) is charged, a zone not yet saved is the newest.
- Edit shows them in a warning box above the form (`pg_tax_zone_form_overlap_box()`); it warns and never refuses. After Create and Save `pg_tax_zone_form_saved_warnings()` leaves them, with the no-country warning, once on All Tax Zones, each after the zone's name.
- After Create, Save and Delete the list says "The tax zone has been created / saved / deleted." as All Product Attributes does. Tests: `tests/tax_zone_form_test.php`.

Related: docs/memory/ui/tax-zone-shared-form.md, docs/memory/commerce/zone-whole-country.md
