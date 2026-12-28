---
name: image-editor-assistant-looks
description: How the open canvas runs change_canvas's looks (assistLooks()), the ground's gradient and texture, a device, a layout and a ready look, and the rows they leave
module: image_editor
---

## How are looks written on a layer?
- `assistLooks(l, op)` (model, ASSIST section), called from `assistStyle()` on style and add: the looks `assistLookKeys(l.type)` allows (the server's `ws_canvas_look_kind_keys()`), written as the panels write them (`workspace/canvas-look-fields.md`) through the looks' own norms (`gradNorm()`, `glassNorm()`, `textureNorm()`, `shadowNorm()`, `textArc()`, `textEcho()`, `textSplice()`, `textMarks()`).
- A text's shadow: the op's pixels divided by its size; colour `M.shadowColor(color, alpha)`.
- A look the kind does not take is left out; a style that sets nothing is `nofit` ("Not done: … does not take this change.").

## How is the ground set?
- background: a colour sets `artboard.background` and drops `grad`; `gradient` sets `grad` (`blobsNorm()` first, then `gradNorm()`), `texture` the ground's texture; null takes either away. A colour with a texture keeps the texture.

## How are a device and a layout added?
- device: `M.deviceLayer(kind, board, middle)`, `w` scales it about its middle, x and y place it, tone and address through `M.deviceNorm()`.
- layout: `M.layoutFrames()` from the op's `cells` over x, y, w, h (the whole board without them), gap, corners (the layout's radius) and margin (`LAYOUT_START` for the missing), one new group (`groupNewId()`); each frame gets its own id; a name is numbered.
- Both answer one row, "Added …" with the first layer's name.

## How is a ready look applied?
- look: `M.lookApply(doc, look)` with the look of `LOOKS_READY` of that id; the new document's parts replace the old. Row "Applied a look" (`assistDidLook`, `pg_image_editor_strings_assistant()`). On a picture `noboard`, an unknown id `nofit`. Locked layers stay; the answer's `kept` counts them and the row says it (`image-editor-looks-locked.md`).

## Tests?
- `tests/canvas_look_fields_test.php` under Node. Added by plan `image-editor-modern-looks.md`, step ML20.

Related: ui/image-editor-assistant-steps.md, workspace/assistant-talk-canvas-looks.md, ui/image-editor-looks.md
