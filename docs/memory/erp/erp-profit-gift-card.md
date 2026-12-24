---
name: erp-profit-gift-card
description: A sold gift card in Profit and loss, Profitability and an order's Profit card is no sale, cost or profit; the order paid with it counts in full; which lines are a card's
---

## When does a gift card's money count as a sale?
- Owner (2026-12-24, issue #19499): when the card is spent. A card sold is money owed to its holder, so its line is left out of net sales, cost and profit; the order it pays counts in full (`total + gift_card_discount - tax`), with its cost.
- Before, both counted: a card of 100.00 and the chair of 100.00 (cost 60.00) bought with it read net sales 200.00 and profit 140.00; now 100.00, 60.00 and 40.00. A card sold and never spent shows in no profit.

## Which lines are a gift card's?
- Those of a product with `products.gift_card`, asked as it is now: neither `order_items` nor `erp_invoice_items` keeps it. A product deleted since is one when a card was issued from an order line of it (`gift_cards.order_item_id`).
