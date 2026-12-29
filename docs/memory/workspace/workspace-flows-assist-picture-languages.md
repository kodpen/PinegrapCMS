---
name: workspace-flows-assist-picture-languages
description: The words of a job's picture in the site's other languages (words_in): where they are kept, when they are written, the pictures copied under them, right to left, what reads them before they are public
---

## How does a job give a cover's words in the other languages?
- `draw_picture`, `draw_canvas` and `edit_canvas` take `words_in`: a JSON object language → {a text as it stands in the picture: its translation}. It is offered only on a site with another language (`ws_assist_pl_tools()`).
- The answer names what is missing (`words_missing`) or refused (`words_refused`: empty, over `WS_ASSIST_PL_TEXT_MAX` characters, a lost placeholder). `edit_canvas` with operations "[]" takes the words alone.
- They stand with the made thing in the job's config (`made[].words_in`), and in its card beside the picture ("DE: … · FR: …").

## When are they written, and who draws?
- Once the picture is put on a record or page (`ws_assist_picture_put()`): `ws_assist_pl_put()` writes them to the translation store as the assistant's, status machine, only where a text has NO translation in that language. A person's or an engine's words stay.
- The server draws each language as for any picture (`core/picture-text-auto-server.md`), queued by the record's save when a page shows those records translated, else by the first visit in that language. Until then the page shows the picture as it was drawn.
- A cover a person draws or places (`ws_talk_picture_copy()`, `change_cover.php`) goes the old way: nothing here is asked.

## Which pictures under the words are copied too?
- The server reads a layer only when every visitor may open its file (`pg_picture_tr_server_picture()`), so `ws_assist_pl_ground()` copies pictures into the public one's folder and its layers name the copies.
- The rule: a picture goes public only where the job made it itself and the cover shows it. With any other closed picture in the document, or in that of a picture it was drawn from (`ws_assist_pl_own()`), nothing is copied: every language shows the cover as drawn.
- A 3D drawing's file is no made thing: `made[].drew` notes it with its SHA-1.
- An undone change, or one refused after its cover was put, moves cover and copies (`put.beside`) to the Recycle Bin (`ws_assist_pl_left()`). A refused one names its pictures as before (m1), so the next press lays them anew.

## Words given after the cover was put?
- They enter the store only as a change is applied: with none waiting `edit_canvas` answers `words_late`, and `ok` false when words were all it was given.

## What about right to left?
- No picture is drawn in such a language. A site that has one tells the assistant to put no words in a picture for a record or a page, and offers no `words_in` for a new one.

## Who reads the words before they are public?
- Architect (2026-12-28): a cover's words are text of the article, in every language, wherever the article's words are checked. `ws_assist_pl_shown()` gives them for a change that puts m1, `ws_assist_pl_record()` for the pictures a record holds.
- A picture edited, or given other words, after the second check has seen its change is checked again: `ws_assist_pl_unseen()` takes that verdict back.

## A trap met
- A channel's cards load `assist_picture_card.php` and nothing of this file: a function the card calls lives in the card's file, or the whole channel answers 500. A script that had loaded both did not show it.

## What was tried?
- Sandbox, PHP 8.3 with Imagick, German and French, the 3D service's stand-in (confirmed 1, 2026-12-28): a plain and a 3D cover, a new record published, each language's page with its own cover, Undo; the second check's text held the words in every language. Not tried: a real model, words inside drawn SVG art (they are art, no text layer).

Tests: `tests/workspace_assist_picture_languages_test.php`.
Related: docs/memory/workspace/job-post-with-cover.md, docs/memory/workspace/workspace-flows-assist-picture.md, docs/memory/workspace/content-abilities-today.md
