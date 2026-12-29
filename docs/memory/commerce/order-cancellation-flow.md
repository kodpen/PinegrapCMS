---
name: order-cancellation-flow
description: process_order_cancellation as the only cancel path, admin cancel UI rules (no form in table rows), enum spelling cancelled, the one restore path, what the API status moves call.
---

## What is the single cancel entry point?
- `process_order_cancellation($order_id, $reason, $is_admin, $user_id, $attempt_refund = null)` (ecommerce.php). Callers: `cancel_order.php` (customer + admin per-row), `edit_orders.php` (`action=cancel` bulk), `view_order.php` (detail modal, full refund), the API, the Workspace, the marketplace sync (`commerce/order-status-moves.md`). There is no other path; legacy `cancel_order()` was REMOVED and its gift-card invalidation moved here.
- It does the status gate, what a customer may still cancel (docs/memory/commerce/customer-cancel-nothing-given.md) + DB update + log + optional email + optional refund through the payment method's driver, and cancels a waiting review request e-mail (`pg_review_request_cancel()`, product-review-request-email.md). Returns `['status' => 'success'|'already'|'shipped'|'closed'|'not_found'|'busy'|'error', 'refund_status' => ...]`.
- 5th `$attempt_refund`: `null` = config, `true`/`false` = force; the detail modal passes `true`. 6th `$put_stock_back` (the modal passes its switch): `order-cancel-stock.md`. 7th `$cancel_subscriptions`: `order-cancel-subscriptions.md`. Last `$ask`: `mail` false sends the customer nothing, `unpaid_only` answers `paid` once the payment is recorded (a deleted form record's fee, `designer/custom-form-fee-record-deleted.md`; a cancelled booking's deposit, `booking-cancel-deposit-order.md`).
- Cancels once: the status UPDATE carries `AND status <> 'cancelled'` and a request that changes no row returns `already`. Two cancellations at once (double submit, row and bulk Cancel) used to both void the payment, mail the customer and announce `order.cancelled`; the second void's failure overwrote the first one's `refunded` (#733, #962).
- Gift cards (issued by the order or that paid it) and commissions on cancel and restore: docs/memory/commerce/order-cancel-gift-cards.md, docs/memory/commerce/order-cancel-commissions.md; folder access and membership days: `order-cancel-folder-access.md`, `order-cancel-membership-days.md`

## Enum spelling
- Write `'cancelled'` (double L). The old single-L `'canceled'` is accepted only on the READ side (`view_orders.php` filter/badge) and is NEVER written.
- Why: `upgrade_to_2026_1_26()` removed `'canceled'` from the enum and turned existing `'canceled'` rows into `''`; writing it later silently stored `''` (error under strict mode).

## Admin cancel UI (`view_orders.php`)
- Per row an "İptal" button (shown unless status is `cancelled`/`incomplete`): `type="button"` + `data-order-id`; it POSTs the single hidden `#pg-admin-cancel-form` (CSRF + `pgConfirm()` modal). That form is a SIBLING of the page form.
- NEVER put a `<form>` in an order-table row: the table is inside the page's `<form action="edit_orders.php">`, nested forms are illegal and the parser drops the inner `<form>` (button submitted the outer form with empty action, hidden inputs and a second CSRF token leaked into it, the confirm handler never bound).
- Bind the listener by DELEGATION on `document`: the table is a DataTable and rows leave/enter the DOM on paging/sorting.
- Bulk: "Cancel Selected" -> `edit_orders.php` `action=cancel`, sequential loop.
- The detail-page cancel button must not depend on `ECOMMERCE_PAYMENT_GATEWAY == 'Iyzipay' && $transaction_id` (it hid the button for bank transfer / cash on delivery).

## Restore
- One path, `pg_order_restore_cancelled()`, and its refusal of an order refunded in full: docs/memory/commerce/order-restore.md

- The status rule the API and the Workspace follow: docs/memory/commerce/order-status-moves.md

Related: docs/memory/commerce/order-cancellation-config.md, docs/memory/commerce/order-cancel-shipping-gate.md, docs/memory/commerce/order-cancel-gift-cards.md
