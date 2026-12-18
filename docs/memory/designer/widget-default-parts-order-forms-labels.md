---
name: widget-default-parts-order-forms-labels
description: The order view's form parts: which control a label and a help line name (pg_sw_form_label_for()), and the send_to field with its carets written as entities (#14094)
module: widgets_parts_forms
---

## Which control does a label name?
- `pg_sw_form_label_for($node, $values)` runs on each node after its children are wired: a `label` without `for` names the first control bound to one of `$values` after it among its siblings (or inside a sibling's input group), else the last one before it.
- A `.form-text` sibling without an id takes the `aria-describedby` id of the bound control before it, once.
- Symptom fixed (#14094): every label took the first control, so a design that unwrapped the return form's reason and note pointed both labels at the reason and left the help line without its id.

## How is the page to come back to written?
- `pg_sw_form_send_to_field($send_to)` writes the hidden `send_to` of the cancel form, the return request form and a return's moves: escaped once, carets as `&#94;`.
- Why (#14094): send_to is the visitor's address; a `^^token^^` in it was filled by the row values or cut out by the sweep, and after sending the customer landed elsewhere. The comments, filter and fill code write visitor text the same way.

- The order view passes the page's address without cancel_order.php's `cancelled=` flag (`pg_sw_order_view_send_to()`), so a form sent after a cancel answer does not show that answer again ([[order-view-forms-hunt]]).

Related: designer/widget-default-parts-order-forms.md
