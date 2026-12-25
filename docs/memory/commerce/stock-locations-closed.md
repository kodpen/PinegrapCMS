---
name: stock-locations-closed
description: A stock location closed to sale (damaged goods, repair): what the total counts, who may not take units there, closing and opening one, the 20,000 product case, a transfer over the line
module: stock_locations_closed, stock_locations, stock_moves
---

## What is a location closed to sale?
- Owner (2026-12-24): goods that come back with a return go into stock, the units not fit for sale to a location closed to sale. Any location can be closed (a repair shelf, a supplier return shelf, clearance), a shop may keep several; there is no fixed "damaged" location. Written so that several warehouses can follow: no second path to the stock.
- `stock_locations.closed_to_sale` (step 11.0.373), read behind `pg_stock_closed_ready()`: without it no switch is drawn and every statement is as before.
- Not the same as turned off: one turned off still counts in the total and takes no transfer (`stock-locations-switch-off.md`).

## What does the total count, and who takes units there?
- `products.inventory_quantity` is the sum at the locations open to sale: `pg_stock_sum_sql()`, the one place the sum is worded. Every reader of the total needs no change.
- `pg_stock_change()` refuses a decrease there with `closed`, except for the reasons of `pg_stock_reason_lowers_closed()` (panel, bulk edit, import, count, transfer, a return put right). A sale passes `sells`, so a restored order takes none either: its units stay there and the log says so. Units may be added there for any reason. The Workspace's Stock by location lowers none there and says why.
- `pg_stock_quantity_at()` answers 0 there: cart, holds, bundles, counter sale. An order stored at a location closed since is counted at the default.

## How is one closed or opened?
- `pg_stock_location_set_closed()` (`includes/fn/stock_locations_closed.php`), for the settings card and `POST /inventory/locations/{id}`: locks the location rows, writes the mark, counts the totals and sold-out marks again (1,000 products a statement), commits. No stock move is written.
- Refused with the reason: the default location, and one a shipping method (on or off) names; the message names the methods.
- Every writer holds the location rows first (`pg_stock_closed_hold()`, `LOCK IN SHARE MODE`), before `product_stock` or `products`: a transaction that locks products first and then calls the writer must call it at its start, or it can deadlock with a closing location.

## What with 20,000 products there?
- Measured on a sandbox: the recount 0.4 s, in which a sale waits. A run stopped before the commit changes nothing.
- Announcing takes about 3 ms a product: 8 s in the request, the rest in the general job (part `stock_closed_announce`, 20 s a tick). The place reached is the `config_text` row `stock_closed_announce_<id>`, written in the transaction and after each product.
- Bundles with a part there are worked out again at once: their stock is a stored figure.

## What does a transfer do?
- Between an open and a closed location the total changes: sold-out mark, `inventory.changed` (source `transfer`) and the marketplace queue, after the commit; the notice says from what to what. This is how repaired goods come back on sale.
- Orders that already wait take their units first, after a transfer and after opening (`arrived-goods-waiting-orders.md`); one whose own location is closed waits.

## What when stock tracking is switched off?
- The product's rows are deleted, as before (`stock-locations-total-writers.md`), and only the total stays, so units at a closed location are kept nowhere. The save says so in one sentence, location and units (`pg_stock_closed_forgotten_text()`): Edit Product, both bulk edits, import, Workspace, `warnings` in the API's answer.

Tests: `tests/stock_locations_closed_test.php`; it lists every file that reads `product_stock`.

Related: docs/memory/commerce/stock-locations-overview.md, docs/memory/commerce/stock-put-back-note.md
