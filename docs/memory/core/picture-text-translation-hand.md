---
name: picture-text-translation-hand
description: A picture's texts typed by hand: pg_tr_hand_save(), the save the Translations screen and the Artifact Canvas share; the action picture_language_texts, who may write, its answer
module: picture_translation
---

## Where is a translation typed by hand saved?
- `pg_tr_hand_save()` (`includes/translate/hand_save.php`, loaded by `pg_tr_load()`): the one body of the save, called by the Translations screen's action `save` (also the Visual Page Editor's "Translate") and by the Artifact Canvas's `picture_language_texts`. A new check goes there, never into a caller.
- In order: a plain text whose words read as a tag is refused (`pg_tr_text_loses_words()`), cleaned (`pg_tr_sanitize_incoming()`), a row changed since it was drawn is kept (`pg_tr_screen_row_changed()`), an emptied box deletes the row and turns drawn pictures out of date, `pg_tr_result_check()` with its sentences, then `pg_tr_save_translation()` as `manual`, `reviewed`, forced.
- It asks no right: each caller checks the role, the token and which strings are the person's before it.

## What does the action picture_language_texts take?
- `{ file_id, language, texts: [{ string, text, drawn }] }` through `pg_image_editor_api()` (session token first), as every editor action. `string` is the text's id from `picture_languages`, `drawn` the wording the box was drawn with; one left out counts as `''`, so a translation already there is never replaced unseen.
- It draws nothing: the Languages list, its only caller, draws after it from the row in the answer (`picture-text-languages-texts.md`).
- Neither the Site API nor MCP reaches it; they write through `translate_api_write_one()`.

## Who may write?
- `pg_picture_tr_may_write()`: Administrator, Designer and Manager, the roles the Translations screen asks. `picture_languages` gives the same answer as `may_write`, so the Languages list closes the boxes to others. A member with edit right on the file's folder sees the texts and gets 403 on the write (confirmed 1, 2026-12-30).
- The file is asked first: one the person may not edit gives the Languages list's own refusal.

## What refuses the whole request, with nothing written?
- "Invalid request.": a language that is not a target language or is right to left (its picture is never drawn), no texts, a malformed one, or more texts than the file has.
- 409 "This picture or its translations changed meanwhile. Open the Languages list again.": a string that is no use of this file, or a file with no live document; the answer carries `changed: true`, at which the list reads the texts again (`picture-text-languages-fresh.md`). Without it the action would write any text of the site by its id.

## What does it answer?
- `results`, one a text, in the order sent: `saved`, `unchanged` (the same words already reviewed, no write; a machine translation sent back as it is becomes reviewed), `removed` (emptied box), `changed_elsewhere` with the text stored now, `refused` with the check's sentence in `message`. One refused text does not stop the others.
- `language`: the language's fresh row, as `picture_languages` gives it (`pg_picture_tr_language_rows()`); `hash`: the document that row is of.

## What stays with the Translations screen?
- Machine translation (the Languages list calls no engine; "Translate on save" and the Translations screen do), a glossary's hint and the screen's marks (suspicious, who reviewed). The Pictures group there stays as it is (`picture-text-translation-group.md`), and so does "Edit the words in Translations" in the language view's menu.
- A text layer not saved yet has no row: the list shows the last saved version.
- User documentation: `/translated-pictures#texts-in-place`, the section the open row's help link opens.

## Where is it tested?
- `tests/picture_language_texts_test.php` on the SQLite layer (`tests/helpers/picture_language_texts_world.php`); the screen's save in `tests/outside_translator_test.php`.
