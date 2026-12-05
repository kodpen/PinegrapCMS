---
name: bug-hunt-areas-canvas-board
description: The bug hunt of the Workspace canvas board and scenes (canvas_board.php, #13689): two faults fixed, one issue opened, what read clean
---

## What did the hunt read?
- `includes/workspace/canvas_board.php` (size, background, scenes, the scenes read) and `tests/workspace_agent_canvas_scenes_test.php`; `pg_image_editor_model.js` (`mapLayer()`, `applyBoard()`, the `scene*()` steps) as the twin, read only; the board branch of `ws_canvas_edit_apply()`.

## What did it fix?
- A scene name could be a scene id: on a canvas of one scene the name check ran before the content became `s1`, so `name: "s1"` was taken and that name never reached its scene (the id wins). The name is now checked once the scenes are made (no scene's id, no other scene's name), and a new scene's id skips ids a name holds (`ws_canvas_board_scene_add()`).
- A board resize rewrote a data layer's `rot` into -180 to 180: the server's upright kinds lacked `data`, which the editor's `M.UPRIGHT` has. `ws_canvas_board_shift()` now keeps it.

## What became an issue?
- #13694: an `svg` or `chart` operation on a presentation replaces the whole document and drops every other scene (`canvas_edit.php`), a behaviour question.

## What read clean?
- The presets and pixel sizes, the rounding as JavaScript rounds, every layer kind moved in every scene, the background, add/choose/remove/transition/duration against the twins, the 30-scene cap, the read of the scenes.
