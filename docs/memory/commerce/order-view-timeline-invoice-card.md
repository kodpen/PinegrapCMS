---
name: order-view-timeline-invoice-card
description: Order view timeline events/sources, readonly form/gift-card blocks, masked card number, status badge stages.
---

## What does the timeline show? (the `order.steps` list, flag `has_timeline`)
- Drawn by the timeline part ([[widget-default-parts]]); an old `__timeline` binding gets it. `has_timeline` is true if at least one event has a timestamp; empty events are skipped.
| Event | Icon | Colour | Source |
|---|---|---|---|
| Sipariş Oluşturuldu | bi-receipt | primary | `orders.order_date` |
| Ödeme Alındı | bi-credit-card | success | `orders.paid_at`; `order_date` only when `paid_at` is 0 and `transaction_id` is set |
| Kargoya Verildi / Tahmini kargo | bi-truck | info | `pg_shipment_timeline_steps()`: an address with a parcel that left (`units-to-send.md`) or `shipped_quantity > 0` is shipped on their earliest `shipped_at`, else its `ship_date`; else the earliest `ship_date` as an estimate |
| Teslim Edildi / Tahmini teslim | bi-box-seam | success | the last parcel's `delivered_at` once all of the order arrived (below); until then the earliest `delivery_date` as an estimate |
| İptal Edildi | bi-x-circle | danger | `orders.cancelled_at` |
| Refunded | bi-credit-card | success | `pg_sw_order_refund_steps()`: one per refund, its amount as the note |

## Why do Shipped and Delivered need a record?
- #3454: the steps compared the estimates with today, so an unpaid order with a same-day estimate read "Shipped" right after checkout. Since #3574 an estimate stays "Estimated …" after its day too. No payment gate: a cash-on-delivery order ships before it is paid.

## When is an order with several parcels delivered?
- When all its parcels are delivered and nothing is left to ship (one address with two parcels too).
- Left to ship: a line that keeps a shipped quantity (`show_shipped_quantity`) below its own, or an address with lines and neither a parcel nor a shipped quantity. A line without a shipped quantity went with its address's parcel, so a shop that enters only tracking numbers still gets Delivered.
- Until then the step keeps its estimate, and from the first arrival `pg_shipment_delivered_note()` puts one line under it (`__step_note`): "1 of 2 parcels delivered". An e-mail draws it after a dash. Without a delivery estimate there is no step yet.

## What does a cancelled order show?
- Its checkout estimates (Estimated shipping, Estimated delivery) are left out by `pg_sw_order_steps_settled()`; a Shipped or Delivered step a record backs stays (#12872).

## Where is the printed order summary?
- `order_invoice_print.php` behind `__order_invoice_pdf_url` (flag `can_print_invoice`): `order-invoice-print.md`, `order-summary-sheet.md`.

## Which blocks are read-only, and how is the card masked?
- Readonly blocks `_pg_render_order_item_form_data_readonly()` / `_pg_render_order_item_gift_card_readonly()`; tokens `__item_form_data_html`, `__item_gift_card_html`. If the designer did not place the token, it is appended to the line end.
- Value semantics match legacy `get_submitted_product_form_content_with_form_fields()`: multiple values joined with a comma, `wysiwyg` fields are NOT escaped.
- `_pg_mask_order_card_number()`: `orders.card_number` can be already masked (starts with `*`), encrypted (>16 chars, opened by `decrypt_credit_card_number()`) or plain. Resolution order as in `get_order_receipt.php`. The BIN prefix is printed ONLY if actually available. Tokens `__card_number_masked` / `__card_type`, flags `has_card_number` / `has_card_type`.

## Which status badge classes are used?
- `_pg_order_status_stage()` reduces status to 6 stages (complete / pending / shipped / cancelled / refunded / default), token `__order_status_stage`; the status badge part draws one badge per stage, its classes from cfg `status_class_<stage>` or `_pg_order_status_badge_class()`'s defaults when the part is made ([[widget-default-parts]]). JS twin `SD_OV_STATUS_CLASS_DEFAULTS`: update in lockstep.

Related: docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/order-invoice-print.md
