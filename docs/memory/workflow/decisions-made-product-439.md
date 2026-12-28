---
name: decisions-made-product-439
description: Decisions made, product part 439 (2026-12-28): delivery note and cancel around a proof; a repeating task's changed visit; a contact with an uninvoiced order; the purchase quantity offered
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-438.md`.

## Is a delivery note written for goods that still wait for their proof? (architect, 2026-12-28, #22715)
- No. The note is refused until the proof is approved or the line has a shipped quantity, by the one check "Mark as shipped", the label, Pack and the pick waves ask. "Ship it all the same" stays the way through.

## May a buyer cancel an order after approving its proof? (architect, 2026-12-28, #22716)
- No: an approved proof counts as begun work, and the buyer's own cancel is refused with a sentence of its own. The shop's cancel and refund in the panel are unchanged.

## What of a change made for one visit of a repeating task? (architect, 2026-12-28, #22800)
- It goes on to the later copies as before; the task's repeat line says that the next copy takes this one's people and description. No schema in 2026.11.0.
- Open after the cut: "This copy only" or "This and the following", as a moved day asks. It needs a column, so the owner is asked first.

## May a contact be deleted while a finished order of it has no invoice? (architect, 2026-12-28, #22804)
- No. The deletion is refused, naming the order and what frees it (invoice it or cancel it). One function at every door that deletes or erases a contact: the panel, a bulk action, the API, an assistant's card, a merge that would drop it.

## What quantity does a purchase order started from Minimum stock offer? (architect, 2026-12-28, #22807)
- One more than what is missing, as "Low" is a count at or under the minimum (`erp-api-stock-levels.md`). It is an offered figure the person can change.

Related: docs/memory/erp/erp-api-stock-levels.md, docs/memory/core/contact-holders-flow-runs.md
