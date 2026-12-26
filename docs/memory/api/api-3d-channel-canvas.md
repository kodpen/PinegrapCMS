---
name: api-3d-channel-canvas
description: A 3D drawing on a channel's canvas over the API and MCP: drawing and operations on the canvas routes, whose drafts a name means, redraw from a canvas's own layer, Claude in a channel
---

## How does an application put a 3D drawing on a channel's canvas? (#21312)
- `POST /workspace/channels/{id}/canvases`: `drawing` (a draft's id) alone or under `svg`, `operations` made on it at once (a price on its tag). Not with template, layout, chart or design (422 on `drawing`).
- `POST /workspace/messages/{id}/canvas`: add of type `drawing3d`, `on` for an added text or picture, `redraw` { layer, drawing }. At most 3 drawings a call.
- The meaning, the checks and the sentences are the assistants' (`workspace/assistant-design-3d-drawings.md`): `ws_canvas_design3d_made()`, `ws_canvas_edit_apply()` with `$drawings`; code `includes/workspace/api_canvas_drawing3d.php`, loaded by a call that names a drawing.
- The full size is waited for 15 seconds after the rehearsal's stop and before anything is posted; the version is asked again before a file is made. Not in time: the draft with `want`.
- 403 `drawing_off` while 3D is not offered, for words on a drawing too.

## How is a drawing of a canvas changed?
- `POST /files/drawings/3d-drafts` with `message_id`, `from` (the layer's id or name) and `change`; `workspace:read` beside `files:write`. Without `change` it gives the drawing's recipe through `GET …/3d-drafts/{id}`.
- Such a draft's id has 104 letters: between the drawing and the signature stands the hash of the layer's recipe (`ws_canvas_design3d_sum()`), signed with it. `redraw` takes no other draft, so nothing a person changed by hand is lost, and nothing is stored.

## How does Claude draw in 3D in a channel?
- Its application holds no `files:write`, so its drafts come from its request's routes (`workspace/assistant-claude-3d-drawings.md`), open to a channel's request for Claude's own key alone; a person's own session draws no canvas there (409 `not_talk`).
- `drawing: "d1"` on the two canvas routes means the draft of the request the canvas answers (`parent_id`), on an edit the one running request of the channel that has every draft named; two that have it are refused, never guessed.
- 6 drafts and 3 placed an answer, as in a talk. No loop: a channel's canvas has no Files.
- Its brief has one line (`ws_api_canvas_drawing_brief()`), the guide's `note` the rest, with the channel's canvas routes in place of the talk's (`ws_api_canvas_drawing_in_channel()`).

Tests: `tests/workspace_api_canvas_drawing_3d_test.php`.

Related: docs/memory/api/api-3d-drawings.md, docs/memory/api/mcp-3d-drawings.md, docs/memory/platform/drawing-3d-applications-share.md, docs/memory/workspace/agent-canvas-edit.md
