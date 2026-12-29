---
name: submitted-form-edit-signature
description: Saving an existing submitted form never rewrites a signature field's form_data row
---

## Which fields does an edit save write?
- `edit_submitted_form.php` asks `pg_submitted_form_edit_writes_field($field)` (`includes/forms/submitted_form_form.php`) for each field: a signature or information field is passed over, every other type goes through the office-use rule and is saved.

## Why is a signature passed over?
- A signature is written once: its `form_data` row points at the drawn PNG (`file_id`) and `form_signatures` seals it. No edit form offers one that is given (panel: shown with its seal; site form item view: not printed), so a value posted under its id is never an answer.
- Before the guard, a hand-made post with the field id (from a submitter allowed to edit on the site, or a role-3 forms manager) deleted that row and stored the posted text: the file lost its link (File Manager usage, the PNG looked unused) and the receipt's document read the text back.
- Test: `tests/submitted_form_edit_signature_test.php`.

## And a form saved for later without its signature?
- Its sender (`forms.user_id`, record not complete) gets the pad on the site's form item view page when its layout holds the field; Submit asks for a required one, checks the drawing and stores it after the answers, before the e-mails (`pg_form_finish_to_sign()`, `pg_form_finish_sign()` in `includes/fn/form_finish.php`, PR #22671).
- Before, the pad was not drawn there and a required field that is not posted is not asked: a consent form was accepted complete without its signature and could never be signed.
- Nobody signs for the sender (staff see "Not signed"), a complete record is never signed afterwards, an office use only signature is not offered.
