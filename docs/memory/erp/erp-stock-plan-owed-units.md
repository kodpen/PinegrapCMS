---
name: erp-stock-plan-owed-units
description: Where Stock Planning reads the units sold on back order and still owed to customers: order lines' quantity less stock_taken, goods not yet left, 90 days, no new column
---

## Why can the stock not say it?
- `products.inventory_quantity`, `product_stock.quantity` and `erp_stock_days.stock` are INT UNSIGNED and order completion stops the count at 0 (`commerce/order-completion-stock-and-spots.md`). A product at 2 that sells 7 stands at 0, not −5.
- So the branch of `erp_stock_plan_forecast()` that reads a stock below 0 was never reached from a store, and To order left the owed units out (issue #16543).

## Where are the owed units read?
- Architect (2026-12-19, agent channel message 3825): from the order lines. `order_items.stock_taken` (`commerce/order-stock-taken.md`) holds what the sale took; a line owes quantity − stock_taken. A bundle line owes on its components (`order_item_components.stock_taken`).
- Counted: active lines of `complete` and `exported` orders of the last 90 days whose delivery's goods have not left, by the three signs of `pg_return_goods_left()` (`includes/fn/returns.php`): a tracking number, a shipped quantity, a ship date that has come.
- Not counted: a line with `stock_taken` NULL (sold before step 11.0.268), a counter sale (`type = 'local'`, handed over), an order older than 90 days.
- `erp_stock_plan_rebuild_batch()` reads the sum for its batch's products in one query and hands the forecast `inventory_quantity` less the owed units; days left stay 0 below 0.

## Why 90 days, and no column?
- A shop that records no shipping would owe a line for ever and order it again every night; after a quarter a line with no sign has far more likely left unrecorded than stayed owed. The bound also keeps the night's read small.
- The owed quantity is already stored as quantity − stock_taken, so no column is added. `erp_stock_plan` gets none either: the screen does not show the owed figure. Showing it needs a column, which is the owner's decision.

## Where does it stand?
- Not in the code on 2026-12-19; given out as the fix of #16543. Its PR corrects `erp-stock-plan-forecast.md` and the first line of "What was fixed?" in `erp-stock-plan-hunt.md`, and removes this section.

Related: docs/memory/erp/erp-stock-plan-forecast.md, docs/memory/erp/erp-stock-plan-hunt.md, docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/order-completion-stock-and-spots.md
