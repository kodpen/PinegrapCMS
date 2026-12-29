---
name: agent-canvas-keys
description: An agent sets Animate keys on a canvas layer or group (GO10): key, key_move, key_remove, POST …/canvas/motion, keys, groups and motion in the read, PHP twins of the editor's steps
---

## What do the operations do?
- `key` (`layer` or `group`, `t` in ms; any of `x`, `y`, `scale`, `rot`, `opacity`, `ease`): the key at `t` set, or added from where the layer stands then (`ws_canvas_key_set()`, twin of `M.keySet()`). The first key away from 0 brings a key at rest at 0. A new key without `ease` is linear (`ui/image-editor-key-ease.md`).
- `key_move` (`t`, `new_t`): the key moved, one already at `new_t` gives way (`M.keyMove()`). `key_remove` (`t`): that key goes (`M.keyDrop()`); without `t` every key goes, as the Path tab's "Remove all keyframes".
- A time lands on 10 ms and a key within 5 ms of `t` is the one meant, as in the editor. The values, their limits and the eases: `ws_canvas_key_limits()`, `ws_canvas_key_eases()` in `includes/workspace/canvas_keys.php`.
- Refused (422 on `operations`): `key` for a value out of range, a `t` outside 0 to `motion.duration`, both or neither of `layer` and `group`; `key_none` for no key at `t`; `key_group` for a group not on the open scene; `locked` for a locked layer or a group holding one; `still` for a redaction.

## How is the animation made longer, and where does an assistant read it?
- `{"op":"scene","action":"duration","duration":10000}` (1000 to 60000 whole ms) on the edit route or with `edit_canvas`, on a canvas of one scene too (`ws_canvas_board_scene()`): it sets `motion.duration`, the open scene's length. The motion route refuses it: a scene operation is an edit.
- That action stands in the refusal of a key past the length, in `edit_canvas`, in the edit route's `operations` and `details` and in the motion route's description; `read_canvas` and the read route name it (#23214, PR #23227). Before, an assistant could answer that the length was fixed.
- The refusal of a scene operation gives the ranges of a duration and of a transition's `ms`.

## Where is it kept?
- As the editor keeps it, no second format: a layer's keys in `anim.keys` beside `in`, `loop`, `out` (`ui/image-editor-keyframes.md`); a group's in `gfx[gid].keys` on every member, beside its opacity (`ui/image-editor-groups-look.md`). An `anim` or `gfx` left empty goes.
- The editor does this in JavaScript only; `canvas_keys.php` is its PHP twin, and the test runs the same steps through `pg_image_editor_model.js` in Node for the same layers.

## Which routes and tools?
- The operations are edit operations (`ws_canvas_edit_apply()`), so `POST /workspace/messages/{id}/canvas` and Pinegrap AI's `edit_canvas` take them.
- `POST /workspace/messages/{id}/canvas/motion` (`workspace_messages_canvas_motion`, `dry_run`) takes these and GO11's animation operations and runs the edit's own path; any other op is 422. A route of its own because the edit tool sits at its 4,096-byte MCP budget (`api/mcp-tool-budget.md`); the edit route names them only in `details`.
- An MCP tool: an edit of a canvas, as the edit tool is, never an own-words write (`api/api-mcp-no-tool-routes.md`).

## What does a read give?
- `GET /workspace/messages/{id}/canvas` and `read_canvas`: a layer's `keys` (cleaned, null without), `groups` (each group of the open scene: `id`, `layers`, `opacity`, `keys`) and `motion` (`duration`, `loop`, `base` of `ws_canvas_board_motion()`).

## What is not done?
- A layer's In, Loop and Out motion and the Motion popover (`motion.loop`, `motion.base`) have no operation; `edit_canvas` and the motion route's `details` say that the image editor sets them. Attach to, Follow and Detach sound: `agent-canvas-attach.md`; the route: `api/workspace-canvas-motion-route.md`.
- Built in #14622. Tests: `tests/workspace_agent_canvas_keys_test.php`.
