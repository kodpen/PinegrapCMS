---
name: assistant-reach-census-order
description: Census AR2, order: View Order buttons no kind has (refund, Mark as paid, ship dates and carriers of every address, delete, ERP and Paraşüt documents) and their functions
---

## What does the order kind already change?
- `order`: status (to cancelled through `process_order_cancellation()` with the reason, back through `pg_order_restore_cancelled()`, a move refused by `pg_order_status_move()`), notes, PO number, two custom fields, and the tracking numbers of the order's one shipping address through `update_order()`. Action `ship`: Mark as shipped for one address (AR7).

## What does the screen do that no kind does?
- The screen has no form of fields: each button posts its own action (`view_order.php`, from the `submit_*` checks near the end of the file).
- Refund (`submit_payment_refund`): the amount or chosen lines (`erp_order_refund_lines()`, `erp_order_refund_amount()`), under `pg_payment_refund_lock_name()`, sent to the payment method by `pg_payment_call($driver, 'refund', …)`; reward points and referral follow.
- Mark as paid (`submit_mark_paid`): `pg_order_record_payment()`.
- Mark as refunded on a cancelled order (`submit_mark_refunded`): "I refunded it another way" (`pg_order_refund_mark_processed()`), or store credit by `pg_credit_refund_cancelled_order()`.
- Cancel's "Put the stock back" switch: `pg_order_cancel_stock_asked()`, passed to `process_order_cancellation()`; the kind's cancel takes the default.
- Mark as shipped for one address (`submit_mark_shipped`): `pg_order_ship_mark_read()`, `pg_order_ship_mark_request()`, then `update_order()`. The kind's `ship` action writes it the same way (`workspace-order-ship-change.md`).
- Shipping save (`submit_save`) for every address: ship and delivery dates (`pg_order_ship_date_parse()`), a carrier for each tracking number (`pg_shipment_rows()`), shipped quantities by line (`shipped_quantity`), all through `update_order()`. The kind writes tracking numbers of one address only.
- Delete (`submit_delete`): `delete_order()` (`delete_order.php`).
- Documents: the invoice (posts to `add_erp_invoice.php`), Issue the Delivery Note (`add_erp_waybill.php`), a return (`add_erp_return.php`), the shipping label (`shipment_label.php`), and Paraşüt's invoice and e-irsaliye (`parasut_action`, refused by `parasut_order_status_refusal()`). The ERP's own are actions of the kind (`assistant-chain-order-documents.md`); Paraşüt's and the label are not.

## What does this mean for a step?
- Each action has one function already, so an order's reach grows by actions of the kind (as `erp_quote` has `invoice`), not by fields. Money leaving the shop (refund, store credit) and deleting are a risk tier question for the architect (`workspace/agent-risk-tiers.md`).

Related: docs/memory/workspace/assistant-reach-census.md
