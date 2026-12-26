---
name: assistant-open-canvas-drawing
description: A drawing asked from an open Artifact Canvas goes to that canvas; a file of its own only when asked for one, and the answer says when nothing went to the canvas (#21779)
---

## Where does a drawing asked from an open canvas go?
- To that canvas, with `change_canvas` (Pinegrap AI, a model assistant) or `canvas-steps` (an assistant connected over the API). A file of its own beside it is drawn only when the person asks for one. The same for every assistant, no code for one brand (PR #21815).
- Code: `includes/workspace/canvas_own_file.php`, read only for a request asked from an open canvas (`canvas_asked` in its work file). Every other place (Workspace, a task, the Page Design Studio) keeps its tools.

## What is the assistant given there?
- Not `draw_canvas`: `ws_canvas_own_groups()` takes it out of its groups into `own_file`, which no words call. `load_tools` names it with its reason, and once loaded it is offered from the next step on.
- The drawing guide (`agent-canvas-guide.md`) goes with `change_canvas` when the request's words call the canvas group and `own_file` is not loaded; the step then has 8,000 tokens to answer with (`ws_ai_step_room()`).

## What when draw_canvas is called all the same?
- `ws_canvas_ai_tool_run()` refuses before anything is made, for both doors: nothing was drawn, use the open canvas, or load the tool when a new file was asked for.
- Over the API a draw on `POST /workspace/claude/requests/{id}/canvas` takes `new_file` true, the same as the loaded tool; without it the refusal (422) names `canvas-steps` and `new_file`.

## What does the answer say?
- When the request made a file and no operation went to the open canvas, `ws_canvas_own_worded()` adds "Nothing was changed on the open canvas: the drawing is in the file under this answer." The server counts (`ws_canvas_own_only()`), so it holds whatever the assistant wrote. A picture that failed is no file.
- An operation that went with the answer may still be refused by the canvas; that is told in the canvas's own line (`assistant-canvas-live.md`).

## What did it fix?
- Once in twelve drawings `draw_canvas` was called where `change_canvas` was meant: the canvas stayed empty and the answer said the drawing was on it. `canvas_done` is set by both tools, so the check of an answer that claims work without a call let it pass.

## How is it tried?
- `tests/assistant_open_canvas_drawing_test.php`. A whole request without a real model: a model assistant of provider `custom` takes a plain http address, so a small local script can answer `/chat/completions`; Pinegrap AI's own address takes https only. Its talk opens only with a passed result in `ws_model_tests`.
