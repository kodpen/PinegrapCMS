---
name: image-editor-area-odd-cases
description: The Artifact Canvas's Select area in odd states (#17423): a Keep or Remove brush left without its subject, Remove background on an inverted subject, Keep only beside the picture, a soft cut-out's size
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

## How large is a cut-out with a soft edge?
- The outline's box grown a side by the soft edge plus 1.5 x feather (`areaCutout()`, used by Copy to a layer, Cut to a layer and Remove background), so the spread is not clipped.
- Before #17423 the canvas was the box itself: a subject cut out with its soft edge was cut flat at its top, left, right and bottom (seen on a disc).

## How is it checked?
- `tests/image_editor_area_tools_test.php` (Node, a bare editor: core, layers and area parts, a 200 x 100 photo).
