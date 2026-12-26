---
name: api-3d-channel-canvas
description: A 3D drawing on a channel's canvas over the API and MCP: drawing and operations on the canvas routes, whose drafts they take, redraw, and the share of the day that is left to API applications
---

## How does an application or Claude put a 3D drawing on a channel's canvas?
- `POST /workspace/channels/{id}/canvases` takes `drawing` and `operations`; `POST /workspace/messages/{id}/canvas` takes the add of type `drawing3d`, `on` and `redraw`.

Related: docs/memory/api/api-3d-drawings.md, docs/memory/workspace/assistant-design-3d-drawings.md
