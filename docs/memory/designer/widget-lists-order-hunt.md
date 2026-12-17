---
name: widget-lists-order-hunt
description: Bug hunt of the order view's lists, the receipt e-mail drawn from them and the member's order list (2026-12-17): three faults fixed, what read clean, what was left
module: widgets_lists_order
---

## What was read?
- `includes/fn/widgets_lists_order.php` (order.shipments, items, parcels, steps, item_forms, item_form_fields, item_gift_cards, the return form rows, account.orders and its total).
- The order view renderer in `includes/fn/widgets.php` (`_render_system_widget_order_view()`: who may see the order, items, parcels, the steps, the lists' read).
- `_pg_my_account_extras()` and `pg_acct_order_history_html()` in `widgets_account.php`, `order_history_view_order.php`, `get_view_order_screen_content.php` (owner check only), `pg_shipment_view()`, `pg_shipment_timeline_steps()`. Tests: `tests/widget_lists_order_test.php`, `tests/widgets_lists_order_hunt_test.php`.

## Which faults were fixed?
- The steps listed "Payment Received" on a cancelled order whose payment never settled (a payment that may pend, PayPal Checkout or a Stripe debit still processing, with paid_at 0): `pg_order_awaiting_payment()` only asks complete and exported orders, so after the cancellation the transaction reference stood in as a payment. `pg_sw_order_paid_step_ts()` asks a cancelled order as the complete one it was.
- A line's product link (`__item_url`, the item loop and order.items, the receipt e-mail too) was the bare `/<product address>`, which does not resolve: every product link of an order answered 404. It is now the product under the detail page (`pg_sw_order_item_url()`), empty for a removed or switched-off product or without a detail page, as the cart builds it.
- My Account's order history (and account.orders) sorted only by `order_date`: orders of the same second came in any order between visits. `id DESC` breaks the tie.

## What read clean?
- Access: the order is drawn only for its signed-in owner, the session that just placed it (`completed_order_id`) or the receipt e-mail it is sent for; any other id answers as a missing order. Returns and the invoice link only for the owner, never in an e-mail. The member's list reads `user_id` of the viewer (none in a Preview's sample account).
- Recipients only `complete = 1`, parcels only with a number, carrier links through `pg_shipment_view()` (the number `rawurlencode`d, a stored link cleaned); every list row is escaped once by the pass, form answers filtered or prepared, gift card messages escaped.
- Form block keys (item id × 1000 + number, at most 100 blocks) never collide; gift cards numbered within the quantity; amounts from minor units (`round()` in the order history total).
- A cancelled order's estimates are left out (`pg_sw_order_steps_settled()`), shipped and delivered steps need a record.

## What was left?
- The order view lists a line saved for later when the member opens a cart of their own (an incomplete order is shown to its owner on purpose); the classic order view does the same.
- A recipient's item count counts lines, not units.
