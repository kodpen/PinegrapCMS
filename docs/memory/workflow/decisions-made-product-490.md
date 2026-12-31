---
name: decisions-made-product-490
description: Decisions made, product part 490 (2026-12-31, owner poll 13735): where an invoice of several orders goes to Paraşüt a few minor units lower, the customer's account asks what the e-invoice says
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-489.md`.

## What does the account ask when an invoice of several orders goes to Paraşüt lower? (owner, 2026-12-31, poll 13735)
- How it came up: each order's total is one Paraşüt reaches, their sum often is not. Counted by arithmetic on 4,000 invoices of 2 to 50 orders: 622 out of reach at one rate of 20%, 845 with mixed rates; the nearest total it reaches is one minor unit down for each rate.
- Ruled before the question (architect, 2026-12-31, on the owner's rule of 2026-10-21 and `decisions-made-product-371.md`): the e-document goes down and is never refused; the ERP invoice is not lowered.
- The question: the ERP invoice then asks 1 to 3 minor units more than the e-invoice the customer holds. Which amount does the account ask?
- The ways offered: the e-invoice's amount, the minor units taken off the account by themselves once the document is accepted (recommended); the orders' full total, where a customer who pays the e-invoice leaves 1 to 3 minor units open, the invoice shows unpaid and the reminder goes until somebody presses "Close the remainder".
- Owner: "E-faturadaki tutarı".
- Decided: when the document is recorded as issued, the minor units between are given up on the account, as "Close the remainder" records it, whatever the shop's limit. The customer who pays the e-invoice closes the invoice and the orders become paid. How it is built: `plans/one-invoice-several-orders-edoc.md` (step OI7b), then `erp/prices-with-tax-parasut-kurus.md`.
- It holds for invoices of several orders. A single order's unpaid invoice under "Prices include tax" has the same gap of a minor unit; it was not asked and stays as it is.
- Running sites: none has such an invoice yet, they come with this version.
