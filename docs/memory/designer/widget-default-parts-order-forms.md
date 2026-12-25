---
name: widget-default-parts-order-forms
description: The order view's cancel form, return request form and each return's moves as parts with controls (W16): bindings the system wires, lists, restored controls
module: widgets_parts_forms
---

## What do the parts draw?
- Cancel (`pg_sw_part_order_cancel_form()`, editor `_sdPartOrderCancelForm()`): `form.pg-ov-cancel-form` (`_bindings.action` `order_cancel_form`): the refund warning `div.alert.alert-warning.small.mb-3` (`eo_visible_if cancel_needs_refund`: [[customer-cancel-refund-sentence]]; its card money twin too), `div.mb-3` with the label and a textarea bound `value: cancel_reason` (rows 2, the placeholder's words), the `button.btn.btn-outline-danger` bound `action: order_cancel_submit`.
- Return request (`pg_sw_part_order_return_form()`, `_sdPartOrderReturnForm()`): an `order.return_deliveries` list of `form.pg-ov-return-form.mb-4` (`order_return_form`): sentences ([[sentence-with-values]]) "Sent to {var:1}" (`__return_delivery_several`) and "You can ask to return these items until {var:1}." (`__return_delivery_deadline`), who pays for sending back (`__return_delivery_shipping`), the products table.
- Then the reason select (`return_reason`), the note textarea (`return_note`) with its help line, the button (`order_return_submit`).
- Its products table: an `order.return_delivery_lines` list of `tr` (name, ordered, a quantity box bound `return_qty` when `__return_item_left gt 0`; "Gift cards cannot be returned" when `__return_item_gift_card` is set; else "Already in a return" (`__return_item_left eq 0`, `show_if_2` gift card empty); the system puts `__return_item_none` ("Not sent yet") beside it).
- A return's moves (`pg_sw_part_order_return_moves()`, `_sdPartOrderReturnMoves()`), in each `order.returns` row: `form.mt-2` (`order_return_shipped_form`, shown by `__return_can_mark_sent`) with the label and an `input-group input-group-sm` of the box bound `return_tracking` and "I have sent it"; `form.mt-2` (`order_return_withdraw_form`, `__return_can_withdraw`) with "Withdraw the request". Both buttons bound `order_return_submit`.
- `__return_item_gift_card` is '1' from the line's `gift_card` (`pg_return_customer_view()`) (#10681).
- Words, classes, names and hidden fields as `_eo_render_cancel_order_form()` and `pg_return_form_html()` (classic page).

## Who owns what?
- Owner (2026-10-27): every part is designable; the system owns what a control sends and whether it is required ([[widget-designability-decisions-2]]).
- `pg_sw_order_cancel_wire()` / `pg_sw_order_return_form_wire()` (`includes/fn/widgets_parts_forms.php`), called by the order view after the visibility pass: the form gets action, method and its hidden fields as a first `custom_html` child (token, order_id, send_to; the return form also action=request and ship_to_id `^^__return_delivery_id^^`, a move action=shipped or withdraw and return_id `^^__return_id^^`); the cancel form also `data-pg-confirm-msg` and `onsubmit` confirm.
- Controls get name, id, limits (`cancellation_reason` 500; `qty[<item>]` 0..left, step 1; `reason` required with `__return_reason_options_html`; `note` PG_RETURN_NOTE_MAX with `aria-describedby` to its help line; `tracking_number` 100, autocomplete off). A label beside gets `for`, also for a box inside an input group ([[widget-default-parts-order-forms-labels]]); a design's own `aria-label` on the quantity box stays.
- Comes back when deleted: every form's button, the reason, the quantity box, into its cell ([[order-view-forms-hunt]]). The note and the cancel reason stay deleted.
- `pg_sw_uniquify_row_ids()` suffixes `aria-describedby` too.

## How does an old layout get them?
- A node bound to `__cancel_form`, `__return_form` or `__return_actions_html` becomes the part's host (`pg_sw_default_part_tokens()`); the returns card added after an order view holds the return form part, placed also by an `order.return_deliveries` list. The starter builds both parts. The server still fills `__cancel_form` and `__return_form` for a token inside a longer text.

## What is left?
- A browser round (cancel, rejected, sent, withdraw) is owed.
