---
name: zone-whole-country
description: A tax or shipping zone that lists a country and none of its states covers the whole country (owner, poll 29): pg_zone_address_zones(), both lookups, the 11.0.301 notice
module: store_zones
---

## Which zones does an address fall in?
- `pg_zone_address_zones($country_zones, $state_id)` (`includes/fn/forms.php`, pure). A zone "names" a state when it lists the state's country and the state; it covers the whole country when it lists the country and none of that country's states.
- A known state: the zones that name it; none, then the whole-country zones. No state or an unknown one: the whole-country zones first, then every other zone of the country. Within a level the oldest (lowest id) first.
- A zone with a state and no country matches nothing. A known state no zone names, in a country with no whole-country zone, is in no zone.
- Owner (2026-12-02, poll 29, `workflow/decisions-made-product-147.md`): the whole country. Before TZ2 a zone on a country alone matched no buyer whose state the site knows, so adding a country's states lost its zone's tax and shipping.

## Who reads it?
- `pg_zone_address_zone_ids($kind, $country, $state)` reads it for `'tax'` or `'shipping'`. Tax (`get_tax_rate_for_address()`) takes the first; shipping (`get_valid_zones_for_destination()`) all of them. `validate_product_for_destination()` lets a product go when one of its shipping zones is among them; before TZ2 it kept its own copy of the old rule.
- The ERP's readers answer as the checkout does: `erp/erp-tax-names-zones-and-second-tax.md`.

## What did the update tell?
- Step 11.0.301 (`upgrade_2026_11_0_zones_whole_country()`, no schema) calls `pg_zone_whole_country_notice_run()` (`includes/fn/store_zones.php`): the tax and shipping zones that list a country with states and none of them (pure `pg_zone_whole_country_rows()`).
- Told once, as a changed EU rate is: bell line `zone_whole_country` for role 0 while the shop is on (title "Tax zone X: Country, …", opens All Tax Zones, or All Shipping Zones when only shipping zones), a queued mail to the enabled administrators, a Site Log line.
- `config_text` `zones_whole_country_told` is claimed before the read, so a second run tells nothing; a site with no such zone is told nothing. A new installation from a starter runs the steps too: `pg_zone_whole_country_new_site()` (the restore state owes a starter language) takes the mark and tells nothing; a restored backup is told. Tests: `tests/zone_whole_country_test.php`.

Related: docs/memory/commerce/product-tax-rate.md, docs/memory/commerce/tax-line-rate-renewal-import.md, docs/memory/ui/tax-zone-shared-form.md
