---
name: assistant-memory-writes
description: How an assistant writes the three memories: the tools remember, correct_memory and forget_memory, when a write goes at once and when a card asks, the line with Undo, the Site Log line
---

## With which tools does an assistant write?
- `remember`, `correct_memory`, `forget_memory` (`includes/workspace/assistant_memory_write.php`), the same for Pinegrap AI and a model assistant. Claude sends the same writes in `changes` of its answer, kind `memory_record` (create, update, delete).
- Each is a change of the kind `memory_record`, through the one proposal gate. Which memory: `mine`, `channel` or `general`, only those the window reads (`assistant-memory-digest.md`), written with `ws_memory_can_write()` of the person asked for.
- At most three writes a request, corrections and removals counted. No chain takes one, no application and no flow proposes one.
