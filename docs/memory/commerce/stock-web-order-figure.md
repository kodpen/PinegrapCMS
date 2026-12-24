---
name: stock-web-order-figure
description: The units a page offers with stock locations: the most one place of a web order holds, never the total; who asks (page, lists, feeds, API, marketplaces), and a pickup not open today
module: stock_web, stock_pickup
---

## How many units does a page offer on a site with several stock locations?
- Architect (2026-12-24, #20095): the most that ONE of the web order's places holds, never the sum: an order is taken from one place (#5042). Before, the page said 6 left from the total and the cart cut the line to what one place had.
- One wording: `pg_stock_web_sql($table, $asker)`, an SQL expression put in place of `inventory_quantity` in a SELECT, WHERE or ORDER BY. A row at hand: `pg_stock_web_row_quantity()`; some ids: `pg_stock_web_quantities()`.
- `products.inventory_quantity` stays the total: panel, ERP, Workspace, stock writers and the out-of-stock mark read it.

## Whose places count?
- `visitor` (a page, the default): the methods this visitor may choose; staff may choose protected ones. `public` (feeds, API, mails, back in stock, pre-order dates, Google Merchant Center): `pg_stock_web_places()`. `channel`: the default location alone, where a marketplace's order takes its units, a bundle's parts included.
- A bundle's stored figure is the public's; for others it is counted from the parts in the same expression.
- A product without `product_stock` rows holds its total at the default.

## When is the total read as before?
- When one location alone counts in the total (no locations; one; the others closed to sale): the expression is the column, one small read a request, none a product. Two places that both sell are not such a case: 3 and 3 is 3, not 6.

## What tells the others when the figure moves and the total does not?
- A transfer: `pg_stock_web_moved()` (updated_at, stored pages, the bundles, the marketplaces' queue).
- A place that ran out or filled again in a sale: `pg_stock_web_place_flips()` makes the stored pages old.
- A location or method written: `pg_stock_web_places_changed()` refreshes bundles and stored pages at once. The general job (`pg_stock_web_places_due()`, `config_text` row `stock_web_places`) then queues for the marketplaces and stamps only products kept at the places that joined or left; it also sees a method's dates pass. After the update every listed product is queued once: several locations mean lower figures there, which ends an oversell.
- Back in stock: the general job's pass reads the figure itself.

## What does it cost?
- 20,000 products, 5 locations, MySQL 8.0 and MariaDB 10.11: no query more; a page of 24 as before; a stock filter, count or sort over the whole catalogue about 55 ms more; a group of 500 under 1 ms more.

## What does the cart say when the pickup is only closed now?
- `check_inventory()` and `pg_bundle_check_inventory()` ask `pg_stock_pickup_later()` before the first line is cut: a pickup on within its dates, whose place covers the whole cart, not offered at this hour or day. The notice names the place and the next day (`pg_stock_pickup_next_day()`: weekdays, today's cut-off, closed days, end date) in place of "not currently available".

## What do the panel and the API show?
- Edit Product (Stock by location) and Stock history filtered by a product: "6 units lie at Store, which no shipping method sells from."
- `GET /products`: `inventory.web_order_quantity` beside `quantity`, read-only.

## What is not in it?
- An order from any open location, or split over several: a plan of its own. Units held for a payment lower no page's figure, as before. Pick waves (`pg_preorder_line_waits_sql()`) read the total.

Tests: `tests/stock_web_order_test.php` (it lists every reader). Related: [[product-bundles-one-location]], [[stock-pickup-cart-count]], [[stock-locations-decisions]].
