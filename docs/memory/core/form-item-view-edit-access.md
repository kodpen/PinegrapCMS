---
name: form-item-view-edit-access
description: Who may edit or delete a submitted form from a site's form item view page: the page must be one the person may open, then its own settings (pg_submitted_form_item_view_edit_refusal())
---

## Who may edit a record from a form item view page?
- Someone who does not manage the form (role above Manager, without Manage Forms and edit access to the form's folder) posts to `edit_submitted_form.php` with `form_item_view_page_id`.
- `pg_submitted_form_item_view_edit_refusal()` (`includes/forms/submitted_form_form.php`, pure) decides: the page must be a form item view of this record's form ('mismatch'), and `check_view_access()` of its folder must let the person open it ('denied').
- A page with submitter security edits only a record it shows the person (`pg_submitted_form_item_view_sees_record()`, the rule the page itself asks): before, a member could edit or delete any record of such a page set editable by registered users.
- Then any signed-in user when the page is set editable by registered users; otherwise the submitter of an incomplete record, the submitter when the page lets submitters edit, and the record's form editor.
- Whoever edits a record on the site's page is not asked about its sender when they change the address; staff are, on Edit Submitted Form ([[record-address-change-sender]]).
- While the form is switched off a page's edit rights change no sent answer ('closed'), a Form Editor goes on: `form-item-view-closed-form.md`.
- Delete follows the same gate; a form editor still edits but never deletes.
- After a delete they go to the list the address names (`send_to`, a classic list's links carry it), else to a page listing the form's records on this item page that they may open, their own list first (`pg_submitted_form_deleted_list_page()`), else to the home page; never to the panel.

## What did the folder check fix?
- Before, only the page's settings were read: a signed-in member could post the id of a form item view page in a private folder they cannot open, set editable by registered users, and edit or delete every record of its form. A page in the Recycle Bin is private too (`core/recycle-bin-offline.md`).
- `get_form_item_view.php` draws the Edit link only on a page the visitor opened, so nobody using the site as drawn sees a change.

## Which values does such an edit refuse?
- What the site form refuses, with its sentences: a text box, text area (not rich text) or e-mail address over the field's maximum length, a value not matching the field's pattern (its own message, else "Please enter a valid value for …"), a pick list, radio or check box value outside its options.
- `pg_submitted_form_check_site_rules()` (`includes/forms/submitted_form_form.php`, pure) runs after `pg_submitted_form_check_field()` only when `$submitted_forms_manager` is false; it calls `pg_cf_max_length_error()`, `pg_cf_pattern_error()` and `pg_cf_option_value_error()`, which `custom_form.php` calls too.
- A value equal to the stored one (`pg_submitted_form_stored_values()`) skips the length and pattern checks, and stored values count as options, so a record saved before a limit, pattern or option change still saves.
- Reference, product and page fields are held by `pg_coll_check_field()` instead. A forms manager's edit is not held, as with the visitor rules (`designer/custom-form-field-rules.md`).
- "Not before today" and "Require this field if" hold it too (`pg_submitted_form_check_visitor_rules()`, PR #20383), not for the record's form editor. A day left as stored passes, unless the save sends a draft; a field the page does not draw answers with its stored value. Before, a member moved a sent record to yesterday, or answered Yes and left out what Yes asks for.
- Symptom fixed (#12708): a member posting the edit stored a value the site form would have refused.

Tests: `tests/submitted_form_item_view_edit_test.php`, `tests/submitted_form_site_rules_test.php`.
