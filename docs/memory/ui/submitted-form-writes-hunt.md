---
name: submitted-form-writes-hunt
description: Bug hunt of Add and Edit Submitted Form, Delete Selected and their write path (includes/fn/submitted_form_writes.php), 2026-12-19: what was fixed, what read clean, what was left
module: submitted_form_writes
---

## Which area and files?
- `add_submitted_form.php`, `edit_submitted_form.php`, `delete_submitted_forms.php`, `includes/fn/submitted_form_writes.php` and `includes/forms/submitted_form_form.php`; the list, import, export and the forms API read only.

## What was fixed?
- A visitor editing their own record from a form item view page (posted to `edit_submitted_form.php`) saved a rich text area unfiltered; the site's form filters a visitor with the visitor profile. `pg_submitted_form_save_value(..., $visitor)` runs `pg_submitted_form_rich_text_in()`; the edit passes `!$submitted_forms_manager`. Staff are still not filtered (`api/api-form-rich-text-in.md`).
- A field without a label: "Save and Complete" listed nothing at the top for it (only "Required Area" under a box with no caption), and the date, time, e-mail and taken-title refusals ended in "for ". `pg_submitted_form_field_caption()` names it by its label, else its name, in every refusal of the add and edit screens and the shared checks (the API's create and update too).

## What read clean?
- Sandbox, 1,440 and 390 px, light and dark: Add and Edit with a form of every classic kind (pick list, radio, check box group, upload, information, date, date and time, time, e-mail with a punycode domain, signature, rich text, a label with `<`, `&`, `"` and Turkish letters, a 120-character label), the failed save, the saved record's rows (one per field, empty upload and signature rows, the address name, the reference code).
- Delete on Edit: `forms`, `form_data`, bell rows and old addresses gone. Delete Selected with nothing selected says so; the selection is read back with the list's query and the user's rights, so a hand-posted id outside them is never deleted.
- CSRF: every POST of the three screens checks the token before writing. A Manager (2) has every folder (`pg_folder_edit_access()`), so the edit gate on role > 2 is right.

## What was left?
- Edit draws a radio group and a single pick list without a hidden field, so a required one left empty is not refused there (by design, `form-record-choice-fields.md`).
- "Save and Complete" on Add sends the notification e-mails and the auto e-mail campaign only with its switch (default off). It writes the open application programme's entry whatever the switch says (`pg_submitted_form_create()`, `core/application-entry-paths.md`).
- Staff on Add may post a value outside a choice's options, which the API refuses; staff are not held to the site rules on either screen.
- The Time field's "Format:" hint is right-aligned under a box narrower than its column.

Tests: `tests/submitted_form_writes_hunt_test.php`.

## What happens when two people have one record open?
- Save and Save for Later keep the stored status; only Complete and Incomplete move it (`pg_submitted_form_edit_status()`). They wrote the status the form was opened with: a record taken back meanwhile was completed again and its e-mails and campaigns went out twice.
- What a completed record sends follows `pg_submitted_form_take_complete()`, one conditional UPDATE only one request wins: the screen, the list's Status and the designer's Publish. Test: `tests/submitted_form_two_people_test.php`.
- The fields: `submitted-form-opened-earlier.md`.
