---
name: zone-no-country-and-fee-help
description: Shipping zones: a zone with no country, even with states, is marked No country on the form, after a save and on the list; the fee help lines, twin country labels, the product's weight points help
---

## Why mark a zone with no country?
- Checkout finds a delivery address's zones through their countries, then matches a zone's states only inside them (`get_valid_zones_for_destination()`): a zone with no country matches no address, whatever states it lists, and a method with only that zone is never offered. Create Zone saved one in silence (third panel tour, 2026-12-02).
- The marks counted states too until the shipping screens hunt (#12937): a zone with states alone was shown as fine.
- It warns and never refuses: a zone being prepared is saved as before.

## Where is it shown?
- Form: under Allowed Countries a `No country` amber pill and "No country is chosen: this zone matches no address, even with states chosen." (`pg_zone_form_member_warning()`, `#zone_member_warning`). Always drawn, `d-none` while a country is chosen; the pickers' jQuery `change` listener (the one that keeps the Summary counts) toggles it.
- After a save: `add_zone.php` and `edit_zone.php` leave `pg_zone_form_no_member_notice()` as a warning on the `view_zones` liveform; the list prints `get_warnings()` and calls `remove_form()`, so it shows once.
- List: a `No country` amber pill on a line of its own under the name (`pg_zone_list_cells()`), as on the shipping methods list (`shipping-method-no-zone-and-fee-help.md`). `pg_zone_list_sql()` reads `country_count`; the name cell sorts by `data-pg-sort-value`, the name.

## What do the fee help lines say?
- `pg_zone_form_fee_help()`, in the shipping method form's words: each zone rate is "Added to the shipping method's <rate of the same name>", then what that rate does (Base Rate once for each delivery address; weight rate × the product's weight points × quantity; Item Rate × quantity; only items without free shipping).
- Under the Fees card: the zone's rates come on top of every method offered in the zone, and a method's "Skip the first item" never reduces them (`shipping.php` charges the zone for every unit).
- `tests/zone_form_test.php` pins the zone line of the sum in `shipping.php`.

## How are twin countries told apart?
- `pg_zone_form_labels()` (pure): country labels through `pg_geo_country_label()` and `pg_geo_label_disambiguate()`, as the countries list, so a site with old rows reads "Vatikan (VA)" and "Vatikan (XV)". Two rows with one code (the old "Vatican City" and "Holy See", both VA) still read alike, so the label adds the stored name: "Vatikan (VA) – Holy See". A state reads "Country: State" under that label, its own code added when two states read the same.

## What does the product screen say?
- Edit Product, under "Primary Weight Points" and "Secondary Weight Points": "Multiplied by the Primary (Secondary) Weight Rate set in Shipping Methods and Zones, and by the quantity." Kept short: the fields stand in a quarter-width column (two per row on a phone).

## What else changed?
- The zones list's headings are whole: "Primary Weight Rate", "Secondary Weight Rate" (columns and sort menu), as on the shipping methods list.

Related: docs/memory/ui/zone-shared-form.md, docs/memory/commerce/shipping-rate-paths.md, docs/memory/ui/shipping-method-no-zone-and-fee-help.md
