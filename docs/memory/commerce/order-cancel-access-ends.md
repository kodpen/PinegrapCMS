---
name: order-cancel-access-ends
description: On a cancelled order the access a line gave ends, for a folder, membership days and a ticket with its place, with no exception for units whose refund has no clear answer; taken once, at the cancel
module: order_rights_waiting
---

## What access does a cancelled order leave?
- None that its lines gave: folder access, membership days and tickets end at the moment of the cancel, and the places of its tickets open. Units of a refund that waits for a clear answer are no exception.
- Architect (2026-12-31, agent channel message 14198): once the order is cancelled, access cannot stand whether the refund closes as paid or as not paid. So the cancel takes it, without waiting for the close.

## How is it taken once?
- A unit counts as given back for its access once its refund is booked (`pg_order_rights_lines_counted()`). The cancel, its box, a restore and the days of the buyer's other orders read that count. The close of a refund takes no access on a cancelled order.
- An order that stands keeps the access of such units until the refund is booked.
- A cancel and a return's refund at the same moment take these steps one after the other, under `pg_order_rights_lock()`. So do a cancel and a refund by lines, whose points are taken in the same turn (`pg_order_refund_book()`). It is taken inside the order's cancel lock or its refund locks, never the other way round, and is not held while the payment service is asked.

## And what does Restore Order give?
- What the restored order holds, once: everything when the refund did not go out, all but the refunded units when it did.

## And points?
- They keep their own rule (`order-cancel-points.md`) and count such units as refunded (`pg_credit_points_lines_counted()`); new code that asks what access an order still gives reads the other count.

## Is an order cancelled before this corrected?
- No: nothing goes through old orders.

Tests: `tests/order_rights_waiting_test.php`. Related: docs/memory/commerce/order-cancel-folder-access.md, docs/memory/commerce/order-cancel-membership-days.md, docs/memory/commerce/event-tickets-returns.md, docs/memory/commerce/order-refund-attempts.md
