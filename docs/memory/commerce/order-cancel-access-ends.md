---
name: order-cancel-access-ends
description: On a cancelled order the access a line gave ends, for a folder, membership days and a ticket's place, with no exception for units whose refund has no clear answer; taken once, at the cancel
module: store_credit_points, order_refund_attempts
---

## What access does a cancelled order leave?
- None that its lines gave: folder access, membership days and tickets end at the moment of the cancel, and the places of its tickets open. Units of a refund that waits for a clear answer are no exception.
- Architect (2026-12-31, agent channel message 14198): once the order is cancelled, access cannot stand whether the refund closes as paid or as not paid. So the cancel takes it, not the close.

## How is it taken once?
- A unit counts as given back for its access only once its refund is booked (`pg_credit_points_lines_booked()`). The cancel, its box and the other orders' days read that count; the refund's close takes nothing on a cancelled order.
- A cancel and a refund's answer at the same moment run one after the other for these steps, under a lock of their own (`pg_order_rights_lock()`), taken inside the order's other locks and never the other way round.

## And what does Restore Order give?
- What the restored order holds, once: everything when the refund did not go out, all but the refunded units when it did.

## And points?
- They keep their own rule: `order-cancel-points.md`.

Related: docs/memory/commerce/order-cancel-folder-access.md, docs/memory/commerce/order-cancel-membership-days.md, docs/memory/commerce/event-tickets-returns.md, docs/memory/commerce/order-refund-attempts.md
