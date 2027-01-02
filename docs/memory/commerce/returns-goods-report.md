---
name: returns-goods-report
description: What returns brought back (Returns, the product's Performance card, Profit and loss): units fit, not fit, not said, the cost of the unfit, money given back; sets and old returns
module: returns_goods_report
---

## What is shown, and where?
- Returns: the card "Goods that came back" above the list, goods received in the last 12 months whatever the list's filter; none while nothing came back.
- Edit Product, Performance: the same cells after Returns, for the returns that cell counts (orders of the period) once their goods were received.
- Cells: fit for sale, not fit (how many at a location closed to sale, how many not put into stock), Not said yet (`fit_quantity` NULL), Lost on unfit goods, and on Returns the Money given back (`refund_amount` in the base currency).

## What does "lost" mean?
- The unfit units at today's `erp_product_costs.avg_cost`, kept at a closed location or thrown away alike; without one, at the supplier feed's buy price of today (`erp/erp-profit-goods-feed-price.md`); units without a cost are counted apart. Goods repaired and moved back on sale later stay in it: a transfer does not say from which return they were.
- Each amount is in the base currency's smallest unit (a yen has no hundredth).
- Profit and loss counts the same figure as its goods lost, less the units whose cost its cost of goods still holds: `erp/erp-profit-goods-lost.md`. One function for both, `pg_return_goods_figures()`; its `lines` say which return and order each unit is of.
- Shown to who may open the ERP (`pg_return_goods_costs_shown()`; on the product card, who sees the margin).

## What is counted?
- Returns received, refunded or closed with `received_at` set; never goods given back to the customer. Units refunded without the goods have a cell of their own (`pg_return_goods_not_back()`), and their money is in Money given back.
- Units are pieces, a set by its parts: the parts' rows say which were fit, and a part the buyer kept is counted nowhere, not as back either ([[order-returns-set-parts]]). A set without rows is read from the stock moves; said without locations it left none, so its complete sets count.
- "Not said" counts only what the return's screen asks: not an untracked, deleted or binned product, nor a line whose cancel put its goods back.
- A return received before that question existed counts as not said.

## How is it read?
- `pg_return_goods_figures()`: plain lines summed by one query, the unfit ones read by a second, set parts by a third, the parts that have rows by one more, the moves by product (1,000 a statement; `ref` has no index), folded by the pure `pg_return_goods_fold()`. 5,000 returns with 200,000 stock moves: 0.15 s, 10,000 part rows or none (2026-12-26); without locations 0.05 s.

Tests: `tests/stock_closed_report_test.php`, `tests/erp_profit_goods_lost_test.php`.

Related: docs/memory/commerce/order-returns-goods-into-stock.md, docs/memory/commerce/product-insights-card.md, docs/memory/commerce/stock-closed-in-reports.md
