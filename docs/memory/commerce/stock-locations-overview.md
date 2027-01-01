---
name: stock-locations-overview
description: Start file of the stock-locations files: what stock per location is in three lines, and which file holds what
module: stock_locations
---

## What is stock per location?
- A site may keep units at several places (`stock_locations`), one row per product and place (`product_stock`), one row per change (`stock_moves`). A site without a location works as before.
- One reader of the locations (`pg_stock_locations()`) and one writer (`pg_stock_change()` / `pg_stock_set()`) know the rules; no other code sums or writes the rows.
- The product's total counts the locations open to sale only.

## Which file holds what?
- Why it exists, the sum contract, what stays on the total: `stock-locations-decisions.md`. Tables, writer, seeding: `stock-locations-model.md`.
- A location closed to sale: `stock-locations-closed.md`. A location turned off: `stock-locations-switch-off.md`.
- Settings card, history, transfers: `stock-locations-moves.md`. Product screens, bulk edits, import and export: `stock-locations-screens.md`.
- Sales, scans, the API's `location`, event keys: `stock-locations-completion.md`. Writers that know only the total: `stock-locations-total-writers.md`. A supplier feed's stock, the default location's: `supplier-feed-stock-location.md`.
- A bundle's stock, what one location can give: `product-bundles-one-location.md`.
- The list of locations kept for a second of a request: `stock-locations-read-once.md`.
- Pickup at a location: `stock-locations-pickup.md`, `stock-pickup-cart-count.md`.
- Bug hunts: `stock-locations-hunt.md`, `stock-moves-hunt.md`, `stock-two-places-hunt.md`, `stock-pickup-hunt.md`.

Related: docs/memory/api/api-inventory-locations.md
