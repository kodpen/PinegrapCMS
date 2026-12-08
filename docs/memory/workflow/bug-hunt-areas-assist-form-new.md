---
name: bug-hunt-areas-assist-form-new
description: Second bug hunt of the assistant job's "Creating forms and fields" area (form_new, propose_form, the new form's drawer): what was read, fixed and left
---

## What did the hunt read?
- `includes/workspace/assist_form_new.php` and its test, with the parts it calls: `ws_change_value()` and `ws_change_check()` (changes.php), `pg_cf_write_form_settings()`, `pg_cf_reconcile_page_form()`, `pg_cf_clean_field_name()`, `_pg_cf_controls()`, the form block's confirmation output (`widgets.php`).
- Read clean: every type of `ws_assist_fn_types()` built by `ws_assist_fn_tree()` reads back with its label, name, required and choices, `&` and quotes included; the notify address turns the administrator e-mail on (`administrator_email` 1); the e-mail is checked by `validate_email_address()`; the form name is not taken over by the shared block's name.

## What was fixed?
- A message after sending holding `<` or `>` was stored as is, and the form block prints the confirmation as markup (also on `?<page>_confirmation=true`), so a job applying at once could put a script on the site. propose_form refuses it (`on_submit.message: the message cannot hold < or >.`), and `ws_assist_fn_check()` refuses it on propose, edit and apply ("The message after sending cannot hold < or >.").
- The card line of a one-field form read "1 fields": `ws_assist_fn_show()` says "1 field", as the drawer does.
- An undone new form's drawer said "made as a draft" and offered "Open the page" for a page in the Recycle Bin; it now says "Undone" and has no link.

## What was left, and why?
- The same "made as a draft" and link after undo in the new page and new record drawers (`assist_page_new.php`, `assist_record_new.php`): outside this area, written as `bug` issue #14514.
- The message keeps no line breaks on the site (printed as markup); a plain-text-to-markup write would change what undo reads back. Small, left.
- Labels longer than 100 characters that agree in their first 100 make one field name and are refused as the same label; rare, left.
