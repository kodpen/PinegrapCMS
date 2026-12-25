---
name: gift-card-sales-apart
description: Gift cards sold and Net sales in the Order Report, sales API, goals and best sellers: how they take the order discount, and which figures stay what customers paid
module: gift_card_sales
---

## Which figure of the Order Report or the API is the shop's sales?
- Net sales (`net_sales`): Subtotal less Discount less Gift cards sold (`gift_cards_sold`), without tax and shipping. A card's money counts when it is spent (`erp/erp-profit-gift-card.md`), so a card of 100.00 and the chair of 100.00 bought with it read net sales 100.00.
- Subtotal keeps the card's line, so subtotal - discount + tax + shipping - gift card + surcharge + installment charge is still the total. The two figures stand beside that sum and are no part of it.

## Does an order discount come off a card twice?
- No. Gift cards sold is what the card lines cost after their own share of the order's discount, shared as the order's invoice shares it (`erp_order_lines()`). The whole discount comes off the subtotal once, and the goods are left with their own share, which is what Profit and loss counts.

## Why can Net sales here differ from Profit and loss?
- Profit and loss counts the shipping and other charges as sales, takes refunds off, and reads an invoiced order by its invoice's date. Its row under Net sales says so and gives the same Gift cards sold.

## Who works the figure out?
- `pg_gift_card_sales($orders_sql)` (`includes/fn/gift_card_sales.php`): the one reader, base minor units by order (`sold`; `sold_charged` in the order's own currency), for the Order Report, `GET /reports/sales` (placed orders and carts) and Profit and loss (`pg_gift_card_sales_between()`). It asks `erp_profit_mark_gift_cards()` which lines are a card's, never the name.
- A shop that never had a gift card product or issued a card runs no order query and sees no column, figure or row.

## What do goals and best sellers show?
- A Revenue or Average order value goal narrowed to a product group leaves card lines out. A group that holds cards says "Gift cards are not counted here; they count when they are spent." on the goal, so a goal on cards alone does not stand at zero unexplained; the goal form says it under Only for.
- Best sellers (both dashboards) rank goods; cards stand after them in one row, Gift Cards, with their units and money. Edit Product's Performance card stays: it tells what that one product sold.

## Which figures still count a card on the day it is sold?
- Those that read `orders.total`: orders list, dashboard sales, sales map, customer value, audiences, visitor reports. The orders list's help and a card that also shows a net figure say "What customers paid; gift cards on the day they are sold."

Tests: `tests/gift_card_sales_test.php`, `tests/api_reports_test.php`.

Related: docs/memory/erp/erp-profit-gift-card.md, docs/memory/ui/order-report-totals.md, docs/memory/api/api-sales-report-periods.md
