---
name: erp-stock-plan-owed-units
description: Where Stock Planning reads the units sold on back order and still owed to customers: the lines goods coming in are given to (pg_stock_waiting_lines()), 90 days, no new column
---

## Why can the stock not say it?
- `products.inventory_quantity`, `product_stock.quantity` and `erp_stock_days.stock` are INT UNSIGNED and order completion stops the count at 0 (`commerce/order-completion-stock-and-spots.md`). A product at 2 that sells 7 stands at 0, not −5.
- So the branch of `erp_stock_plan_forecast()` that reads a stock below 0 was never reached from a store, and To order left the owed units out (issue #16543).

## Where are the owed units read?
- Architect (2026-12-19, agent channel message 3825): from the order lines. `order_items.stock_taken` (`commerce/order-stock-taken.md`) holds what the sale took; a line owes quantity − stock_taken. A bundle line owes on its components (`order_item_components.stock_taken`).
- Counted: the lines `pg_stock_waiting_lines()` answers, the same that goods coming in are given to (`commerce/arrived-goods-waiting-orders.md`); what has left is read by `commerce/units-to-send.md`. Until #19470 a ship date that had come counted as sent, but the checkout fills it in as an estimate, so back orders dropped out while buyers still waited.
- Not counted: a line with `stock_taken` NULL (sold before step 11.0.268), a counter sale (`type = 'local'`, handed over), an order older than 90 days that was no pre-order and not wanted for a later day (`commerce/arrival-date-counts-the-days.md`).
- `erp_stock_plan_rebuild_batch()` reads the sum for its batch's products (`erp_stock_plan_owed_units()`) and hands the forecast `inventory_quantity` less the owed units; days left stay 0 below 0. Built by #16558; tests `tests/stock_waiting_test.php`, `tests/erp_stock_plan_owed_test.php`.

## Why 90 days, and no column?
- A shop that records no shipping would owe a line for ever and order it again every night; after a quarter a line with no sign has far more likely left unrecorded than stayed owed. The bound also keeps the night's read small.
- The owed quantity is already stored as quantity − stock_taken, so no column is added. `erp_stock_plan` gets none either: the screen does not show the owed figure. Showing it needs a column, which is the owner's decision.

Related: docs/memory/erp/erp-stock-plan-forecast.md, docs/memory/erp/erp-stock-plan-hunt.md, docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/order-completion-stock-and-spots.md
