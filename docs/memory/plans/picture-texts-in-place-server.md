---
name: picture-texts-in-place-server
description: Plan picture-texts-in-place, PLT1: the one function of a translation's hand save, the fields the Languages list gets, the editor action picture_language_texts and its tests
---

## Where does the hand save live?
- One function holds the hand save of one translation. Today its body stands in `translations_action.php`, in the case of the Translations screen's box.
- In order: the tag check (`pg_tr_text_loses_words()`), `pg_tr_sanitize_incoming()`, the emptied box (the row deleted, `pg_tr_invalidate_pages()`, `pg_picture_tr_translations_removed()`), `pg_tr_result_check()` with its messages, then `pg_tr_save_translation()` as `manual` and `reviewed`, with force.
- The screen calls the function and answers as before; the canvas calls the same function. The checks are never copied.

## What more does the Languages list get?
- `picture_languages` (`pg_picture_tr_languages_answer()`) gives each text of a language three more fields: `string` (the string's id), `source` (the string's source text, so the list never guesses it from the layer) and `status` (`''`, `machine` or `reviewed`).
- The answer gives `may_write` once: whether this user may write translations (`picture-texts-in-place.md`, "Who may write?").

## What does the new action take?
- Editor action `picture_language_texts`: `{ file_id, language, texts: [{ string, text, drawn }] }`.
- It takes only strings that are uses of this file (`translation_uses`, owner type `file`), a target language that is not right to left, and no more texts than the file has.
- `drawn` is the text the box was drawn with: a row somebody else changed meanwhile is not written (the screen's rule, `pg_tr_screen_row_changed()`).
- A user without the role gets 403; a file the user may not edit gets the list's own refusal (`pg_picture_tr_source_file()`).

## What does it answer?
- A result a text: `saved`, `unchanged`, `removed`, `changed_elsewhere` with the newer text, `refused` with the message of the check that refused it.
- The language's fresh row of `picture_languages`, so the list asks nothing a second time.
- It draws nothing. The drawn rows turn out of date and the waiting mark is set by the hooks the save already runs (`core/picture-text-translation-store.md`).

## Which tests come first?
- A file of their own on the fake database layer: a manager writes; a member without the role is refused; a string of another file is refused; an emptied box removes; a row changed elsewhere is not overwritten; a right-to-left language is refused.
- The Translations screen's own tests pass unchanged.
