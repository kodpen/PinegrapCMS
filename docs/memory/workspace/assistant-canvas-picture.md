---
name: assistant-canvas-picture
description: Both assistants see the open Artifact Canvas as a picture: the rules that bind it, Claude's canvas-picture route, and the words on laying a design over a photo
---

## Why does the assistant see the canvas?
- Owner (2026-12-21): on a bicycle photo he asked the Assistant tab for an ad; the answer put the headline and circles over the bicycle. The outline names a photo's kind and box, never what it shows.

## Which rules bind it?
- Architect (2026-12-21): the canvas's picture goes with every line asked from the Assistant tab, with no switch: the person asks about this canvas. "Watch my screen" (`workflow/decisions-made-product-271.md`) is for screens, not for this.
- Architect (2026-12-21): the picture is a small copy (the open scene flattened, JPEG, 1024 px long side, at most 400 KB), kept with the request's work file; never in the database, never in Files. Drawing and keeping: `ui/image-editor-assistant-picture.md`.
- Architect (2026-12-21): both assistants get it (`workflow/decisions-made-product-272.md`). A model that reads no pictures gets the outline and a sentence saying so, so its answer says it could not see the photo instead of guessing.

## How does Claude read it?
- `GET /workspace/claude/requests/{id}/canvas-picture` (`ws_api_claude_canvas_picture()`, `api_claude.php`): the kept JPEG as its own bytes (`binary`, `api_send_file()`), `workspace:read`, `mcp` false, open to the asker's own session (`ws_api_claude_session_routes()`).
- Through `ws_api_claude_talk_request()`: 409 `closed` / `not_talk`; 409 `not_canvas` without `canvas_asked`; 404 `not_found` when no picture is kept, or the line is not the asker's, or they may no longer read the talk (`ws_talk_canvas_picture_file()`, shared with Pinegrap AI's `ws_talk_canvas_picture_url()`).
- After steps the canvas took, the kept file is the canvas as it is then (`assistant-canvas-live.md`).
- The file is read inside `ws_talk_answering()`: before, Claude's own application read no talk there and the route always answered 404.
- Claude's brief (`ws_talk_canvas_parts($row, true)`) ends with `ws_talk_canvas_picture_words($meta, true, $route)`: read the picture at that address before any step, its size, and the boxes' scale and offset. No picture kept: the same "only by the outline" sentence Pinegrap AI gets.
- The routine's text (`ws_claude_routine_text()`, `claude.php`) names the route beside canvas-steps.

## What is said of the notes' numbers on it?
- `ws_talk_canvas_notes_marked()`, after the picture's words, the same for both: the magenta numbers are the person's notes, not part of the design, never to be removed, copied or given room; which notes it does not show (a closed scene's). Only when the picture names its `marks`, and not to a model that reads no pictures.

## What is said about a design over a photo?
- `ws_talk_canvas_over_photo_text()`, inside `ws_talk_canvas_ops_text()`, so change_canvas's description and Claude's brief both carry it: look at the picture first, find the subject and the quiet areas; keep text and shapes clear of the subject; a ground (a shape with some opacity, or glass) behind text where the photo is busy; say in the answer what was seen and where each thing went; with no picture, say the photo could not be seen.

## What is not taken up?
- Pictures attached in a channel: #17190.

## Tests?
- `tests/assistant_canvas_test.php` (`test_assistant_canvas_picture_words`, `_over_photo_words`, `_picture_file`), `tests/assistant_canvas_notes_test.php` (`_marked_picture`), `tests/claude_canvas_test.php` (`test_claude_canvas_picture_route`).

Related: ui/image-editor-assistant-picture.md, assistant-talk-canvas.md, assistant-claude-canvas-routes.md
