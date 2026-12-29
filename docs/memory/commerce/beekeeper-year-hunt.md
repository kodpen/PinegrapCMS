---
name: beekeeper-year-hunt
description: Bug hunt of a beekeeper's year (2026-12-28, #23157): jars by weight, pre-order, market stall, standing order, two tax rates, gift card, year's end; the one fault fixed, what read clean, what was left
---

## What was fixed?
- A return of an invoiced order that a gift card paid in part, its transfer not arrived: the whole card part was offered back while the goods kept were unpaid. The rule: `return-refund-part-paid.md`.

## What was walked and read clean? (sandbox, ERP on, store in USD)
- Price per kilo of 250, 450 and 850 g jars: list, group card, search, product page, its variant picker, `/de/` pages, JSON-LD, API; with an offer, and with an account's own price in the cart.
- Next year's harvest: pre-order date, a harvest smaller than sold (the short jar goes to the waiting order), one unsent jar refunded.
- A bundle of three jars with one short: refused, naming the part. Deposit jars without tax beside taxed goods.
- Two offers of different codes on honey (1%) and candles (20%) with a gift card: the discount spread, the tax of each rate, the invoice and the VAT report agree. "Only apply the best offer" chooses among the offers of one code.
- Counter sales by the API: cash, on account, split, cancelled.
- Wholesale: quote, order, invoice, part waybill, return, part payment, late fee, ageing today and at an earlier day.
- "Put it on my account" at checkout: offered only with a credit limit above 0, refused past it, its invoice in the balance.
- Repeating invoice: written by its job on its day, with the account's payment term. It takes the product's tax rate of that day.
- Bought-in honey: purchase order received in part, purchase return, average cost, a count with missing jars, goods thrown away, the stock plan after its job.
- A bee-keeping day: places, ticket, a place given back by a return. In one basket with honey.
- Newsletter to who bought from a product group: a bundle buyer is in, one who did not opt in is out.
- Year's end: VAT, profit, receivables, payables, tills and stock against the documents; the same VAT report over MCP.
- Panel screens over this data opened without an error: View Order, View Return, Edit Product, the ERP's reports, accounts and invoices.

## What was left?
- Not walked: mails that really leave, a card payment, a real till device, the stall on a bad line (`counter-sale-lost-line.md`), the waiting list and the cancelled date (read in the event hunts alone).
- Met and already known: a paid order on account uses the credit limit until it is invoiced (#23047); an order marked paid by hand leaves its invoice open without the automatic receipt (`docs/memory/erp/erp-auto-receipt-on-payment.md`).

Related: docs/memory/commerce/return-refund-part-paid.md, docs/memory/commerce/product-preorder-hunt.md
