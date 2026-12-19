---
name: image-editor-scene-ground
description: A canvas scene's ground gradient or blobs (doc.artboard.grad) across scenes: sceneList, sceneOpen, sceneAdd, sceneView, the played scene's ground on the stage (#16729), the .pptx and the assistant
module: image_editor
---

## How does a scene carry its ground gradient?
- `grad` goes with its scene like `background`: `M.sceneList()` answers it (only when the scene has one), `sceneOpen()` puts it away and brings it back (deletes it when the scene has none), `sceneAdd()` copies it, `sceneView()` draws a scene with its own.
- A .pptx scene with a ground `grad` stays one picture (`slideBoxes()`); a text with `bgGrad` already did.
- The assistant's flat `fill` or `background` deletes the shape's `grad`, the text's `bgGrad` or the ground's `grad` (`assistApply()`).

## What does the stage show for a played scene without a gradient?
- Its own colour, no gradient. While the playhead is in a closed scene, `sceneShow()` paints `M.sceneView(doc, i).artboard`, the ground the save, the thumbnail and the SVG draw.
- Why: it merged the open board with the `sceneList()` entry, which has no `grad` key for a plain scene, so the open scene's gradient or blobs stayed on the stage (#16729). Test: `test_image_editor_fill_played_scene_ground`.
- A text's `bgGrad` has no such trap: a closed scene's layers are its own arrays.

## Where did it come from?
- Plan `plans/canvas-modern-looks.md`, step ML2, PR #16676; the played scene's ground fixed by #16729.

Related: docs/memory/ui/image-editor-fill-grounds.md, docs/memory/ui/image-editor-scenes.md, docs/memory/ui/image-editor-scenes-play.md
