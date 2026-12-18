---
name: order-view-forms-hunt
description: Bug hunt of the order view's cancel and return request forms (2026-12-18): a deleted quantity box, the stale cancel notice, a failed cancel left silent; what read clean, what was left
module: widgets_parts_forms
---

## What was read?
- `includes/fn/widgets_parts_forms.php` (cancel form, return request form, a return's moves, label and help line wiring, send_to), the order view's door in `includes/fn/widgets.php` (who is offered the cancel form, the flags, the form context), `cancel_order.php`, `order_return.php`, `_eo_render_cancel_status_alert()`.
- Tests: `tests/widget_default_parts_order_forms_test.php`, `tests/order_view_forms_hunt_test.php`.

## What was fixed?
- A designer who deleted only the Quantity box from the "To return" cell got a whole second cell back: each delivery line had four cells under three headings and "Already in a return" twice. The box now goes back into the cell that holds the "Gift cards cannot be returned" / "Already in a return" words (`pg_sw_order_return_qty_cell_at()`); the whole cell comes back only when that cell is gone too.
- After a refused cancel (`?cancelled=shipped`) the page address kept the flag, and every form on it (return request, I have sent it, Withdraw) came back to it: the customer saw the cancel notice again beside the return answer. The order view gives its forms the address without `cancelled=` (`pg_sw_order_view_send_to()`); an address without the flag is left byte for byte.
- `cancel_order.php` answers `cancelled=err` or `notfound` when it cannot cancel, but `__cancel_status` drew nothing for them: the customer pressed Cancel Order, confirmed, and saw the same page with no word. It now says "The order could not be cancelled." in a red alert.
- Tests: `tests/order_view_forms_hunt_test.php`.

## What read clean?
- Who is offered the cancel form: the signed-in owner on the site, the setting on, a status the cancel may move, no tracking code while ECOMMERCE_ORDER_CANCEL_UNTIL_SHIPPED is on (a partly shipped order too); the server's gate is the same `_order_has_shipped()`.
- The cancel reason: empty is fine, 500 characters in the box and `mb_substr(…, 0, 500)` on the server, so Turkish letters are never cut in half. A second send answers `already`.
- The return form's controls, limits, required reason, restored reason and buttons, label `for` and help line ids, send_to carets, the hidden fields per delivery and per return.
- `order_return.php`: owner check, the hourly limit, the repeat of the same form, the answers through the widget's messages node.

## What was left, and why?
- A refused return request (no reason, "Another reason" without a note, nothing chosen) comes back to an empty form: quantities, reason and note are lost. Keeping them needs the liveform's values read into the widget's rows; bigger than a hunt fix.
- A cancel reason box a designer moved outside the cancel form still gets its name but is not sent with the form; the designer's own move, the button still cancels.
- No sandbox or browser run: the faults were found and fixed in the tree builders, unit tests only.

Related: designer/widget-default-parts-order-forms.md, designer/widget-default-parts-order-forms-labels.md
