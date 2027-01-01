---
name: order-cancellation-config
description: The customer's cancel switch on Site Settings, the other cancel defines, cancel_order.php, order_view cancel tokens and flags, cancel and refund columns, e-mail and driver refund gates
---

## Where is a customer's own cancel switched on?
- Site Settings › E-Commerce › Store, "Customers can cancel an order that has not shipped": `config_text` row `customer_order_cancel`, read by `pg_customer_cancel_on()`, off until switched on. `ECOMMERCE_ORDER_CANCEL_ALLOWED` is read by migration step 11.0.381 alone ([[order-returns-customer]]).

## Which config defines control the rest? (data/config.php)
- `ECOMMERCE_ORDER_CANCEL_UNTIL_SHIPPED` (bool, default `true`): `false` lets the customer cancel goods that have left the shop, wait in a closed parcel for pickup or whose proof is approved; the other reasons stand (docs/memory/commerce/customer-cancel-nothing-given.md).
- `ECOMMERCE_CANCEL_EMAIL_NOTIFICATION` (bool, default `true`): customer email on cancel.
- `ECOMMERCE_ORDER_CANCEL_AUTO_REFUND` (bool, default `false`): opt-in Iyzipay auto-refund.

## Which endpoint and order_view tokens are there?
- `cancel_order.php`: CSRF + ownership check + status update. Refund is manual (gateway dashboard); a REFUND ACTION REQUIRED log entry is left.
- Tokens: `__cancel_form` (pre-built form: CSRF + order_id + reason + submit + refund warning), `__cancel_status` (why the order may not be cancelled any more, or the notice of the `?cancelled=1|shipped|closed|already` flash).
- Visibility flags (auto-wired in order_view default tree): `can_cancel` (`pg_sw_order_view_can_cancel()`: the switch on, the signed-in owner on the site (no guest who has just ordered, no receipt e-mail, as cancel_order.php refuses them; #14094), a status the cancel may move, and nothing of the order handed over, used or begun; `__cancel_form` is '' while it is false), `is_cancelled`, `cancel_flash_success` / `cancel_flash_shipped` / `cancel_flash_already`.

## Which columns were added?
- 2026.1.26 `orders`: `cancelled_at INT(10) UNSIGNED`, `cancelled_by INT(10) UNSIGNED`, `cancellation_reason VARCHAR(500)`.
- 2026.1.27 `orders` (defensive `SHOW COLUMNS` probe `_orders_has_refund_columns()`): `refund_status ENUM('', 'pending', 'refunded', 'failed', 'manual_required')`, `refunded_at INT(10) UNSIGNED NULL`, `refund_reference VARCHAR(255)` (gateway transaction ID).

## When is the customer e-mailed? (inside `process_order_cancellation`, defensive try/catch)
- Gated by `ECOMMERCE_CANCEL_EMAIL_NOTIFICATION` and the caller's `$ask['mail']`. HTML mail to the customer's `billing_email_address` via the `email()` helper (Turkish text: `Order Cancelled`, `Cancellation reason`, refund note, card parts: `order-cancel-card-parts.md`).
- Silently skipped when `EMAIL_ADDRESS` is missing or `billing_email_address` is empty.
- Never for a marketplace order (`orders.type` `marketplace`, `pg_order_cancellation_mails_customer()`), whichever path cancels it (panel, bulk, API, Workspace, marketplace sync): the marketplace tells its own buyer and the address is its relay (PR #1459, `marketplace-order-status-sync.md`).

## When is the money given back automatically? (opt-in)
- When `ECOMMERCE_ORDER_CANCEL_AUTO_REFUND` is true (or the caller forces it): the payment method's driver voids the payment (`pg_payment_call(…, 'cancel', …)`) and the result is written to `orders.refund_status` (`commerce/payment-refunds.md`). Not for a customer's own cancel that rests on something gone (docs/memory/commerce/customer-cancel-nothing-given.md).
- A failed cancel does NOT roll back the cancellation: it is logged and the operator refunds manually.
- Tried only when the order's driver can cancel (`pg_payment_cancel_driver()`: the driver that took the payment, `payment-provider-of-order.md`; `Pay With Iyzico` → its own) AND `transaction_id` is set AND `total > 0`.

Related: docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/payment-refunds.md
