---
name: image-editor-glass-blend-motion
description: Artifact Canvas glass with a blend mode, in a blended group, and on a moving layer: what it blurs in a save (blendPaint's under canvas) and how the stage keeps its backdrop in place (glassMoved)
module: image_editor
---

## What does glass with a blend mode blur in a save?
- All that lies beneath it, as on the stage. A blended layer or group is painted on a clear canvas of its own; `blendPaint(g, mode, draw, below)` hands `draw(c, under)` a canvas `under` with everything so far mixed in, and `glassPaint(g, gl, mode, l, cut, under)` blurs that one.
- Before #17550 the glass found only its own clear canvas: with Multiply, or in a group with a blend mode, the saved picture, a frame and a video held no blur while the stage showed it.

## What happens to the backdrop when a glass layer moves?
- It stays where it is; only the shape it shows through moves, as in the download. `motionGroup()` calls `glassMoved(g, l, st)`: the backdrop's `<use>` undoes the transform of the layer's group, the blur scales with the layer.
- The Draw animation draws the layer's own stroke, not the backdrop's shapes; the backdrop fades in with the fill.
- Before #17550 the stage's backdrop slid, turned and grew along with the layer while playing.
- At a blurred colour edge the stage and the save may differ by some 30 levels while Draw plays; at rest they agree within 2.

## How is it checked?
- `tests/image_editor_glass_eyedrop_hunt_test.php` (Node, a stand-in document): the canvas glass reads in a blended layer and a blended group, the backdrop's transform, blur scale and fade.
- Sandbox, stage at 100 % against the saved picture: Multiply, a blended group, clipped, under a second glass, turned, over a gradient, a text and a device, all within 2 levels.

Related: docs/memory/ui/image-editor-glass.md, docs/memory/ui/image-editor-blend-photo.md
