---
name: bug-hunt-areas-canvas-groups
description: Bug hunt canvas-groups (2026-12-08): an agent's Group and Ungroup on a canvas; the PHP twins fuzzed against the editor's model, a locked layer brought in by its group refused
---

## What was read?
- `includes/workspace/canvas_groups.php` whole, its use in `ws_canvas_edit_apply()` (`group`, `ungroup`, `order`, `remove`), `ws_canvas_layer_index()`, the scene add with `copy`, and the GROUP section of `assets/js/pg_image_editor_model.js` (read only).
- `tests/workspace_agent_canvas_groups_test.php`.

## Do the PHP twins match the editor?
- Yes. `ws_canvas_group_make()`, `_break()`, `_new_id()` were run against `M.groupMake()`, `M.groupBreak()`, `M.groupNewId()` in Node on 1,200 random documents of six steps each, and `ws_canvas_group_tidy()` against `M.groupTidy()` on 8,000 random layer lists with unordered groups and stale looks: the same layers every time.
- The one difference: the editor keeps an empty `gfx` object on a layer whose `grp` changed, PHP drops it. Both draw the same; not a fault.

## What was fixed?
- A locked layer changed by a group: `group` checked only the layers it named. A named member inside a group brings its whole group as one item, so a locked layer of that group was put into the new group (its `grp` written, its place moved) though a locked layer takes only `name` and `lock` (`agent-canvas-layer-writes.md`). Now refused `locked` (`ws_canvas_group_op()`), test `test_workspace_canvas_groups_refuse_a_locked_layer_its_group_brings`.

## What was left, and why?
- `order` on a member: `front` moves the whole group to the front (the gather puts it where the topmost member lies), while the editor's order moves a member only inside its group (`M.groupReorder()`). The gather is the written behaviour (`workspace/agent-canvas-groups.md`); making `order` follow `M.groupReorder()` changes what the agent's `to` and `target` mean, so it is not a hunt's change.
- `remove` of a member can end a group of two whose other layer is locked (its `grp` goes); the editor's delete does the same, and it changes no look of the locked layer.
- A scene added with `copy` keeps the copied layers' group ids, as the editor's `M.sceneAdd()`; ungroup works on the open scene only, so no wrong layer is touched.
