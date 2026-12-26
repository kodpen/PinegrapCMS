---
name: erp-stock-part-taken-back-cost
description: What the average cost becomes when a purchase in parts of a unit (24.35 kg), never in the stock count, is cancelled or returned to the supplier; the limits; who reads the average
---

## What happens to the average cost when a purchase in parts of a unit is taken back? (#19490, PR #21534)
- A part of a unit does not change the stock count (`erp_stock_whole()`) but does enter the average. Taking the purchase back adds the quantity the count never showed to what is on hand before it is averaged out (`erp_stock_purchase_uncounted()`, `includes/erp/stock.php`).
- While no other purchase came after it, the units kept on the cost row are used instead, as for whole quantities (`erp-purchase-undone-cost.md`): 40 at 200.00, 24.35 at 210.00, two sold, cancelled: 203.78, then 199.99. Before: 190.78. The missing hundredth is the rounding of the kept average.
- Whole quantities go through `erp_stock_average_without()` alone, unchanged; `erp_stock_average_without_parts()` is asked only where a move of that purchase holds a part of a unit.

## What did the parts still get wrong?
- 4.35 returned out of 24 that were counted in was added as if the count had never held the 24: the purchase's own move decides, not the return's.
- A store that never counted anything (stock 0) and cancels the last of three purchases got the nearest of the other prices; it gets the price of the newest purchase that stands, which was the average before.
- A supplier feed's product is averaged over its documents, which hold the parts already: they were added twice.
- With most of the stock sold between two purchases the figure left the costs altogether: 207.99 where the dearest was 41.10.

## What happens when another purchase came after it?
- Nothing sold or counted since: today's count less the later purchases is the count before it, so the average is worked back through them and forward again without the goods (`erp_stock_average_replayed()`). 40 typed at 300.00, 24.35 at 210.00, 10 at 220.00, the 24.35 cancelled: 283.99, by hand 284.00. A typed (opening) cost comes back too, in whichever order two purchases are cancelled.
- Something sold or counted since (`erp_stock_count_touched_since()`: orders, typed invoices, an applied stock count, the stock history of a store with locations): the result stays between the prices that stand and the average of now. A typed cost is then not reached: no row keeps it, Opening costs writes over `avg_cost` and the log names no figure.

## Which limits stay?
- A stock figure lowered by hand before a later purchase leaves no trace on a store without stock locations: the result can then leave the costs that took part.
- A typed cost equal to the purchase's price goes with it, as for whole quantities.
- With a stock count in between, goods it put in are added twice when another purchase came after: 40 at 200.00, 24.35 at 210.00, 24 counted in, 10 at 300.00, the middle one cancelled gives 219.01, by hand 220.00.
- A supplier feed's product bought in whole units, documents not changing stock: added twice (#21573).
- A cost finer than a hundredth is step FP4 of the plan `erp-fine-unit-prices`; it changes the rounding, not these units.

## Does another reader work the average out again?
- No. `erp_product_costs.avg_cost` is written by `erp_stock_record()`, Opening costs and the base currency move alone. Profit and loss, profitability, the order's profit, the exports and the API read it, or the cost a sale's move recorded on its day; none rebuilds the average of a past day.
- What a store has stored is not worked out again: the next purchase or its undoing moves it on.

Tests: `tests/erp_purchase_undone_test.php`.

Related: docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/commerce/sale-by-weight-hunt.md
