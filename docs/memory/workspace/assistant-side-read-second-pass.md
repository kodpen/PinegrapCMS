---
name: assistant-side-read-second-pass
description: When a side read may go through a list it went through already: for fields it has not read; what bounds the passes and what the request is told
---

## May a side read go through the same list twice?
- Yes, for fields not read yet. The same fields of the same rows are refused.

Related: docs/memory/workspace/assistant-side-read-lists.md
