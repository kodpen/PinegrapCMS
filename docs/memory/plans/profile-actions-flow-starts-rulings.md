---
name: profile-actions-flow-starts-rulings
description: Plan profile-actions-flow-starts, a ruling made while PF2-PF5 are written: a flow's message to a left cart counts as a recovery touch (PF4b), and why PF6 waits for it
---

## Why this file?
- The plan's files are full. A ruling here binds the step it names; the step's PR writes its own into its topic's memory, and PF8 deletes this file with the plan's others.

## Does a flow's message to a left cart count as a touch? (PF4b; Architect, 2026-12-31)
- Before: the campaign profile's message alone wrote a touch, so the recovery figures knew nothing of a cart a flow wrote to (`commerce/cart-recovery-touches.md`, "Until then flow keys write no touch").
- `pg_cart_recovery_touch()` learns the source type `flow`. No schema change: `cart_recovery_touch.source_type` takes the word.
- A touch is written when a message really goes out in a run that `order.abandoned` started, from the e-mail, WhatsApp and SMS boxes. One touch a message; a retry writes none.
- The recovery figures show the flow's name. The step walks it on a sandbox.
- PF6 waits for it: a left-cart profile turned into a flow would otherwise drop out of the recovery figures. PF7 does not wait.

Related: docs/memory/plans/profile-actions-flow-starts.md, docs/memory/commerce/cart-recovery-touches.md
