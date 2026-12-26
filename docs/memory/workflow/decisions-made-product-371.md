---
name: decisions-made-product-371
description: Decisions made, product part 371 (2026-12-25, architect): a shop whose prices include tax, an order total Paraşüt cannot reach and the base of an affiliate's commission
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-370.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## What goes to Paraşüt for an order whose total it cannot reach, in a shop whose prices include tax? (architect, 2026-12-25)
- At one rate Paraşüt reaches only an amount plus its rounded tax: at 20% one total in six has none (`erp/erp-parasut-invoice-lines.md`). A shop whose prices include tax meets it on plain orders, since it has no shipping or surcharge to lower and a price tag is never changed at the checkout.
- The document goes to Paraşüt a kurus lower and the kurus is named on the sync line and in the order's totals, as `charges_left` names it. This is the owner's rule of 2026-10-22 for every order the checkout could not settle (`erp/erp-order-charges-vat.md`), not a new one.
- Only where the document goes to Paraşüt, and only for a rate total no amount reaches. The kurus comes off the rate's largest line.
- The ERP's own figures stay the payment: under the mark its tax is the amount less the amount x 100 / (100 + rate), so every total is reached. A shop without Paraşüt sees none of this.
- A refund of the whole order gives back what was paid.

## What does an affiliate's commission start from in a shop whose prices include tax? (architect, 2026-12-25)
- From the line's amount without its tax, read from the one reader the invoice and the reports use (`plans/shop-prices-with-tax-rules.md`, "What does a placed order keep?").
- Why: the mark changes how a price is typed and shown, never what anybody earns. The same sale pays the same commission in a shop with the mark and in one without.
- Running sites: none has the mark yet, so nothing changes.

Related: docs/memory/erp/erp-order-charges-vat.md, docs/memory/plans/shop-prices-with-tax-rules.md, docs/memory/workflow/decisions-made-product-372.md
