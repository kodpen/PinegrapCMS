---
name: workspace-canvas-motion-route
description: POST /workspace/messages/{id}/canvas/motion: the canvas animation operations it takes, why it is a route of its own and an MCP tool, the edit route taking the same ones
---

## Which operations does it take?
- `key`, `key_move`, `key_remove` (GO10, #14622; `workspace/agent-canvas-keys.md`) and `attach`, `detach`, `follow`, `detach_sound` (GO11, #14648; `workspace/agent-canvas-attach.md`): `ws_canvas_motion_ops()`. Any other operation is 422 on `operations` before the edit's path runs.
- After the check it is the edit's own path (`ws_api_canvas_edit()`): the version, 409 for a stale one, `dry_run`, the new version and its keeping.
- `POST /workspace/messages/{id}/canvas` and Pinegrap AI's `edit_canvas` take the same operations (one set for all three); the edit route names them only in `details`.

## Why a route of its own?
- The edit tool sits at its 4,096-byte MCP budget (`mcp-tool-budget.md`); the motion route's description stays within 600 characters and the rest is in `details`.

## Is it an MCP tool?
- Yes, every operation: setting keys, attaching, following and detaching a sound are edits of a canvas, the same kind as `workspace.messages.canvas.edit`, never the person's own words or their decision on a card (`api-mcp-no-tool-routes.md`). No `'mcp' => false`.
