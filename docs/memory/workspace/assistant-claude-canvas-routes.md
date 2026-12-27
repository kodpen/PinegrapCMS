---
name: assistant-claude-canvas-routes
description: Claude's two canvas routes in a person's talk: a design drawn, read and edited in the chat, and steps sent to the open Artifact Canvas; the channel route's refusal in a talk
---

## Why do they exist?
- The 14 December decision gives both assistants full control of the canvas. Before this, only Pinegrap AI reached the design runner and the open canvas; in a talk Claude tried `POST /workspace/channels/{id}/canvases`, which refused ("You cannot post in that channel."), since only the talk's person writes there.

## Which route does what?
- `POST /workspace/claude/requests/{id}/canvas` (`ws_api_claude_canvas()`, `includes/workspace/api_claude.php`): `action` draw (svg or chart, background, layers, name, text; `new_file` when asked from an open canvas), read (message_id) or edit (message_id, version, operations). It runs Pinegrap AI's runner `ws_canvas_ai_tool_run()` with Claude's application (`ws_claude_app()`) and maker `{kind: claude}` (`ws_api_claude_canvas_by()`), inside `ws_talk_answering()`, so the talk's one person writes.
- The card comes from `ws_talk_design_kept()` as for Pinegrap AI (`assistant-design-card.md`).
- `POST /workspace/claude/requests/{id}/canvas-steps` (`ws_api_claude_canvas_steps()`): operations for the canvas the line was asked from, through `ws_talk_canvas_tool_run()`: same check, 20 a call, 60 a request, run by the canvas while the call waits (`assistant-canvas-live.md`); every step undoable, nothing saved until Save (`assistant-talk-canvas.md`). 409 `not_canvas` with no `canvas_asked` or once it is closed.
- Both: open to the asker's own session (`ws_api_claude_session_routes()`), `dry_run`, `mcp` false; 409 `closed`, 409 `not_talk` outside a talk (`ws_api_claude_talk_request()`); `canvas` and `canvas-photos` serve a task's, a note's and the Studio's request too (`assistant-task-made-cards.md`, `assistant-note-made-cards.md`). Through an OAuth connection another person's request is a 404 first, closed or open.
- A conflict of the runner ("Read it again with read_canvas.") is told with this route's action read instead (`ws_api_claude_canvas_error_text()`). Each call leaves a row on the request's work list (`ws_talk_work_tool()`); a read does not.
- `ws_canvas_ai_offered()` / `ws_canvas_ai_tool_run()` take the writing application (Pinegrap AI's when null) and the maker (`ws_canvas_ai_by()`'s second argument).
- A draw and an edit answer `look` and `warnings` (`assistant-looks-at-canvas.md`).

## What does Claude hear about them?
- The routine's text (`ws_claude_routine_text()`): the design route in a talk, the steps route when the brief carries a canvas block, the channel route never in a talk, and a list screen's records read with the screen block's Shows and Filters, not the first of an unfiltered list (the price-list fault on dev).
- `ws_talk_canvas_parts($row, true)` names both routes with the request's id.
- `POST /workspace/channels/{id}/canvases`, a canvas edit and `GET /workspace/messages/{id}/canvas` on a talk's message, called by Claude (key or the asker's connection) with an open request in that talk: 409 `talk`, naming both routes for that request (`ws_api_claude_talk_canvas_stop()`).

## Photos, and what is not here?
- The open canvas's picture: `GET /workspace/claude/requests/{id}/canvas-picture` (`assistant-canvas-picture.md`).
- 3D drawings: `…/3d-guide`, `…/3d-drafts` and a draft's picture (`assistant-claude-3d-drawings.md`); on `/canvas` `drawing`, `on` and `redraw`.
- Free photos: `GET /workspace/claude/requests/{id}/canvas-photos` and an add of type photo on both routes (`assistant-canvas-photos.md`). Attaching a drawn picture to an existing product is separate (AR5).

## Tests?
- `tests/claude_canvas_test.php`; `tests/assistant_canvas_test.php` and `tests/assistant_design_card_test.php` follow the new wording.
