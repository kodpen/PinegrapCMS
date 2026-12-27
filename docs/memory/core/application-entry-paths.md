---
name: application-entry-paths
description: Which paths write a completed record's entry in the form's open application programme (site form, Edit, Status, Publish, Add, API, Import), and how the entry follows an answer changed later
module: application_programs
---

## What does the entry row hold?
- `pg_application_entry_record($page_id, $form_id)` (`includes/fn/application_programs.php`): category from the category field's first answer, `eligible` 1 or 2 with `{reasons}` in `eligibility_note`. `INSERT IGNORE` on the unique `form_id`, so a second call changes nothing. Nothing is written when the form has no open programme (status 1).
- Eligibility never refuses: a failing entry is saved and marked not eligible.

## Which paths enter a completed record?
- Every staff path that completes a record, and the site form. Architect (2026-12-19, agent channel message 4431): records typed in by staff on Add Submitted Form or imported never reached the review list, so they enter too (#16964).
- The site form: `custom_form.php`.
- Edit's "Convert Complete", the list's Status, the designer's Publish and an assistant's change that completes the record: `pg_submitted_form_completed_actions()` (`includes/fn/submitted_form_list_edit.php`).
- Add Submitted Form's "Save and Complete", the Site API's create of a completed submission (`includes/api/resources/forms.php`) and the designer's new record saved complete (`includes/fn/record_new.php`): `pg_submitted_form_create()` (`includes/fn/submitted_form_writes.php`), after every answer and signature is stored.
- Import Submitted Forms (`import_submitted_forms.php`): a row whose status column reads complete (`pg_submitted_form_import_complete()` is `'1'`, or no status column), after its answers are stored. A row imported incomplete does not enter.
- A record saved for later ("Save for later", an incomplete import row, an API create with `complete` false) enters only when it is completed later through one of the paths above.
- Tests: `tests/application_staff_entry_test.php`.

## Does the entry follow an answer changed later?
- Yes. `pg_application_entry_recheck()` reads the category and the eligibility again from the answers, as the correction link does. `pg_record_revision_after()` calls it, where every save of a record's answers ends: Edit Submitted Form and the site's record page, the list, the API, the Workspace, the designer, Find and Replace, a restored revision.
- A decided entry stays as it was decided; one let in with a note stays let in and only its category moves. A change is an `audit_log` line `update` on `application_entry`. "Give out applications" then follows the new category.
- Before (#19084), an entry stayed "Not eligible", or in the pool of a level its answer no longer named, until somebody let it in by hand.

## Is a record turned back to "Incomplete" an entry?
- Not while it is incomplete and undecided (`application-closed-form-and-incomplete-record.md`).

## Does the entry send anything?
- No. On Add, the "Send notification e-mails" switch (default off) still governs the notification e-mails and the auto e-mail campaign together (`pg_send_custom_form_notifications()`); with it off neither goes, since staff enter the record on someone's behalf. The API's `send_notifications` does the same. Import sends nothing. The programme entry is written whatever the switch says.

Related: docs/memory/core/application-review-programme.md, docs/memory/ui/submitted-form-writes-hunt.md
