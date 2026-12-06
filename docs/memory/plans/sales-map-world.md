---
name: sales-map-world
description: Plan (owner 2026-12-03): the Sales map card draws the world map when the home country has no region map; one step, SW1, from a tested branch
priority: 6
---

## What is asked?
- Owner (2026-12-03): "sales map da harita görünmemiş aslında tercihimdi". The new dashboard's Sales map card shows a map only when the home country ships a region map (only TR does, `assets/maps/tr-regions.svg`); every other store sees the bars alone.
- After it: a store with no home region map gets `assets/maps/world-countries.svg` with the countries that sold shaded, as the Visitor map card already does (`ui/dashboard-v2-visitmap-world.md`).

## Which steps?
- SW1 (S) the Sales map card's world map. It shares no file with an open step. Opened on a sandbox.

## SW1: where does it start?
- Branch `claude/project-thread-diq3az` (commit `da7537d4a8`) holds the change, built and tested on 2026-12-03 and never opened as a PR. On 2026-12-03 it applied cleanly on `development` (no change since in the files it touches). The worker starts its branch from `development`, cherry-picks that commit, checks it against the points below, and finishes it; the old branch is not pushed to.
- Its files: `includes/dashboard/v2/cards/salesmap.php`, `assets/js/pg_dash_cards_shop.js` (a comment), `includes/local/tr/s.json` (one string), `tests/dashboard_v2_shop_test.php`, `docs/memory/ui/dashboard-v2-salesmap-world.md` (new), `docs/memory/ui/dashboard-v2-shop-cards.md` (its `salesmap` line).

## SW1: what is built?
- `pg_dashboard_v2_salesmap_data()`: with a home region map, unchanged. Without one, and with at least one country that sold having an ISO code: `map_url` the world file (`PG_DASHBOARD_V2_SALESMAP_WORLD`), label "Sales by country, last 30 days", a new `map` key (`region`, `world` or empty). With no coded country: no map, the rows alone.
- Shading: every country that sold, by its code, in the quantile steps of `pg_sales_map_steps()`; steps computed from coded countries only, so "Unknown" moves no step. The Sales map's own hue (no `.pg-dash-map-world` class).
- `places`: only countries that sold; tip "<country name in the panel language>\n<money> · N orders" (`pg_geo_country_label()`); with the `shop` gate a country links to the same orders as its row. A country the file has no outline for keeps its row; the renderer already skips an id it cannot find.
- The "Unknown" row stays. No new query: everything from `pg_sales_map_collect()`.
- Whatever else the step meets on the card it fixes in the same PR (`workflow/screen-step-fixes-what-it-meets.md`).

## SW1: tests and screen check
- `tests/dashboard_v2_shop_test.php` (the branch adds the cases): world map chosen without a home map; no map when no country has a code; "Unknown" not shaded and not moving the steps; tip and link per country; TR store unchanged.
- Sandbox: a store with home country TR (region map, unchanged) and one with another home country and orders from several countries plus one with no country; pointer and keyboard over the map, links opened; 1,440 and 390 px, light and dark.
- Memory: the branch's `ui/dashboard-v2-salesmap-world.md` and the `salesmap` line of `ui/dashboard-v2-shop-cards.md`.

## Close-out
- The architect deletes this file once SW1 has landed.

Related: docs/memory/ui/dashboard-v2-shop-cards.md, docs/memory/ui/dashboard-sales-map-data.md, docs/memory/ui/dashboard-v2-visitmap-world.md
