---
name: erp-awaiting-transfer-orders
description: Awaiting-payment (bank transfer) orders: derived state, pg_order_mark_paid, ERP settlement hook, auto-cancel sweep
---

## How is an awaiting-payment order identified? (migration 4.48)
- Derived state, not a new enum value: `pg_order_awaiting_payment($order)` (`includes/fn/ecommerce.php`, under `_pg_order_status_stage`): `payment_method` is `'Offline Payment'` or a payment that may pend (`pg_order_payment_may_pend()`: `'PayPal Checkout'`, `commerce/payment-driver-paypal.md`; a Stripe card intent `pi_`, `commerce/payment-stripe-later-result.md`) `&& (int)paid_at === 0 && status IN ('complete','exported')`.
- Not a transfer order from before the first recorded payment: `erp-transfer-never-came.md`.
- The `awaiting_transfer` list filter, the auto-cancel sweep and verified reviews stay Offline Payment only. The order stays `complete`.
- List filter `view_orders.php` `case 'awaiting_transfer'` builds the same predicate in SQL, offered when `paid_at` exists; the row gets a second "Awaiting Payment" badge.
- Status badge while waiting: `Awaiting Payment`, `pending` colour; order screen, print: "Awaiting bank transfer", COD "Payment on delivery" (`commerce/cash-on-delivery-unpaid-state.md`).
- An order on the customer's ERP account (`orders.erp_on_account = 1`) is one too; the auto-cancel sweep skips it: docs/memory/erp/erp-credit-limit-and-on-account.md.

## Who records the payment?
- `pg_order_mark_paid(int $order_id, int $user_id): bool`: `UPDATE orders SET paid_at = time() WHERE id = ? AND paid_at = 0` (a second click is a no-op; logged when a row changed). The line is `pg_order_paid_log_text()`, through `lang()`: "Order (#…) was marked paid.", "… automatically." on a system path (`$user_id = 0`); who did it is the log's user column (#941).
- A recorded payment is the `order_paid` moment of the automatic invoice (`pg_erp_auto_invoice()`): docs/memory/erp/erp-auto-invoice.md.
- Caller `view_order.php` `submit_mark_paid` (shared `validate_token_field()` + the `pg_order_awaiting_payment` gate; button in `#button_bar` with its own form, only while waiting).
- `erp_invoice_refresh_paid()` (`includes/erp/settlement.php`) calls the same function when the invoice becomes `paid` and the order is `Offline Payment` (inside the receipt's transaction) and fills the invoice's empty `payment_date` with the closing receipt's `doc_date`: the ERP receipt is the confirmed payment moment of a transfer.

## When does a paid order wait for its payment again?
- When its ERP invoice stops being paid, or staff take Payment Received back: `erp-order-waits-again.md` (#17597).

## How are unpaid transfer orders auto-cancelled?
- Never an order placed before the first recorded payment: `erp-transfer-cancel-limit.md`. After a job gap: `erp-transfer-cancel-after-gap.md`.
- `job.php`, after the abandoned-order block. Active when `ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS > 0` (`config.ecommerce_offline_payment_cancel_days`; Settings → Commerce, offline payment row, 0–255).
- Selects orders with `order_date` past the threshold, `paid_at = 0`, `status = 'complete'`, `COALESCE(erp_invoice_id,0) = 0`; cancels in batches of 50 with `process_order_cancellation($id, $reason, true, 0, false)` after asking the query again for that order. What it leaves out: `commerce/offline-payment-hunt.md`.
- An invoiced order is left to the accountant; a shipped one (a parcel with a number, or a line marked shipped without one) is left out by the query, `pg_offline_payment_cancel_sql()`, as the admin flag skips the function's own shipping gate.
- Reason `Cancelled automatically: bank transfer not received within {var:1} days.` goes to `cancellation_reason`.

## Where is the cancel reason shown?
- `view_order.php` under the status row (with the `cancelled_at` date) and in the customer timeline (`widgets.php`, "Cancelled — reason").
- The timeline's "Ödeme Alındı" event reads `paid_at > 0`; old orders keep the `transaction_id` → `order_date` proxy.

Related: docs/memory/commerce/order-payment-method-normalization.md
