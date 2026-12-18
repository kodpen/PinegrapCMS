---
name: canvas-photo-panel-layer
description: Plan canvas-photo-panel, steps PP2 and PP3: Crop and Adjust on a picture layer of a canvas, kept as fields; what the assistants get of the free photos
---

## How does Crop work on a canvas? (PP2)
- With no picture layer selected, or several, the panel is one line: "Select a picture on the canvas to crop it." A video, an svg layer and an Unsplash photo (kept by its address) are not cropped; the line says so.
- The crop is kept as fields, never cut into the pixels: Apply turns the picture layer into a rectangle photo frame holding the same picture (`ui/image-editor-frames.md`: `src`, `pw`, `ph`, `zoom`, `fx`, `fy`), its box the crop box. The stage, a save, an animation and every export then draw it with the drawers they have. `credit`, `alt`, `fileId`, `fileName`, the turn and the opacity are carried; the frame's panel shows the credit line as a picture's does.
- In the mode the whole photo shows faint round the box, as "Move the photo" draws it; the box's handles cut and the photo stays still. The Crop panel's ratio tiles; the foot bar with Reset, Cancel and Apply; one undo step. Crop on such a frame opens the mode again with the whole photo.
- Rotate, Straighten, Crop shape and Output size are an opened photo's and are not drawn here. The box stops where `FRAME_ZOOM`'s top stops it; the step raises the top when the frame's drawing holds.

## How does Adjust work on a canvas? (PP3)
- A field `adjust` on a picture layer and a filled frame: the eight adjustments, the filters as their fixed values (`ui/image-editor-adjust.md`); no vignette and no sharpening, as Adjust inside. Absent is today's picture.
- One pure function gives the matrix and gamma from the numbers (`colorMatrix()`): the layer's `node()` sets the SVG filter, its `paint()` the same numbers on the save's canvas. A saved PNG is laid beside the stage.
- The panel is Adjust's own, scoped to the layer as `adjustTarget()` scopes it. With nothing to adjust, one line: "Select a picture on the canvas to adjust it."

## What do the assistants get?
- Owner: "asistanlar bu görselere erişebilsin". It joins the step that widens the open canvas's operations (agent channel message 3661), not this plan.
- Operation `add` takes a photo by `source` and `id`. The server checks it with `ws_canvas_photo_find()` (`workspace/agent-canvas-stock-photos.md`) before the operation goes on the line. The open canvas places it as a pick does; a talk's design as `POST messages/{id}/canvas/photo` does. At most six photos an answer.
- Pinegrap AI gains a search tool over `ws_canvas_photo_search_read()`; Claude reads the same list.

Related: docs/memory/plans/canvas-photo-panel.md, docs/memory/ui/image-editor-frames.md, docs/memory/ui/image-editor-adjust.md, docs/memory/workspace/agent-canvas-stock-photos.md
