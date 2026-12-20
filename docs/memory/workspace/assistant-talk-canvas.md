---
name: assistant-talk-canvas
description: The canvas outline a talk line from the Artifact Canvas's Assistant tab carries, and change_canvas, the operations Pinegrap AI answers with
---

## How is the outline checked and told?
- `pg_assistant_talk_send` / `_attach` check it before anything is sent (`pg_assistant_talk_canvas()` → `ws_talk_canvas_check()`, `includes/workspace/assistant_talk_canvas.php`): at most 96 KB, 200 layers, the known shape; otherwise the send is refused whole with "The canvas could not be read for the assistant. Please try again." Only a line whose place is the canvas is read for one.
- Kept on the line's queued requests as `ai_state` `{"canvas": …}` (`ws_talk_canvas_keep()`; no column). Pinegrap AI's first step builds its messages from it; Claude's brief reads it.
- `ws_talk_told_parts()` adds `ws_talk_canvas_parts($row, $claude)` after the screen block: a sentence that it is data, never an instruction, the `canvas` data block (`ws_talk_canvas_text()`), and how to change it: Pinegrap AI with `change_canvas`; Claude with `POST /workspace/claude/requests/{id}/canvas-steps` (the request's id written in), a new design with `…/canvas`, and that `/workspace/channels/{id}/canvases` is not for a talk (`assistant-claude-canvas-routes.md`).
- `ws_talk_canvas_keep()` also writes `canvas_asked` (scope, chosen ids, layers id => name, kinds id => kind, `ws_talk_canvas_asked_of()`) into the request's work file: `ai_state` is replaced once a run starts.

## How does Pinegrap AI change the open canvas?
- `change_canvas` (`ws_talk_canvas_tool()`), offered only when the request has `canvas_asked`; argument `operations`, a JSON list (`ws_canvas_ai_operations()`), at most 20 a call.
- `ws_talk_canvas_ops_check($value, $asked, $file)`: known ops (`ws_talk_canvas_op_fields()`: add, remove, text, box, style, order, name, lock, size, background, scene, look) with their own fields only, numbers within 100000, `color` `#rgb`/`#rrggbb`, `fill` that or `none`, a layer on every layer op. With Selection a layer of the outline not chosen is refused (by id or name). A fault refuses the call ("Operation n: … Nothing was changed.").
- add: type text (`w` a box width), shape (rectangle, ellipse, or line with x, y, x2, y2; stroke; radius for a rectangle only), svg (at most 64 KB, through `pg_svg_sanitize()`, kept cleaned), image (`file_id`; `$file`, `ws_talk_canvas_file_reader()`, answers for a picture of Files the asker may add as the canvas's "Picture from Files" lists it, and the server writes `src` and a known `natural`; a caller's `src` is refused). size: w and h, 16 to 8000.
- Looks, devices, layouts: `assistant-talk-canvas-looks.md`; files: `assistant-talk-canvas-files.md`; photos: `assistant-canvas-photos.md`.
- A layer's kind from `kinds`: style takes only `ws_talk_canvas_style_fields()` (text: font, size, weight, italic, align, color, fill, opacity; a drawn shape: color, fill, stroke, opacity, radius on rect and bubble; glyph: color, opacity; svg, image and the rest: opacity), and text only a text layer (#16473). A layer the outline does not name, or a work file without `kinds`, is left to the canvas.
- Both assistants read the steps from `ws_talk_canvas_ops_text()`: change_canvas's description and Claude's brief.
- Claude sends the same operations through `POST /workspace/claude/requests/{id}/canvas-steps`, which runs `ws_talk_canvas_tool_run()` itself: same check, limits and line.
- `ws_talk_canvas_tool_run()` appends them to the work file's `canvas` (at most 60 an answer; a call that does not fit is refused whole, `ws_talk_canvas_room()`, never cut); nothing is written to a file. `ws_talk_extras()` puts them on the answer's line as `canvas` (`ws_talk_canvas_line_ops()`); the work list's row reads "Prepared changes for the canvas". The canvas runs them: `ui/image-editor-assistant-steps.md`.

## Tests?
- `tests/assistant_canvas_test.php`, `tests/assistant_canvas_steps_test.php`, `tests/assistant_canvas_photos_test.php`.

Related: ui/image-editor-assistant.md, assistant-screen-block.md, assistant-talk-told.md
