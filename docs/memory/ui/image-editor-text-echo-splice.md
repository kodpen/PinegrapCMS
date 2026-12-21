---
name: image-editor-text-echo-splice
description: Text echo and splice on the Artifact Canvas (ML10): the echo and splice fields, one effect at a time with the shadow, the Text panel's Effects part, drawn the same on the stage and the save
module: image_editor
---

## What do echo and splice store?
- A text layer's `echo`: `{ count, dx, dy, color? }`; `count` 1 to 5 copies, `dx`, `dy` in em (parts of the size), at most 1 em (`M.TEXT_EFFECT_REACH`). `M.textEcho()` answers null for no object or no offset.
- `splice`: `{ dx, dy, color? }` in em: the outline stays and the fill moves (`M.textSplice()`).
- `color` is `#rrggbb`; absent, an echo copies the text's own letters (fill, gradient, picture, outline) and a splice moves the text's own fill. A hollow text's splice moves a fill in the text's colour.
- Ready values: `M.TEXT_EFFECT_READY` (echo 3 copies at 0.06 em, splice 0.06 em down and right).

## Why one effect at a time?
- Plan step ML10: the Effects part joins echo and splice with the shadow's kinds. `M.textEffectKind(l)` answers echo, then splice, then the shadow's kind; `M.textEffects()` drops the shadow when an echo or a splice is drawn, so a document with several (only an API could write one) draws one.
- The panel's tiles set one and clear the others (`echo`, `splice` deleted, `shadow` set to null).

## How is it drawn?
- Copies: `M.textEchoCopies(echo)`, the farthest first; copy i of n lies i offsets away at opacity 1 - i/(n+1).
- Stage `textNode()`: each copy a `<g>` with `translate()` and `opacity` inside the turned group, so the offset turns with the text; a coloured copy is the letters with fill and stroke in that colour. Splice: the fill letters moved, then the outline letters (`fill: none`).
- Canvas `textPaint()` / `drawBody()`: background (`drawBack()`), then the copy's letters once on a canvas of their own laid on at each place, or the moved fill and the outline (`drawLetters()` modes all, stroke, fill). The text's own canvas is widened by `M.textEffectReach()`.
- A splice always has an outline: the text's own, else 0.04 em in the text's colour (as a hollow text).
- Straight and curved (ML8) texts and ML9's fills draw it alike; `textLayout()` places every letter.

## What does the panel show?
- The Text panel's Effects part, after Text background and before Details, always shown: tiles None, Soft, Hard, Glow, Echo, Splice in three columns, each an "Aa" in its effect (`.pgie-fxtile`).
- Its Details fold is `this.shadowMore`. A shadow kind shows the Shadow part's colour and rows (`image-editor-shadow.md`; its tiles left out). Echo: colour (clear = the text's own), Copies, Distance (px, 1 to the size), Angle. Splice: colour, Distance, Angle.
- The outline stays under the text's own Details. Labels: `pg_image_editor_strings_text_effects()`, merged into `pg_image_editor_strings_text()`.

## What does not follow it?
- The server's drawing leaves a text with `echo` or `splice` to a browser (unknown fields; `tests/image_editor_text_test.php`). A .pptx scene keeps such a text as a picture (`slideBox()` answers null).
- Text to outlines and the typing box show the plain text.
- Added by plan `image-editor-modern-looks.md`, step ML10.

Related: docs/memory/ui/image-editor-text.md, docs/memory/ui/image-editor-shadow.md, docs/memory/ui/image-editor-text-fill.md
