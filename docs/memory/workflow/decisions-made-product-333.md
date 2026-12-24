---
name: decisions-made-product-333
description: Decisions made, product part 333 (2026-12-24): a new gift card product starts without tax (poll 471), the sentence beside its Taxable box, the Site health hint, a saved product keeps its box
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-332.md`.

## Does a new gift card product carry tax? (owner, 2026-12-24, agent channel poll 471)
- Owner: off on a new card, with a warning. Reason: tax is taken when the card is spent, so a taxed card is taxed twice.
- The points the architect settled from it (request 5769):
- It holds whichever way a product is made new as a card. A tax value that is sent, or a box a person ticks on purpose, is kept; a duplicate keeps its source's box.
- A saved product turned into a card keeps its box: the screen shows the sentence and Site health names the product.
- The sentence, word for word: "Tax is taken when the card is spent. Tick this only if the card buys goods of one known rate".
- Site health gives a hint, never a fault, and has no button that changes the products. How an order's tax is worked out, and cards already sold, stay as they are.
- How it works: `commerce/gift-card-product-tax.md`.

Related: docs/memory/commerce/gift-card-product-tax.md, docs/memory/workflow/decisions-made-product-332.md
