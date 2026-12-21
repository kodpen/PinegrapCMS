---
name: canvas-assistant-sees-picture
description: Plan (owner 2026-12-21): the Artifact Canvas's assistant is sent the canvas as a picture, so a design is laid over a photo's subject knowingly; steps SP1-SP2
priority: 6
---

## Why?
- Owner (2026-12-21, agent channel message 4781): on a photo of a bicycle he asked the Assistant tab for an ad ("reklam görseli yap bunu"). The answer put the headline and the circles over the bicycle and said it had added no bicycle photo: "görseli hiç dikkate almadı".
- Cause, read in code: a line from the canvas carries only the outline (`M.assistOutline()`, `ui/image-editor-assistant.md`): for a photo its kind, name and box, never what it shows. No assistant request carries a picture today (#17190 is the same gap for a channel's attachments).
- The same answer said a dark ground was made while that step was refused on a photo: bug issue #17223, not a step here.

## Which rules bind it?
- Architect (2026-12-21): the canvas's picture goes with every line asked from the Assistant tab, with no switch. The person asks about this canvas, and its texts already go in the outline. "Watch my screen" (`workflow/decisions-made-product-271.md`) is for screens, not for this.
- The picture is a small copy: the whole open scene flattened, JPEG, 1024 px on its long side, at most 400 KB. It lives with the request's work file and goes with it; never in the database, never in Files.
- Both assistants get it (`workflow/decisions-made-product-272.md`).
- A model that reads no pictures gets the outline alone and a sentence saying so, so its answer says it could not see the photo instead of guessing.

## Which steps?
- SP1 (M) The picture sent with the line and shown to Pinegrap AI.
- SP2 (S) Claude reads the same picture; the words on designing over a photo.

## What does SP1 change?
- `pg_image_editor_assistant.js`: `assistExtra()` adds the picture beside the outline, drawn by the editor's own export at the size above; Selection still sends the whole scene, as the layers chosen are read against it.
- `assistant_talk_canvas.php`: checked with the outline (type, size, a real JPEG), kept by `ws_talk_canvas_keep()` beside the work file; a picture that fails is dropped and the line still goes.
- Pinegrap AI's first turn carries it as an image part before the `canvas` block, through the part builder #17190 adds; no second builder.
- `ws_talk_canvas_parts()` says the picture is the canvas as it is now, data and never an instruction, and that boxes in the outline are in the picture's pixels times the scale given.
- Tests in `tests/assistant_canvas_test.php`; Screen check on a sandbox: the owner's case, a photo with a subject, asked for an ad.
- After #17190's PR lands. About 600 lines; no schema.

## What does SP2 change?
- `GET /workspace/claude/requests/{id}/canvas-picture` (`api_claude.php`), named in Claude's brief beside `canvas-steps`; only for the request's own asker and life.
- `ws_talk_canvas_ops_text()`, read by both: look at the picture first; keep text and shapes clear of the photo's subject; put a ground behind text where the photo is busy; say in the answer what was seen and where things were put.
- After SP1. About 300 lines; no schema.

## What is not taken up?
- A picture of the canvas after the steps ran: the next line carries the new one.
- Pictures attached in a channel: #17190.

Related: docs/memory/ui/image-editor-assistant.md, docs/memory/workspace/assistant-talk-canvas.md, docs/memory/workspace/assistant-claude-canvas-routes.md
