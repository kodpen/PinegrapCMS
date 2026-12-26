---
name: image-editor-text-kerning-weights
description: Where a letter stands on a text layer with letter spacing (its pair's kerning kept), and the one list of font weights (300 to 900, 500 and 800 included) the editor and the server read
module: image_editor, image_text_weights
---

## Where does a letter stand when a text has letter spacing?
- At the width of the line up to and with the letter, less the letter's own width, plus the spacing of the letters before it (`textLayout()` in `pg_image_editor_model.js`). A pair's kerning so moves the pair's second letter, as the browser draws the word whole.
- Before, it stood at the width of the text before it: the kerning of a pair fell on the letter after the pair. "Tarih" at 52 px, Inter 700: the "a" stood at 34.7 px in place of 30.9.
- The edges a highlight and a By word / By letter entrance are cut at (`textStops()`) follow the same rule, else a mark would begin inside its letter.
- An older document with letter spacing, or with a curved text, is drawn a little closer at such pairs when it is next painted. The document itself is not rewritten.
- The server places letters by the same rule, with the pairs it reads from the font file (`platform/image-server-pair-kerning.md`).

## Which weights may a text have?
- 300, 400, 500, 600, 700, 800, 900: `TEXT_WEIGHTS` in the model, `pg_image_text_weights()` in `includes/fn/image_text_weights.php` for every PHP list (an agent's write, a split SVG, font pairs, the drawing guide, the faces the server draws). A test holds the two alike.
- A number between is snapped to the nearest (`pg_image_text_weight_near()`); italics are 400 and 700.

## What if a family lacks a weight?
- Google Fonts answers the link's list (`linkFamily()`) with the weights the family has, so the whole list is asked for at once. Only a request for one weight alone that the family lacks is refused.
- The nearest weight the family has is drawn, never a bold the browser makes up: `image-editor-text-one-weight.md`.

Related: docs/memory/ui/image-editor-text.md, docs/memory/ui/image-editor-text-highlight.md, docs/memory/workspace/agent-canvas-layer-writes.md
