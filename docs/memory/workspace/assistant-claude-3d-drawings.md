---
name: assistant-claude-3d-drawings
description: Claude draws in 3D on the open Artifact Canvas, a talk's design and a channel's canvas: the routes 3d-guide and 3d-drafts, placing, the brief, each refusal's code, a new field of draw_3d
---

## What can a person ask of Claude?
- The same as of Pinegrap AI in the Assistant tab of the Artifact Canvas: "a cover with a coffee cup in 3D, the price on its tag" (`assistant-canvas-3d-drawings.md`). Claude reads the guide, draws drafts, looks at them and places one; the full size follows by itself and "Undo" takes it back.
- For a request of a talk, from an open canvas or not; a design of the talk by `message_id` (`assistant-design-3d-drawings.md`). In a channel: `api/api-3d-channel-canvas.md`; for a page in the Studio: `designer/studio-assistant-3d-drawings.md`.

## Which routes are there? (`api_claude_drawing3d.php`, `…_answers.php`)
- `GET /workspace/claude/requests/{id}/3d-guide`: `text`, the guide with the two nearest examples; `part=movement`; `layer` (a layer or d1): its `scene` and places.
- `POST …/3d-drafts`: `as` with `scene`, or `from` with `change`; `turning` and `seconds` as in `draw_3d` (every field of the tool is a field of the route, held by a test); `scene` and `change` are JSON written as a text, since an empty `{}` read as JSON becomes `[]` and is refused. One call answers the name (d1), `n`, the things' places, free sides, `room`, `notes` and the picture's address. `state` running: sent again with `from` alone.
- `GET …/3d-drafts/{n}/picture`: the draft's look, a JPEG of at most 1024 px, `Cache-Control: private, no-store`.
- Placed with `POST …/canvas-steps`: an add of type `drawing3d`, a text or picture with `on`.
- Gated as `canvas-photos` is (`assistant-claude-canvas-routes.md`): `mcp` false, the asker's own session too, 409 `closed`, `held`, `not_talk`.

## What does its brief say?
- `ws_canvas_ai_drawing_brief()` gives the two tools' own descriptions (`ws_canvas_ai_drawing_tools()`), with the routes in place of the tools' names (`ws_canvas_ai_drawing_routed()`): a change of `draw_3d`'s text reaches Claude by itself. The same function names the routes in every refusal, of canvas-steps too.
- Without an open canvas the brief is one line and the guide's `note` tells the rest (`ws_canvas_design3d_how()`).
- No drawing can be made (3D off, the day's drafts used up): no route, no guide. A request that names 3D gets the one sentence with the reason, from `ws_talk_canvas_no_drawing()`, the same for both assistants. Before, Claude was told nothing and drew vectors without saying why. Never in the routine's general text.

## Which refusals are there?
- `ws_canvas_ai_drawing_answer()` gives each a `code`; Pinegrap AI's model is told the sentence alone.
- 403 `drawing_off`; 429 `quota_exceeded` (the day) and `rate_limited` (30 orders a minute of the person who asked), both with `Retry-After`; 503 when the service is away; 409 `limit` for the seventh draft; 422 with the field for a recipe that cannot be read or was refused (its reason word for word) and for an unknown `from` or `layer`; 409 `closed` also when the request ended while the draft was waited for.
- The site stopped offering 3D in the middle: the picture of a draft it has is still sent and the draft can still be placed.
- Calls sent at once: the six drafts and the three placed drawings are counted again under the work file's lock (`ws_canvas_ai_drawing_keep()`, `ws_talk_canvas_ops_keep()`). A draft refused there was drawn and counts in the day's number.

## What does a new field of draw_3d need?
- A param of the `3d-drafts` route and its name in `ws_api_claude_drawing_draft()`; `tests/claude_drawing3d_test.php` compares the two lists.

## Which rows does the work list show?
- "Drew a 3D draft" for each order, "Placed a 3D drawing"; reading the guide or a picture leaves none, as Claude's other reads.

Related: docs/memory/workspace/assistant-canvas-3d-drawings.md, docs/memory/workspace/assistant-claude-canvas-routes.md, docs/memory/workspace/assistant-canvas-photos.md
