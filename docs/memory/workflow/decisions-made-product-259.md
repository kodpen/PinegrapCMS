---
name: decisions-made-product-259
description: Decisions made, product part 259 (2026-12-19): an unpaid bank transfer order is not in the dashboard To ship lane or its count until its payment is marked
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Does an unpaid bank transfer order count as To ship on the dashboard? (owner, 2026-12-19, agent channel poll 319, channel message 4318)
- Before: an `Offline Payment` order with `paid_at` 0 counted as waiting to ship on the Operations Desk card, as it did in Pending Shipments (`ui/dashboard-operations-desk-hunt.md`, #16661).
- Offered: out until the money comes; in as before. Owner: "Girmesin, ödeme gelince girsin".
- So: such an order is in neither the To ship lane nor its count until its payment is marked; it stays in the Orders list. No schema.
- The architect's, not his: cash on delivery and the other payment ways are outside this decision; marketplace orders stay out of the lane because their shipped quantity is never written back (agent channel note 39).

Related: docs/memory/ui/dashboard-operations-desk-hunt.md
