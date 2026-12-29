---
name: country-names-display
description: Country names on screen through pg_geo_country_label() and pg_geo_sort_by_label() in the current language; the starter dumps' corrected country rows (#2522)
---

## How is a stored country named on screen?
- `pg_geo_country_label($name, $code)` (`includes/fn/geo.php`): the stored English name through `lang()` when the Turkish shards know it ("Turkey" → "Türkiye", "Brazil" → "Brezilya"), else the name intl gives for the ISO code. The language is the page's, else the panel's ([[page-language-figures]]): "Brasil" on a site in Portuguese with an English panel (`pg_geo_country_name()`: "Aland Islands" → "Åland Adaları"), else the stored name.
- `pg_geo_sort_by_label($rows)` orders a list by that label with the language's `Collator` ("Çin" between "Brezilya" and "Danimarka"), case-insensitive byte order without intl.
- Used by every country select and list: account widgets, express order widget and classic page, billing page, zone and tax zone forms and state pickers, verified shipping addresses, states list (`view_states.php`, Collator order: #5599), `select_country()`, the countries list (`view_countries.php`, re-sorted by label), the ERP account form, the delivery note form (`erp/erp-waybill-country-names.md`) and the address book (#4697), the shipping address page and the affiliate form (#23188: the shared options of a page, label => code, from `pg_geo_country_select_values()`). Before #2522 they printed and sorted the raw name.
- The site's order screens (View Order, Order Preview, Shipping Method) name a stored ship-to or billing code with `pg_geo_country_label_site()`, so a deleted country is named from its code (#16256).

## What if the administrator edited the name? (#5650, owner)
- `pg_geo_country_name_unedited($name, $code)`: shipped, alias or translated name of that code (`pg_sales_map_iso_code()`), intl's `en`/`tr` name, or the name the installer wrote in the site's language (`pg_geo_country_name_seeded()`), normalised (`pg_sales_map_normalize()`), so "Turkey" and "Türkiye" both count. Any other name with a two-letter code is shown (and searched) as stored.
- `pg_geo_label_disambiguate()` adds " (CODE)" to labels two rows share, in the countries list, `select_country()` and the zone form's country and state pickers (`pg_zone_form_labels()`, `ui/zone-no-country-and-fee-help.md`).
- Tests: `tests/geo_country_label_test.php`.

## Why did the express order still show "Turkey" after #2522?
- The widget had three separate country paths and #2522 changed only `_eo_render_billing_country_select()`; the design-tree select, `_eo_country_options()` and the classic `get_express_order.php` kept the stored name in name order. #3327 moved all three widget paths onto `_eo_country_rows()` (code + label, sorted, cached per request) and the classic page onto the billing page's loop (duplicate label → "Label (CODE)"). `_eo_country_options()` still falls back to the first `default_selected` row by stored name.

## What is not changed?
- The stored names and codes: zones, orders and the accounting accounts match on the stored name (`erp/erp-parasut-accounts.md`), the dashboard sales map sends the raw name to its filter (`ui/dashboard-sales-map-data.md`). Running sites keep their rows (decision #2657): a wrong country there is edited in Settings > Countries; the billing page keeps both options of a duplicated label by adding the code.

## What did the starter dumps' countries get?
- Both dumps (`turkish_default`, `english_default`), 242 rows to 240, `code` unique: id 250 "Western Samoa" (code `EH`) is renamed "Western Sahara" / "Batı Sahra"; the duplicate `CD` and `VA` rows the International zone does not reference are deleted (266 "Congo (CD)", 273 "Holy See"), so 254 (was "Zaire") is kept and renamed "Congo (CD)", and 246 "Vatican City" stays; `AN` (161) and `CS` (194) are deleted with their `zones_countries_xref` rows, and "Serbia" (`RS`, 293) and "Montenegro" (`ME`, 294) are added to the International zone; "Swaziland" → "Eswatini", "Macedonia" → "North Macedonia", Turkish "Azerbeycan" → "Azerbaycan". The new English names have Turkish keys.
