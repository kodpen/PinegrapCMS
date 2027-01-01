---
name: erp-profit-goods-lost
description: Goods lost in Profit and loss (includes/erp/profit_goods_lost.php): unfit returned goods, stock count differences and short picks, what is never counted twice, which stock moves stay out and why
---

## What counts as goods lost?
- Architect (2026-12-25): a row under the cost of goods; the gross and the net profit fall by it, in past months too, as it is read and never booked.
- Returns: the units said not fit, thrown away or at a location closed to sale, in the month the goods were received. The figure is Returns' "Lost on unfit goods" (`commerce/returns-goods-report.md`). A set's part the buyer kept is no loss: its cost stays with the sale, since the return invoice takes back neither.
- Returns refunded without the goods (`commerce/order-returns-without-goods.md`): every unit, in the month of the refund; a part of its own (`not_back`; API `without_goods`, `without_goods_in_cogs`).
- Stock counts: the net difference of each applied count, in the month it was applied (`erp-stock-count-value.md`). Pieces found lower the row, so it can be below zero.
- Short picks: moves of the stock history with the reason `count`, written only by a pack closed short (`commerce/pick-pack-short-count.md`). An ERP count writes `erp`.
- At today's average cost. A line without a cost counts 0 and is in `uncosted_lines`.
- Nothing before the day the books start.

## When is a returned unit not counted?
- When its order was sent again at no price: `erp-profit-goods-sent-again.md`.
- While the cost of goods still holds it: the sale is in the report (its invoice stands, or "Count orders without an invoice" is on) and no return invoice took the unit back. Counted as well, its cost came off the profit twice.
- `erp_profit_goods_lost_held()`: units taken back by return invoices cover the oldest return first, a set by its parts. Returns received before the period are read too, for the orders something was taken back of: without them February's report gave January's unit to February's return. The row's part names both figures; the API gives `returns_in_cogs`.
- A part of a unit (0.1364 of a pallet) is lost as that part, the rest stays in the cost of goods (`erp_profit_goods_lost_units()`, #24240). Before, whole units: not lost, or twice.

- An order without an invoice holds no cost of a unit refunded before it was sent (`erp-profit-report-rows.md`), so such a unit that a return says is lost counts here: `erp_profit_goods_lost_unsent()`. The units that left are the first a return brings back. One refunded on the order screen without a return is no loss.

## Which stock moves stay out?
- `checkout`, `local_sale`, `marketplace`: sales. `cancel`: units back in stock. `transfer`: the units are still the shop's. `return`: read from the return itself. `erp`: documents, in the cost of goods or the purchases already, and the ERP's counts, read from the count.
- `panel`, `bulk_edit`, `import`, `barcode`, `api`, `workspace`, `supplier_feed`: a stock figure set by hand or by another system is how a shop also enters a delivery or a sale made elsewhere. A rise is no gain and a fall no loss that can be told apart. The Product Inventory Quantity Decrease screen says so.
- No reason for a write-off typed by hand exists.

## Where is it shown?
- The statement of `erp_profit.php` ("Details" opens the parts, each with a link to its screen), By month, the chart's costs, the workbook (summary and months), the ERP dashboard's card in a month that has some, `GET /erp/reports/profit` (`goods_lost`, `goods_lost_parts`) and the month of `GET /erp/dashboard`.
- By product and By account leave it out: they say what was earned on what was sold, so their gross adds up to the report's plus the goods lost. An order's own profit does not change.

## How fast is it?
- A year with 202,000 stock moves, 5,000 returns and 52 counts of 300 products: 0.33 s without the row, 0.9 s with it; a month 0.06 s and 0.2 s.

Tests: `tests/erp_profit_goods_lost_test.php`.

Related: docs/memory/erp/erp-profit-report.md, docs/memory/erp/erp-stock-count.md
