---
name: submitted-forms-quick-edit-hunt
description: Bug hunt of the Submitted Forms list's quick edit (includes/fn/submitted_form_list_edit.php), 2026-12-19, #17012: what was fixed, what read clean, what was left
module: submitted_form_list_edit
---

## Which area and files?
- The quick edit of Submitted Forms (Status, Form Editor): `includes/fn/submitted_form_list_edit.php`, its cells in `includes/fn/submitted_form_list.php`, the request in `view_submitted_forms.php`, held against Edit Submitted Form (`edit_submitted_form.php`).

## What was fixed (#17012)?
- Status Complete on the list opened no translation job; the screen's Complete and the designer's Publish do (owner decision 2026-11-09, `workflow/decisions-made-product-38.md`). It now calls `pg_tr_records_saved()` after the write.
- A record whose required upload's file was deleted from Files could be completed on the list; the screen refuses it. The stored values read the file through `files` (`pg_submitted_form_quick_stored_fields()`).
- A required field without a label was refused as "A required field is empty." without naming it; it is named by its field name, as the screen does (`pg_submitted_form_field_caption()`).
- The same form editor typed in another case ("Ed" for "ed") wrote a revision, a log line and Last Modified for nothing (`pg_submitted_form_quick_changed()`).
- Completing a record in a view that holds only incomplete records drew a bare "Complete" in the cell, without the pills and the Answered pill (`pg_submitted_form_list_status_html()`, shared with the row).

## What read clean?
- Rights: the request gate (role below User or Manage Forms) and the folder check for role 3, as the screen's manager rule; CSRF token checked by `pg_list_edit_request()` before any read; Status refuses a value outside Complete and Incomplete (`pg_list_edit_parse()`), Form Editor is limited to 100 characters.
- Escaping: the Form Editor cell is `h()`; a refusal is shown with `textContent` (toast), so the label is not escaped twice.
- The write: the column, `last_modified_user_id` and time, the revision before and after, the log; Complete sends the e-mails, auto campaigns and the application entry through the shared `pg_submitted_form_completed_actions()`.
- A form with no fields: `db_items()` answers an empty array, so the required check passes without warnings.
- The chooser's counts count every record whatever its status, so a status change leaves them right. Delete Selected reads the selection with the list's query and rights (`submitted-form-writes-hunt.md`).

## What was left?
- A row the filter no longer holds keeps its old Last Modified cell until the list is drawn again; looks only.
- A form editor whose user was deleted shows an empty cell; the stale id stays until the screen or the list sets one.

Tests: `tests/submitted_forms_quick_edit_hunt_test.php`.

Related: docs/memory/ui/list-table-quick-edit-submitted-forms.md, docs/memory/core/content-translation-record-save-jobs.md
