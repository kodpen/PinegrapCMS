---
name: cash-on-delivery-unpaid-state
description: An unpaid cash-on-delivery order reads "Payment on delivery" (order screen, printed order) and is left out of the unpaid bank transfer cancel sweep [decision]
module: cash_on_delivery
---

## What does an unpaid COD order show?
- The order screen's payment state (`pg_order_view_states()`, `includes/fn/order_view.php`) and the printed order's status note (`print_order.php`) read one function, `pg_order_offline_unpaid_label($order, $event_on = null)` in `includes/fn/cash_on_delivery.php`: "Payment on arrival" for a booking's deposit (`pg_order_paid_on_arrival()`), "Payment on delivery" when `pg_order_is_cod()`, else "Awaiting bank transfer"; amber on the screen.
- The order list's "Awaiting payment" badge and the `awaiting_transfer` filter keep COD orders: payment is still awaited. The filter is called "Awaiting payment" while the event is on (`pg_order_page_list_awaiting_label()`).
- Payment Received asks for the amount collected on delivery, not for a bank transfer (`pg_order_part_payment_question()`).

## Is a COD order cancelled by the unpaid transfer sweep?
- No. `pg_offline_payment_cancel_sql($cancel_before, $on_account, $limit, $cod_event_on)` (`includes/fn/ecommerce.php`) adds `AND NOT pg_order_is_cod_sql(true, $on_account)` to its WHERE when the event is on; `job.php` passes `pg_cod_event_on()`. Never skip them after the bulk read: skipped rows fill the 50-row batch and later orders are never reached (the shipped-order fault).
- While `cod_code` is on the sweep cancels only orders that hand no goods over (#19405). Site Settings › Ecommerce says so under "Cancel unpaid bank transfer orders after".
- Architect (2026-12-19, agent channel message 4394): COD orders leave the sweep and read "Payment on delivery". The sweep cancels because the transfer did not arrive; a COD order expects no transfer, and an unshipped one is the shop's delay, not the customer's.

## Where is it tested?
- `tests/cod_status_and_cancel_test.php`.

Related: docs/memory/commerce/cash-on-delivery.md, docs/memory/erp/erp-awaiting-transfer-orders.md, docs/memory/platform/sms-codes.md
