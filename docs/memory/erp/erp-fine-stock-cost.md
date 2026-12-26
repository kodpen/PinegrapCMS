---
name: erp-fine-stock-cost
description: The cost of stock finer than a hundredth in the ERP (a screw at 0.0085): how a move, the average and the last cost keep it, which function every reader asks, the base move
module: stock_cost
---

## How is the cost of a screw bought at 0.0085 kept?
- 10,000 pieces are worth 85.00; before, 0.01 each and 100.00. At 0.004 they were worth 0.00 and their sale said "Cost not known".
- A purchase's cost is its line's total. The average, the last cost and a move's unit cost are kept in hundredths and, where finer, in millionths beside them (`erp-fine-unit-price-model.md`). `includes/erp/stock.php` counts in whole millionths and rounds once, in `erp_stock_cost_kept()`.
- A return or a cancellation keeps the unit cost of the move it takes back, and takes the exact share of the purchase out of the average.

## Who reads a cost, and how?
- PHP with the ERP loaded: select `pg_stock_cost_columns('avg_cost', 'c')`, read with `erp_price_exact()`, multiply with `erp_price_line_total()`.
- A query, or code without the ERP (marketplace floor, sales watch, returned goods, stock planning): `pg_stock_cost_sql()`, then `pg_stock_cost_number()` and `pg_stock_cost_total()` (`includes/fn/stock_cost.php`, required by its callers). Hundredths with decimals: 0.85.
- Is a sale's cost known? `pg_stock_move_costed()`: a cost of 0.00 with a unit cost of 0.004 is known.
- On a screen: `erp_stock_cost_text()`; four decimals at most and only where the cost has them. An average of 203.784012 reads 203.784.

## Why do single sales add up?
- `erp_stock_sale_cost()`: a sale's cost carries what the roundings of the product's last 500 sales left open. 200 single screws at 0.0085 cost 1.70, before 2.00. A single sale may read 0.01 or 0.00. Profit and loss does the same for lines it estimates.
- Stock value and what was paid less what was sold: 3,000 random moves on MariaDB (2026-12-26) ended 0.07 apart with 5,657 units, 0.27 with 215,985. That rest is the last millionth of the average times the units.
- A purchase undone after some of its goods were sold has its own rule for the average and can leave more (`erp-purchase-undone-cost.md`).

## What does the update change on a site?
- Nothing: no row is filled, an older cost reads as its hundredths. Until the columns are there costs are kept in hundredths and a third decimal is refused in Opening costs.

## What does the move to another base currency do?
- `pg_base_move_erp_cost()` moves both columns by the exact cost, a cost of whole hundredths too, and in yen as well: 0.0085 USD at 0.8 is 0.0068 EUR. Both columns stand in the write's search.

## What keeps hundredths?
- `order_item_components.unit_cost` has no fine column: the order's profit takes the decimals from today's average while that still rounds to the kept figure.
- `erp_order_costs`: an order's cost is an amount. 1,000 orders of one screw without an invoice come to 10.00 in Profitability, 8.50 in Profit and loss.
- The API's `unit_cost` of a stock move, for callers from before `unit_cost_exact`.

## What does the API say?
- `GET /erp/stock/moves` (MCP `erp_stock_moves`) gives `unit_cost`, whole hundredths, and `unit_cost_exact`, the cost as text: "0.0085" beside 1. It is the kept cost with up to six decimals; the screen shows four of them (`erp_stock_cost_shown()`).
- A sale's cost is not known when `cost_total` is 0 and `unit_cost_exact` is "0". `unit_cost` 0 alone does not say so: a screw at 0.004 is 0 there.
- `dead_value` of `GET /erp/stock-plan` is an amount, worked out from the exact cost as on Stock Planning: 10,000 at 0.0085 are 8500. Symptom before: 10000, and null (cost not known) at 0.004.
- Nothing over the API or MCP takes a stock cost: Opening costs is a screen alone. Every other cost given (an order's profit, the reports, a count's `difference_value`, a listing's `floor`) is an amount and stays in hundredths.

Tests: `tests/erp_fine_stock_cost_test.php`.

Related: docs/memory/erp/erp-fine-unit-price-model.md, docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/erp/erp-price-box.md
