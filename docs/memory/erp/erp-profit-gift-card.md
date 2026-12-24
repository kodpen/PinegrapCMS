---
name: erp-profit-gift-card
description: A sold gift card in Profit and loss, Profitability and an order's Profit card is no sale, cost or profit; the order paid with it counts in full; which lines are a card's
---

## When does a gift card's money count as a sale?
- Owner (2026-12-24, issue #19499): when the card is spent. A card sold is money owed to its holder, so its line is left out of net sales, cost and profit; the order it pays counts in full (`total + gift_card_discount - tax`), with its cost.
- Before, both counted: a card of 100.00 and the chair of 100.00 (cost 60.00) bought with it read net sales 200.00 and profit 140.00; now 100.00, 60.00 and 40.00. A card sold and never spent shows in no profit.

## Which lines are a gift card's?
- Those of a product with `products.gift_card`, asked as it is now: neither `order_items` nor `erp_invoice_items` keeps it. A product deleted since is one when a card was issued from an order line of it (`gift_cards.order_item_id`).
- `erp_profit_mark_gift_cards()` (`includes/erp/profit.php`) sets `gift_card` on the lines it is given; whatever reads lines for a profit figure passes them through it (Profit and loss, the profit pass, Profitability, Edit Product's Performance card).

## What does an order with a card on it show?
- Card and goods: the goods, the discount's part on them, the shipping and other charges; the card's own cost (a plastic card's stock move) is left out with it.
- A card alone: revenue 0, cost 0, state `final`, no margin; Profitability and the P&L do not count it among their orders. The Profit card says the card is not in the figures.
- The fee paid on the card's sale is a cost of that order: Profitability puts the card's share of it on "Lines without a product", never on the goods beside it. The P&L holds no order's payment fees.

## What of a refund?
- `orders.refunded_amount` does not say what it was for, so it comes off every line by its share, the card's too: an order of a card alone given back changes nothing, a mixed one loses the goods' share. An invoiced mixed order follows its return document in the P&L, so the two can differ there.

## How do profits already stored get right?
- By the pass's rolling recheck: `erp_order_profit_basis()` takes `has_gift_card` as one more figure, so an order with a card is computed again once; every other order keeps its basis. `erp_order_profit_with_gift_cards()` answers it on both reads of the pass.
- The P&L is worked out at each view, so past months change at once.

## Where is it tested?
- `tests/erp_profit_gift_card_test.php`, on SQLite through `tests/helpers/erp_gift_card_profit_run.php`.

Related: docs/memory/erp/erp-profit-report.md, docs/memory/erp/erp-order-profit-donation.md
