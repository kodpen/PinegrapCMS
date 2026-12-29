---
name: agent-canvas-assistants
description: Pinegrap AI and model assistants draw, read and edit Workspace canvases as ws_ai_step() tools (canvas_ai.php): when offered, who the version names, what the model reads
---

## Which tools, and when are they offered?
- `includes/workspace/canvas_ai.php` (required at the end of `ai.php`); the live page tools are their twins (`agent-page-assistants.md`): `draw_canvas` (svg, background, text, name), `read_canvas` (message_id), `edit_canvas` (message_id, version, operations). `ws_ai_tools()` adds them and `ws_ai_tool_run()` sends them to `ws_canvas_ai_tool_run()`; their names are in `ws_ai_tool_names()` so a call written into the words is made too.
- `ws_canvas_ai_offered()`: a request asked in a channel (not a note, task, page or MCP server alias), the versions table there, the assistant's application set and `ws_assistant_writer()` finding a reader who may post in the channel. The same for Pinegrap AI and for a model assistant (`model:<id>` request, run through the same loop, `model-assistants.md`).
- A talk's request gets them too; its canvas's card and Download: `assistant-design-card.md`.
- Read and edit reach only canvases of the request's own channel (`ws_canvas_ai_target()`: not deleted, not in an earlier version of the conversation).

- `draw_canvas`'s description ends with the whole drawing guide (`agent-canvas-guide.md`); from an open canvas it is held back and `change_canvas` carries the guide (`assistant-open-canvas-drawing.md`); its `chart` argument draws a chart instead of svg (`agent-canvas-chart.md`).

## What do they do?
- The same as the API routes (`agent-canvas-svg.md`, `agent-canvas-edit.md`): `ws_canvas_from_svg()`, a blank picture posted as the assistant's application under the request (`parent_id` the request's message), the document kept as a `file_versions` row with source `agent`, `picture: pending` until a member's browser draws it (`agent-canvas-picture.md`). An edit is `ws_canvas_edit_apply()` on the newest version, a stale `version` refused, then `pg_file_versions_prune()`, the author's `canvas_edited` inbox line for a person's canvas and `ws_message_touch()`.
- `by` in the document (`ws_canvas_ai_by()`): a model assistant as `{id, kind: model, handle}` from `ws_model_running()`, Pinegrap AI as `{id: 0, kind: ai, handle: ai}`.
- Arguments stay flat: `operations` is a JSON list in a string (`ws_canvas_ai_operations()`; one object alone is a list of one).
- A drawn or edited canvas sets `$state['canvas_done']`, so the answer "I drew it" is not sent back as a claim of a change nobody proposed (`ws_ai_finish_answer()`).
- A canvas tool that answers with an error holds back the answer of the same turn, and an answer written before `draw_canvas` is made after it (`workspace-ai-turn-calls.md`).
- A draw and an edit answer message id, `file` and version (`ws_canvas_ai_told()`).
- After a draw and an edit the assistant gets the picture and the check of the drawing, and mends it: `assistant-looks-at-canvas.md`.

## What does the model read?
- `ws_canvas_ai_present()` over `ws_canvas_read()`: message id, `file` (the file id make_video takes), artboard, picture, version, layers and versions without empty fields, an svg layer's markup cut at 3000 characters (a whole answer over 12,000 characters gives the markup as its size, one layer whole with `rest`: assistant-tool-answer-size.md), the versions' times in the site's zone (`assistant-times-told.md`; in UTC over the Site API).

- A 3D drawing's layer: `drawing3d`, its things and free sides (`assistant-design-3d-drawings.md`).

## Tests?
- `tests/workspace_canvas_ai_test.php`: the maker, the operations, the read, the names against `ws_ai_tool_names()` and flat arguments. Draw and edit ran on a sandbox with a stand-in for the model, in a talk and a channel.
