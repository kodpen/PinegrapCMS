---
name: translation-record-texts
description: When a form record's texts and their translations leave the translation store (record delete, field or widget switched out, field delete, privacy erase), the one function that does it, and what stays
---

## When do a record's texts leave the store?
- Architect (2026-12-30): when a record is deleted, when a field is taken out of the translation and when the privacy erase runs, the record's uses go, and a text with its translations that nothing else uses goes with them. A record whose field was switched off earlier is covered as well.
- At once, not with the next extraction. Uses: owner type `form_records`, field `r<record>:<form field>` (`content-translation-uses.md`).

## Which function does it?
- `includes/translate/record_texts.php`. What goes is read first, while the answers are there, and dropped after the rows are gone: `pg_tr_records_texts($ids)` or `pg_tr_field_texts($id)`, then `pg_tr_texts_drop()`. A new road that deletes records or fields calls these two; it never writes its own DELETE.
- Record: `pg_submitted_form_delete()` (every screen, the API, the Workspace, rows of a Record rows field), `pg_import_unwrite_record()`, `pg_privacy_forget_copies()`.
- Field deleted: `pg_form_answers_delete_field()`, `edit_field.php`, `delete_fields.php`.
- Field switched out or no text field any more: `pg_tr_form_fields_saved($form_page_id)` after the designer's form save and the Edit Field screen.
- Widget's "include the contents in translation" turned off, or the widget set to another form: `pg_tr_widget_records_saved($before)` in `includes/panel/shared_component.php`. Nothing goes while another widget still includes the form's records.
- The form's last list deleted: at the next reading of the forms, `pg_tr_forms_records_left()` (before #23844 the texts stayed).
- An engine's answer that comes after the text has left is not written: `pg_tr_save_translation()` reads the text's own row, and `pg_tr_texts_drop()` deletes the text before its translations.
- Architect (2026-12-30): an answer reworded or emptied leaves no wording that no use names, as its text or its earlier one: [[translation-record-earlier-wordings]].

## What stays?
- A text another record, a page or anything else uses, with its translations.
- Texts whose last use was a page, a calendar event or another owner: they are kept on purpose for a page restored from the recycle bin (`content-translation-uses.md`).
- Architect (2026-12-30): a text without a use that is the same as a deleted record's answer goes too, and that stays so. On a page that comes back from the recycle bin that text is translated again, and a translation corrected by hand is not kept.

## How is a record without uses found?
- By its answers: read whatever the field's switch says, cut as the extraction cuts them (`pg_tr_record_value_segments()`), a text area both as rich and as plain text, looked up by hash. Only strings of kind `content` that nothing uses go.

## Do records have a recycle bin?
- No: a deleted record is gone at once, and a page that holds submissions is refused by the page delete and by the bin's emptying. So nothing waits for a restore.

## What does it cost?
- A site whose store is empty asks one question per delete; otherwise a record costs about 9 queries more, all through an index.
- The uses have no index on the record: finding a record's reads every use of its form. A road that deletes several names them first with `pg_tr_records_ahead($ids)`, and 200 are read at once (100 records on a form with 30,000 uses: one read, 0.6 s for the whole delete, sandbox 2026-12-30).
- `prev_string_id` has no index: only the erasure clears it in other rows (`$previous`), once per call; readers pass over a string that is gone.

## How is it tested?
- `tests/translation_record_texts_test.php`, one test a road.

Related: docs/memory/designer/custom-form-translate-switch.md, docs/memory/core/personal-data-erasure.md
