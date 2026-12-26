---
name: canvas-3d-drawings-layer
description: Plan canvas-3d-drawings: what a 3D drawing is on a canvas: a picture layer with its recipe, draft first and full size after, what keeps or drops the recipe, words laid on a thing and moved with it
---

## What is a drawing on a canvas?
- A picture layer like any other, with one more field: `drawing3d` { `scene` (the recipe as drawn), `kind`, `id`, `items`, `free`, `beside` (the answer's places), `want` (the id of the full size still to come), `change` (changed by hand, not drawn yet) }. The server's drawing (`pg_image_draw_known()`) and `ws_talk_canvas_check()` learn the field; both draw the picture as before.
- Its pixels are a free photo's: a data: picture until Save makes it a `files` row (`pg_image_editor_pictures_saved()`), on the server `pg_image_editor_keep_picture()`. So the document, versions, exports, the site's languages and a visitor's page need nothing new, and an older version of the software still shows the picture.
- A recipe is 1 to 3 KB, at most 60; all of a document's together at most 300 KB (the document's own limit is 1 MB), past which no further drawing is added.

## When is which size drawn?
- What is asked for stands as a draft within two seconds. The full size (`final`) is ordered only when the drawing is left: an assistant placed it; a person chose another layer, closed the panel, saved or exported. So trying colours spends drafts, not the day's full sizes.
- The full size takes the draft's place in the same layer and the same undo step; places and recipe are the same, only the pixels change.
- Save and export wait for it at most 20 seconds ("Drawing in full size…"), then take the draft and keep `want`.
- What waits is settled by who uses the document next, no job: the editor asks once it is open; the server, before it draws a channel's canvas, makes a talk's piece or saves one into Files, over every scene (`pg_drawing_3d_settle($doc)`).
- Failed or refused: the draft stays, `want` goes. The day used up: `want` stays, a later opening gets it.

## What keeps the recipe, what drops it?
- Kept: move, size, turn, opacity, shadow, corners, crop (a frame layer then), adjustments, blend, a mirror, a copy (nothing is drawn again until one of the two is changed).
- Dropped, the layer an ordinary picture from then on: another picture put in its place, Remove background, an area erased or cut out of its pixels.

## How do words stand on a drawing? (TH4)
- Never inside it. Where words belong the recipe has a blank face (`blank`), and the answer says where they fit (`write`). A picture (a logo, a screen's picture) goes on a face the same way.
- Such a text or picture layer carries `on` { `layer`, `item`, `n`, `fit` }: the drawing's layer, the thing, which of its places, and `fit` true while it stands as it was fitted there. The server's drawing learns this field too.
- It is attached to the drawing (`att`, `ui/image-editor-attach.md`), so it follows a move. After a redraw: with `fit` it is fitted into the thing's new place; without (moved, turned or sized by hand) it goes along with the place's own move, turn and size.
- A text in the place's `ink` takes the new place's; a colour of its own stays.
- `on` goes and the layer stays where it is when the thing or its place is gone, and when it is detached.
- A title beside the things is an ordinary text: `beside` and `free` say where, nothing ties it.

## What does a person see of a drawing?
- In the layers list the picture's row with the icon `bi-box` and the drawing's name (the first thing's name, else what an assistant called it).
- While a draft is awaited: what stood there before, faded, with the editor's small spinner; never an empty box.
- Choosing it opens the picture's panel with the part "3D drawing" on top (TH3, TH9).

Related: docs/memory/plans/canvas-3d-drawings-rules.md, docs/memory/ui/image-editor-canvas-save.md, docs/memory/ui/image-editor-attach.md
