---
name: decisions-made-product-495
description: Decisions made, product part 495 (2026-12-31, architect): with the ERP off a refund on View Order may name its lines; the lines are optional, their sum may be lowered, the till's door opens
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-494.md`.

## How does a refund name its lines on a site with the ERP off? (architect, 2026-12-31, issue #23931)
- How it came up: the money of one pre-ordered unit was given back as a sum, and all three units went on waiting and were kept for the buyer when they came in.
- With the ERP on nothing changes: the sum has to be the return invoice's figure.
- With the ERP off lines may be chosen and need not be. Without one the refund is a sum as before, and the window says that the waiting units go on waiting, only on an order that has some.
- A chosen line takes the way of every refund by lines, and what it gave goes back as `decisions-made-product-372.md` says.
- The worth of the lines is proposed, at most what is left to refund. No return invoice follows, so the person may lower it.
- The lines are the order's own, read by one function for the ERP and without it, never by a copy.
- Who: whoever may refund today; no new right. The till's refund: whoever records the refund of a counter sale's return by hand. It had been closed only because no line could be chosen.
- The API follows on an order paid through a service; the till's door stays on View Order alone. No schema change: the lines stand in the refund's note.

Related: docs/memory/commerce/order-refund-lines-without-erp.md, docs/memory/commerce/counter-sale-refund-by-lines.md
