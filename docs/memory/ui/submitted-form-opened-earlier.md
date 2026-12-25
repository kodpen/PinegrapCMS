---
name: submitted-form-opened-earlier
description: Edit Submitted Form saved from a screen opened earlier keeps every field nobody touched as a colleague left it: the "_was" values, rich text, rows fields, Form Editor (#18892)
---

## What was the symptom?
- Two people had one post open. The first moved the publication date or the status and saved; the second corrected only the byline, and the old date or status was back without a word. The form posts every field it was opened with. Texts, check box groups, several-choice lists, date and time fields and the Form Editor went the same way; a rows field deleted a row added meanwhile.

## What does the save do now?
- Each field drawn carries a hidden `<field id>_was`: the answer the screen opened with, a JSON list (`pg_submitted_form_was_value()`, `includes/forms/submitted_form_form.php`). `form_editor_username_was` is the same for the Form Editor.
- Before the checks, `pg_submitted_form_keep_stored()` puts what is stored now into each field whose posted value equals its `_was` while the stored one differs, and the save leaves its rows alone. The required check and the address name read the kept value.
- A field changed on the screen is written as posted, an emptied one too, and also over a colleague's change: nobody is stopped, and a notice after the save names the field and the colleague, with a link to the History ([[submitted-form-replaced-change]]).
- A post without `_was` (opened before the update, a design's own form) saves as before. A site's form item view page posts them too: [[submitted-form-page-edit-was]].

## How are two answers compared?
- `pg_submitted_form_comparable_answer()`: CRLF is LF, outer space and empty values do not count, choices in no order, a valid date or time by the value it is stored as. `0` is an answer, not an empty box.
- The rich text editor writes a text its own way (`<br />`, `&nbsp;`, a paragraph around plain text, sorted attributes), so comparing it with the stored text always read as changed. `pg_submitted_form_was_editor_script()` sets `_was` to the editor's own output when it is ready, only while the editor holds the opened text.
- An office use only field without an answer is drawn with its default: its `_was` is that default (`pg_submitted_form_default_answer()`), and it is still written while nothing else is stored.

## And a rows field?
- The editor posts its whole list with every save. `rows_<id>_was` holds the list on opening; `pg_coll_rows_screen_keep()` takes the stored rows when it was not touched. Changed by both, the posted list is written as a whole.

## And files, a refused save, a loaded revision?
- A file field posts nothing unless a file is chosen or Delete File is on, so it needs no `_was`.
- A refused save comes back with what was posted and the `_was` values it posted; a kept field shows the stored answer, which is then its `_was`.
- A loaded revision fills the fields only: `_was` stays the record's own answer, so the revision's values are written.

Tests: `tests/submitted_form_opened_earlier_test.php`.

Related: docs/memory/ui/submitted-form-writes-hunt.md, docs/memory/designer/collection-rows-editor.md
