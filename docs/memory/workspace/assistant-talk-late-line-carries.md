---
name: assistant-talk-late-line-carries
description: What a line written while the assistant works keeps for the question it becomes when it came too late: the open canvas, "Think deeply", the screen's text; what it does not
module: assistant_panel
---

## What does a late line's question know?
- What the line was sent with: the open Artifact Canvas (`canvas_asked`, so `change_canvas` is offered), "Think deeply" (`think`) and the screen's text (`screen_view`). Files, notes, the outline, the canvas's picture and the screen's picture are kept by the message and were never lost; in the Studio the page and the chosen element go along (`ws_talk_added_ask_page()`).
- `ws_talk_added_with()` writes `canvas_asked` and `think` to the line's own requests, and beside the line (`with` of its entry in `added`) where it joined running work. `ws_talk_added_ask()` hands them on, also when the late line joins another late line's request.
- Before, the keepers wrote to the line's own request alone; a joined line had none, so the assistant said that it could not reach the canvas (#22739).
- A new mark that a line's request carries in its work file goes through `ws_talk_added_with()`, or a late line loses it.

## What does it still not carry?
- "Read my plans" turned on only for it: turning the switch off takes it from the open requests, and a waiting line is none.
- A leave "For this job": any new line ends it.
- The canvas is told as it was when the line was written; the first `change_canvas` answers with the layers as they are now.

Tests: `tests/workspace_assistant_talk_added_test.php`. Related: docs/memory/workspace/assistant-talk-line-while-working.md, docs/memory/workspace/assistant-canvas-live.md
