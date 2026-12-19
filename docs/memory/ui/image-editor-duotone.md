---
name: image-editor-duotone
description: The Artifact Canvas's duotone (ML7): a filter of two colours in Adjust's Filters, one more step of the shared colour matrix, on a photo, a picture layer and a filled frame; ready pairs, Custom, tests
module: image_editor
---

## What does a person see?
- Adjust's Filters tab: under the nine filter tiles a part "Duotone" of seven tiles: six ready pairs ("Duotone 1" to "Duotone 6") and "Custom duotone", each showing the picture in its two colours (a dark-to-light band while the picture is not read yet).
- Custom chosen: two colour controls under the tiles, "Dark color" and "Light color" (the core's colour control, `X.swatches()`); a colour input's drag is one undo step.
- The same on a canvas's picture layer or filled frame (Adjust on a canvas, `image-editor-canvas-adjust.md`). Not on an Adjust inside area: the server's mask step (`pg_image_editor_mask_color()`) knows the nine filters only and refuses `duotone`.

## What does the document keep?
- `filter: 'duotone'` with `duo: [dark, light]`, two `'#rrggbb'` colours, on the document or on the layer. Another filter, None or Reset removes `duo` (`bare()` in `_adjust.js`). A duotone without a valid pair changes nothing in the browser; the server refuses it (error `filter`).

## How is the colour computed?
- One more affine step at the end of `colorMatrix()` / `pg_image_edit_color()`, after temperature and before gamma: each channel `dark + luma x (light - dark)`, luma Rec. 709 of the adjusted colour. Black to white gives the mono filter's matrix exactly.
- `colorValues()` carries the pair as `duo` when the filter is `duotone`, so every caller of `colorMatrix(colorValues(doc))` (preview, GD colour layer, render, artboard) takes it without change. `M.layerColor()` passes the layer's `duo`.
- PHP: `pg_image_edit_duo()` checks the pair (a list of exactly two strings, lower-cased); `pg_image_edit_validate()` takes `duotone` only with it and puts it in the values as `duo`.

## Which ready pairs?
- `M.duoReady(siteColours)`: six fixed pairs (`DUO_READY`); with Site colours the first two are made from them (first colour deepened 60 % to paled 75 %; first deepened 75 % to the second site colour, or the first paled 70 %), then the first four fixed pairs.

## Where is it tested?
- `tests/image_editor_adjust_test.php`: duotone cases in the model-versus-server matrix test, a pixel at its luma, mono equality, refused pairs, the area refusing it; Imagick's colour against the browser's for a duotone where Imagick is loaded.
- `tests/image_editor_canvas_adjust_test.php`: a duotone layer's stage filter values and saved pixel, the server's drawing leaving it to a browser, the panel (tiles, Custom's controls, another filter and Reset dropping `duo`).

Related: docs/memory/ui/image-editor-adjust.md, docs/memory/ui/image-editor-canvas-adjust.md, docs/memory/plans/canvas-modern-looks-steps.md
