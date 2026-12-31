---
name: picture-text-languages-fresh
description: An open row of the Artifact Canvas's Languages list when the picture is saved meanwhile (#23926): its boxes follow the new texts, typed words stay, a refused save reads the list itself
module: image_editor
---

## What does an open row do when the picture is saved meanwhile?
- Whenever the list is read again under it (Ctrl+S, a draw, a save by a colleague) its boxes become the picture's texts of now (`M.languageTextsFresh()`, `langTextsFresh()`): a typed box keeps its words, an untouched one takes the stored ones, a text that is gone goes (#23926).
- A save refused because a text is no longer the picture's (409, `changed: true`) reads the list itself and says "The picture was saved with other texts meanwhile: …"; nothing was written, the next "Save texts" sends the kept words.

## Where is it tested?
- `tests/picture_language_texts_screen_test.php` (the boxes, and a refused save over an editor of stubs); `picture_language_texts_test.php` (`changed` in the answer).

Related: docs/memory/core/picture-text-languages-texts.md, docs/memory/core/picture-text-translation-hand.md
