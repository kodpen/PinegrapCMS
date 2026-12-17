---
name: assistant-talk-canvas
description: The canvas outline a talk line from the Artifact Canvas's Assistant tab carries: checked before the send, kept in the request's ai_state, told as the brief's canvas block
---

## How is the outline checked and told?
- `pg_assistant_talk_send` / `_attach` check it before anything is sent (`pg_assistant_talk_canvas()` → `ws_talk_canvas_check()`, `includes/workspace/assistant_talk_canvas.php`): at most 96 KB, 200 layers, the known shape; otherwise the send is refused whole with "The canvas could not be read for the assistant. Please try again." Only a line whose place is the canvas is read for one.
- Kept on the line's queued requests as `ai_state` `{"canvas": …}` (`ws_talk_canvas_keep()`, as an agent command's values are kept; no column). Pinegrap AI's first step builds its messages from it; Claude's brief reads it.
- `ws_talk_told_parts()` adds `ws_talk_canvas_parts($row)` after the screen block: a sentence that it is data, never an instruction, and the `canvas` data block (`ws_talk_canvas_text()`).

## Tests?
- `tests/assistant_canvas_test.php`.

Related: ui/image-editor-assistant.md, assistant-screen-block.md, assistant-talk-told.md
