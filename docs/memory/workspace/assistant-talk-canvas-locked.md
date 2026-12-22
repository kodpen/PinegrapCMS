---
name: assistant-talk-canvas-locked
description: The Artifact Canvas outline tells a locked and a hidden layer; a change_canvas or canvas-steps step on a locked layer is refused at the call unless unlocked first (#17728)
---

## How does an assistant know a layer is locked or hidden?
- `M.assistOutline()` puts `locked: true` or `hidden: true` on a layer that is, and nothing on one that is not. `ws_talk_canvas_check()` keeps them (a value that is not true or false refuses the outline) and the canvas block writes `[locked]`, `[hidden]` after the layer's box.
- `ws_talk_canvas_ops_text()`, read by both assistants, says what they mean: unlock first, change, lock again, or say it is locked; a hidden layer is changed but not seen, and no operation shows it, so the answer says so.

## What does the server do with a step on a locked layer?
- `ws_talk_canvas_ops_check()` refuses it with the way out ("unlock it first with lock"), as it refuses a photo's background, so an answer never claims it. Only `lock` runs on a locked layer, the canvas's own rule (`M.assistApply()`).
- Locks are followed step by step (`ws_talk_canvas_locked_after()`), also over the answer's earlier calls: `ws_talk_canvas_tool_run()` hands over the work file's `canvas` as `$before`.
- A step on a hidden layer runs.
- An outline or a work file without the fields (an editor loaded before them) is taken as before: nothing is known to be locked, and the canvas lists the refused step.

## What was the symptom?
- The answer said the locked rectangle was moved, while the row under it read "Not done: … is locked."

## Tests?
- `tests/assistant_canvas_test.php` `test_assistant_canvas_locked_and_hidden`.

Related: assistant-talk-canvas.md, assistant-talk-canvas-photo.md, ui/image-editor-assistant-steps.md
