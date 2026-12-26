---
name: assistant-tool-answer-size
description: How long the answers of the reading tools of Pinegrap AI and model assistants are on a full site, and how one over the limit is cut by its shape (list, record, page outline)
---

## How is a long tool answer cut?
- By its shape, never in the middle of a row: a list keeps its head and its count, a record the asked fields, a page its outline with the asked part whole. What was left out is said with the way to ask for it.
- An answer that fits is sent as it was.

Related: docs/memory/api/mcp-tool-budget.md, docs/memory/workspace/ai-read-file.md
