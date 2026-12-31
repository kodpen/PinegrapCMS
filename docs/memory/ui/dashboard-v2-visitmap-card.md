---
name: dashboard-v2-visitmap-card
description: New dashboard Visitor map card (cards/visitmap.php, #6464): data source, what it shows, bubbles by province, the world map; visit country and CF-IPCity city
---

## Where does the card read?
- `pg_visitor_breakdown('country' | 'city', $from, $to, 100)` (`visitors/visitor-figures-module.md`): whole past days from `visitor_stats_daily`, today from raw rows. No table of its own (#4896). Period: today, 7 or 30 days (default 30); compare is not used.
- Link (See all): the visitor report's ready report by country with the card's days, `view_visitor_report.php?ready=visitors_by_country&p=today|7d|30d` (`visitors/visitor-report-ready-reports.md`).

## Who writes a visit's country and city?
- `init_tracking()` (`includes/fn/seo.php`) inserts `country` = `pg_geo_country_code()` (edge header, web server, the site's IP list; Tor `T1` stored empty) and `city` = `pg_geo_city()` (`includes/geo.php`): Cloudflare's `CF-IPCity` only, believed only from an edge that sets it (`pg_geo_trusted_sources()`), cleaned by the pure `pg_geo_clean_city()` (valid UTF-8, no control characters, 50 characters, the column's length). There is no other city source.
- A completed order overwrites both with its billing address (`pg_order_complete_visitor()`); an order without one leaves them (#23871).

## What does the card show?
- Home country and abroad share: the site's own country, never the busiest foreign one (`dashboard-v2-visitmap-home.md`, #14751). Headline: "<period> · N visits · abroad X%"; no abroad part when no visit has a known country.
- Map when the home country has a region map (`pg_sales_map_region_maps()`, today TR), at least one city matches a province (`pg_sales_map_match_place()`: names, aliases, districts, `region-district-match.md`) and no foreign country is far ahead: one bubble per province, area by visits, tip "<province>: N visits"; "Cities" bars list the matched places as typed (`map` = `region`). A district (Gebze, Bodrum) counts on its province since #17122.
- A foreign country far ahead of home (`dashboard-v2-visitmap-home.md`): the world map with the "Countries" bars instead of the region map.
- Without a matched city but with a known country: the world map (`map` = `world`, `dashboard-v2-visitmap-world.md`), the "Countries" bars under it (decision 2: country level without Cloudflare). With no known country: no map, "No visit in this period has a known location." (`map` = '').
- `credit`: DB-IP's credit under the bars while a visit has a known country and the location database exists (`visitors/visitor-country-db-ip-credit.md`).
- A summary rest row never becomes a bubble or a bar; it counts in the total only.
- Countries are named by `pg_geo_country_name()` (intl in the panel language, else English), not `lang()`, whose shards hold few names (#6714).

## Why does a site behind Cloudflare show countries only?
- Cloudflare's city header is off by default: `dashboard-v2-visitmap-cloudflare-city.md`.

## Why can a foreign city show on the Turkish map?
- Known limit (#17122): the `city` breakdown is one dimension of `visitor_stats_daily` (one `dim_value` a row), so its country is unknown: a foreign city named like a province or district (Van, US) is drawn on that province. A fix needs a city-and-country key in the summary (architect question).

## How is it drawn?
- `pgDash.renderers.visitmap` in `pg_dash_cards_visitors.js` (`worldMap()` for `world`, `bubbleMap()` for `region`); the map file comes from `pgDash.mapShapes()` (exposed by `pg_dash_cards_shop.js`, one fetch a page). A bubble sits at its province's `getBBox()` middle; radius 1.2-4.5 % of the map width by the square root of its share. `pgDash.chartTips()` with the circles as parts gives hover and keyboard figures.
- Tests: `tests/dashboard_v2_visitmap_test.php`, `tests/sales_map_districts_test.php` (districts), `tests/geo_test.php` (city cleaning).
