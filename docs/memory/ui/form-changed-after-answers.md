---
name: form-changed-after-answers
description: A custom form changed after it has submissions: what an old answer shows and keeps after a field is added, renamed, given another type, loses an option or is deleted; the bug hunt of 2026-12-23
module: form_field_rename
---

## What does an old submission show for a field added later?
- Nothing: no `form_data` row means the question was not asked (`pg_submitted_form_unanswered_ids()`). Edit Submitted Form drew the field's default ("News: Yes") and saved it as an answer. An office use only field keeps its default.
- A single pick list without an empty option gets one while its answer is empty (the browser chose the first option), and always when the field is not required, or an answer once given could not be taken back (`pg_submitted_form_empty_choice()`).
- Left empty, it gets no row. Staff saving a complete submission are not asked for it, even when it is required; a visitor editing on the site is, unless the form's rules hide it (`pg_submitted_form_not_asked()`).

## What happens to a choice taken out of a list?
- It stays as an option "(not in the list)" on Edit Submitted Form and on a form item view page's edit form (`pg_submitted_form_keep_stored_options()`). The site's form had dropped it for the first option.

## What happens to the answers of a renamed choice?
- They stay the choice's: `designer/form-option-renamed.md`.

## What happens when a text field becomes a date, a time or an e-mail address?
- The words are shown as given in both edit forms and kept while they are left as they are (`pg_submitted_form_unreadable_answer()`, `pg_submitted_form_answer_untouched()`); other words are refused as before.

## What happens when a question changes its kind?
- The record keeps what it cannot show and Edit Submitted Form says it under the field: "Answered before the question changed: …" (`pg_submitted_form_earlier_answers()`): a file where text is asked, a text where a file is, several choices where one is chosen (#23895). Several choices in a text box stand in it together ("A, C").
- A save that leaves them as shown writes nothing (`pg_submitted_form_answer_untouched()`), a required text with a file is answered; another answer takes their place. Before, the save dropped the file and all but one of the choices.
- The list, the CSV export and the API read a file by its row, whatever the field is now.

## What follows a renamed field?
- `pg_form_fields_renamed()` (`includes/fn/form_field_rename.php`), called by Edit Field, the Fields list's in-place edit and the designer's form sync: the `^^name^^` variables of the form's e-mail subjects, bodies and messages, the layouts (and advanced search) of its form list and form item view pages, an application programme's rules and named fields, a volunteer programme's fields. A new setting that names a field by its name is added there.
- An e-mail body still made from the fields is written new and not renamed on top: two questions that swapped their names, or a new one given an old name, printed the other's answer (#23895).
- Not followed: a page's custom layout file (the screen warns), pages sent as an e-mail, bindings of designed widgets, flows.
- The API gives an answer the field's name today; the stored name only when the field is gone.

## What goes with a deleted field?
- Its answers and the uploads they own, on the classic screens and in the designer's sync (`pg_record_files_owned()`); the designer left the files.

## What read clean?
- The Submitted Forms list, its answer columns, CSV export (columns by field id), a flow's answers (current label), the order of fields.

Tests: `tests/form_changed_after_answers_test.php`, `tests/form_field_rename_test.php`.

Related: docs/memory/ui/form-record-choice-fields.md, docs/memory/ui/submitted-form-overview.md, docs/memory/designer/custom-form-sync.md
