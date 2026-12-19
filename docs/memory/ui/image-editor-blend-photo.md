---
name: image-editor-blend-photo
description: A blend mode over a photo on the Artifact Canvas (ML4): blendHere(), the base fetched before the save, the premixed overlay, the measured differences
module: image_editor
---

## Where is a blend drawn and offered?
- `blendHere()` (layers part): on a blank canvas, and on a photo opened from Files whose save can fetch its base (`opts.fileId` and the config's `api`). There the stage's `mix-blend-mode`, `paintLayers()` and the Select panel's Blend row work as on a blank canvas (`image-editor-blend.md`).
- Elsewhere (a picture without a file id, as the live site's or Workspace's `save.url` opening can be) every layer draws plain and the row is not shown: the server there lays the overlay on with plain alpha and nothing can premix it. The field stays in the document.

## How is a blend over a photo saved?
- The server is unchanged: it still lays the overlay on with plain alpha (`platform/image-editor-save.md`). The recipe, `pg_image_edit_apply()` and both engines do not know a blend.
- `send()` (core) first waits for `premixReady()`: when `M.premixNeeded(doc)` (a visible layer or a group it is in has a blend; never on a blank canvas) it fetches the base through `fetchBase(true)` (action `base` as a PNG, the save's own recipe: turns, crop, size, colour, redaction, the selection's areas). Fetched for every such save, so a turned or cropped picture never meets an older base. A failed fetch stops the save with the usual "could not save" toast; never a save without the look.
- `drawOverlay(extra)` paints the layers with every blend normal (`N`). With the base it calls `premix()`: the base as the server lays it (`premixBaseOn()`: on a grown canvas the fill, then the picture at `M.saveLayout()`'s place) and that base with the layers in their modes (`F`), then each pixel takes `N`'s alpha `a` and the colour `(F - (1 - a) B) / a`, cut to 0-255 (`M.premixPixel()`). A clear pixel stays clear; where the base is see-through `N` is kept (a blend over nothing is plain).
- `M.premixRows(read, write, h, rows)` works 256 rows at a time, so a large photo never holds its three pictures as whole pixel arrays (the canvases are kept, not their bytes).
- The frame's save hook (sticker part) calls `drawOverlay(paintFrame)`, so a framed photo is premixed with the frame over the layers. Resize's made sizes wait for `premixReady()` on each copy.

## What is not premixed?
- A language's document drawn by the painter (artboard part's language bases) and a design file's canvases call `sendBody()` themselves without a base: their overlay is plain, as before.

## How is it checked?
- `tests/image_editor_premix_test.php`: each mode at full and half alpha laid back on the base within 1 level of the W3C formula, a clear overlay, a see-through base, cutting at 0 and 255, strips over a boundary, `premixNeeded()`.
- Sandbox (2026-12-19), an 800 x 600 gradient photo with a multiply box, a soft-light box at 80 % and a plain box at 50 %, saved over the file: PNG within 2 levels of the browser's blended picture, plain and turned 90° with a crop; JPEG largest 18 (plain) and 20 (turned), on the multiply box's hard edge, the same as encoding the browser's picture as JPEG 92 alone gives (16 and 20); 99 % of channels within 3.
- The stage at 100 % against that picture: the PNG equal (0 levels); the JPEG within 10, from the browser's and GD's JPEG decoding of the original, not from the premix. One `base` request a save.
- The Blend row on a photo at 1440 and 390 (the Options sheet), light and dark.

## Where did it come from?
- Plan `plans/canvas-modern-looks.md`, step ML4.

Related: docs/memory/ui/image-editor-blend.md, docs/memory/platform/image-editor-save.md, docs/memory/ui/image-editor-render.md
