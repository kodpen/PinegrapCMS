---
name: erp-profit-goods-sent-again
description: Goods sent again in Profit and loss (includes/erp/profit_goods_sent_again.php): the cost of an order sent again at no price, in a line of its own, counted once
---

## What does the line "Goods sent again" count?
- Architect (2026-12-26): the cost of an order sent again at no price (`orders.follows_kind` = `resend_*`), in a line of its own and never inside the cost of goods, so the margin of what was sold stays readable.
- Stock tracked: the units the order's lines still hold as taken (`stock_taken`, a set by its parts).
- Stock not tracked: the units of the order's line, by the ordinary sale's own reader `erp_profit_order_lines()`, so that the line and the order's Profit card agree. A cancelled order counts none, gift cards none.
- Both at today's average cost in the base currency, whatever the order's currency; with none, `erp-profit-goods-feed-price.md`.
- A product without a known cost counts 0, is in `uncosted_lines` and is named under its order; a service without one is in `zero_cost_lines`, as in a sale.
- An exchange (`follows_kind` = `exchange`) is a sale and is not here. Nothing before the day the books start.

## How is it counted once?
- An invoice issued by hand for such an order takes the cost over and the line leaves it out; a cancelled or draft one does not (`erp_profit_goods_sent_again_sql()`).
- "Count orders without an invoice" leaves these orders out of its sales and cost (`erp_profit_order_open_sql()`), so the line is the same with the switch on or off.
- Goods lost leaves these orders out: a unit thrown away or never sent back is already in this line.

## What lowers it?
- A cancel that put the goods back: `stock_taken` falls, the units that left last first.
- A return: units received fit for sale come off in the month they were received, so that month's figure can be below zero ("More came back than was sent"). Unfit units stay.
- Stock not tracked: only units given back before they were sent, once the return is refunded (`erp_order_profit_with_unsent()`, which asks about `resend_*` orders too: they never have a `refunded_amount`). A unit that had been sent keeps its cost, as in a sale.
- For tracked goods returned unfit before they were marked as sent, the card takes the units off and the line keeps them: the line follows the stock.

## Which month?
- That of the stock moves with the order's own number as `ref` and the reason `checkout`, `panel` or `cancel` (seen on a sandbox, 2026-12-26). Without stock locations no moves are kept: the order's date. So too for a product whose stock is not tracked, as in a sale.

## Where is it shown?
- The statement of `erp_profit.php` ("Details" names up to 50 orders, the rest in one row), By month, the chart's costs, the workbook, the ERP dashboard's card in a month that has some, `GET /erp/reports/profit` (`goods_sent_again`, `goods_sent_again_orders`) and `GET /erp/dashboard`.
- By product and By account leave it out, as they do goods lost. The order's own Profit card reads minus its cost.

## How fast is it?
- About ten queries more, however many orders up to 500: whole screen 33 ms with 1 such order, 40 ms with 120, 388 ms with 1,002 orders and 102,000 stock moves (sandbox, 2026-12-26). `stock_moves.ref` has no index, so the products are named with it.

Tests: `tests/erp_profit_goods_sent_again_test.php`.

Related: docs/memory/erp/erp-profit-goods-lost.md, docs/memory/erp/erp-profit-report.md, docs/memory/commerce/order-sent-again.md
