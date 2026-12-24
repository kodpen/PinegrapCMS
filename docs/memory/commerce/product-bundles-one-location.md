---
name: product-bundles-one-location
description: A bundle's stock is the most that any one stock location open to sale can give (issue #19842): the one function, what refreshes it, pickup, parts lying apart on the Bundle card
module: bundles
---

## What is a bundle's stock on a site with stock locations?
- Architect (2026-12-24, #19842): the most sets that any ONE location that is on and open to sale can give, never the parts' totals added up (the locations asked: `pg_bundle_stock_places()`): an order is never put together from two locations. Before, the page sold a set the cart took out at once.
- `pg_bundle_stock_now()` alone works it out; it is stored as the bundle's `products.inventory_quantity`, so page, cart buttons, feeds, marketplaces, API and notices read one figure. Without locations it counts the totals, as before.
- Untracked parts limit nowhere; a part without `product_stock` rows stands at the default location; a bundle on back order sells past the figure.

## Who counts at one location instead?
- The cart: `pg_bundle_check_inventory()`, at the order's location. The till and a saved line that comes back: `pg_bundle_quantity_at()`; before, the till showed the bundle's own `product_stock` row, seeded once and never kept up. `GET /inventory`: `pg_bundle_stock_by_location()`.

## What refreshes it when no total moves?
- A transfer between two open locations: `pg_stock_transfer()` calls `pg_bundle_refresh_for()`. When the total moves, the part's own announcement does it, so it runs once.
- Any save of the Stock locations card: `pg_stock_locations_save()` ends with `pg_bundle_refresh_all()` (on, off, default, first location). Closing or opening: `pg_stock_closed_refresh_bundles()`. A location is never deleted.
- Figures stored the old way: one pass of the general job after the update (`pg_bundle_refresh_once()`); the `config_text` row `bundle_stock_by_location` ends it for good.
- Units held for a buyer's payment lower no stored figure, a bundle's neither; the cart takes them off.

## How is it announced exactly once?
- `pg_bundle_refresh()` writes only over the row it read; of two refreshes at the same moment the second reads again and has nothing left to tell. So one `inventory.changed`, one back in stock notice, one marketplace push.

## How many queries?
- `pg_bundle_refresh_many()` compares 200 bundles with one set of reads and refreshes only those whose row is old. Measured on a sandbox, 200 bundles and 5 locations, nothing moved: 9 SELECTs, before 403.

## What does the cart do with a pickup?
- Set whole only at a pickup place: it stays in the cart, up to the figure, and the checkout offers that pickup alone (`stock-pickup-cart-count.md`). Chosen where the set is not whole: cut to what is there.
- A set whole only at a location that is neither the default nor an open pickup place still counts in the figure, and the cart takes it out, as it does a plain product.

## What does the Bundle card say?
- When parts lie apart: how many more sets could be made if they were brought together, and what the location that needs the fewest units lacks (`pg_bundle_parts_apart()`). It counts the units of locations turned off too, since they can be transferred.

Tests: `tests/bundle_one_location_test.php` (it lists every reader). Related: [[product-bundles]], [[product-bundles-refresh]], [[stock-locations-decisions]].
