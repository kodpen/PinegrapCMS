---
name: form-fields-list-hunt
description: The bug hunt of a form's Fields screen (view_fields.php, delete_fields.php, field_list.php, 2026-12-19): three faults fixed, what was read clean, what was left
module: field_list
---

## Which area was hunted?
- The Fields screen of a custom form, a custom shipping or billing form, a product form and a variant set's form template: the list (`view_fields.php`, `includes/fn/field_list.php`), its in-place edits and Delete Selected (`delete_fields.php`). Create Field and Edit Field were hunted in `form-field-form-hunt.md`.

## What was fixed?
- A value changed on the list (name, label, required, RSS element, Office Use Only) skipped two things Edit Field's Save does. A page that draws its own layout file now gets the warning "You might need to edit the custom layout now…" as the list's notice (toast), and a page form goes to translate on save (`pg_tr_owner_auto_saved('form', …)`). The warning is collected by `pg_field_list_warnings()`, since `pg_field_form_layout_warning()` writes to a liveform.
- Delete Selected reads its ids with `pg_field_list_selected_ids()`: each whole number above zero once. A field id posted twice was deleted once and then reported as "not a field of this form"; an entry sent as an array reached the query as "Array" with a PHP warning.
- Delete Selected on a page deleted while its list was open stops with "Sorry, the page could not be found." (404) before it reads the row; it printed three PHP warnings first.
- Tests: `tests/form_fields_list_hunt_test.php`.

## What was read clean?
- The access checks: page forms ask `validate_area_access($user, 'user')` and `check_edit_access()` of the page's folder; product forms and templates ask `validate_ecommerce_access()`. Each deleted field is looked up on the form named (`pg_field_form_filter()`), so a field of another page or product is never deleted; a designer form's field is refused.
- The CSRF token on Delete Selected (`validate_token_field()` first) and on in-place edits (`pg_list_edit_request()`, `hash_equals`).
- A page with no form, a designer form and a missing product or variant set; a list with no fields (no warnings); escaping of name, label, information text (sanitized rich text), type and RSS label; the signed-field lock on delete.
- The list has no reorder of its own: Position is shown 1..n from `sort_order, id`; a field's place changes on Edit Field. A delete leaves gaps in `sort_order`, which the order and Position ignore.

## What was left?
- A deleted field stays named by other fields' trigger choices (`form_field_options.target_form_field_id`) and by form settings that store a field id; the readers join or look it up and find nothing, so nothing shows wrong. Shared with Edit Field's Delete and the designer reconcile; not changed here.

## What was not run?
- No database or browser: unit tests of the pure parts and source pins. The Fields screen draws nothing new; the notice is the list's existing toast.

Related: docs/memory/ui/list-table-region-lists.md, docs/memory/ui/form-fields-list-screen.md, docs/memory/ui/form-field-form-hunt.md
