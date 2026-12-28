---
name: image-editor-shadow
description: Artifact Canvas shadow (ML6): l.shadow on drawn layers, texts, pictures, stickers, icons, elements and photo frames; the core's Shadow part and its tiles, Details and units
module: image_editor
---

## What does a shadow store?
- A layer's `shadow`: `{ color, blur, dx, dy }`. `blur` is the canvas's `shadowBlur` (twice the SVG `stdDeviation`); `dx`, `dy` fall the same way at any angle.
- Lengths are px of the rotated space, but a text's are parts of its size (`image-editor-text.md`). The colour is `#rrggbb` or `rgba()`.
- `M.shadowNorm()` (model, SHADOW section) answers null for no colour, a clear one, or no blur and no offset: drawn as before.

## Which layers draw it?
- Drawn layers (and paths) and texts draw their own in `node()` and `paint()` (`image-editor-draw.md`, `image-editor-text.md`).
- A drawn layer's stage filter covers `M.drawnBounds()` grown by its line plus `M.shadowRegion()`, in user space (#17402): as a share of the bounding box a level line (no height) vanished with its shadow and a thin shape's shadow was cut.
- A text under 1 opacity is saved as the stage draws it: shadow cast from the opaque text on a canvas of its own, laid on at the opacity (#17402); before, the shadow tinted the half-clear letters.
- A picture (`image`), a sticker, an icon (`glyph`), an element (`svg`) and a photo frame gain it in `pg_image_editor_shadow.js` (`layerShadow()`): stage, `layerNode()` wrapped in a `<g>` with an `feDropShadow` filter over `M.shadowRegion()`; canvas, `paintLayers()` paints the layer (clipped) on a canvas of its own and puts it on with the canvas shadow (`shadowPaint()`).
- So the shadow lies outside the layer's clip and its colour adjustment on both. A moving layer's: `image-editor-looks-in-motion.md`. On an opened SVG file these types draw and offer none (`svgFileId`).
- The server's drawing does not know `shadow`: such a layer is left to a browser (`tests/image_draw_test.php`).

## What does the Shadow part show?
- `shadowParts(shown, unit, set)`: tiles No shadow, Soft, Hard, Glow (`.pgie-kinds4`, each square casting its shadow in the panel's ink, `.pgie-fk-sh`). The tile is read from the shape: no blur is Hard, no offset Glow, else Soft (`M.shadowKind()`), so a changed one keeps its tile.
- With a shadow, a Details fold (`this.shadowMore`): the colour control (the picked colour keeps the shadow's alpha, `M.shadowColor()`), Blurriness and Distance slider rows, the Angle field (0 right, 90 down; `M.shadowPolar()`, `M.shadowAt()`). A drag is one undo step.
- Ready shadows are `M.SHADOW_READY` (the Text panel's three) times a unit: a text's size, another layer's shorter side at most a third of the board's (`M.shadowUnit()`).

## Where is it offered?
- Text: as tiles of the Text panel's Effects part beside Echo and Splice, one effect at a time; its fold and rows come from `shadowParts()` (a text's em values shown in px, `M.shadowScale()`; `image-editor-text-echo-splice.md`).
- Draw's style (`drawStyle()`, so the Draw tool and Select of drawn layers and paths): for the selection only; what is drawn next takes none.
- Select's panel of pictures, stickers, icons, elements or frames (one type), and the Sticker tool's panel with such a selection. Several layers: the first one's shadow, set on all.

## How is it checked?
- `tests/image_editor_shadow_test.php`: norm, tiles of the Text panel's saved shadows, units, colour parts, distance and angle, the filter's region.

## Where did it come from?
- Plan `image-editor-modern-looks.md`, ML6. The Text panel's three shadow buttons became the shared part; its labels moved to `pg_image_editor_strings_shadow()`.

Related: docs/memory/ui/image-editor-texture.md, docs/memory/ui/image-editor-draw.md, docs/memory/ui/image-editor-text.md
