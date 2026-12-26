---
name: assistant-context-figure
description: The Context figure of a talk: what the next step sends against the assistant's window, the conversation's own limit beside it, what the ring names
---

## What does Context measure?
- What the next step sends, against the assistant's window (`ws_talk_window()`), not against the limit at which older turns are shortened.
- That limit is measured against the conversation alone, the only thing it shortens.

Related: docs/memory/workspace/assistant-talk-told.md, docs/memory/ui/assistant-panel-context.md
