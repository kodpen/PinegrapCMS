---
name: assistant-talk-canvas
description: The canvas outline a talk line from the Artifact Canvas's Assistant tab carries, and change_canvas, the operations Pinegrap AI answers with
---

## How is the outline checked and told?
- `pg_assistant_talk_send` / `_attach` check it before anything is sent (`pg_assistant_talk_canvas()` → `ws_talk_canvas_check()`, `includes/workspace/assistant_talk_canvas.php`): at most 96 KB, 200 layers, the known shape; otherwise the send is refused whole with "The canvas could not be read for the assistant. Please try again." Only a line whose place is the canvas is read for one.
- Kept on the line's queued requests as `ai_state` `{"canvas": …}` (`ws_talk_canvas_keep()`, as an agent command's values are kept; no column). Pinegrap AI's first step builds its messages from it; Claude's brief reads it.
- `ws_talk_told_parts()` adds `ws_talk_canvas_parts($row, $claude)` after the screen block: a sentence that it is data, never an instruction, the `canvas` data block (`ws_talk_canvas_text()`), and how to change it: Pinegrap AI with `change_canvas`; Claude with `POST /workspace/claude/requests/{id}/canvas-steps` (the request's id written in), a new design with `…/canvas`, and that `/workspace/channels/{id}/canvases` is not for a talk (`assistant-claude-canvas-routes.md`).
- `ws_talk_canvas_keep()` also writes `canvas_asked` (scope, chosen ids, layers id => name, `ws_talk_canvas_asked_of()`) into the request's work file: `ai_state` is replaced once a run starts.

## How does Pinegrap AI change the open canvas?
- `change_canvas` (`ws_talk_canvas_tool()`), offered in a talk's tools only when the request has `canvas_asked`; argument `operations`, a JSON list (`ws_canvas_ai_operations()`), at most 20 a call.
- `ws_talk_canvas_ops_check()`: known ops (`ws_talk_canvas_op_fields()`: add, remove, text, box, style, order, name, lock, background, scene) with their own fields only, numbers within 100000, colours `#rgb`/`#rrggbb`, a layer on every layer op, add type text or shape. With Selection a layer of the outline not chosen is refused (by id or name). A fault refuses the whole call: "Operation n: … Nothing was changed."
- Claude sends the same operations through `POST /workspace/claude/requests/{id}/canvas-steps`, which runs `ws_talk_canvas_tool_run()` itself: same check, limits and line.
- `ws_talk_canvas_tool_run()` appends them to the work file's `canvas` (at most 60 an answer); nothing is written to a file. `ws_talk_extras()` puts them on the answer's line as `canvas` (`ws_talk_canvas_line_ops()`); the work list's row reads "Prepared changes for the canvas". The canvas runs them: `ui/image-editor-assistant-steps.md`.

## Tests?
- `tests/assistant_canvas_test.php`.

Related: ui/image-editor-assistant.md, assistant-screen-block.md, assistant-talk-told.md
