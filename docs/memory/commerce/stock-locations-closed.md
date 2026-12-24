---
name: stock-locations-closed
description: A stock location closed to sale (damaged goods, repair): what the total counts, who may not take units there, closing and opening one, a transfer over the line
module: stock_locations, stock_moves
---

## What is a location closed to sale?
- Owner (2026-12-24): goods that come back with a return go into stock; the units not fit for sale go to a location closed to sale. Any location can be closed (a repair shelf, a supplier return shelf, clearance) and a shop may keep several; there is no single fixed "damaged" location. It is written so that several warehouses can follow.
- `stock_locations.closed_to_sale` (step 11.0.373), read behind `pg_schema_has()`: without the column the switch is not drawn and nothing changes.

## What does the product's total count?
- `products.inventory_quantity` is the sum of the product's rows at the locations OPEN to sale, written by `pg_stock_change()` / `pg_stock_set()` in the same transaction. So every reader of the total (catalogue, cart, out of stock, back in stock, low stock, marketplaces) never offers a unit on a closed shelf.
