---
name: bug-hunt-areas-submitted-form-form
description: The bug hunt of the shared Add / Edit Submitted Form form (2026-12-05): four faults fixed, what was read clean, the liveform issue opened, what was left
---

## Which area was hunted?
- `includes/forms/submitted_form_form.php`: the field markup per form field type, required and office use only fields, uploads and signatures, the type checks, the stored upload, the `form_data` writes, the status cards and layout; the Reply card's `includes/fn/form_reply.php` read beside it. The add / edit endpoints were left to `bug-hunt-areas-form-submissions*.md`.

## What did the hunt fix?
- A pick list showed one option for two of the same label (two records of a reference field with one title, two products or pages of one name): options were keyed by the label (`ui/form-record-choice-fields.md`).
- A new record left a designed form's default radio button unchecked: the radio group read only the field's default value, never the option's `default_selected`.
- The date, date and time and time captions were labels without `for`.
- Add Submitted Form sent back with an error elsewhere ticked an unticked default check box again (also a default radio and a multiple pick list's default) and saved it so: a group left empty posts nothing and had no liveform entry. A hidden field before the group now keeps it in the post.

## What became an issue?
- liveform's select prints an option's value raw (`<option value="$option_value">`, `liveform.class.php`); a value with `"` breaks the option and a stored value outside the list (the API, an import) reaches the panel unescaped. Shared by every select, the site's forms included, so it was left to its own PR.

## What was read clean?
- Office use only fields skipped without access; the file upload frame, Recycle Bin and deleted notes, the image thumbnail by its stored name; the choose-again note.
- the signature shown with its seal on edit and its pad on create; the upload refusals (blocked name, error codes) before any row; `pg_submitted_form_store_upload()` refusing a non-upload or a failed copy; the address name check excluding the record itself; the site-rule check of item view edits; the Reply card (address, conversation on the site, refusals, escaped rows).

## What was left?
- An existing record shows a field's default (text, default option) when it has no `form_data` row (a field added after it was sent) and saving writes it. Whether staff should see the default there is a product question; not changed.
- A file field posted as an array (`name[]`) reaches `pg_upload_name_blocked()` with an array; only a crafted staff post can send it.

## What was not run?
- No database or browser here: the pure helpers have unit tests, the markup source checks and `php -l`. No screen look changed but the hidden inputs and the label `for`.
