---
name: gift-card-sales-apart
description: Gift cards sold and Net sales in the Order Report, sales API, goals and best sellers: how they take the order discount, and which figures stay what customers paid
---

## Which figure of the Order Report or the API is the shop's sales?
- Net sales (`net_sales`): Subtotal less Discount less Gift cards sold (`gift_cards_sold`), without tax and shipping. A card's money counts when it is spent (`erp/erp-profit-gift-card.md`), so a card of 100.00 and the chair of 100.00 bought with it read net sales 100.00.
- Subtotal keeps the card's line, so subtotal - discount + tax + shipping - gift card + surcharge + installment charge is still the total. The two figures stand beside that sum and are no part of it.

## Does an order discount come off a card twice?
- No. Gift cards sold is what the card lines cost after their own share of the order's discount, shared as the order's invoice shares it (`erp_order_lines()`). The whole discount comes off the subtotal once, and the goods are left with their own share, which is what Profit and loss counts.

Related: docs/memory/erp/erp-profit-gift-card.md, docs/memory/ui/order-report-totals.md, docs/memory/api/api-sales-report-periods.md
