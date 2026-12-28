---
name: decisions-made-product-426
description: Decisions made, product part 426 (2026-12-28): a product whose amount the buyer types can be marked as a purchase with the right of withdrawal; what its field on Edit Product says
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-425.md`.

## May a product whose amount the buyer types have the right of withdrawal? (architect, 2026-12-28)
- How it came up: the rule that a donation or a payment on an account is not withdrawn from online (`decisions-made-product-419.md`) goes by the product's kind, as the software cannot tell the two from a purchase at a price the buyer names. A shop that sells goods or a service so offered no withdrawal, though the buyer has the right.
- The product's own mark decides for this kind. `products.withdrawal_exempt` takes one value more, which is no reason of article 16 and stands outside `pg_withdrawal_exempt_reasons()`: it is a purchase, the buyer has the right. No new column.
- Empty stays the default and today's rule for this kind: no withdrawal. A reason of article 16 counts as for any purchase and shows its own reason.
- For every other kind the new value is refused as an unknown word is (API, MCP, a proposal, the products file) and read as empty, so a product whose kind changes keeps the right.
- `pg_withdrawal_line_exempt()` stays the one that answers; every reader of the column that took "not empty" for "no right" follows.
- Why in 2026.11.0: where the buyer has the right, "No right of withdrawal" is a wrong statement by the shop, which it could mend only by changing the product's kind.

## What does "Right of withdrawal" on Edit Product say for this kind? (architect, 2026-12-28)
- Found: the field read "The buyer has it" for a donation, as it held only the shop's own mark, while the site said "No right of withdrawal".
- Its choices for this kind: "A donation or a payment on an account: no withdrawal" (the default), "It is a purchase: the buyer has it", then the reasons. The sentence under a changed mark on a product that stands in placed orders holds for it too.

Related: docs/memory/commerce/product-withdrawal-mark.md, docs/memory/commerce/order-withdrawals.md
