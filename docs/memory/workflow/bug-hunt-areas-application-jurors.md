---
name: bug-hunt-areas-application-jurors
description: Bug hunt of the application jurors' link, the correction link and the decisions (2026-12-06, #13880): three faults fixed, what read clean
---

## What was the area?
- `includes/fn/application_jurors.php`, `includes/fn/application_decisions.php`, `application_juror.php`, `application_fix.php`, their tests, and the Decisions post of `edit_application_program.php`. The desk's first hunt was `bug-hunt-areas-application-review.md` (#11757).

## What did it fix? (#13880 lists each with file and line)
- The correction page placed any uploaded file unchecked: a `.php` or `.htaccess` file landed in the upload folder, and a file PHP refused was stored as a blank attachment. `pg_application_fix_upload_refusal()` checks every upload first (`pg_upload_name_blocked()`, `pg_upload_file_refusal()`), as the site form does, and a refusal saves nothing.
- "Save the chosen decisions" compared each row with the stored decision, not with the one the screen showed: a save from an older screen put back "No decision" (or its shown choice) over a decision another manager had made since. Each row now posts `shown[<entry id>]`; `pg_application_decision_changes()` changes only the rows changed on the screen whose stored decision is still the one shown.
- A correction that changed the category answer left the entry in its old category (often empty), so it went to the wrong reviewer pool and waitlist. `pg_application_fix_save()` writes the category again from the answers (`pg_application_fix_category()`).

## What read clean?
- Juror link: token checked by hash on every read; removed (403), invalid (404), expired (410) states write nothing, autosave included; a review read only by the link's row, conflicts (status 3) never opened; others' scores never drawn.
- Correction link: found by hash, a new link replaces the old; only the named fields are drawn and taken; choices outside the options dropped; the eligibility UPDATE is conditional on `eligible = 2`.
- Decisions: conditional UPDATE on the decision read; declined only from accepted; mails claimed by `mailed_at`; the waitlist call under its lock; the result shown only to the submitter once mailed.

## What was left?
- The correction page's text boxes take any text for a date, e-mail or number field (the site form checks those); not changed here.

Related: docs/memory/workflow/bug-hunt-areas-application-review.md, docs/memory/core/application-review-correction-link.md, docs/memory/core/application-review-decisions.md
