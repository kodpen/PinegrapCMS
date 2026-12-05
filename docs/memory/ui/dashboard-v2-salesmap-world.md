---
name: dashboard-v2-salesmap-world
description: The Sales map card's world map when the home country has no region map: countries that sold shaded in four steps, tips, links, unknown countries
---

## When does the Sales map draw the world map?
- Owner (2026-12-03): "sales map da harita görünmemiş aslında tercihimdi". A store whose home country has no region map (only TR ships one, `pg_sales_map_region_maps()`) showed the bars alone; now it gets `assets/maps/world-countries.svg` (`PG_DASHBOARD_V2_SALESMAP_WORLD`), labelled "Sales by country, last 30 days", `map` = `world`.
- No country that sold has a code: no map, the rows alone (`map_url` empty).

## How is it shaded and named?
- Every country that sold, by its ISO code, in the quantile steps of `pg_sales_map_steps()`, as the Visitor map card's world map (`dashboard-v2-visitmap-world.md`), but in the Sales map's own hue (no `.pg-dash-map-world`).
- A sale with no known country keeps its "Unknown" row and moves no step. A country the file has no outline for keeps its row; the renderer skips an id it cannot find.
- Only an ISO country code is ranked and placed (`pg_sales_map_iso_countries()`): a two-letter value of no country (`EU`, a typo) keeps its row and link, takes no step, and alone draws no map (#13455). `EL` resolves to Greece, `UK` to GB.
- A country the store's countries table lacks is collected under its code; its row and tip are named from the code (`pg_geo_country_label('', $code)`), not "DE" (#13455).
- `places` are only the countries that sold, by sales; tip "<country in the panel language>\n<money> · N orders". With the `shop` gate a country is an SVG link to the same orders as its row (`pg_sales_map_orders_url()`: the stored name and the code, matched exactly).

## What do both maps (home regions and world) share since #13328?
- Steps rank only places with a code, the home map's provinces too: an "Unknown" region (orders without a state) no longer pushes the provinces down a step.
- A place whose orders totalled 0 (full discount) takes no step but keeps its tip (money · N orders) and link; it read "No sales" before.
- The home map's "Unknown" region row opens nothing: by its country alone the link listed every order of that country.
- `pg_sales_map_iso_countries()` names EH "Western Sahara" (was "Western Samoa"); "Western Samoa" is an alias of WS.

## Why did Niger's link list Nigeria's orders?
- The link sent only the name and the Country filter matches part of a name, so Niger took Nigeria, Guinea took Equatorial Guinea, Oman took Romania, Mali took Somalia, Sudan took South Sudan. Since #13388 (issue #13327) every country and province link also sends `billing_country_code`, and the list matches that country exactly (`commerce/orders-list-exact-country.md`).

Pinned in `tests/dashboard_v2_shop_test.php`. Related: docs/memory/ui/dashboard-v2-shop-cards.md, docs/memory/ui/dashboard-sales-map-data.md
