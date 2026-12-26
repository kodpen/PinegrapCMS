---
name: api-file-drawings-on-a-thing
description: operations of POST /files/drawings: a price or a picture laid on a thing of the 3D drawing (on), checked and refused as on a channel's canvas; what a rehearsal says is laid where
module: picture_drawing_3d
---

## How does a price stand on a thing of a file's 3D drawing?
- `operations` beside `drawing`, as on `POST /workspace/channels/{id}/canvases`: `{"op":"add","type":"text","text":"-20 %","on":{"drawing":"<id>","item":"tag"}}`; a picture takes type `picture` with `file` or `file_id`, a public file of the site. Over an `svg` as over `layers`, or with neither.
- Here every operation is an add with `on`: whatever stands free is a layer.
- The words follow the thing when the drawing is changed later in the Artifact Canvas (`ui/image-editor-drawing-3d-words.md`).

## Who checks it?
- The canvas's own functions, for both routes: `ws_api_canvas_drawing_drafts()` finds the drafts named, `ws_canvas_design3d_over()` makes the operations and words a refusal with the operation's number, `ws_api_canvas_drawing_said()` names the routes in it. 422 on `operations`.
- An unknown thing is refused by its name with the things words have a place on. Another application's draft reads as an unknown one.

## What does the answer say?
- `laid`, in a rehearsal too: for each its `item`, `n`, `type`, `text` or `file`, and `x`, `y`, `w`, `h`, `rot` in pixels of the picture; `inside` is false where the picture's edge cuts it (a `width` and `height` of another shape than the draft's `board` cut the drawing and what stands on it). `texts` counts the laid texts too.

Related: docs/memory/api/api-file-drawings.md, docs/memory/api/api-3d-channel-canvas.md, docs/memory/ui/image-editor-drawing-3d-words.md
