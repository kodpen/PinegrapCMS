---
name: image-editor-area-odd-cases
description: Artifact Canvas Select area in odd states: a Keep or Remove brush without its subject, Remove background inverted, Keep only beside the picture, how far a soft edge reaches
module: image_editor
---

## What does a press do when the picked brush has lost its subject?
- It draws a rectangle. Keep and Remove need a subject op (`M.subjectIndex()`); after Deselect, a new shape or an undo took it away, `areaKind()` in `pg_image_editor_area.js` picks the Rectangle again, in `areaDown()` and when the panel draws.
- Before #17423 the brush stayed picked: a press on the picture did nothing and no shape tile was on.

## What does Remove background keep on an inverted selection?
- The subject. Select subject then Invert selects the background, so `areaRemoveBackground()` takes the selection with the invert off (`areaRingsOf()`, the outline of any selection, which `areaRings()` caches for the document's own).
- Before #17423 the background became the cut-out piece over the picture erased whole, the reverse of the button's name. The rest of the flow: `image-editor-remove-background.md`.

## What does Keep only do with a selection beside the picture?
- Nothing, and the selection stays: `areaKeep()` returns when the selection's box misses the crop (or the picture's frame on a canvas or a straightened picture).
- Before #17423 the crop shrank to one pixel at the selection's corner and the rest was erased. A box half on the picture still crops to the part on it.

## How far does a soft edge reach past the outline's box?
- `M.redactGrow(l, k)` is the one rule: 1.5 x feather plus twice the subject's soft edge (the guided filter averages twice), its radius rounded to whole mask pixels, at least one (`k`: mask pixels per unit).
- It sizes a save's mask (`M.redactRegion()`: Erase inside, Adjust inside), the cut-out (`areaCutout()`: Copy and Cut to a layer, Remove background) and Keep only's crop, always inside the picture.
- Measured on a flat picture, where the filter spreads farthest: at one soft edge past the outline 12 % is still opaque, at two nothing.
- Before #17423 (cut-out) and #17512 (mask, crop) the edge was cut flat at the box: up to half the opacity lost at the subject's top, left, right and bottom.
- Keep only on a feathered selection keeps the box as its crop: the rest's feather also fades at the crop's own sides, so the picture shows through a little at its rim (not fixed).

## Why does the soft edge read a copy of the alpha?
- `M.matteMask()` works in 256 px tiles; each reads the alpha as it was drawn. Before #17512 a tile read its neighbour's softened edge: a seam of up to 23 of 255 where a tile's side crosses the edge.

## How is it checked?
- `tests/image_editor_area_tools_test.php` (Node, a bare editor: core, layers and area parts, a 200 x 100 photo; the mask against one drawn over the whole picture), `tests/image_editor_subject_test.php` (the tiles).
