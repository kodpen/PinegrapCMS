---
name: order-cancel-shipping-gate
description: Who the shipping gate blocks on order cancel (customer only, by tracking code), why ship_date is ignored, USER_MANAGE_ECOMMERCE check, validate_user id key.
---

## Who is blocked by the shipping gate?
- Admin/operator is NEVER blocked: they have context the code lacks (customer called, parcel returned, duplicate order). In `process_order_cancellation()` the gate is wrapped in `!$is_admin`.
- For a customer's goods the gate is a tracking number (what else closes an order for them: docs/memory/commerce/customer-cancel-nothing-given.md). Criterion `_order_has_shipped()`: a `shipping_tracking_numbers` row of the order with a non-empty `number`.
- `orders.tracking_code` is never read: it is the campaign code the visitor arrived with (`get_tracking_code()`), not a parcel; it was read until 2026.4.4.
- `$is_admin` is now load-bearing: besides the log note it bypasses the shipping gate. NEVER pass `true` from a visitor-facing path without verifying the role.

## Why is `ship_date` deliberately ignored?
- Many installs fill it at order time as the PLANNED ship date; the old rule that looked at it closed cancellation for customers on orders that had not left the building.
- The ERP bridge reads it only beside a record that the goods left (`erp/erp-shipment-date-from-facts.md`). A planned date never becomes the invoice ship date.

## How is "operator" decided in `cancel_order.php`?
- "Operator" does not mean role 0. `cancel_order.php` checks the `USER_MANAGE_ECOMMERCE` constant (= `validate_ecommerce_access()` rule: role < 3, or role-3 user with the `manage_ecommerce` flag). It used to check `USER_ROLE === 0`.
- Why: `view_orders.php` admits Manager and Designer too; their per-row İptal fell into the customer branch and was rejected as "not the owner of this order" while bulk cancel on the same screen worked (`edit_orders.php` passes `true` unconditionally). Same screen, same user, two answers.

## Which key does `validate_user()` return?
- `validate_user()` returns the PK under the key `id`, NOT `user_id`. (`user_id` is the raw column name; `api.php` and `includes/api/auth.php` of the external API use that name.)
- Reading the wrong key wrote `cancelled_by = 0`, which reports read as "customer cancelled it themselves".

## When does the order view widget offer the cancel form?
- `can_cancel` mirrors `process_order_cancellation()`: cancel allowed by the site, not already cancelled, `pg_order_status_move($status, 'cancelled') !== 'refuse'` (a basket, `incomplete`, is refused), and `pg_customer_order_cancel_answer()` says yes. The status check was missing, so an incomplete basket showed a form `cancel_order.php` refused.

Related: docs/memory/commerce/order-cancellation-flow.md
