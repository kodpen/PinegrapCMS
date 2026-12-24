---
name: workspace-flows-assist-form-new
description: Creating forms area of the assistant box: kind form_new (a draft page holding one Custom Form block), tool propose_form, its checks, who applies, undo while no record, the new form's drawer
---

## Where is it?
- `includes/workspace/assist_form_new.php` (prefix `ws_assist_fn_`, plus the writer `ws_change_write_form_new()`), loaded by `assist_areas.php`; tests `tests/workspace_flow_assist_form_new_test.php`. Picture `diff-form`. Area `form_new` "Creating forms and fields", action `create`.

## What is a new form?
- Architect (2026-12-06, agent channel message 781): a form is a page of a visual design holding a Custom Form block, as the Forms screen's "New form" makes it. Not a classic Custom Form page (no `page_type` 'custom form'), nor made only with AB26's page.
- Apply: a draft page of the design the "New form" chooser offers first (`pg_designer_design_targets(0)['default']`), titled with the form's name, address from it (`ws_assist_fn_address()`, `-2`… when taken), top folder on publish, in the design's frame.
- Its block row (`regionType` custom_form, `form_source` page) holds the fields' design elements, built by the converter of "Convert to design elements" (`ws_assist_fn_tree()`, `pg_layout_form_convert()` from no layout, then a Submit button).
- The design save (`pg_designer_save_page()`) writes the page, the form's sync (`pg_cf_reconcile_page_form()`) the form with `form_name`, `confirmation_message`, `notify_email`. No SQL of its own on the form tables.
- With no visual design the tool and the apply refuse with a line, nothing is made.
- The change's `record_id` is the page id once made: AB26 shows the form on its draft by the block's existing-form source, by that page.

## What does the kind hold?
- `form_new` (tag `page`, table `page`): `name` (text 100, required), `fields` (value kind `form_fields`, ≤50 fields, ≤50 choices), `message`, `notify_email`. Each field is read back from the made form (`ws_assist_fn_record_of()`: `__fn_name`, `__fn_fields`, `__fn_message`, `__fn_notify`, `__fn_records`), so undo finds it as made or is stale.
- `ws_assist_fn_fields()`: label (≤255, no `<` `>`), a type of `ws_assist_fn_types()` (the form editor's types without information and file upload), names unique as the database compares them, choices only and always for pick list, radio button, check box. A check box of several choices is never required: the block requires a lone box only.
- `ws_change_check()`: fields given, a message with no `<` `>` (printed as markup; propose_form names it `on_submit.message`), no other form of that name, a design there.

## Who applies, how is it undone?
- A full designer (`pg_designer_is_full()`, roles 0-1); a made page's folder must be theirs to edit.
- `create_reversible`: tier 2, so a box at "Applies" makes it at once. Undo bins the page (`pg_recycle_page()`) while the form has no record; with one it is refused ("This form has records, so it is not deleted from here."). A delete of the kind is tier 3 and refused the same way.

## What does the job call?
- `propose_form` {name, fields [{label, type, required, choices}], on_submit {message, notify_email}, reason, rule}, offered while the area may create. It checks the form, then sends each field as `propose_change` of the kind through the job's runner (gate, limit, log); the rule is logged once. One new form per job turn: a second call replaces the first.

## What does the drawer show?
- Its own drawer (`ws_assist_fn_diff()`, called from `ws_assist_diff()`): the form's name, "New form · N fields · not made yet" (then "made as a draft"), pill "New"; "Fields to make" as a table Field, Type, Mandatory (choices under the label); "Why:", "On submit:" (`ws_assist_fn_on_submit()`), where it looked, the rule; foot "Approve and make", "Edit" (name, message, address given), "Dismiss", once applied "Open the page" (the draft in the editor).
- Undone, the meta line says "Undone" and the foot has no link: the page is in the Recycle Bin. Styles `.ws-fn-*` in `backend_ws_assist.src.css`.
