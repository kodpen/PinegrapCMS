---
name: agent-canvas-groups
description: An agent groups and ungroups layers of a canvas (canvas_groups.php, GO5): the group and ungroup operations, grp in the read, the PHP twins of the editor's group steps, what order and remove keep
---

## What do the operations do?
- `group` (`members`: two layers or more of the open scene, by id or name): the items they make in the group they share (a layer, or a whole group inside it) become one group on the place of the topmost (`ws_canvas_group_make()`, twin of `M.groupMake()`). Its id is the first `g<n>` no layer of any scene uses (`ws_canvas_group_new_id()`).
- `ungroup` (`group`: a group id of the open scene): its layers stay in place, in the groups around it (`ws_canvas_group_break()`).
- Refused (422 on `operations`): fewer than two items, a name not on the scene (`layer`), a locked member (`locked`), an unknown group (`group`). A member that brings its whole group brings that group's layers: a locked one among them is refused too (`locked`; before the bug hunt `canvas-groups` it was grouped silently).
- A group's own keys are written by the key operations (`agent-canvas-keys.md`); its opacity is not. A group left with one layer loses its look (`ws_canvas_group_tidy()`).

## Where does a group live?
- On its layers: `grp`, the outermost first, as the editor keeps it (`ui/image-editor-groups.md`). No schema. A group's members lie next to each other.
- `order` and `remove` run `ws_canvas_group_tidy()` after them, as the editor does after a delete: a group of one layer ends, and a member moved out of its group's run is gathered back where the topmost member lies.

## What does a read give?
- `GET /workspace/messages/{id}/canvas` and `read_canvas` give each layer's `grp` (`[]` outside groups, `ws_canvas_layer_read()`).

## Where is it tested?
- `tests/workspace_agent_canvas_groups_test.php`: group, nested group, ungroup, remove and order, refusals, ids over scenes, a lone group's look, the rows of the route and tools, and the same steps run through `pg_image_editor_model.js` in Node giving the same layers.
