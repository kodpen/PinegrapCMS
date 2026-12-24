---
name: dealer-season-hunt
description: Bug hunt of a maker who opens the new season for forty dealers (2026-12-23): four faults on the account's price list and the papers, what was read clean, what was left
---

## Which story was walked?
- A maker with 200 new products and 1,000 old ones, a store in USD, five sign-ins: a dealer with an account-wide discount, one with a list of 1,200 rows, one in EUR, one at a level (a contact group offer), a second buyer; and a visitor. Price lists printed and exported, quotes of 60 and 20 lines made into invoices, delivery notes of 60 and 200 lines (#19276).

## What was wrong and is fixed?
- The Account prices screen, its print and its export named neither the product's code nor what the dealer pays: a row held a discount and the reader did the sum. Two columns, "Code" and "Net price" (`erp_account_price_net()`), and a sentence for the account-wide discount.
- The totals box of a long invoice, quote or purchase order was cut across two pages: `page-break-inside: avoid` on the totals table of `invoice_default.html` and `purchase_order.html`. dompdf keeps it on a table.
- The price list stopped at 1,000 rows without a word (`erp_account_price_rows()` had a LIMIT), on screen, on paper and in the file. It lists every row; 1,200 rows take 0.15 s.
- Choosing "Uses the prices of" announced "Account opened" (`erp.account.created`) to the audit log and webhooks, each time. `erp_account_price_pointer_save()` sends no event; there is no "account updated" event.

## What was read and found right?
- A dealer's price is seen by that dealer alone: product page, search, RSS, JSON-LD, product feeds and share tags read the public price. A level offer starts on its day and reaches its group only.
- Quotes keep their prices after a price change, and so does the invoice made from one. An invoice made from a quote takes its own day's exchange rate, not the quote's.
- The same balance on Accounts, the account's card and statement, Aging, the ERP dashboard, Invoices and the VAT report, in both currencies.
- A delivery note of 200 lines is saved whole, and its PDF cuts no column.

## What was left?
- The export of a product that is not on sale carries the badge's words in the name cell.
- The delivery note's carrier and signature tables have no page-break rule.
- Not walked: a card checkout, a pre-order line, an order split over three parcels to the end.

## How is it checked?
- `tests/dealer_season_hunt_test.php`.

Related: docs/memory/commerce/dealer-buys-hunt.md, docs/memory/erp/erp-account-prices.md, docs/memory/commerce/wholesale.md
