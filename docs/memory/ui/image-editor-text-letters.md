---
name: image-editor-text-letters
description: Letters of a canvas text drawn one by one (curve, spacing, typing, by letter): textLetters(), textPlaces(), textTurned(), joined Arabic, right-to-left order, the canvas's language
module: image_editor
---

## Why is a text ever drawn letter by letter?
- A curve, letter spacing, typing and the entrances by word or letter need each letter's place. Marks, units, typing and the curve's `n` still count code points, a new line as one; only the drawing groups them.

## What is one letter?
- `textLetters(list)` (model, text section): what a reader sees as one (`Intl.Segmenter`; without it one code point), so an emoji family, a flag and a letter with its accent stay whole, and the Arabic lam with its alef is one. Before #22783 a family fell apart into three faces and an accent stood beside its letter.
- `textPlaces()` answers `{ c, x, w }` per code point; the first of a letter holds all its signs, the others `c: ''`, which nobody draws.

## How do right-to-left texts stand?
- `textTurned()` puts each right-to-left stretch (`textRtlRuns()`) in reading order, numbers inside it left to right. Before #22783 a curved or spaced Hebrew or Arabic text read backwards.
- An Arabic letter keeps its joined shape alone: a joiner (U+200D) is added on the side it joins (`textJoins()`). A canvas ignores a joiner at the end of a string, so U+200F follows it (`ZWJ_AFTER`; measured in Chromium).
- A cut line (typing, a word on its own) keeps the whole line's places: `textPart()`, drawn through `M.textStrings(line)` by the stage and the save alike.

## Why does a text's canvas have a language?
- Some fonts draw a letter by its language: the small i of Bebas Neue is a capital that keeps its dot only in Turkish. A canvas outside the page has no language, so the saved picture lost the dot. Every text canvas is made by `textCanvas()` in `pg_image_editor_text.js`, and a saved SVG's `<text>` carries `lang`.

## What does not follow it?
- The server's own drawing leaves combining marks, right-to-left scripts and emoji to a browser (`pg_image_draw_text_plain()`). "Convert to outlines" turns Hebrew the same way (`image-editor-outline.md`).
- Tests: `tests/image_editor_text_letters_test.php`.

Related: docs/memory/ui/image-editor-text.md, docs/memory/ui/image-editor-text-curve.md, docs/memory/ui/image-editor-text-units.md
