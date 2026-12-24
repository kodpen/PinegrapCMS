---
name: erp-order-profit-donation
description: Order profit: a donation line without a cost adds no cost row and does not make the order Incomplete on its Profit card, the order list's Profit column and Profitability; one with a cost keeps it
---

## Does a donation without a cost make an order's profit Incomplete?
- No. A gift of money has no goods behind it: its cost is 0 and known. `erp_order_profit_product_rows()` (`includes/erp/order_profit.php`) passes over a line without a cost whose `products.selection_type` is `donation`: no cost row, and the order's state is not `incomplete` for its sake. A goods line without a cost beside it still makes the order Incomplete.
- Before (#19278) such an order read "Incomplete", its product cost "no cost known", and the card called the profit overstated for something nobody can put right in Stock and cost.

## What if a cost is known for a donation?
- It is kept: a costed stock move, a kept row, an average cost or a supplier feed's buy price is costed as on any other line.

## What if the product was changed or deleted after the sale?
- `order_items` does not keep the selection type, so the product as it is today is asked. A deleted product tells nothing: its line stays goods of unknown cost.

Related: docs/memory/erp/erp-order-profit-record.md, docs/memory/erp/erp-order-profit-screens.md
