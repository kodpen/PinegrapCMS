---
name: erp-profit-gift-card
description: A sold gift card in Profit and loss, Profitability and an order's Profit card is no sale, cost or profit; the order paid with it counts in full; which lines are a card's
---

## When does a gift card's money count as a sale?
- Owner (2026-12-24, issue #19499): when the card is spent. A card sold is money owed to its holder, so its line is left out of net sales, cost and profit; the order it pays counts in full (`total + gift_card_discount - tax`), with its cost.
- Before, both counted: a card of 100.00 and the chair of 100.00 (cost 60.00) bought with it read net sales 200.00 and profit 140.00; now 100.00, 60.00 and 40.00. A card sold and never spent shows in no profit.
- Under Net sales one row, Gift cards sold, names what was sold in cards in the period (none sold, no row), so the difference from the Order Report has its reason: `commerce/gift-card-sales-apart.md`.

## Which lines are a gift card's?
- Those of a product with `products.gift_card`, asked as it is now: neither `order_items` nor `erp_invoice_items` keeps it. A product deleted since is one when a card was issued from an order line of it (`gift_cards.order_item_id`).
- `erp_profit_mark_gift_cards()` (`includes/erp/profit.php`) sets `gift_card` on the lines it is given; whatever reads lines for a profit figure passes them through it (Profit and loss, the profit pass, Profitability, Edit Product's Performance card).

## What does an order with a card on it show?
- Card and goods: the goods, the discount's part on them, the shipping and other charges; the card's own cost (a plastic card's stock move) is left out with it.
- A card alone: revenue 0, cost 0, state `final`, no margin; the P&L does not count it among its orders, nor does Profitability unless it has a cost such as a payment fee. The Profit card says the card is not in the figures.
- The payment fee of the card's sale was really paid, so it stays a cost of that order on the day it was taken: Profitability puts the card's share of it on "Lines without a product", never on the goods beside it. An order of a card alone shows it as a small loss, and its Profit card names it "payment fee of a gift card sale". The P&L holds no order's payment fees.
- Left open: the fee is not moved to the day the card is spent.

## What of a refund?
- One that names its lines (`order_refunds.notes`) comes off those lines: the card's leaves the goods whole, the goods' takes the goods alone. A typed amount names none, so it comes off every line by its share, the card's too: an order of a card alone given back changes nothing, a mixed one loses the goods' share, and the Profit card says so (`erp-order-profit-returns.md`).
- By lines, each part is its line as paid. Where prices hold their tax the goods' line once counted with the tax added again (#24269).
- An invoiced mixed order follows its return document in the P&L, so the two can differ there.

## How do profits already stored get right?
- By the pass's rolling recheck: `erp_order_profit_basis()` takes `has_gift_card` as one more figure, so an order with a card is computed again once; every other order keeps its basis. `erp_order_profit_with_gift_cards()` answers it on both reads of the pass.
- The P&L is worked out at each view, so past months change at once.

## Where is it tested?
- `tests/erp_profit_gift_card_test.php`, on SQLite through `tests/helpers/erp_gift_card_profit_run.php`.

Related: docs/memory/erp/erp-profit-report.md, docs/memory/erp/erp-order-profit-donation.md
