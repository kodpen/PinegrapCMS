---
name: image-editor-surface-looks-hunt
description: Bug hunt of the Artifact Canvas's surface looks (gradient, blend, texture, shadow, inner light, duotone, glass): the saved picture and frame against the canvas (#22782)
module: image_editor
---

## What was looked at?
- By pixels, in Chromium: the stage at 100 % against the saved picture and against `renderFrame()` at one moment; about 150 cases. More than 150 pixels over 40 levels apart counted as a difference.
- Each look alone and two or three together on a picture, shape, text, icon, sticker, element, frame, device and data layer; turned, mirrored, cropped, grouped, clipped, see-through, copied; over a photo (premixed), on an opened SVG file, on 40 x 30 and on a resized canvas.
- Every look while the layer fades, wipes, slides, grows, spins, is typed, drawn on or comes word by word. Undo and Redo of a slider, the document through JSON and back, a scene's frame.

## What was fixed (#22782)?
- A shadow kept its length on a canvas made at another size (`image-editor-resize.md`).
- A fading, wiped or growing layer's shadow, a turning layer's shadow, a layer drawn on (two shadows, the opacity twice), a moving layer's texture in a frame, a texture lost on the stage while typing or drawing, a see-through layer of several parts: `image-editor-looks-in-motion.md`.
- A duotone or colour change tinted the inner light on the stage (`image-editor-canvas-adjust.md`).

## What was met and left?
- The word on a sticker stands higher in the file with no look on it: issue #22811.
- Letters differ along their edges, most when turned or mirrored (SVG and canvas smooth them differently).
- The 1 px edge of a drawn layer with a texture and a shadow is a little softer in the file.
- Glass at the board's edge blurs what lies past the board on the stage; the file has nothing there.
- An empty frame's dashed outline is not saved, on purpose.
- A saved moving SVG file turns the shadow with the layer: CSS moves the whole group there.

## What was not tried?
- Safari and Firefox; a real video layer's picture; a 4000 px canvas with glass and an inner light (the sandbox, without a graphics card, does not finish drawing it, before #22782 as after); restoring a version through the server.

Related: docs/memory/ui/image-editor-modern-looks.md, docs/memory/ui/image-editor-render.md, docs/memory/ui/image-editor-looks-in-motion.md
