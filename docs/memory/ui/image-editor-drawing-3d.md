---
name: image-editor-drawing-3d
description: A 3D drawing on the Artifact Canvas: a picture layer that keeps its recipe, the draft first and the full size in its place, what drops the recipe, the panel part "3D drawing"
module: drawing_3d_layer
---

## What is a 3D drawing on a canvas?
- A picture layer (or its cropped frame) with the field `drawing3d` { `scene`, `kind` draft or final, `id`, `name` {language: name}, `size` [w, h], `names` {thing: {language: name}} where several can be written on, `items`, `free`, `beside`, `want`, `change`, `loop` }. Its pixels are a free photo's: a data: picture until Save makes it a `files` row.
- `scene` is the recipe's JSON text, not an object: documents are read as arrays in many places, where an empty `{}` becomes `[]`, which the address refuses. Read it with `JSON.parse()` / `json_decode()` without `true`. `pg_drawing_3d_field()` builds the field, for browser and server.
- Limits: a recipe 60,000 bytes, all fields of a document 300 KB (`M.drawing3dFits()`; ask it before adding one). A copy past it is an ordinary picture.

## When is the full size drawn?
- When the drawing is left: another layer chosen, its panel closed, Save, an export. Ordered once a draft (`drawing3dFinal()`); its id stands in `want` meanwhile.
- `M.drawing3dSettle()` lays it into every layer that shows that draft, in every scene. No undo step: each redraw does it, so an undo that brings the draft back shows the full size.
- Save, Save to Files, a send, Download and Save animation wait at most 20 seconds, "Drawing in full size…" on the button, then go with the draft and its `want`. While the save's request runs nothing is laid in, or the answer would point the new pixels at the draft's file.
- A document opened with a `want` asks at once; the canvas then has unsaved changes.
- Refused or failed: the draft stays, `want` goes. The day used up, or nobody drawing: `want` stays; the address's wait over, it is asked again while the canvas is open.

## How does a later step draw?
- `editor.drawing3dDraw(layerId, { scene, change, key })`, texts: a draft in that layer, one undo step; what stood there is faded under a spinner until then. A later call for the layer makes an earlier one count for nothing, but does not stop it at the address.
- A person's changes: `image-editor-drawing-3d-hand.md`; `loop`: `…-loop.md`.
- The layer's box stays as it was, also when the recipe's `size` changed.
- Actions: `drawing3d_order` (30 a minute a person), `drawing3d_read`, `drawing3d_picture`; answers from `pg_drawing_3d_told()` with the sentence for a person.

## What keeps the recipe, what drops it?
- `Editor.prototype.change` compares before and after (`M.drawing3dKeep()`): other pixels under the same drawing id drop it. Move, size, turn, looks, crop, copy keep it. On the server a template filled with another picture drops it.
- Known fields: `pg_image_draw_known()`, the slide's `SLIDE_COMMON`; the assistant's outline tells `drawing3d: true`, written "[3D drawing]", with the recipes beside it (`assistant-canvas-3d-drawings.md`).

## What does the server do?
- `pg_drawing_3d_settle($doc, $keep, $seconds)` over every scene, one file a recipe. With a session open it takes only what is ready at once. Called by `ws_canvas_drawings_settle()` before the server draws an agent's canvas and when a channel's canvas is saved into Files; a talk's piece does not call it yet.

## What shows?
- The panel's part "3D drawing" on top: "Draft", "Drawing in full size…", "Full size"; a refusal's sentence with "Details"; "Draw again" after a failure or when nobody could draw; "Write on it" for each place. The layers row: a box icon and the first thing's name in the panel's language.
- While `pg_drawing_3d_offered()` says no: nothing, a picture like any other; the field is kept.
- Tests: `tests/drawing_3d_layer_test.php`.

Related: docs/memory/ui/image-editor-drawing-3d-hand.md, docs/memory/ui/image-editor-drawing-3d-words.md, docs/memory/platform/drawing-3d-client.md, docs/memory/ui/image-editor-canvas-save.md, docs/memory/workspace/agent-canvas-picture.md
