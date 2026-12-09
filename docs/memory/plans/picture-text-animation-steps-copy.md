---
name: picture-text-animation-steps-copy
description: Plan picture-text-animation, PA3 and PA4: a language's copy of an animation made in the Artifact Canvas and kept by a new action; the queue's progress, size bound and background making
---

## PA3 (L): the copy made in the Artifact Canvas
- The `animation` action (`pg_image_editor_action_animation()`) writes the animation file's words through `pg_picture_tr_saved()` with PA1's reader; a replace turns its rows out of date. Never from a Workspace canvas.
- `drawLanguage()` for an animation: PA2's document through the Save animation renderer (`pg_image_editor_render.js`: `renderFrame()`, the encoder worker, the video path, the sound mix) with `animation.save`, never the dialog.
- A new action `picture_language_animation`: the `animation` action's body (binary, in parts over one request, `ui/image-editor-upload.md`); it checks the right, the stamp (409), every text translated, the format read from the bytes and equal to the source's, the upload limit. Kept by `pg_picture_tr_keep()`.
- The Languages list for an opened animation, with Draw, its progress and Cancel: `picture-text-animation-screens.md`.
- Until PA4: `pg_picture_tr_queue_sql()` gets a switch that leaves animations out (the newest version's source), used by the footer's tag and the server's job, so no page loads the editor for a row it will not make. The background draw and the draw after a Save skip an animation; the queue view lists and makes them one at a time.
- Tests: the action's refusals, the words written and turned out of date, the switch. Screen check on a sandbox, wide and at 360 px: a GIF and an MP4 of two scenes made in one language from the Languages list. The PR says what WebCodecs could not run there.

## PA4 (M): the queue and the open panel
- The queue view ("Draw the waiting pictures"): an animation's row names its kind and length and shows its progress; Stop ends after the frame in hand and keeps nothing of that row (`picture-text-animation-screens.md`).
- Before a row is made its size is estimated with the Save animation dialog's numbers (`M.animSmaller()`): one over the upload limit ends as too large and is not tried again until its source is saved again.
- The background making (`assets/js/picture_auto.js`): an animation is taken only under a bound of frames times pixels (the step sets the number and gives its reason in the PR), one in a page view, given up when the tab hides. A larger one waits for the queue view; the Pictures group's note says so. The footer's tag takes animations in again, under that bound.
- The server's job still leaves an animation's row (`picture-text-animation.md`, the server's part).
- Tests in `tests/picture_auto_test.php`: the bound, the stop that keeps nothing, a too-large row not tried again, the order among stills.
- Screen check on a sandbox: the queue view with a still, a GIF and a video waiting, one stopped half way.

## What do both steps leave alone?
- The page pass (PA5): a `video` is not swapped yet, an animation in an `img` is, as soon as its row is drawn.
- The Translations screen's group and the file doors (PA6).
