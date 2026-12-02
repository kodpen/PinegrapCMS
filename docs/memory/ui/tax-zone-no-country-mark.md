---
name: tax-zone-no-country-mark
description: Tax zone form: fields named Countries and States; a zone with no country is marked No country on the form, warned once on All Tax Zones after a save and pilled on the list
---

## What are the fields called?
- "Countries" and "States", the Summary's words; until #12948's PR (2026-12) they read "Allowed Countries" and "Allowed States", shipping words. The placeholders stay.

## What does a zone with no country show?
- No country chosen: under Countries a `No country` amber pill and "No country is chosen: this zone taxes no address." (`pg_zone_no_country_mark()` in `includes/forms/zone_form.php`, the markup the shipping zone form's `pg_zone_form_member_warning()` draws too; `#tax_zone_member_warning`). Always drawn, `d-none` while a country is chosen; a jQuery `change` listener on the country picker toggles it. `tax_zone_form.php` loads `zone_form.php` for it.
- It counts countries only: the tax lookup starts from the country, so a zone with states and no country taxes nobody.
- After a save with no country, `add_tax_zone.php` and `edit_tax_zone.php` leave `pg_tax_zone_form_no_country_notice()` as a warning on the `view_tax_zones` liveform; the list prints it once. It warns and never refuses.
- On All Tax Zones: the `No country` pill under the name (`list-table-quick-edit-tax-zones.md`).

Related: docs/memory/ui/tax-zone-shared-form.md, docs/memory/ui/zone-no-country-and-fee-help.md
