---
name: picture-text-animation-steps-page
description: Plan picture-text-animation, PA5 and PA6: the page pass swapping a video's src, poster and mp4/webm sources; the Translations screen's Pictures group, the file doors, the close-out
---

## PA5 (M): the page
- `pg_picture_tr_page_pass()` (`core/picture-text-translation-page.md`) also swaps a `video`'s `src` and `poster`, a `source`'s `src` ending in `mp4` or `webm`, and the `og:video` metas. `pg_picture_tr_extensions()` is split into pictures and videos; a `poster` takes pictures only.
- The same address rule, `?v=<drawn_at>` as a picture's, the folder join that keeps a private folder's copy private. `get_file.php` already answers ranges for any file.
- The page save's rows (`pg_picture_tr_page_saved()`, `core/picture-text-auto-rows.md`) read the same places, so a video a page shows starts to wait at the save.
- Still one `SELECT` a page; a page with no file of the site asks nothing.
- Tests in `tests/picture_translation_page_test.php`: each new place swapped, the places left alone untouched (`<script>`, `<style>`, `data-src`), a waiting row for a video, one read and one insert.
- Not a screen step. The PR says it was tried on a database with a drawn video and a poster.

## PA6 (M): the Translations screen, the doors, the close-out
- The Pictures group (`core/picture-text-translation-group.md`): a text's badge for an animation carries the film icon and opens it in the Artifact Canvas; the group's notes name animations and videos and say who makes them (`picture-text-animation-screens.md`).
- The doors (`core/picture-text-translation-doors.md`): move, delete, the Recycle Bin, restore, Disk Usage and the daily sweep treat an animation's copies as a still's; a copy is in no file list.
- System Status, row Canvas Drawing: its words say that an open panel makes animations.
- Screen check on a sandbox: the group with an animation's text, Disk Usage with a video's copies.
- Close-out: `core/picture-text-overview.md` no longer lists saved animations and videos as left out and names the new files; one memory file per part (the store's rules, the copy, the queue, the page); `ui/image-editor-animation.md` names `animation.save`.
- The PR body names the user documentation paragraphs for `/multilingual` and `/artifact-canvas` and the reworded `[NEW]` line of picture text translation.
- It deletes this file and the other panel step files; `picture-text-animation.md` and the server's file stay while PS steps are open.

## What stays open after PA6?
- The server's making: `picture-text-animation-steps-server.md`.
- An animated SVG's words, subtitles: asked for again when a site needs them (owner).
- Correcting one language's text by hand on the animation itself, without saving the animation again.
