---
name: bug-hunt-areas-picture-motion
description: Bug hunt of the picture motion twin (includes/fn/picture_motion.php against pg_image_editor_model.js, #14798): two faults fixed, what was read clean
module: picture_motion
---

## What did the hunt fix?
- A non-string in or out `ease` ran PHP's loose `switch`: `true` (and `0` on PHP 7) eased as `out` on the server, linear in the editor. Now linear (`pg_picture_motion_ease()`).
- A phase `kind` of `'0'` or a list was unset for PHP's `empty()` but set for the editor: the server kept a loop the exit cuts and drew a layer past its own end (`out.at`), and `pg_picture_motion_held()` let it through. Now set as JavaScript reads it; held answers `kind`.
- Both only in a document the editor and the API never write (they write names); fixtures in `tests/fixtures/picture_motion/motion.json`.

## What was read clean?
- Every twin function against its model side: eases, spans, delays, own end, in/loop/out, keys (edges, equal times: no division by zero), the key list's clean-up and stable order, a group's keys, Attach to (shared groups, circles), the group target's box, docMotion, baseAt, sceneList, sceneAt (boundaries, transition length capped by the scene), sceneView, sceneTransitionAt, and the frame as the editor's `renderFrame()` (pg_image_editor_scenes.js) and `paintMoving()` compose it.
- A differential run of 1,050 random documents (odd values, scenes, groups, attachments) at every 100 ms, the edges and random times through both twins: no difference.
- `pg_picture_motion_held()` against the editor's timed painting: video clips are the only layers with their own time; a stroke drawn on is refused by `pg_image_draw_film()`.

## What was left as it is?
- Values neither side writes and JavaScript itself breaks on: string box numbers (JavaScript joins them), a typed text that is `true` or `0`, scenes without ids or a `doc.scene` naming none, a list in place of keys.
