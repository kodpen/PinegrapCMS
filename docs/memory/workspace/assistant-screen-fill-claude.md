---
name: assistant-screen-fill-claude
description: Claude reads and fills the open panel form from the panel's talk: the fields of GET …/screen, fill of POST …/answer, whose screen, what is refused
module: assistant_panel
---

## How does Claude fill the fields of the open screen?
- `GET /workspace/claude/requests/{id}/screen` gives the keys, types and choices of the look; `POST /workspace/claude/requests/{id}/answer` takes `fill`, through the check of `fill_screen` (AA16 of the plan assistant-actions).

Related: assistant-screen-fill.md, assistant-screen-look.md
