---
name: stock-taken-by-the-write
description: Two orders for the last piece in the same moment (#19232): what a sale took is answered by the statement that lowers the stock, one function for every seller, the second order records 0
module: stock_sales
---

## How does a sale know what it took from the stock?
- From the write itself: `pg_stock_order_take()` (`includes/fn/stock_sales.php`), for every seller. Without stock locations one UPDATE lowers `products.inventory_quantity` and tells the figure it found; with them the location's row is locked and its writer answers.
- Before, checkout, counter sale, marketplace import, bundle parts and a restored order read the stock, lowered it in a second statement and recorded what they took from the figure read first. Two orders for the last piece both recorded 1, so two cancels gave back 2.

Related: docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/order-completion-stock-and-spots.md
