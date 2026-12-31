---
name: picture-text-languages-hunt
description: Bug hunts of a picture's texts in the Languages list (2026-12-31, #23842, #23926): a draw from an earlier document, an open row over a picture saved again; what read clean, what is left
module: picture_translation
---

## What was fixed?
- Two people at once: a colleague saved the picture while the list was open, then "Save texts" drew the language from the document the list still held, with the stamp of the new one. The server kept the earlier picture as "Picture drawn" for good (a resized picture was refused as "Invalid request."). The answer of `picture_language_texts` now carries `hash`; another one than the list's makes `langTextsSaved()` read the list again before it draws.
- A canvas saved for the first time, or whose first text was just saved, had no Languages button until it was closed and opened again: Save leaves the canvas open, and only opening a file read the list. A hook of `Editor.keptHooks` (`pg_image_editor_artboard.js`) reads it after each Save.
- A canvas of several scenes saved as a still showed no layer names under its source texts: `M.languageTextNames()` keyed them by scene, as an animation's. It takes `motion` now.
- Tests: `tests/picture_language_texts_screen_test.php`, `picture_language_texts_test.php`.

## What read clean?
- `pg_tr_hand_save()` and `pg_picture_tr_texts_answer()`: the role, the strings of the file alone, the refusals, a text changed elsewhere, an emptied box.
- The draw's stamp, read again before the keep, and the keep's lock.
- The page: og:image, its size, the JSON-LD and the picture itself follow a drawn, an emptied and a resized picture (tried on a product page).
- In a sandbox at 1,440 and 390 px, light and dark: no translation, the longest text, a refused text, a lost connection, the question on leaving, 60 texts, a language added later.

## What did the second hunt fix (2026-12-31, #23926)?
- An open row kept the texts it was opened with: after Ctrl+S or a colleague's save it showed words the picture no longer had and lacked the new ones, and "Save texts" was refused (409) until the list was closed, which lost everything typed. The row now follows the list (`core/picture-text-languages-fresh.md`).
- A still with the same words in two layers said "3 texts are not translated" over two boxes; a row counts strings now (`pg_picture_tr_text_counts()`).
- "Changes not saved yet are not in these pictures." stayed after Ctrl+S had saved them under the open list.
- A source written right to left stood in the panel's direction, its "!" on the wrong side; source and box have `dir="auto"`.

## What did the second hunt walk and find sound?
- In a sandbox: an animation (two texts, its copy made while the row stood open and was typed in), a photo (typed, drawn, emptied), a signed-out session (the words stay, saved after signing in again), a language switched off and on, a picture moved, saved and closed (its language drawn again), an emoji, "<3", a line break, a member without the role at 390 px, dark.
- In code: a file's copy takes its texts with it (`pg_file_versions_copy()`); a binned file's save is refused by `pg_picture_tr_source_file()`.

## What is left?
- "Same" on a source that itself reads as a tag ("Size <M> only") is refused with the check's sentence: the shared save's rule (`core/picture-text-translation-hand.md`).
- A language switched off while its row stands open answers "Invalid request."; the typed words stay in the boxes.

Related: docs/memory/core/picture-text-languages-texts.md, docs/memory/core/picture-translation-hunt.md
