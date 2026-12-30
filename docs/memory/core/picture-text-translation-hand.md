---
name: picture-text-translation-hand
description: A picture's texts written by hand: pg_tr_hand_save(), the one hand save the Translations screen and the Artifact Canvas share, and the editor action picture_language_texts, who may write, what it answers
module: picture_translation
---

## Where is a translation typed by hand saved?
- `pg_tr_hand_save()` (`includes/translate/hand_save.php`, loaded by `pg_tr_load()`): the one body of the save, called by the Translations screen's action `save` (also the Visual Page Editor's "Translate") and by the Artifact Canvas's `picture_language_texts`. A new check goes there, never into a caller.
- In order: a plain text whose words read as a tag is refused (`pg_tr_text_loses_words()`), cleaned (`pg_tr_sanitize_incoming()`), a row changed since it was drawn is kept (`pg_tr_screen_row_changed()`), an emptied box deletes the row and turns drawn pictures out of date, `pg_tr_result_check()` with its sentences, then `pg_tr_save_translation()` as `manual`, `reviewed`, forced.
- It asks no right: each caller checks the role, the token and which strings are the person's before it.
