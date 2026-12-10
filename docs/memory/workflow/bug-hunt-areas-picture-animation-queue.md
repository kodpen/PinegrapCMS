---
name: bug-hunt-areas-picture-animation-queue
description: Bug hunt of translated picture animations (2026-12-10): the queue view, the too-large record, the words over scenes, the language copy and its action; read clean, nothing fixed, what is left
---

## Which area was it?
- Translated picture animations, steps PA1 to PA4: the words over scenes and their node ids (`picture-text-animation-store.md`), the language document (`-language.md`), the copy made in the Artifact Canvas and action `picture_language_animation` (`-copy.md`), the queue view, the too-large record and the background draw (`-queue.md`). Not the server's frames or clips (`picture_server_frames.php`, `picture_clip.php`), read by another hunt.

## What was read?
- `includes/fn/picture_translation.php`: `pg_picture_tr_anim_scenes()`, `_anim_node_id()`, `_anim_words()`, `_layer_on_board()`, `_layer_seen()`, `_version_kind()`, `_live_doc()`, `_animation_facts()`, `_copy_refusal()`, `_animation_answer()`, `_keep()`, `_queue_sql()`, `_queue_kinds*()`, `_queue_kind()`, the `_large_*()` record and `_large_answer()`.
- `translations.php?group=pictures&draw=1` and `assets/js/picture_queue.js`; `assets/js/picture_auto.js` and `pg_picture_tr_auto_tag_with()`; `drawAnimationLanguage()`, `drawWaiting()`, `drawLanguages()` (`pg_image_editor_artboard.js`), `makeAnimationCopy()` and `animJob()` (`pg_image_editor_render.js`), `languageScenes()` and `languageNodeId()` against their PHP twins.
- The tests `picture_auto`, `picture_translation_animation`, `picture_language_scenes` and `picture_translation` pass.

## What was found and fixed?
- Nothing: no wrong result, broken screen, lost data or hole was found that a user meets. The too-large key is the same document hash on both sides (`_live_doc()` and `_queue_kind()`), the stamp is checked before a record is written, Stop and a hidden tab keep nothing, and the node ids of PHP and the editor agree.

## What is left, and why?
- The Pictures group's "Draw the waiting pictures" count includes rows already too large to copy; the view then ends at once with "Done; {n} could not be drawn." That is how `picture-text-animation-queue.md` counts them; not changed.
- `pg_picture_tr_keep_write()` moves the drawn file under its name before `pg_image_editor_record()`; when the record fails, the file stays in the files folder with no row. It is shared with a still's draw and the record seldom fails; not changed.
- While the waiting mark is set, every panel page reads the `doc_json` of up to 200 queued animations (`pg_picture_tr_queue_kinds_sql()`) for kind and length. Cost only, not a fault.
- `pg_picture_tr_anim_scenes()` lists the open scene's layers again for a duplicated scene id, where the editor's `languageScenes()` lists it once; node ids drop the repeat, so the words are the same.
