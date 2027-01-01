---
name: customer-cancel-proof-approved
description: A customer's own cancel is closed once a proof of one of the order's lines is approved: which approvals count, what lifts it, who is not held to it
module: customer_order_cancel
---

## Does an approved proof close the customer's own cancel?
- Architect (2026-12-28, #22716): yes, an approved proof counts as begun work. Before, a buyer who had approved the drawing of a piece made for them could cancel until its parcel left.
- Reason `proof_approved` of `pg_customer_order_cancel_answer()`, the last one asked, with a sentence of its own that names the line. The order page and the post of `cancel_order.php` both ask it, so a page opened before the approval is refused when sent after it (`?cancelled=closed`).

## Which approvals count?
- Any approved version of an active line, paid order or not, approved by the buyer or by staff for them. One line of several closes the whole order.
- An approved version stays approved when a newer one is sent, so a proof that waits again keeps the cancel closed: the work had begun.
- Not a line refunded or returned whole (`pg_order_proof_line_given_back_sql()`).
- A line that only waits for its proof closes nothing.
- The deposit of a booking never comes to it: `booking`, the first reason, closes its cancel before and after the booking is over, approved proof or not (#22891).

## What lifts it?
- `ECOMMERCE_ORDER_CANCEL_UNTIL_SHIPPED` `false`, as it lifts `label_ready`, `shipped`, `handed_over` and `parcel_ready`.

## Who is not held to it?
- Staff: the shop's own cancel and refund in the panel, the API with a staff key, the unpaid-order job, a marketplace.

Tests: `tests/customer_order_cancel_test.php`.

Related: docs/memory/commerce/customer-cancel-nothing-given.md, docs/memory/commerce/order-line-proofs-model.md
