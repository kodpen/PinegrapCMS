---
name: bug-hunt-areas-order-view-forms
description: Bug hunt of the order view's cancel and return form parts (2026-12-06, #14094): who is offered the cancel form, the old token, send_to carets, label pairing; what read clean and left
module: widgets_parts_forms
---

## What was the area?
- Given by a coordinator on 2026-12-06: `includes/fn/widgets_parts_forms.php`, the cancel form, the return request form and a return's moves ([[widget-default-parts-order-forms]]), with their call site in the order view (`includes/fn/widgets.php`) and the endpoints `cancel_order.php` and `order_return.php` read for what they accept.

## What did it fix? (#14094, tests/order_view_forms_hunt_test.php)
- A guest who had just ordered, and the receipt e-mail, were offered the cancel form, which `cancel_order.php` refuses for anybody but the signed-in owner (an error page). `can_cancel` is now `pg_sw_order_view_can_cancel()`: setting, owner, not the e-mail, a status the cancel may move; the shipped gate stays after it.
- The old `__cancel_form` token, inside a longer text that no `can_cancel` binding hides, showed the form on a cancelled or shipped order: it is '' while no cancel is offered.
- The send_to field of every form was the address with its carets left: a `^^token^^` in it was filled or swept, and the form sent the customer elsewhere. `pg_sw_form_send_to_field()` writes them as `&#94;`.
- `pg_sw_form_label_for()` gave every label the first control among its siblings: a design that unwrapped the return form's reason and note pointed both labels at the reason and left the help line without its id.

## What read clean?
- Parity of the parts with `_eo_render_cancel_order_form()`, `pg_return_form_html()` and `pg_return_actions_html()`: words, classes, names, hidden fields, limits (cancel reason 500, note `PG_RETURN_NOTE_MAX`, tracking 100, quantity 0..left step 1).
- The restored button, reason and quantity cell; a design's own name, type, id or onsubmit replaced; row ids suffixed with their `for` and `aria-describedby`; gift card and "Already in a return" lines; one form per delivery with something left.
- Rights: both endpoints check the owner by `orders.user_id`; returns are read only for the owner and never in the e-mail.

## What was left?
- `cancel_order.php` redirects with `cancelled=err` or `notfound` (a status refused in a race, a missing order) and the order view shows no notice for them, only for `1`, `already` and `shipped`.
- A design that deletes the whole products list of the return form, or the note's help line, keeps a form that cannot ask for anything, or an `aria-describedby` naming no element; nothing restores them.
- A layout that places the cancel form twice repeats the reason box's id.
