---
name: order-restore
description: Restore Order of a cancelled order: the one path pg_order_restore_cancelled(), what it gives back, and its refusal of an order refunded in full (#17076)
module: ecommerce, preorder_restore
---

## What is the one restore path?
- One path: `pg_order_restore_cancelled($order_id, $status, &$refusal)` (ecommerce.php), called by the order screen's Restore, `POST /orders/{id}` (#877, PR #1258) and the Workspace (PR #1500) moving a cancelled order to `complete`/`exported`. One guarded statement (`pg_order_restore_sql()`, `status = 'cancelled'`, false otherwise) moves it and CLEARS the cancel columns and (unless refunded) the refund columns (PR #17079).
- It gives back the reward points the cancellation recorded (`order-cancel-points.md`), the gift cards' dates, the voided commissions, the folder access and the membership days (`order-cancel-membership-days.md`). A cancelled subscription is not started again (`order-cancel-subscriptions.md`). Callers write the audit row and announce `order.status_changed`. What it could not give back is said: `order-restore-says-missing.md`.
- An order whose contact was deleted gets one: `core/order-contact-gone.md`.
- Before, the API wrote the status alone: the order timeline kept "Order Cancelled", the refund banner stayed and the gift cards stayed expired.

## What if its place in a pre-order's limit was sold meanwhile?
- It is restored, never refused: the money may be here. The question, a warning after it, the Workspace's notice and the Site Log name the product and the units over (`pg_preorder_restore_over_text()`, read before the restore, #23140). Before, a limit was passed in silence.

## Is a cancelled order refunded in full restored?
- No. Owner (2026-12-20, agent channel poll 329): a cancelled order whose money went back in full is not restored; a new order sells it again (#17076). Money not back, or back only in part, is restored as before.
- `pg_order_restore_cancelled($id, $status, &$refusal)` refuses first (`pg_order_restore_refused()`, nothing written, `$refusal = 'refunded'`). View Order shows Restore Order disabled with the reason; the panel notice, the API (409 `order_refunded`) and the Workspace answer `pg_order_restore_refunded_message()`: "The payment of this order was refunded in full, so it cannot be restored. Open a new order to sell it again."
- Rule, `pg_order_refunded_in_full($row)` (pure): `refund_status = 'refunded'` (a void, "Mark refund as processed", store credit); or nothing owed (`pg_order_cancel_refund_owed()` total 0) and something went back (`refunded_amount > 0`, or `gift_card_redeemed > gift_card_owed`). An unpaid bank transfer or a free order had nothing go back: restored.
- The ERP's card counts too (`erp-restored-order.md`).
- Gift card amounts returned to the cards by hand leave no record unless the operator marks the refund processed. Test: `tests/order_restore_refunded_test.php`.

## What when a cancel and a restore run at the same moment?
- One after the other (#18508): `process_order_cancellation()` and `pg_order_restore_cancelled()` take one named lock per order inside themselves (`pg_order_cancel_lock_name()`), wait up to 10 seconds, and read the status only under it. Before, a restore between the cancel's status write and its later steps left the order complete with its stock, commission and gift card cancelled.
- Not had in time: nothing is written, the cancel answers status `busy`, the restore `$refusal = 'busy'`, and every caller shows the sentence; the API answers 409 `order_busy`.
- Order of locks: this one first; the payment refund lock, the referral lock and the event places lock (`reservation-spots-write.md`) only inside it, never the other way round. Both are thin wrappers that take the lock and let it go in one place; the work is in `process_order_cancellation_locked()` and `pg_order_restore_cancelled_locked()`, called by nothing else. The lock covers the customer's cancellation e-mail too.

Related: docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/order-cancel-gift-cards.md, docs/memory/workflow/decisions-made-product-267.md
