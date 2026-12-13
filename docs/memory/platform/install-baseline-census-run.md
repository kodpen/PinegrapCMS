---
name: install-baseline-census-run
description: Census IB1: the starter tables whose rows a site needs to run (kept by the baseline), each marked language-bound or region-bound, counts after every version (English / Turkish install)
---

## Which rows does a site need to run?
- `config`, one row: kept, its language and region values blanked (`install-baseline-census-config.md`).
- `countries` 240 / 240: kept. Names are language-bound (the Turkish dump translates 19 and keeps "Turkey"); `default_selected` and `transit_adjustment_days` of US and TR are region-bound.
- `states` 62 / 143: the 62 US states, region-bound (the Turkish install adds 81 provinces; 2 US names translated).
- `currencies` 6 / 7: region-bound (base USD with rates, or base TRY added as id 7 and rates against it); names language-bound ("US Dollar" / "US Dolar"). Since #15352 `english_default` holds the base USD row only (`install-region-files.md`).
- `zones` 3 / 4 (US Domestic, US Territories, International; + Türkiye), `zones_countries_xref` 207 / 208, `zones_states_xref` 62 / 143: region-bound, names language-bound.
- `tax_zones` 1 / 2 (Texas Sales Tax 8.25 %; + Türkiye 18 %), `tax_zones_countries_xref`, `tax_zones_states_xref` 1 / 82: region-bound.
- `shipping_methods` 7 / 8 (UPS, FedEx, Parcel Post, International, Regular and Express Delivery; + ABC Kargo on zone Türkiye), `shipping_methods_zones_xref` 7 / 8, `excluded_transit_dates` 14 / 28 (Christmas 2019 and 2020 for each method, both past; Turkish adds 2017 and 2018): region-bound rows, language-bound name and description.
- `arrival_dates` 2 / 2 (AT-ONCE, SDATE): name and description language-bound.
- `referral_sources` 8 / 8: name and code language-bound.
- `contact_groups` 1, 3, 4 (Registered Guests, Registered Members, Affiliate Application): named by `config` (`registration_`, `membership_`, `affiliate_contact_group_id`); names language-bound. The other 38 are sample (`install-baseline-census-sample.md`).
- `folder` 1 (All Pages and Files, the root every page falls back to) and 284 (Customers, `config.ecommerce_private_folder_id`): names language-bound. The other 25 are classic content.
- `product_groups` 31 (All Product Groups): the catalog root, `parent_id = 0`, read by `ecommerce.php`, `product_feeds.php`, the tag cloud widgets and the catalog restore; name language-bound. The other 19 are sample.
- `next_order_number` 1001 / 1172: kept at 1001.
- `dashboard` one row (`main_weather_location` london in both, widget order): kept; not bound.

## Which kept rows point at a row that goes?
- `config.affiliate_group_offer_id` = 7, the sample offer 5OFFTIX: the baseline sets it to 0 with the offers emptied.
- `config.ecommerce_retrieve_order_next_page_id` = 256, a classic page: `pg_idt_remove_starter()` already sets it to 0.

Related: docs/memory/platform/install-baseline-census.md
