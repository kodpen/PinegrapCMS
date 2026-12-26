---
name: order-returns-full-commission
description: A return's refund that gives back the last of an order's money voids its pending and payable affiliate commissions as a cancellation does (#18838); what counts as the last, what moves nothing
module: returns
---

## What happens to an affiliate commission when an order is returned in full?
- The refund that gives back the last of the order's money calls `pg_order_cancel_commissions()`, the cancellation's own code: `pending` and `payable` become `ineligible` with `status_before_cancel`, the enabled recurring commission profiles stop with `disabled_by_cancel`. A `paid` commission stays. The order stays Complete.
- Architect (2026-12-23): this is the reading of #4174 (no commission for a sale that did not happen), not a new rule; no new status or column.
- One site log line, "Order #… given back in full: …" (`pg_return_commission_line()`), none when nothing changed.
- Symptom fixed (#18838): the order returned in full kept a Pending or Payable commission, so the affiliate was paid for it; the same refund on the order screen cancels the order and voided it.

## When is it "in full"?
- `pg_return_refund_completes_order($plan, $split)`: this refund takes all payment money left and all of the gift card and store credit part still owed, as `pg_return_refund_plan()` read them under the order's refund lock. An order paid in part is not in full while goods are kept (`return-refund-part-paid.md`). Partial refunds of the order screen and of earlier returns count, so of several returns the one that reaches the total voids.
- Shipping or a fee kept by the shop leaves money on the order: nothing moves, even with every unit back. So does the first of two partial refunds.
- While the payment has not arrived it is never in full: only the gift card part can go back then.
- A refund of 0 (the money went back another way) voids nothing: a commission set to Payable by hand after the full return stays.
- `pg_order_refunded_in_full()` is not used: it is for a cancelled order and reads a bank transfer with `paid_at` 0 as owing nothing, so a partial refund could read as full.

## What about a refund that fails, or a cancel afterwards?
- The voiding runs after the refund is written (after the ERP's commit), so a refusal or a rollback has nothing to give back. Nothing takes a written refund back, so there is no way back to call.
- A refund the service gave no clear answer about is booked and counts.
- Two refunds at the same moment: the second waits for the lock and reads what is left.
- An order cancelled after it was returned finds nothing pending or payable; its restore is refused, as its money went back in full.

## Where are the tests?
- `tests/returns_full_commission_test.php`; the Returns screens were walked on a sandbox: two returns, shipping kept, a store credit part, a transfer not arrived, two refunds at once, a cancel afterwards.

Related: docs/memory/commerce/order-cancel-commissions.md, docs/memory/commerce/order-returns-refund.md
