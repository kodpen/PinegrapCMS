---
name: agent-canvas-length
description: How an agent finds that a canvas's length can be changed (scene, action duration, also with one scene): the word used, the tool texts, the refusals that name the way out, the room they have
---

## How is a canvas made longer?
- `{"op":"scene","action":"duration","duration":10000}`, 1000 to 60000 ms: the open scene's length, or another's with `scene`. A canvas of one scene takes it too, without `scene` (`ws_canvas_board_scene()`, `agent-canvas-scenes.md`). A key past the end is refused until then.

## Which word is used?
- "length" in every text an agent reads; `duration` only as the field (`motion.duration`) and the action. Before (#23214) it was "the animation's length" in one place and a "duration" done to scenes in another, and nothing tied the two, so an agent asked for an eight-second move could answer that it cannot be done.

## Where is it said?
- The full way is in the refusals, read only when needed (`ws_canvas_edit_error_text()`): `key` (a `t` past the end) and `scene` (a length outside its range).
- `/canvas/motion` takes no `scene` operation, so its description names the edit route.
- A few words in `edit_canvas`, `read_canvas`, the edit route's `operations` parameter (all an MCP client reads of it) and the routes' `details` (OpenAPI). The agent guide says nothing of a canvas's operations.

## How much room is there?
- `workspace_messages_canvas_edit` sits within 20 bytes of its 4,096 and the motion route's description within a few characters of its 600 (`api/mcp-tool-budget.md`): new words there replace others. `edit_canvas` is sent with every step that calls for the canvas group (`workspace-ai-step-size.md`).
- Tests: `tests/workspace_agent_canvas_length_test.php`.
