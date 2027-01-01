---
name: erp-stock-feed-taken-back-cost
description: What the average cost of a supplier feed's product becomes when a purchase is cancelled or goods go back to the supplier, with documents changing stock or not; stored averages
---

## What happens to the average cost of a supplier feed's product when a purchase is taken back? (#21573, PR #21699)
- Its average runs over what was bought and is not sold by the documents (`erp_stock_unsold_units()`), or the shop's own units at other locations when they are more (`erp-stock-supplier-own-units.md`), never over the feed's count. Those units hold the goods that go back, so nothing is added to them (`erp_stock_record()`, `$held`).
- The setting "documents change stock" makes no difference, nor does turning it between two documents: 10 at 100.00, 5 at 200.00, 4 at 300.00, the middle one cancelled gives 157.14.
- Before, with the setting off while the goods were bought, they were added a second time: 160.11 in the example, 163.91 for 162.50 when three of the five went back, 170.61 for 168.42 once a whole return was cancelled. Only a purchase with another one after it was hit; the last one was right.
- A product of the shop's own still gets them added: its count never held them (`erp-stock-part-taken-back-cost.md`).

## What when a part was sold in between?
- The goods go back at their own price out of what is left: with 6 sold in the example 148.68, with the setting on or off. Sold units kept the average of their day, so it is not the 157.14 of a shop that never bought them.

## What about averages stored before?
- Nothing is worked out again. A new purchase is averaged with the stored figure over the units not sold yet, so the fault gets smaller with it, and goes when all that was bought is sold.

Tests: `tests/erp_purchase_undone_test.php`.

Related: docs/memory/commerce/supplier-ships-direct-hunt.md, docs/memory/erp/erp-purchase-undone-cost.md
