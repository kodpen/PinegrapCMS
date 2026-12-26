---
name: image-editor-drawing-3d-mode
description: The Artifact Canvas Photo item's 3D mode: "Search 3D things", the groups, tiles, what a press places and how it is taken back, "Ask the assistant for a scene", the action drawing3d_things
module: drawing_3d_things
---

## What is the 3D mode?
- The mode `drawing3d` after Photos in the rail's Photo item, on a canvas and on an opened photo, as Photos is. A person searches the catalogue's ready things and places one as a 3D drawing (`image-editor-drawing-3d.md`).
- While 3D is not offered no list of tools has it: `M.resolveTools()` is wrapped in `pg_image_editor_drawing3d.js`. An answer `off` meanwhile takes the mode from the open canvas (`drawing3dGone()`).

## How is its panel put together?
- The Photos mode's parts, classes and sizes (`image-editor-photos-mode.md`): "3D things" with "Search 3D things" (300 ms after typing), the select of groups with "All groups" first, tiles in two columns, "More things"; then, where the Assistant tab shows, "Ask the assistant for a scene", which opens that tab with "Draw a 3D scene on this canvas:" begun in its empty field.
- Nothing is asked before the mode opens. Answers are kept by search, group and page for that editor; one with a missing picture is not, and the mode opened again asks anew.
- What keeps a person from drawing (the day used up, nobody drawing, the order limit) stands over the tiles, which are disabled until its time is over. A refusal stands there with "Details" and on the stage.

## What does a press do?
- Until the draft comes there is no layer: the tile's picture stands faded on the stage (`d3things.places`), so a refusal, a closed canvas or an undo leaves nothing. Undo takes back the thing pressed last before any step of the document.
- The draft becomes a chosen picture layer in one undo step (`drawing3dLand()`), in the page it was pressed in, also when another is open now. A crop, a language's view or a running save holds it back; a save waits for it.
- Its place: the middle of what is seen, or where the tile was dropped, a step further while another drawing stands exactly there; 1200 x 1200 see-through, at most 40 % of the board.
- The same tile pressed while it is being drawn adds nothing. Chosen in this mode counts as at hand: the full size is ordered when another is chosen.
- The recipe is `M.drawing3dThing(name)`: one item, id `thing`. A later step changes the placed layer with `drawing3dDraw(layerId, { change })` (`{"items":{"thing":{…}}}`).

## What does the server do?
- `drawing3d_things` { q, group, page }: 24 a page from the kept catalogue (`pg_drawing_3d_find()`), pictures as data: addresses, `groups`, `held`; 60 a minute a person. It asks the status when the kept one is older than ten minutes, a minute while nobody draws.
- The search reads the names of every language, `words` and the group, without accents and with one i (`pg_drawing_3d_fold()`); a thing whose shown name holds it comes first.
- Pictures not kept yet are asked for side by side (`pg_drawing_3d_things()` over `pg_curl_run_many()`); one that does not come shows the box icon and does not count the address as away when others came.
- Group names: `pg_drawing_3d_group_name()`, a `lang()` text for each of the catalogue's eighteen keys; an unknown one shows the catalogue's words. `tools` is "Hand tools" on screen ("Aletler"): "Tools" is translated "Araçlar" for the menus.
- Tests: `tests/drawing_3d_things_test.php`.

Related: docs/memory/ui/image-editor-drawing-3d.md, docs/memory/ui/image-editor-photos-mode.md, docs/memory/platform/drawing-3d-client.md
