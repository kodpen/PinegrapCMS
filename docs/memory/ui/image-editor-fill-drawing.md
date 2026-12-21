---
name: image-editor-fill-drawing
description: The drawing of the Artifact Canvas's Fill part and gradient bar (ML1 and ML2), removed at the plan's close-out: in git at 352d88f7cd, what each board showed, which step built which line
---

## Where is the drawing, and whose is it?
- Removed once ML1 and ML2 landed (`workflow/drawing-leaves-repo.md`): in git at `352d88f7cd`, `docs/memory/ui/image-editor-fill-drawing/`: the sheet `fill.html`, its board pages, `board.css`, `theme.js`, and the sheet rendered dark and light (`fill-dark.jpg`, `fill-light.jpg`, 1850 px wide).
- The architect's, for the plan `image-editor-modern-looks.md`: the one part of its own kind that plan adds, the gradient bar, with the Fill part around it. It asks nothing of the owner (his choice of the packages is `workflow/decisions-made-product-251.md`), so it was not posted for him.
- A board is the panel itself, drawn by the editor's stylesheet in a page of its own; the sheet shows each in a frame. Opened from a checkout the pages need the built `pg_image_editor.min.css`.

## Which board shows what?
- 1 today's Draw panel with a box chosen (the fill is three words: No fill, Color, Tint); its markup is the running editor's.
- 2 the Fill part with Gradient chosen: kind tiles, the bar, the way row, the stop's colour, ready gradients.
- 3 the same part with Color chosen: nothing opens under the tiles.
- 4 a blank canvas's background with Blobs chosen: the ground's four tiles, the colour row with its add and remove dots, Softness, Shuffle.
- 5 the new parts at twice their size in their states: the bar at rest, a stop chosen, adding, dragging a stop off, keyboard focus; the kind tiles; the way row for linear and radial; a ready gradient at rest, hovered, chosen.
- 6 what the canvas draws from the same numbers: a linear and a radial shape, a poster on blobs.

## Which step builds which line?
- Each numbered line of the sheet ends in its step (the sheet is in Turkish, as the owner reads it). ML1: lines 1 to 4, 6, 10 to 15, 17, 18. ML2: lines 5, 7 to 9, 16, 19.
- The sheet's table names each part's markup: `div.pgie-part.pgie-fill`, `div.pgie-gbar` with `div.pgie-gbar-track` and a `button.pgie-gstop[role=slider]` per stop, `div.pgie-gway`, `div.pgie-grads` of `button.pgie-grad`.
- The rules under "The Fill part's own rules" in `board.css` are the product's to take; the rules above them are the side panel's kit, which that panel's plan builds first.

## How was it used?
- Each step built what its lines said and laid its panel beside its board; where the plan's screens file and the drawing differed, the drawing won. The built Fill part is the reference now.
- The Draw panel's other parts on boards 2 and 3 only show where Fill sits; they are turned by the side panel's plan, not by ML1.
- A new class is checked against the editor's stylesheet before it is used: `.pgie-hint` is the editor's own (the Select tool's hint, hidden on a short window) and hid a head's note on a board until the note was renamed `.pgie-aside`.

## What was not drawn?
- A text's background (ML2) and a text's own fill (ML9): the same part and bar. The Glass tile (ML17). The phone's sheet: the part stands there in the same order.

## Where does it go when the work is done?
- The folder leaves the repository at the plan's close-out (ML21), `workflow/drawing-leaves-repo.md`; what the parts are then stands in the Fill part's own memory file.

Related: docs/memory/ui/image-editor-modern-looks.md, docs/memory/ui/image-editor-modern-looks.md, docs/memory/workflow/drawing-leaves-repo.md
