---
name: image-editor-drawing-3d-loop
description: A 3D drawing that moves on the Artifact Canvas: the fold Movement, "Make the loop", the layer over the still, the -loop files beside the canvas, what ends a loop, reduced motion on a page
module: drawing_3d_loop
---

## How does a person make a 3D drawing move? (#20806)
- The fold "Movement" of a drawing's panel, over "Scene": a select for each thing (None, Floating, Spin, Sway, Swing, Pulse, Hop), "Length" 2 to 8 seconds, "Make the loop". "Set by the assistant": a list, numbers or keys of an assistant's recipe.
- `assets/js/pg_image_editor_drawing3dloop.js` (part `drawing3dloop`), `includes/fn/drawing_3d_loop.php`, both loaded only with the editor.
- An assistant orders one with `seconds` of `draw_3d`: `workspace/assistant-3d-loops.md`.

## What does the drawing keep?
- `drawing3d.loop` { `move` {thing: movement, '' for none}, `seconds`, `of` (the drawing it is made of), `want` (the loop awaited), `made` {id, clear, seconds, width, height, fileId, name, url} }.
- A movement is no `change`: it orders no draft. The order's recipe holds it (`M.drawing3dLoopScene()`), whole and without `change`.

## Where is the loop?
- With a ground: an MP4 in Files beside the canvas and a video layer `loop3d` right over the drawing, under its words. The layer is made from the field at every change (`M.drawing3dLoopSync()`): locked, so a press reaches the drawing; the drawing's box and animation; gone with the drawing, back with an undo. Deleted from the layers it stays away.
- At rest the layer shows nothing: the drawing under it is the still, on the server too. A canvas longer than the loop repeats it (`M.clipAt()`, twin `pg_picture_clip_at()`); one nothing else moves on becomes as long as the loop.
- Without a ground (#22353): the same layer as a picture clip of the animated WebP (`made.film`, `image-editor-animated-picture.md`), with the drawing's shadow. The still under it is hidden while the film has a frame (`drawing3dStills()`), or two would be seen through each other; thumbnails and an SVG show the still.
- Save writes `<canvas>-loop.webp` and `-loop-still.webp`, for a page. Until then `src` is `loop3d:<id>`, read by `drawing3d_loop_file`.
- One made before (no `film`) stays a file only.
- `Editor.motionDocks` keeps the functions as they were at load: a wrapped `clipsUpdate()` misses a seek; add a dock.
- Cropped, mirrored, faded or filtered: the layer goes until it is taken back; with a ground the button is off and says so.
- Words on a thing do not move with it; the panel says so.

## How is it waited for?
- Ordered with `wait=0`; the browser asks every 3 seconds, every 10 after a minute. `want` holds the site's id: a canvas saved and closed meanwhile asks for it when opened again, and then has unsaved changes.
- The drawing changed, the loop stopped, or its order undone: it is stopped at the address and never lands. A draft's full size changes nothing (`of` follows).
- Refused, failed or the day used up: `want` goes, the sentence stands, the button is ready again. Nobody drawing for two minutes: `want` stays for the next opening.
- The file is kept two days in the cache (the address keeps it one), with the Files row it became for each folder, so two windows leave one file.
- "Largest file" of the canvas's settings bounds an MP4, not PHP's upload limit.
- A Workspace canvas has no Files: the button says so (`Editor.drawing3dLoopKeeps()`).

## What does a page do?
- The names' rule stands in `includes/fn/turning_object.php`. `pg_picture_loop_page()` (`picture_loop.php`), over the finished page: an `<img>` of a `-loop.webp` whose still exists gets `data-pg-still`, and one script shows the still under `prefers-reduced-motion`, live. No `<picture>`: it would break ratio boxes. Not in an e-mail.
- Rename both files alike, or the still is not found and the picture moves for everybody.

Tests: `tests/drawing_3d_loop_test.php`.

Related: docs/memory/ui/image-editor-drawing-3d.md, docs/memory/ui/image-editor-drawing-3d-hand.md, docs/memory/ui/image-editor-clip.md, docs/memory/designer/responsive-images.md
