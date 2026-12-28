---
name: decisions-made-product-416
description: Decisions made, product part 416 (2026-12-28): five finds of the hunts ruled: a proof of a line given back, the bell of a proof answer, a withdrawal at a restore, an exchange difference, tax by state
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-415.md`.

## Does a line given back still ask for its proof? (architect, 2026-12-28, #22452)
- No. A line refunded or returned in full closes its proofs as a cancelled order does: read at the time, no new state. The page shows the proof read-only, an approval is refused and nothing is announced.
- A line sent, and a line given back in part, stay answerable: a shop sends a proof for a reprint.

## Who hears a buyer's answer to a proof? (architect, 2026-12-28, #22453)
- Every answer, an approval too, rings the bell of those the bell `order_proof` rings, once an answer, no device banner. The mail stays as it is.
- Why: a shop without a commerce e-mail address heard of no answer.

## What does Restore Order do with a withdrawal the cancellation answered? (architect, 2026-12-28, #22455)
- The statements this cancellation answered wait for an answer again, inside the one restore path. The day the money is due runs from the first statement, as the law counts from the buyer's word.
- The restore's notice tells the staff that a withdrawal waits again. No new column.

## Does an exchange order still ask for its difference when its goods are back? (architect, 2026-12-28, #22457)
- No. Once every line is back the open difference ends on the order and its timeline says so with the amount; revenue and the ERP balance follow.
- With a part of the lines back the difference stays whole: a known gap.

## Which rate is a shop's own where tax zones go by state? (architect, 2026-12-28, #22456)
- The one of the organization's state: the reader asks with country and state and takes the checkout's own answer, "no tax" too. Before, the oldest zone by state was taken, also in the released version.
- `get_default_tax_rate()` asks the same way, so neither differs from the counter sale. State empty: as before, and the Tax Zone tile says to set it.
- Not asked of the owner: the rule and the unheld price send are in `commerce/shop-own-tax-rate.md`. Marketplace prices go out once, with the note.

Related: docs/memory/workflow/decisions-made-product-415.md, docs/memory/commerce/order-line-proofs.md, docs/memory/commerce/withdrawal-online.md, docs/memory/commerce/shop-own-tax-rate.md
