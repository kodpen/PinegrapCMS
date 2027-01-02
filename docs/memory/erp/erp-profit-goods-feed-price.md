---
name: erp-profit-goods-feed-price
description: Profit and loss: which goods lost and goods sent again take the supplier feed's buy price when the product has no average cost, which never do, and how such a line is counted and named
---

## Which goods take the feed's buy price?
- Architect (2027-01-02): without an average cost, at the supplier feed's buy price of today, as the sale does (`erp-profit-report.md`): returned goods not fit for sale, returns refunded without the goods, goods sent again at no price. The shop bought these units.
- Before, the return invoice took the sale's cost back and the lost unit stood at 0: the profit was too high by that unit.
- An average that comes later wins by itself: nothing is stored.

## Which never do?
- Stock count differences and short picks. A product that follows a feed has no value at the default location: the units are the supplier's (`erp-stock-supplier-own-units.md`).

## What of a set's part?
- It takes the price, lost or sent again: the part is what the shop bought again or lost. The line of a set sold takes none, so the sale says "no cost known" and the part is still costed.

## How is it read and counted?
- `erp_profit_goods_lost_read()` and `erp_profit_goods_sent_again_read()` run before `erp_profit_cost_sources()`, and their products without a cost join its list: the feed is read once for the whole report. The two folds get the prices as their last parameter.
- Such a line is in `estimated_lines` and `supplier_cost_lines`, not in `uncosted_lines`: the note of the screen, the workbook, the dashboard's card and the API follow. `supplier` of each fold says how many are its own.
- A lost line whose cost the cost of goods still holds in full is not counted: the sold line is already.
- The line under "Cost of goods sold" names the supplier's list price only for lines sold: `erp_profit_cogs_supplier_lines()`.
- Returns' "Lost on unfit goods" stays at the average cost, so a unit at a feed's price is in this report alone.

Tests: `tests/erp_profit_supplier_price_test.php`.

Related: docs/memory/erp/erp-profit-goods-lost.md, docs/memory/erp/erp-profit-goods-sent-again.md
