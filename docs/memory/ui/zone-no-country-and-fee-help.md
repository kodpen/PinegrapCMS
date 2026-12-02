---
name: zone-no-country-and-fee-help
description: Shipping zones: a zone with no country, a state or not, is marked No country on the form, after a save and on the list; the States help line; twin country labels
---

## Why mark a zone with no country?
- Checkout finds a delivery address's zones through their countries, then matches a zone's states only inside them (`get_valid_zones_for_destination()`): a zone with no country matches no address, whatever states it lists, and a method with only that zone is never offered. Create Zone saved one in silence (third panel tour, 2026-12-02).
- The marks counted states too until the shipping screens hunt (#12937): a zone with states alone was shown as fine.
- It warns and never refuses: a zone being prepared is saved as before.

## Where is it shown?
- One sentence everywhere, `pg_zone_form_no_member_text()`: "No country is chosen: this zone matches no address." Until TZ3 (2026-12) it ended ", even with states chosen."; the mark already counted countries only.
- Form: under Allowed Countries a `No country` amber pill and the sentence (`pg_zone_form_member_warning()` through the shared `pg_zone_no_country_mark()`, `#zone_member_warning`). Shown whenever no country is chosen, a state or not; always drawn, `d-none` while a country is chosen; the pickers' jQuery `change` listener (the one that keeps the Summary counts) toggles it by the countries only.
- After a save: `add_zone.php` and `edit_zone.php` leave `pg_zone_form_no_member_notice()` as a warning on the `view_zones` liveform; the list prints `get_warnings()` and calls `remove_form()`, so it shows once.
- List: a `No country` amber pill, the sentence as its title, on a line of its own under the name (`pg_zone_no_country_pill()`, shared with All Tax Zones), as on the shipping methods list (`shipping-method-no-zone-and-fee-help.md`). `pg_zone_list_sql()` reads `country_count`; the name cell sorts by `data-pg-sort-value`, the name.

## What does the help line under States say?
- `pg_zone_form_states_help()` (`#allowed_states_help`, the picker's `aria-describedby`): "Leave a country's states unchosen to cover the whole country. Choose states to cover only those." (owner, poll 29, `commerce/zone-whole-country.md`). The tax zone form's `pg_tax_zone_form_states_help()` returns it: one sentence for both forms.

## How are twin countries told apart?
- `pg_zone_form_labels()` (pure): country labels through `pg_geo_country_label()` and `pg_geo_label_disambiguate()`, as the countries list, so a site with old rows reads "Vatikan (VA)" and "Vatikan (XV)". Two rows with one code (the old "Vatican City" and "Holy See", both VA) still read alike, so the label adds the stored name: "Vatikan (VA) – Holy See". A state reads "Country: State" under that label, its own code added when two states read the same.

Related: docs/memory/ui/zone-fee-help.md, docs/memory/ui/zone-shared-form.md, docs/memory/commerce/shipping-rate-paths.md, docs/memory/ui/shipping-method-no-zone-and-fee-help.md
