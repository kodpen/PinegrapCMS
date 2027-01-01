---
name: decisions-made-product-498
description: Decisions made, product part 498 (2027-01-01): an invoice is not sent with a lira rate fixed by hand that is older than eight days; the shop is told why and what to do
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-497.md`.

## Is an invoice sent with a lira rate fixed by hand long ago? (owner, 2027-01-01, agent channel message 14442)
- How it came up: a shop whose home currency is the dollar fixes the lira rate by hand on 1 December; the invoice of 20 December does not go to Paraşüt or İşbaşı.
- Owner: no. An invoice is not sent with a rate fixed by hand that is older than eight days; that behaviour stays. The shop is told plainly, where it already sees the invoice that did not go, why it did not go and what to do.
- Why: the rate is part of a legal document.
- Architect (2027-01-01), message 14454: the text says only what is true in each case. A day that has passed: cancel and issue again dated today. The ERP off or an order in a third currency, the day passed: no way inside Pinegrap, the invoice is issued by hand in the accounting program.
- Text only: no column, no change to which rate is taken.

Related: docs/memory/erp/erp-edoc-lira-rate.md, docs/memory/commerce/currency-keep-my-rate.md
