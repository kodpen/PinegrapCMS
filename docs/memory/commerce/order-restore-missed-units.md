---
name: order-restore-missed-units
description: Units a cancel put back and Restore Order could not take again stay in stock_returned, and a return takes them into the stock no second time; the known limit of it
module: order_restore_stock, returns_stock
---

## What happens to the units a restore could not take again?
- They stay in `stock_returned`: the restore lowers it only by the units it took (#24295). A return of the order does not take them into the stock: they went back with the cancel already.
- Before, the restore cleared the column, and a return put the same units into the stock a second time.

Related: docs/memory/commerce/order-cancel-stock.md, docs/memory/commerce/order-returns-goods-into-stock.md, docs/memory/commerce/order-restore-says-missing.md
