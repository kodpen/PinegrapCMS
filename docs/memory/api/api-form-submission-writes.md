---
name: api-form-submission-writes
description: POST /forms/{id}/submissions, its update and delete: the screens' write path, one answer check, refusals, events, the answer; start file of the form API
module: submitted_form_writes
---

## Which write path do the routes use?
- `includes/fn/submitted_form_writes.php`, shared with the screens. `pg_submitted_form_create_check()` and `pg_submitted_form_create()` are the Add Submitted Form screen's checks and insert (`add_submitted_form.php` calls them too).
- `pg_submitted_form_delete()` is the one delete of the screens and the API: files, rows, signatures, views, the comment thread (`data/submitted-form-delete-thread.md`); announces `form.submission.deleted`. The import undo keeps its own quiet delete.

## Why the staff screen and not custom_form.php?
- An API caller is staff (forms scope: role < 3 or the forms right). The visitor path's CAPTCHA, spam limits, contacts, memberships and confirmation page are not staff's. The route records what Add Submitted Form records: the owner is the submitter, office-use fields can be answered, and no visitor columns are written.

## How are the answers sent and checked?
- `values` is a list of {name, value}, addressed by field name. A check box group or a multiple pick list sends its name once per choice.
- `api_form_submission_answers()` (pure) refuses: an unknown name, a signature field, a value that is not one of a choice field's option values, a single-answer field sent twice, an answer longer than `api_form_answer_max_length()` (10000, or `api_form_html_max_length()` for a rich text area), and an e-mail address, date, time or date and time the screen's validators refuse (`api_form_answer_format_refusal()`). Each answer goes through `api_form_answer_check()`.

## What may the update write?
- Every field the create writes, through the same `api_form_submission_answers()` on `pg_submitted_form_fields()`: there is no list of the update's own (#12583).
- A field sent has its form_data rows written again, as Edit Submitted Form's save: `api_form_answer_rows()` (pure) gives a row per choice, one empty row for a cleared field, dates and times through `prepare_form_data_for_input()` with their own type, rich text as `html`. A multi-choice field keeps only the choices sent; an empty value clears it. The revision is taken around the write as the screen's.
- The answers are put into a live form (`liveform('api_form_submission', $page_id)`, removed afterwards). The screen's checks read it: required fields only when `complete` (default true), dates, times, e-mail, a Title whose address name is taken, and collection fields. The first refusal is a 422 on `values`.
- The update refuses a taken Title too, when it sends the Title or a slug (`api_form_update_address_refusal()`, #13102); before, a numbered address.
- `api_dry_run_stop()` comes after these checks. A complete record announces `form.submitted` (the payload of `custom_form.php`, `contact_id` null). `send_notifications` sends the visitor e-mails, as the screen's switch. Answers 201.

## What does a write answer?
- The FormSubmission with `removed` (what the rich text filter took out); the rehearsal gives `removed` in its `detail`. Every FormSubmission carries `url`, `visible`, `preview_url` and `preview_kind` (`api-form-record-view.md`), `answered` (`api-form-reply.md`), and per upload value `file_id` and `url`. An update also gives `replaced`: with `values_was` (the values as read) sent, the fields somebody else changed since (`ui/submitted-form-replaced-change.md`); empty for a create.

## Where is the rest of the form API?
- Before writing: `api-form-facts.md` (form, rich text), `api-form-field-facts.md` (format, role, upload, writable), `api-form-record-view.md` (the frame, `live_when`). `GET /forms/{id}/fields` is the FormField list of `GET /forms/{id}` (`api_form_fields_present()`) as one page.
- An upload field: `api-form-upload-answers.md`. Rich text, author, Status field: `api-form-rich-text-in.md`. A reply: `api-form-reply.md`. Revisions: `api-form-submission-revisions.md`. What MCP tells a model: `mcp-form-guidance.md`; the live trial: `mcp-form-posting-trial.md`.

Tests: `tests/api_forms_test.php`, `tests/submitted_form_delete_comments_test.php`.
