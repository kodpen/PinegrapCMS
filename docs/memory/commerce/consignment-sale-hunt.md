---
name: consignment-sale-hunt
description: Bug hunt of a boutique that sells pieces for their owners (2026-12-25, #20677): how it is entered, the owner's share in the books, returns, damage, letters; fixed, clean, left
---

## Which story was walked?
- A sandbox shop in dollars, the ERP on: eight pieces of three owners, each once. The shop keeps 40 per cent, the owner (a supplier account) is paid the rest a month after the sale. There is no consignment module.

## How does a shop enter goods it sells for somebody else?
- ERP settings: documents do not change stock counts. With them on, the owner's purchase invoice, written after the sale, puts the sold piece back on sale (stock 1).
- The list handed over is a purchase order to the owner at the owner's share; its PDF is the paper. It moves no money, stock or cost.
- After a sale "Make a purchase invoice draft" on that order; the lines of unsold pieces are removed, the share is corrected if the price fell, then it is issued. Profit and loss then says the 40 per cent.
- Unsold pieces go home: the order is cancelled, which a partly received one allows.
- A piece damaged in the shop: the owner's purchase invoice, then a stock count that takes it out: Goods lost holds the owner's share.
- A buyer's return after the owner was paid: the sale's return invoice, then the purchase invoice's own return; the owner owes the shop until the bank line is recorded.

## What was fixed?
- A purchase invoice cancelled while the piece stood in the shop left its price as the average cost: Stock and cost valued the piece as owned, and the right price entered next was averaged with the wrong one. When no other purchase stands and the average is that purchase's price, the cost row is removed (`erp_stock_cost_was_the_purchase()`). An opening cost comes back as before. A cost left by an earlier cancel is corrected under Opening costs.
- The letter to a supplier asked "what this money is for" about money the shop had paid (`erp/erp-held-money-named.md`).
- The ERP dashboard showed a month of pieces sold before the owners' invoices as all profit; Net profit this month now says for how many lines no cost is known, as Profit and loss does (`erp_profit_month_note()`), and `GET /erp/dashboard` gives `month.uncosted_lines`.

## What read clean?
- An uncosted piece is worth nothing in Stock and cost, and the screen counts the products without a cost.
- The bank file names both owners' lines and records them; balances, letters, aging and the dashboard agree.
- The offer form with a photo from a visitor.
- Four sales of one piece sent at once over `POST /orders`: one is taken, three are refused as out of stock.

## What was left?
- #20692: a purchase returned whole leaves its cost while documents do not change the count.
- The letter lists document numbers, not the pieces sold; the purchase invoice names them.
- Not walked: two buyers at the web checkout, the marketplace and an offer code (their own hunts read them), mail and card services.

Tests: `tests/erp_consignment_sale_test.php`.

Related: docs/memory/commerce/second-hand-shop-hunt.md, docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/erp/farmers-cooperative-hunt.md
