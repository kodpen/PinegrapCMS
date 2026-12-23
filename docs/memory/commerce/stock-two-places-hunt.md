---
name: stock-two-places-hunt
description: Bug hunt of goods moved between two warehouses while the shop sells (#18845): cancelled ERP sale, count of one shelf, short pick count, bundle units; what was left
module: stock_locations, stock_sales, stock_moves, pack
---

## What was followed?
- One product at a warehouse (the default location) and a store, on a sandbox: transfers both ways, a delivery and a pickup order bought in a browser, a typed ERP sale and its cancellation, a count, a cancelled and a restored order.

## What was fixed?
- A cancelled or returned ERP sale gave back pieces it never took when the goods stood at the other location (`erp/erp-stock-undo.md`).
- An ERP stock count of one shelf took the other location's pieces off without a word (`erp/erp-stock-count-locations.md`).
- The count at a short pick left the sold-out mark and announced nothing (`pick-pack-short-count.md`).
- `GET /inventory` showed a bundle's stale rows as its units per location (`api/api-inventory-locations.md`).

## What worked as described?
- A transfer changes both locations and no total; a delivery takes from the default location, a pickup from its own; a cancel puts back where the order took; a restore takes only what is there, and a second cancel gives no more than that.

## What was left?
- The cart counts at the default location until a shipping method is chosen, so a product only the store holds never reaches its pickup: #18853, needs a decision.
- A site without locations still gives back the whole quantity of a cancelled ERP sale: #18854, may need a column.
- A counter sale takes from the default location: decided (#5042), not changed.

Related: docs/memory/commerce/stock-locations-decisions.md, docs/memory/commerce/stock-moves-hunt.md
