---
name: api-3d-drawings
description: 3D drawings over the external API: the four routes, a draft's id that is one application's alone, its limits and refusals, the draft under a picture's words
module: picture_drawing_3d, agent_guide_3d
---

## Which routes draw in 3D? (`includes/api/resources/file_drawings_3d.php`)
- `GET /files/drawings/3d-guide` (`files:read`): `text`, the drawing service's guide with the two examples nearest to `for`.
- `POST /files/drawings/3d-drafts` (`files:write`, rehearsable): `scene`, or `from` (an earlier draft's id, or with `message_id` a canvas's layer, `api-3d-channel-canvas.md`) with `change`, both JSON written as a text, since an empty `{}` read as JSON becomes `[]`. Waits up to 20 seconds; answers `id`, `state`, the places, `board` (the size of a picture made of it), `room`, `notes`, `picture`.
- `GET …/3d-drafts/{id}`: the same with `reason` and `scene`, the recipe as drawn; a finished one asks nobody. `…/{id}/picture`: its look, a JPEG.
- `POST /files/drawings` takes `drawing` in place of `file` (`api-file-drawings.md`) and `operations` for what stands on its things (`api-file-drawings-on-a-thing.md`).

## Whose is a draft?
- The drawing service names a drawing by its recipe, so two applications with one recipe share it. The id an application is given is that name and an HMAC over the application's id, its owner's and the name (`api_file_drawing_3d_id()`): nothing is stored, and another application's id reads as an unknown one (404; 422 on `from` and `drawing`) (confirmed 1, 2026-12-26).
- Kept two days by the site, a day by the service.

## What is refused, and with which code?
- The checks, limits and sentences are the assistants' (`ws_canvas_ai_drawing_shut()`, `_order()`, `_waited()`, `ws_api_claude_drawing_refusal()`).
- 403 `drawing_off` on all of them while `pg_drawing_3d_offered()` says no; 429 `quota_exceeded` (the day, `api-3d-draft-day-number.md`, or the applications' share of it, `platform/drawing-3d-applications-share.md`; the guide, a state and a picture are still read); 429 `rate_limited` past 30 orders a minute of one application, a number of its own beside the people's; 422 for a recipe; 503 when the service is away.
- A rehearsal reads the call and what the site keeps; it asks the service nothing, counts nothing.

## Are they MCP tools?
- Yes, while 3D is offered, with the look in the answer: `mcp-3d-drawings.md`. The guide's topic `3d` names them by tool, a channel's canvas too.

## How is a draft laid under words? (`includes/fn/picture_drawing_3d.php`)
- `pg_picture_drawing_3d_ground()`: a layer beneath the others, over the whole board, with its recipe (`ws_canvas_design3d_add()`); the full size is waited for 15 seconds and kept as a file of its own beside the picture. Not in time, or the day's full sizes used up: the draft with `want`, settled when the file is opened; the API answers `drawing: draft`.
- The writer gets that file's local path through `own`, so a private upload folder is no hindrance. Nothing kept: the drawing's file is taken away too.
- The Studio's `draw_picture` uses the same (`designer/assistant-draw-picture.md`).

## What was measured? (sandbox, the stand-in's 1 s a draft, 3 s a full size)
- A draft 0.98 s, its state 0.13 s, a cover with its full size 3.2 s, 0.33 s when it was drawn before; a rehearsal 0.13 s.

Tests: `tests/api_drawing_3d_test.php`.

Related: docs/memory/api/api-3d-draft-day-number.md, docs/memory/api/api-file-drawings.md, docs/memory/platform/drawing-3d-client.md, docs/memory/workspace/assistant-claude-3d-drawings.md
