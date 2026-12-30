---
name: picture-text-translation-store
description: A Artifact Canvas picture's texts in the translation store: owner type file, layer fields read, file_translation states, what saves, deletes and translation writes do
module: picture_translation
---

## What enters the store?
- `includes/fn/picture_translation.php`. A picture whose live document (the newest `file_versions` row, `ui/image-editor-versions.md`) has words gives them as owner type `file`: `owner_id` the file's id, `node_id` the layer's id, `field` `text` (a text layer) or `label` (a sticker), `position` their order (`pg_picture_tr_doc_words()`).
- Only `doc.layers`, visible layers on the artboard (wholly off it: left out, `picture-text-animation-store.md`), through `pg_tr_normalize()` and `pg_tr_translatable()` (`translation-translatable-text.md`): `%50`, `₺199`, `KT-1` stay out, `199 TL only` enters. Same hash as a page's plain text, so one string, one translation.
- Owner (2026-11-16): first version only Artifact Canvas pictures a page shows in another language (`workflow/decisions-made-product-64.md`).

## Which saves write the uses?
- `pg_picture_tr_saved()` from `pg_file_versions_after_save()` (a photo's replace), `pg_image_editor_canvas_keep()` with `$words` true (only `pg_image_editor_save_canvas()`, a canvas in Files) and the Versions drawer's Restore (`pg_image_editor_action_restore()`).
- A Workspace canvas (a member's or an agent's) keeps no texts: its callers leave `$words` false.
- A flat save (no document kept) removes the file's uses. Every save turns the file's drawn rows out of date.
- `pg_picture_tr_saved($file_id, $doc, $user_id)`: the three callers pass the signed-in user. A save with words of a file with a row also sets the waiting mark and opens its texts' job (`picture-text-auto-rows.md`).

## Which pictures are counted and sent?
- Only those with a `file_translation` row (a page showing it saved in the Visual Page Editor, or opened in another language), in the Pictures group and in the whole site alike: `picture-text-translation-group.md`. Without the bound a banner nobody shows went to the engines.

## What does file_translation hold?
- Step `upgrade_2026_11_0_file_translation()` (11.0.231, after 11.0.230 of `task.app_id`), listed in `get_tables()`. One row per source file and language (columns `workflow/decisions-made-schema-25.md`): `state` 0 waiting, 1 drawn, 2 out of date; only 1 is shown (`pg_picture_tr_shown()`). Moves: `pg_picture_tr_state_after()`: a save or a changed translation turns 1 into 2; a draw makes any row 1.
- `pg_picture_tr_translation_written()` runs in `pg_tr_save_translation()` before the write (after the reviewed-kept refusal): drawn rows of the language whose file uses the string go to 2 when the text is new or differs. A written text of a row waiting or out of date sets the waiting mark (asked only while it is clear).
- `pg_picture_tr_translations_removed()` after an emptied box (`pg_tr_hand_save()`), the Workspace assistant's, back to pending over the API and Clear translations (`pg_tr_clear()`): a drawn row whose file uses a text with no translation goes to 2.

## When do a file's texts and rows go?
- Deleted for good: `pg_file_versions_delete_file()`: `pg_picture_tr_forget()` (uses, rows, pictures). Strings stay; a submission's file: `submission-file-translation-texts.md`.
- A removed language: its rows and pictures go (`pg_picture_tr_language_forget()`, `picture-translation-hunt.md`).
- Binned or changed outside the editor (rotate, Optimize, an upload over it): the daily `pg_file_versions_sweep()` ends with `pg_picture_tr_prune()` (`pg_picture_tr_prune_reason()`, order: `picture-text-translation-doors.md`). A binned source keeps its uses, so a restore is drawn again (#10569).
- A source in the object store: the prune's `pg_picture_tr_live()` reads a cached copy, else the row's size; a draw reads the copy (#10569).

## Where is it tested?
- `tests/picture_translation_test.php`: words read and skipped, the shared hash, flat versions, prune reasons, state moves, the hooks' places, the whole-site condition. No database path run.
