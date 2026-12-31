---
name: picture-text-languages-hunt
description: Bug hunt of a picture's texts in the Artifact Canvas's Languages list (2026-12-31, #23842): a draw from an earlier document, the button after a first text, names in a still of scenes; what read clean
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

## What did the second hunt walk (2026-12-31)?
- An animation, a photo, a file copied, replaced, binned and restored, and a language switched off, each with a language's row open.

Related: docs/memory/core/picture-text-languages-texts.md, docs/memory/core/picture-translation-hunt.md
