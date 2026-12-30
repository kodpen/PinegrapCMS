---
name: decisions-made-product-486
description: Decisions made, product part 486 (2026-12-30, owner poll 13573): one invoice for several orders takes only orders on account on which nothing was received yet
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-485.md`.

## Which orders may stand on one invoice? (owner, 2026-12-30, poll 13573)
- Before: the issue (#20545) named orders of one account, one currency and no invoice yet. It did not say whether an order already paid may join.
- How it came up: the plan had to settle what a payment taken for one order does to an invoice it shares with others.
- The ways offered: only unpaid orders on account (recommended); paid orders too, with more steps for payments, a half-paid invoice, returns and e-documents.
- Owner: "Yalnız ödenmemiş, hesaba yazılanlar".
- Decided: an order with a payment, a gift card or store credit on it is refused from a shared invoice and takes its own, as before. Plan `plans/one-invoice-several-orders.md`.
- Left for his later word: paid orders on a shared invoice.
- Running sites: nothing changes for an order invoiced alone.

Related: docs/memory/workflow/decisions-made-schema-145.md, docs/memory/workflow/decisions-made-product-415.md
