---
name: counter-hand-over-hunt
description: Bug hunt of goods sold at the counter and handed over later (2026-12-31): the hand-over and its take-back, the "To hand over" filter, proofs, returns, the delivery note's lines
module: counter_handover
---

## What was the area?
- A pre-order sold at the counter from its sale to its last unit: `hand_over_goods.php`, `includes/fn/counter_handover.php` and every reader of a waiting counter line.

## What did it fix? (#23889)
- The one delivery note of the sale listed units refunded before they were handed over: 4 sofas, 1 refunded, the note said 4.
- A hand-over took no lock: a clerk could hand a unit over while its card refund was being sent, so the buyer had the goods and the money.
- A line handed over waited for its proof again once a later version was sent, and held the delivery note.
- View Order and the receipt still said "Pre-order, ships from …" on a line whose rest was refunded.

## What was walked on a sandbox and held?
- A part handed over, a double press, two open forms, the take-back with an open and a paid return, goods that came in two deliveries, two sales waiting for one delivery, cancel and restore, a set, a product without stock count, a download, stock at another location.
- The "To hand over" filter against View Order over 3,500 drawn sales on MariaDB, with refunds by lines, returns, proofs and sets: no difference.

## What was read clean?
- Who may hand over: the same check as View Order. The counter refuses gift cards; serial numbers and lots do not exist.

## What was left?
- A unit not handed over cannot be refunded alone on a cash sale: #23899, needs a decision.
- A deleted product's line reads as in the shop, as Pack reads it.
- The filter counts inside the list's period, as every quick filter: a sale of an earlier month is found by the notice that names it when the goods come in.
- Goods that are no pre-order and wait for a proof count as handed over with the sale (`order-line-proofs-panel.md`).

Related: docs/memory/commerce/counter-sale-preorder.md, docs/memory/commerce/counter-sale-take-back.md
