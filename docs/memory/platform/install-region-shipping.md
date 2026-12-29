---
name: install-region-shipping
description: IB4b: the shipping zones, shipping methods and excluded transit dates a region file carries, how the loader links them, what tr and default hold
module: install_region
---

## What does a region file hold for shipping?
- `zones`: keyed by a short key (lowercase letters, digits, `_`), each with `name` (English, written through `lang()`), optional rates, country codes and state codes by country.
- `shipping_methods`: `name` and `description` (English, through `lang()`), `code` as the file has it, `columns`, zone keys, `excluded_transit_dates` (YYYY-MM-DD).
- A method's `columns` are only those that differ from the `shipping_methods` table's defaults (rates, transit days, the day flags, `protected` on Regular and Express Delivery); every other column takes its default.

## What do tr and default carry? (de, es, fr: `install-region-euro-countries.md`)
- `default.php` (`english_default`'s rows): US Domestic (49 states), US Territories (13 states, and the 9 that are countries of the list too), International (205 countries, as the dump; neither US nor TR), seven methods, 14 excluded dates (Christmas 2019 and 2020).
- Base rates in `default.php` (#22503): Parcel Post 8.00, UPS 5-Day Ground 12.00, UPS 2nd Day 22.00, by speed around Regular (10.00) and Express Delivery (20.00). Their weight rate stays beside it: a template's products have no weight points, so without a base rate the three shipped free.
- FEDEX Overnight 35.00 and International 45.00, beside their 1.00 an item: at 1.00 alone the fastest was the cheapest and preselected. Architect (2026-12-28, message 11713): by speed and distance; ABC Kargo stays 0.00.
- Regular and Express are Protected: only staff see them at the checkout.
- The classic sample site's dump keeps its rows: its shipped products have weight points.
- `tr.php`: Türkiye (TR and its 81 provinces) with ABC Kargo (TR-STANDART), and International (INTL) with the dump's 205 countries, the United States and its territories (AS, FM, GU, MH, MP, PR, PW, UM, VI); no excluded date; the 20 % KDV zone alone.
- Architect (2026-12-24): a site starts with its own country, so the Turkish file lost the US states, the Texas Sales Tax zone, US Domestic, US Territories and their six methods, and the dates of 2017 to 2020 that had passed. Without the US states those zones would have covered the whole United States. Only `default.php` names a US state, zone or tax (`tests/install_region_test.php`). A running site keeps its rows.
- Not taken from the dumps: the countries' Extra Delivery Days (`transit_days` in the file) are 0 for every country, and "International" starts with "Adjust Transit for Country" off (#19179). The dumps' sample values (Germany 55, Kenya 99) told a buyer abroad that the parcel arrives in two to five months. Running sites keep their rows.

- Architect (2026-12-11, agent channel message 1552): the region file carries the zones, shipping methods and transit days too. Not chosen: the English rows for every language (a Turkish site would start with US zones and carriers only), no zones or methods (a template's shippable product could not be checked out).

## How are they linked when written?
- Zones are written before methods. A zone's id is kept in `@pg_zone_<key>`, a method's in `@pg_shipping_method` before its excluded dates' INSERT changes `LAST_INSERT_ID()`.
- `pg_install_region_write()` also refuses a database whose `zones` or `shipping_methods` hold a row: a running site and the classic sample site keep theirs.
- `pg_install_region_problems()` names an unknown country, state or zone key, a column that cannot be written and a date not in YYYY-MM-DD.

## How was it checked?
- Tests: `tests/install_region_test.php` (zones and methods of each file, method columns in the baseline's table, the statements in each language, link order).
- The checkout's zone lookup on them: a TR İzmir address gets ABC Kargo, US TX the five domestic methods, HI Parcel Post, FR International. A full checkout needs a template's shop pages on a baseline site (`install-baseline-path.md`).

Related: docs/memory/platform/install-region-files.md
