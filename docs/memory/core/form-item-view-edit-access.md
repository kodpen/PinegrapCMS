---
name: form-item-view-edit-access
description: Who may edit or delete a submitted form from a site's form item view page: the page must be one the person may open, then its own settings (pg_submitted_form_item_view_edit_refusal())
---

## Who may edit a record from a form item view page?
- Someone who does not manage the form (role above Manager, without Manage Forms and edit access to the form's folder) posts to `edit_submitted_form.php` with `form_item_view_page_id`.
- `pg_submitted_form_item_view_edit_refusal()` (`includes/forms/submitted_form_form.php`, pure) decides: the page must be a form item view of this record's form ('mismatch'), and `check_view_access()` of its folder must let the person open it ('denied').
- Then any signed-in user when the page is set editable by registered users; otherwise the submitter of an incomplete record, the submitter when the page lets submitters edit, and the record's form editor.
- Delete follows the same gate; a form editor still edits but never deletes.

## What did the folder check fix?
- Before, only the page's settings were read: a signed-in member could post the id of a form item view page in a private folder they cannot open, set editable by registered users, and edit or delete every record of its form. A page in the Recycle Bin is private too (`core/recycle-bin-offline.md`).
- `get_form_item_view.php` draws the Edit link only on a page the visitor opened, so nobody using the site as drawn sees a change.

Tests: `tests/submitted_form_item_view_edit_test.php`.
