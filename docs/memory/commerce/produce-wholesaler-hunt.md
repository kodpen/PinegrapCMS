---
name: produce-wholesaler-hunt
description: Bug hunt of a fruit and vegetable wholesaler who sells by the box to restaurants and grocers (2026-12-25, #20422): nightly prices, repeat orders, buying, short picks, credits, the season's end
module: order_reorder, pack, returns
---

## Which story was walked?
- A sandbox in Rotterdam (euro, 9 % on food), the ERP on. A restaurant with its own prices, a grocer with 10 % off, a visitor; boxes with 5 % off from 5 and 12 % from 20; orders put on the account.
- Ten prices imported in the evening, last week's order repeated on a phone, two growers' invoices, a pick wave, a box closed short, two bad boxes refused at the door, aging and the letter, a product off sale.

## What was fixed?
- An order repeated from the order history came back at new prices without a word (`order-reorder-new-price.md`).
- The slip in a box closed short listed every unit as if it were in it (`pick-pack-slip.md`).
- A return of an unpaid order on the account told staff to press Payment Received, and the customer read "Money refunded" (`order-return-on-account.md`).
- An account's price list named its own price as the net price after the list price had fallen below it (`erp/erp-account-prices.md`).
- Profitability said "no product cost known" of a product whose cost it showed, and gave a product without a cost a break-even price of 0.00 (`erp/erp-profitability-line-without-cost.md`).

## What read clean?
- An open cart after the import: the new prices, the product off sale and a new minimum quantity are each told. The import reads 13,50 on an English site.
- The lowest of list, agreed and quantity price is charged, also once the list price falls below the agreed one.
- Average and last cost after three purchase invoices with 9 % and 21 % VAT; the stock.
- Pick wave, pick list, the short count, the credit for two boxes of 20 (24.74) without a stock change, aging and the letter's balance.
- A product off sale: 410 with a sentence and a way back to the shop, not in the search.

## What was left?
- A minimum quantity is no step: "in boxes of six" takes 6 or more, 8 too.
- An order's delivery note takes the units sent; the rest go on the next one (`erp/erp-waybill-in-parts.md`).
- The return invoice takes the cost of thrown away goods back out of Profit and loss; "Lost on unfit goods" on Returns names it apart. A typed invoice's return always puts the goods back into stock.
- Packing slips print one by one, in no order of a drive. A replacement cannot be added to a placed order.
- The reconciliation letter is sent account by account.

## What was not walked?
- A real mail server, a card payment, a designed (visual) shop, the reviews of a product back on sale, 200 rows in one file.

Tests: `tests/produce_wholesaler_test.php`.

Related: docs/memory/commerce/all-prices-changed-hunt.md, docs/memory/commerce/dealer-buys-hunt.md
