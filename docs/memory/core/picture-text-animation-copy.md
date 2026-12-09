---
name: picture-text-animation-copy
description: An animation's language copy made in the Artifact Canvas (PA3, #14699): words written at its save, the Languages list's progress and Cancel, action picture_language_animation, the queue's switch
module: picture_translation
---

## When are an animation's words written?
- Action `animation` (`pg_image_editor_action_animation()`) calls `pg_picture_tr_saved(id, doc, user, true)` for a GIF, APNG, WebP, MP4 or WebM (`pg_image_editor_animation_copied()`; a PDF of the scenes none): the words over its scenes (`pg_picture_tr_anim_words()`). A replace turns its drawn copies out of date, as a still's save.
- The extraction reads a file's newest version by its kind (`pg_picture_tr_row_words()`). A Workspace canvas's own saves never reach action `animation`.

## Where is the list?
- The Languages button shows for an animation opened from Files with words in the store: the list is the animation file's own (`r.animation.id`), not the canvas it opens on.
- `picture_languages` answers `kind` `animation` and `animation` {format (the dialog's key: gif, apng, webp, mp4, webm), save, source and base (a photo animation's photo and base `version_id`; 0 for a canvas)} (`pg_picture_tr_animation_facts()`). The file is checked by `pg_picture_tr_source_file()`: an MP4 or WebM is no picture for `pg_image_editor_file()`.
- Its note: `langAnimNote`, `langSame`, `langAnimFix` (a text is corrected on the canvas the animation was made from). No "Correct by hand"; the state pills are a still's.
- Saved before its save was kept (`save` null, or a photo's base row gone): one note above the list, "Save the animation again to make its language copies.", rows without Draw.
- A made copy's thumbnail is its first frame on a canvas with a play mark (`.pgie-langplay`), a link "Open the animation: {name}" to a new tab.

## How is a copy made?
- `drawAnimationLanguage()` (`pg_image_editor_artboard.js`): `M.languageDoc(doc, texts, code, true)` and `M.languageFitted()` on a painter (`animPainter()`), then `makeAnimationCopy()` (`pg_image_editor_render.js`): `animReady()` asks the video and sound codecs as the dialog does, `animJob()` with `M.languageAnimSet()` (the save in its format), never the dialog, and `uploadSend()` kind `animation`.
- A format this browser cannot make: "Another browser is needed: this one cannot make this animation's format."
- Progress (`M.languageAnimStep()`): a `.pgie-exbar` under the row (owner, poll 86) with "Frame {n} of {m}", "Encoding…", "Saving…"; Draw becomes Cancel until the file is sent. Cancel, or closing the box, keeps nothing and drops the rows not started. Draw all makes them one after another, the rest reading "Waiting", the foot "Animations being made: {n} of {m}. Keep this window open." At 360 px the bar and Cancel go under the name.

## What does the server check?
- Action `picture_language_animation` (`pg_picture_tr_animation_answer()`): bytes as action `animation` takes them (one body or parts, `ui/image-editor-upload.md`), `pg_picture_tr_copy_refusal()`: the draw's refusals (an animation with its save, every text translated, the stamp: 409), the format from the bytes equal to the source's, the largest file (413).
- A refused upload's parts are dropped. Kept by `pg_picture_tr_keep()` (`<stem>-<lang>.<ext>`). A still's `picture_language_draw` still refuses an animation.

## Who makes it, until the queue's step (PA4)?
- `pg_picture_tr_queue_sql(…, false)` leaves out a file whose newest version's source is `animation`: the footer's tag (`pg_picture_tr_queue(200, false)`) passes it; the server's job all but a video's (`picture-text-animation-server.md`). Such a query finding nothing keeps the mark: one waiting animation keeps the footer's query on each page.
- The queue view lists animations and makes them one at a time through `drawWaiting()` (one saved before ends with `langAnimOld`); the draw after a Save (`drawPicture()`) skips an animation.

## Where is it tested?
- `tests/picture_translation_animation_test.php`: the switch, the words, the refusals, the model under Node, the list's hooks.
