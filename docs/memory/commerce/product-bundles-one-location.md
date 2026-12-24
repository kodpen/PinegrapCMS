---
name: product-bundles-one-location
description: A bundle's stock is the most that any one location a web order can use can give (issue #19842): the one function, the places (default, or named by a public shipping method), what refreshes it, the Bundle card's line
module: bundles, stock_locations
---

## What is a bundle's stock on a site with stock locations?
- Architect (2026-12-24, #19842): the most sets that any ONE place a web order can use can give, never the parts' totals added up: an order is never put together from two locations. Before, the page sold a set the cart took out at once.
- `pg_bundle_stock_now()` alone works it out, stored as the bundle's `products.inventory_quantity`: page, cart buttons, feeds, marketplaces, API and notices read one figure. Without locations the totals count, as before.
- Untracked parts limit nowhere; a part without `product_stock` rows stands at the default location; a bundle on back order sells past the figure.

## Which places can a web order use?
- `pg_stock_web_places()` (`stock_locations.php`), made for every product, asked by the bundles so far: the default, and each location named by a shipping method that is on, not protected and within its dates; the location on and open to sale. The stored figure is nobody's in particular, so the public's methods count.
- The weekday and the cut-off time are not asked, or the figure and its notices would turn every week. On a day the pickup is not offered the cart still takes such a set out.
- A plain product still counts every open location in its total: the page can sell one the cart takes out.

## Who counts at one location instead?
- The cart: `pg_bundle_check_inventory()`. The till and a saved line that comes back: `pg_bundle_quantity_at()`; before, the till showed the bundle's own `product_stock` row, seeded once and never kept up. `GET /inventory`: `pg_bundle_stock_by_location()`.

## What refreshes it when no total moves?
- A transfer: `pg_stock_transfer()` calls `pg_bundle_refresh_for()`; when the total moves the part's own announcement does it.
- `pg_stock_web_places_changed()`: the Stock locations card (on, off, default, added), a shipping method saved, deleted or switched on the list. Closing or opening: `pg_stock_closed_refresh_bundles()`.
- The general job (`pg_bundle_refresh_due()`): only when the places differ from the `config_text` row `bundle_stock_by_location`: once after the update, and when a method's start or end date passes.
- Units held for a payment lower no stored figure; the cart takes them off.

## How is it announced exactly once?
- `pg_bundle_refresh()` writes only over the row it read; of two at the same moment the second reads again and has nothing to tell.

## How many queries?
- `pg_bundle_refresh_many()` compares 200 bundles with one set of reads and refreshes only the old ones: about 10 SELECTs with 5 locations, before 403.

## What does the Bundle card say?
- Whole sets at a location no public method names: how many and where (`pg_bundle_sets_unsold()`). Else, parts lying apart: how many more sets could be made, and what the place that needs the fewest units lacks (`pg_bundle_parts_apart()`).

Tests: `tests/bundle_one_location_test.php` (it lists every reader). Related: [[product-bundles]], [[stock-pickup-cart-count]], [[stock-locations-decisions]].
