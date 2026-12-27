---
name: erp-fine-unit-prices
description: ERP unit prices and stock costs finer than a hundredth, start here: why, the rules every part keeps, which file holds what, FP1 to FP5 with PRs, what stays in whole hundredths
---

## What is it, and why?
- Every price was whole hundredths: 0.085 a word was read as 85.00 and 8,430 words became 716,550.00. #20461 refused such a price and said to price by the 100 or the 1,000. A price per word, kWh, screw or printed page is daily work in every country.
- Owner (2026-12-25, agent channel poll 512): a unit price finer than a hundredth on ERP lines and account prices; the shop and the checkout do not change. Poll 513: the average and the last cost of stock kept fine too. Columns: `workflow/decisions-made-schema-114.md`.

## Which file holds what?
- `erp-fine-unit-price-model.md`: the five `*_fine` columns, the functions that read, store, multiply and write such a price, their script twins (FP1, #20596).
- `erp-fine-unit-price-lines.md`: the editors, the save, `line_data`, the printed document, every copy of a line (FP2, #21410).
- `erp-fine-account-price.md`: an account's own price (FP3, #21415, #21592).
- `erp-fine-stock-cost.md`: a move's cost, the average and the last cost, the one function every reader asks (FP4, #21559; over the API #21640).
- `erp-api-fine-unit-price.md`: `unit_price` and `unit_price_exact` over the Site API, MCP and a proposed quote (FP5a, #21570).
- `erp-fine-unit-price-services.md`: Paraşüt, İşbaşı, Xero, QuickBooks, the export files, an incoming e-invoice (FP5b, #21561). `erp-parasut-one-piece-card.md` (#21639) and `api/quickbooks-one-piece-item.md`: the card a line sent as one piece goes on.

## What does every part keep?
- A price is typed with at most four decimals (one constant, the owner's); a fifth is refused with the sentence of #20461, never rounded.
- A fine column holds the whole price in millionths when it is finer than a hundredth, else 0; the old column always holds the price rounded to hundredths, half away from zero. One function gives a row's exact price; nobody reads the pair by hand.
- A line total is the exact price times the quantity, rounded once; discount, tax, withholding, the document's totals and the ledger are worked from the line total, as before.
- A price is written with the currency's decimals, and with more only where it has them. No new control on any screen.
- Every copy of a line takes both columns: credit note, return, duplicate, quote to invoice, purchase order to invoice.
- A service that cannot take the decimals is never sent a price that gives another total with the quantity: the line goes as one piece at its total, the description naming quantity and price.
- The fifth step was cut in two (the API and proposals; the services, e-documents and files), and the Paraşüt card came as a small PR of its own before the release (`workflow/decisions-made-product-404.md`).

## What stays in whole hundredths?
- A product's shop price, the cart, the checkout, marketplaces and feeds.
- More than four typed decimals: the columns leave room. An hourly rate and a "price per 100" field were left out.

Related: docs/memory/erp/erp-fine-unit-price-model.md, docs/memory/workflow/decisions-made-schema-114.md
