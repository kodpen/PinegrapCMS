---
name: assistant-claude-3d-drawings
description: Claude draws in 3D on the open Artifact Canvas: the routes 3d-guide, 3d-drafts and a draft's picture, placing with canvas-steps, the brief, each refusal's code, a new field of draw_3d
---

## What can a person ask of Claude?
- The same as of Pinegrap AI in the Assistant tab of the Artifact Canvas: "a cover with a coffee cup in 3D, the price on its tag" (`assistant-canvas-3d-drawings.md`). Claude reads the guide, draws drafts, looks at them and places one; the full size follows by itself and "Undo" takes it back.
- Only for a request asked from an open canvas. A talk's design and a channel's canvas come with TH6 (`plans/canvas-3d-drawings.md`).

## Which routes are there? (`includes/workspace/api_claude_drawing3d.php`)
- `GET /workspace/claude/requests/{id}/3d-guide`: `text`, the guide with the two nearest examples; `part=movement`; `layer` (a layer or d1): its `scene` and places.
- `POST …/3d-drafts`: `as` with `scene`, or `from` with `change`; `scene` and `change` are JSON written as a text, since an empty `{}` read as JSON becomes `[]` and is refused. One call answers the name (d1), `n`, the things' places, free sides, `room`, `notes` and the picture's address. `state` running: sent again with `from` alone.
- `GET …/3d-drafts/{n}/picture`: the draft's look, a JPEG of at most 1024 px, `Cache-Control: private, no-store`.
- Placed with `POST …/canvas-steps`: an add of type `drawing3d`, a text or picture with `on`.
- Gated as `canvas-photos` is (`assistant-claude-canvas-routes.md`): `mcp` false, the asker's own session too, 409 `closed`, `held`, `not_talk`, `not_canvas`.

Related: docs/memory/workspace/assistant-canvas-3d-drawings.md, docs/memory/workspace/assistant-claude-canvas-routes.md, docs/memory/workspace/assistant-canvas-photos.md
