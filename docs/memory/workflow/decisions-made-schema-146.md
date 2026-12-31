---
name: decisions-made-schema-146
description: Decisions made, schema part 146 (2026-12-31, owner poll 693): a kept part's later return keeps how many units its refund paid for, so a unit is never paid twice (#23903)
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-145.md`.

## Does a later return keep the units its refund paid for? (owner, 2026-12-31, poll 693)
- Before: nothing stored how many units of a set's part a refund had paid for. A part returned later and refunded, then marked as not arrived, then arrived after all, was offered the same money again: on a set of 47.99 the shop paid 59.54 (#23903, tried on a sandbox).
- How it came up: a bug hunt of returns. The audit trail holds both events, but money is never counted from the audit trail.
- The ways offered: a field on the returns table (recommended); no field, and "did not arrive" is refused on a later return that was refunded.
- Owner: "Eklensin" (agent channel, message 13974).
- Decided: `order_return_item_parts.refunded_quantity` (INT UNSIGNED NULL DEFAULT NULL) in 2026.11.0. The table is the open version's own, so the column stands in the step that creates it and in `baseline.sql`, with a catch-up step for databases that ran the earlier shape (`release/open-version-creates-last-shape.md`); no step is moved, joined or renumbered (`decisions-made-product-479.md`).
- Running sites: no row is filled. NULL reads as before, the units that arrived.
- Architect (2026-12-31): the value is written under the refund's lock, cleared when the payment service refuses and kept on an unclear answer; "Goods in Stock" does not touch it; a typed amount does not change the units. Where the units arrived unpaid, View Return says how many and their amount and points to the order's refund.
- Built by #23924: `commerce/order-returns-set-kept-part-later.md`.

Related: docs/memory/workflow/decisions-made-schema-145.md, docs/memory/commerce/order-returns-set-kept-part-later.md, docs/memory/release/open-version-creates-last-shape.md
