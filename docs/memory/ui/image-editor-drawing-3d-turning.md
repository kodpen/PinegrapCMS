---
name: image-editor-drawing-3d-turning
description: The switch Turning object of a cut-out 3D drawing on the Artifact Canvas: 36 views of the chosen thing, when they are ordered, the field turn, the file on Save, the slider, the GLB file
module: drawing_3d_turning
---

## What does the switch "Turning object" do? (#20803)
- It has the chosen thing of a cut-out drawing (see-through ground) drawn from all sides: a `turn` drawing, 36 views, so that a page can turn it. Off until a person sets it; an assistant sets it (`turning` of `draw_3d`) only when asked for something that turns. Owner: a switch of its own; nothing else asks for the views.
- Code: `assets/js/pg_image_editor_drawing3dturning.js`, `includes/fn/drawing_3d_turning.php`. A drawing without the switch keeps the document and the requests it had (a test).

## When are the views ordered?
- When the drawing is left, beside the full size; also when a canvas saved without them is opened again. A Save orders them and does not wait.
- Once for a thing that looks as it does: `of` is a sum of the recipe without that thing's own turn. A new colour or shape asks again; turning by hand does not; undoing the colour brings the first set back.
- `only` is the thing's id, `height` the drawing's own (4.5 where it has none), `side` a sixth of the smallest picture limit of the site, 160 to 512 (426 at 2560): the site would make a wider file smaller.
- It counts for the day's long drawings. A refusal's sentence stands under the switch, not when "3D drawing" above says the same.

## What does the field keep?
- `turn` { `item`, `of`, `id`, `frames`, `columns`, `side`, then `src`, `fileId` }. The switch sets `item` alone; `drawing3dTurnSettle()` fills the rest with each redraw, without an undo step.

## Which file does Save make?
- The save's `turns` carry the WebP; `pg_drawing_3d_turn_store()` writes it beside the canvas as it came, never through the picture processing, which would draw it again. Name: `pg_turning_object_file_name()` of `turning_object.php`, its end `-turn36`. A second save makes none.
- The saves that take `turns`: Files (`pg_image_editor_pictures_saved()`) and a Workspace canvas (`ws_canvas_turns_keep()`), 20 sets at most.

## What does the slider "Turn" show?
- With the set there, the view nearest its angle stands in the drawing's place, as high and round the same middle; no draft is ordered while it is held, one when it is let go. Of several things only the chosen one turns; the drawing stands faintly under it.
- Not with a tilt or lean, another change waiting, or a mirrored picture: the drawing is made anew as without the set.
- View k is taken as 10 x k degrees from the thing's front; the address's contract does not name the direction.

## What does "Download the 3D file (GLB)" do?
- It gives the model kept at the address with the views, named after the thing. After about a day it is gone there: the panel says that the thing is drawn again, orders the same recipe, then gives the file. The site does not keep it.

## What is met while trying it?
- `php tools/drawing_3d_stand_in.php --slow=12` shows the state line for long enough. A headless browser without a UTF-8 locale calls a download with a Turkish letter "download"; the name is right.
- Tests: `tests/drawing_3d_turning_test.php`.

## Can one drawing have a turning object and a loop?
- Yes: "Movement" stands under "Turning object", one save writes both files. A movement is not part of what the thing looks like (`M.drawing3dTurnOf()`), so it orders no new views. A new colour orders new views when the drawing is left; the loop is made again only by its button.

Related: docs/memory/ui/image-editor-drawing-3d.md, docs/memory/ui/image-editor-drawing-3d-hand.md, docs/memory/platform/drawing-3d-client.md
