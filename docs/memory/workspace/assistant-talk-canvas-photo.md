---
name: assistant-talk-canvas-photo
description: A photo open on the Artifact Canvas has no board: the outline says photo or blank canvas, and change_canvas refuses background, scene, size and look on a photo at the tool call (#17223)
module: image_editor
---

## What went wrong?
- With a photo open (not a blank canvas), the assistant's answer said it had made a dark ground while the work list showed "Not done: this picture has no background or scenes to change." The server checked only an operation's shape, so `background`, `scene`, `size` and `look` were accepted; the browser refused them later (`noboard`), after the answer was written (#17223).

## How does the assistant know it is a photo?
- `M.assistOutline()` (`assets/js/pg_image_editor_model.js`) sends `photo: !doc.artboard`: true for a photo, false for a blank canvas.
- `ws_talk_canvas_check()` keeps it as `photo` (true, false, or null when not sent); a value that is not a boolean refuses the outline.
- `ws_talk_canvas_text()` writes "Kind: a photo (a picture, not a blank canvas)." or "Kind: a blank canvas."; `ws_talk_canvas_parts()` adds, after the block, a sentence on a photo: no background, scene, size or look to change; a ground is a shape added above the photo (`ws_talk_canvas_photo_note()`).

## Where is the step refused?
- `ws_talk_canvas_asked_of()` keeps `photo` in the work file's `canvas_asked`. `ws_talk_canvas_ops_check()` refuses `ws_talk_canvas_board_ops()` (background, scene, size, look) when it is true: "Operation n: this canvas is a photo, not a blank canvas: … Nothing was changed." So the assistant learns it in the same run and its answer does not claim it.
- Claude's `POST /workspace/claude/requests/{id}/canvas-steps` runs `ws_talk_canvas_tool_run()`, so it takes the same check.
- The canvas still refuses them itself (`noboard`), for an answer kept before the change.

## And an outline without the field?
- An editor loaded before the change sends none: `photo` is null, no "Kind:" line, no sentence, no refusal, as before.

## What is not covered here?
- That the assistant does not see what the photo shows: `plans/canvas-assistant-sees-picture.md`.

## Tests?
- `tests/assistant_canvas_test.php` (`test_assistant_canvas_photo_outline`, `_photo_browser`), `tests/assistant_canvas_steps_test.php` (`test_assistant_canvas_steps_photo_board`).

Related: assistant-talk-canvas.md, ui/image-editor-assistant.md, ui/image-editor-assistant-steps.md
