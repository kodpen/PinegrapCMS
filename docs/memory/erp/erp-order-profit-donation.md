---
name: erp-order-profit-donation
description: Order profit: a donation line without a cost adds no cost row and does not make the order Incomplete on its Profit card, the order list's Profit column and Profitability; one with a cost keeps it
---

## Does a donation without a cost make an order's profit Incomplete?
- No. A gift of money has no goods behind it: its cost is 0 and known. `erp_order_profit_product_rows()` (`includes/erp/order_profit.php`) passes over a line without a cost whose product the one rule names (`erp_profit_costless_kind()`, `includes/erp/profit_costless.php`): no cost row, and the order's state is not `incomplete` for its sake. A goods line without a cost beside it still makes the order Incomplete.
- Before (#19278) such an order read "Incomplete", its product cost "no cost known", and the card called the profit overstated for something nobody can put right in Stock and cost.

## What if a cost is known for a donation?
- It is kept: a costed stock move, a kept row, an average cost or a supplier feed's buy price is costed as on any other line.

- An invoiced order with a donation is costed line by line, because the donation's own sale move holds no cost. Kept so on purpose: one `invoice:<id>` row would be spread by Profitability over all the lines, and the donation would carry a part of the goods' cost.

## What if the product was changed or deleted after the sale?
- `order_items` does not keep the selection type, so the product as it is today is asked. A deleted product tells nothing: its line stays goods of unknown cost.
- Goods turned into a donation later keep the cost their past orders were given (the kept row); only a line that never had a cost loses the mark.

## How do orders already worked out get right?
- By themselves, in the pass's rolling recheck: `erp_order_profit_basis()` takes "holds a donation" (`has_donation`) as one more figure, so such an order's basis differs from the stored one and it is computed again once. An order without a donation keeps its basis byte for byte and is not touched.
- `erp_order_profit_with_costless()` asks once per batch of 100 orders, on both reads of the pass: an order saved without the answer would be computed again on every run. A new read of orders in the pass goes through it too.
- The recheck comes round to every order in one hourly run while the 60 s budget lasts, else goes on a minute later. On a sandbox 20,000 old orders, 2,000 with a donation, took 3.4 s.

## What of other products without a cost by nature?
- A membership, a service, a deposit's product, labour: the same rule, as long as it neither ships nor tracks stock (`erp-profit-service-without-cost.md`). A gift card's line is no profit line at all: docs/memory/erp/erp-profit-gift-card.md.

Related: docs/memory/erp/erp-order-profit-record.md, docs/memory/erp/erp-order-profit-screens.md
