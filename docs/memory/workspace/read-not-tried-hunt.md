---
name: read-not-tried-hunt
description: Bug hunt on a sandbox of what two hunts of 2026-12-29 only read: requests that fail or answer late in the Workspace, the assistant and the image editor, and runs and Undo of bulk cards
---

## What does the hunt cover?
- The places the hunts of PR #23505 and PR #23520 name as read and not tried, each tried on a sandbox: the request cut off, a 500, a page instead of JSON, a refusal, an answer after the person moved on; a bulk run killed in the middle, and Undo.

Related: docs/memory/workspace/assistant-bulk-cards-hunt.md
