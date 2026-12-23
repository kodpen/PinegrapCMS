---
name: picture-text-auto-server
description: Translated canvas pictures drawn by the server with nobody there: the job's draw, PHP twins of the language document and fit, what waits for a panel, budget and mark
module: picture_server_draw
---

## When does the server draw?
- `translation_job.php` (every five minutes) runs `pg_picture_tr_draw_due(20)` after `pg_tr_jobs_run_due()`, only while the mark is set (`pg_picture_tr_marked()`, no query; `picture-text-auto-rows.md`). The module `includes/fn/picture_server_draw.php` is loaded there, not by `functions.php`.
- Nothing is read where `pg_image_draw_can()` fails shapes or text (no Imagick, a failed probe, a pause; `platform/image-server-draw.md`) or without the tables.

## Which rows does it draw?
- The queue's query (`pg_picture_tr_queue_sql()`, 200 rows) over every folder: no user, so no edit right is asked; a folder in the Recycle Bin and an ERP document are left out, as `pg_image_editor_file()` leaves them for a browser.
- Canvas documents only (`pg_picture_tr_live_doc()` kind `canvas`): a photo is a browser's work. An animation is made over runs (`picture-text-animation-server.md`, video `picture-text-animation-video.md`).
- Before a row is drawn the font files its document lacks are fetched, in a time beside the drawing's (`platform/image-server-draw-font-fetch.md`).
- One row after another (`pg_picture_tr_draw_due_with()`): a row starts only while one drawing's time (`pg_image_draw_limits()['seconds']`, 8) is left in the 20 seconds, as its budget.

## How is a language's picture made?
- `pg_picture_tr_language_doc()`, `_fit()` and `_floor()` twin `M.languageDoc()`, `M.languageFit()` and `M.languageFloor()`: the floor by the source's size on the artboard's shorter side (`picture-text-translation-fit-letters.md`), `fit` 1 below it. Both run the fixtures `fit.json` and `doc.json`; a change to one changes the other and the fixtures.
- `pg_picture_tr_language_fitted()` twins `M.languageFitted()`, the editor's loop: each text grown into its room, wrapped past its width, then put (`picture-text-fit-room.md`, `picture-text-fit-wrap.md`). The widths are the server's own (`pg_picture_tr_server_layout()`: the font file's letter advances, as `pg_image_draw_plan()` lays a text out), so a picture may differ a little from a browser's (poll 143).
- Then `pg_image_draw_plan()`'s verdict on the fitted document, with no picture resolver: a sticker, an effect (a shadow, an outline), a picture layer, a system font list (`sans`), a face the server has no file of and could not fetch, a letter the file lacks, a script it does not draw: the row is left for an open panel, the mark kept, and planned again at each run until a panel draws it.
- Poll 143 (`workflow/decisions-made-product-75.md`) named what the server draws as plain text and shapes; picture layers wait too, as their files would need a reader's rights.

## How is it kept?
- `pg_image_draw_guarded()` runs the paint; a PNG not of the artboard's size is dropped. It is compressed (`pg_process_image_file()`), then the document and the words are read again: a stamp (`pg_picture_tr_stamp()`) changed meanwhile leaves the row, as a browser's stale stamp gets 409.
- Kept by `pg_picture_tr_keep()` with user 0: `drawn_by` 0, the files row's `user` 0, the page cache marked. A row drawn here is state 1, so neither the queue nor a panel draws it again while it is up to date.

## When is the mark cleared?
- When the queue's query finds no row, its token unchanged. After a run that drew something the query is asked once more (`pg_picture_tr_mark_check_with()`), which clears the mark when nothing is left. A row left (an animation in progress too), or an empty answer (animations left out) keeps it.

## What shows it?
- System Status, row Canvas Drawing: shown with the Workspace on or a target language (`pg_tr_target_languages()`), its words naming agents' canvases, translated pictures or both.

## Tests?
- `tests/picture_translation_server_test.php`: the twins on the shared fixtures (PHP and Node), the fit with a stub layout, a plain document planned, what is left (a sticker, an effect, a missing font, a picture layer, a photo), the budget, the mark, the job's and System Status's places; the paint only with Imagick (not in CI); no database path.
