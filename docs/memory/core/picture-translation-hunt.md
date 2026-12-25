---
name: picture-translation-hunt
description: Bug hunt of picture texts in translation (2026-12-17): a removed language's pictures, the Workspace assistant's emptied text, the draw's re-check; what read clean, what is left
module: picture_translation, picture_server_draw
---

## What was fixed?
- A removed target language (`pg_tr_language_purge()`, Settings > Languages) kept its `file_translation` rows and pictures: added again, a drawn row showed a picture drawn with deleted translations, and the pictures stayed as hidden files. Now `pg_picture_tr_language_forget()` deletes the language's rows and pictures with its translations.
- A translation emptied in the Workspace assistant (`ws_assist_tr_write()`) did not turn the drawn pictures using it out of date; it now calls `pg_picture_tr_translations_removed()` as the Translations screen does.
- The browser's Draw (`pg_picture_tr_draw_answer()`) checked the stamp only before taking and compressing the PNG; a save or a translation written meanwhile met a row not yet drawn, so the keep set it drawn with the earlier words for good. The stamp is now read again right before the keep (409 "changed meanwhile"), as the server's draw does.
- Tests: `tests/picture_translation_hunt_test.php`.

## What read clean?
- The page pass: only state 1 with its picture in the source's folder is swapped, per language; a binned folder is dropped; `?v=` stamp.
- The store: a deleted layer's words go (`pg_tr_uses_rewrite()` rewrites all uses); words share the page's hash (`pg_tr_normalize()`, kind `text`).
- Translation writes through `pg_tr_save_translation()`, an emptied box, the API's back to pending and Clear translations all move drawn rows out of date. The glossary is applied by the engine before the write, and review status is not used by the draw.
- The server's draw: words drawn letter by letter with `ImagickDraw::annotation()` and only characters `pg_image_draw_text_plain()` passes, so no escape sequence reaches ImageMagick; the stamp is read again before the keep.
- The Languages list draws its text with `textContent`.

## What is left?
- A Restore of an animation's version writes a version of source `restore`, so the file no longer reads as an animation (`pg_picture_tr_version_kind()`): its words are read at rest and a language may be drawn as a still. The fix belongs to the Versions drawer (`includes/fn/image_editor.php`), not this hunt.
- A source turned by the File Manager's own Rotate, or optimized, keeps its drawn languages shown until the daily prune (`picture-text-translation-store.md`). The picture menu's Rotate drops them at once (`pg_file_rotate_quarter()`).
